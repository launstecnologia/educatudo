<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Modulos\Financeiro\Models\FinanceInstallment;

/**
 * Aplica eventos bancários com idempotência.
 * Liquidação usa o serviço financeiro existente (parcela + finance_payments).
 */
class CnabConciliacaoService
{
    /** @var Database */
    private $db;
    private FinanceInstallment $parcelas;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->parcelas = new FinanceInstallment($this->db);
    }

    /** @param array<string,mixed> $item */
    public function aplicarItem(array $item, ?int $atorId): string
    {
        $identidade = (string) ($item['identidade_evento'] ?? '');
        if ($identidade === '') {
            return 'erro';
        }
        $ja = $this->db->fetch(
            'SELECT id FROM cnab_eventos WHERE identidade_evento = :i LIMIT 1',
            ['i' => $identidade]
        );
        if ($ja) {
            $this->db->query(
                "UPDATE cnab_retorno_itens SET status_item = 'duplicado' WHERE id = :id",
                ['id' => (int) $item['id']]
            );
            return 'duplicado';
        }

        $tituloId = (int) ($item['titulo_id'] ?? 0);
        $tipo = (string) ($item['tipo_evento'] ?? 'desconhecido');
        if ($tituloId <= 0) {
            $this->abrirInconsistencia((int) $item['id'], null, 'titulo_nao_encontrado', 'erro', 'Não foi possível localizar o título pelo Nosso Número.');
            $this->db->query(
                "UPDATE cnab_retorno_itens SET status_item = 'revisao' WHERE id = :id",
                ['id' => (int) $item['id']]
            );
            return 'revisao';
        }

        $this->db->beginTransaction();
        try {
            $titulo = $this->db->fetch('SELECT * FROM cnab_titulos WHERE id = :id FOR UPDATE', ['id' => $tituloId]);
            if (!$titulo) {
                $this->db->rollback();
                return 'erro';
            }

            $aplicado = true;
            switch ($tipo) {
                case 'registro_aceito':
                    // Só avança títulos ainda a caminho do banco: retorno fora de ordem não desfaz liquidação.
                    // Carteira em homologação manda remessa de teste (TS): o BB confirma, mas não registra o boleto,
                    // então o PDF pagável continua bloqueado.
                    $this->db->query(
                        "UPDATE cnab_titulos SET status_bancario = 'registrado', registrado_em = NOW(), pdf_liberado = :pdf
                         WHERE id = :id AND status_bancario IN ('rascunho','incluido_remessa','enviado')",
                        ['id' => $tituloId, 'pdf' => $this->carteiraEmTeste((int) ($titulo['carteira_id'] ?? 0)) ? 0 : 1]
                    );
                    break;
                case 'registro_rejeitado':
                    if (in_array($titulo['status_bancario'] ?? '', ['registrado', 'liquidado'], true)) {
                        $aplicado = false;
                        $this->abrirInconsistencia((int) $item['id'], $tituloId, 'rejeicao_apos_registro', 'erro',
                            'Banco rejeitou um título que já constava como registrado. Motivo BB: ' . $this->motivo($item));
                        $this->db->query(
                            "UPDATE cnab_retorno_itens SET status_item = 'revisao' WHERE id = :id",
                            ['id' => (int) $item['id']]
                        );
                        break;
                    }
                    $this->db->query(
                        "UPDATE cnab_titulos SET status_bancario = 'rejeitado', pdf_liberado = 0 WHERE id = :id",
                        ['id' => $tituloId]
                    );
                    $this->abrirInconsistencia((int) $item['id'], $tituloId, 'registro_rejeitado', 'erro',
                        'Entrada rejeitada pelo BB. Motivo: ' . $this->motivo($item)
                        . '. Corrija o cadastro e emita um novo título para a parcela.');
                    break;
                case 'liquidacao':
                    $this->liquidar($titulo, $item, $atorId);
                    break;
                case 'baixa':
                    if (($titulo['status_financeiro'] ?? '') !== 'pago') {
                        $this->db->query(
                            "UPDATE cnab_titulos SET status_bancario = 'baixado', pdf_liberado = 0 WHERE id = :id",
                            ['id' => $tituloId]
                        );
                    }
                    break;
                case 'alteracao':
                    // Confirmação de instrução: fica registrada em cnab_eventos, sem mudar o título.
                    break;
                case 'estorno':
                    $this->db->query(
                        "UPDATE cnab_titulos SET status_financeiro = 'estornado' WHERE id = :id",
                        ['id' => $tituloId]
                    );
                    $this->abrirInconsistencia((int) $item['id'], $tituloId, 'estorno', 'aviso', 'Estorno bancário registrado; revisar baixa financeira manualmente se necessário.');
                    break;
                case 'tarifa':
                    // Tarifas não quitam dívida.
                    break;
                default:
                    $aplicado = false;
                    $this->abrirInconsistencia((int) $item['id'], $tituloId, 'ocorrencia_desconhecida', 'aviso', 'Ocorrência desconhecida aguardando revisão.');
                    $this->db->query(
                        "UPDATE cnab_retorno_itens SET status_item = 'desconhecido' WHERE id = :id",
                        ['id' => (int) $item['id']]
                    );
            }

            $this->db->insert(
                'INSERT INTO cnab_eventos (titulo_id, retorno_item_id, tipo, identidade_evento, valor, dados_json, aplicado)
                 VALUES (:t, :ri, :tipo, :idemp, :valor, :dados, :aplicado)',
                [
                    't' => $tituloId,
                    'ri' => (int) $item['id'],
                    'tipo' => in_array($tipo, ['registro_aceito','registro_rejeitado','liquidacao','baixa','alteracao','estorno','tarifa','desconhecido'], true) ? $tipo : 'desconhecido',
                    'idemp' => $identidade,
                    'valor' => $item['valor_pago'] ?? $item['valor_nominal'] ?? null,
                    'dados' => json_encode($item, JSON_UNESCAPED_UNICODE),
                    'aplicado' => $aplicado ? 1 : 0,
                ]
            );

            if ($aplicado && $tipo !== 'desconhecido') {
                $this->db->query(
                    "UPDATE cnab_retorno_itens SET status_item = 'aplicado' WHERE id = :id",
                    ['id' => (int) $item['id']]
                );
            }
            $this->db->commit();
            return $aplicado ? 'aplicado' : 'desconhecido';
        } catch (\Throwable $e) {
            $this->db->rollback();
            $this->abrirInconsistencia((int) $item['id'], $tituloId, 'erro_aplicacao', 'erro', $e->getMessage());
            $this->db->query(
                "UPDATE cnab_retorno_itens SET status_item = 'erro' WHERE id = :id",
                ['id' => (int) $item['id']]
            );
            return 'erro';
        }
    }

    /** @param array<string,mixed> $titulo @param array<string,mixed> $item */
    private function liquidar(array $titulo, array $item, ?int $atorId): void
    {
        $valor = (float) ($item['valor_pago'] ?? $titulo['valor_nominal']);
        $data = (string) ($item['data_ocorrencia'] ?? date('Y-m-d'));
        if (($titulo['status_financeiro'] ?? '') === 'pago') {
            return;
        }

        $this->db->query(
            "UPDATE cnab_titulos
             SET status_bancario = 'liquidado', status_financeiro = 'pago', liquidado_em = NOW()
             WHERE id = :id",
            ['id' => (int) $titulo['id']]
        );

        $esperado = (float) $titulo['valor_nominal'] - (float) ($titulo['valor_desconto'] ?? 0) - (float) ($titulo['valor_abatimento'] ?? 0);
        if ($valor + 0.005 < $esperado) {
            $this->abrirInconsistencia((int) $item['id'], (int) $titulo['id'], 'valor_pago_menor', 'aviso',
                sprintf('Pago R$ %s, abaixo do mínimo esperado R$ %s. Parcela baixada pelo valor pago; confira.',
                    number_format($valor, 2, ',', '.'), number_format($esperado, 2, ',', '.')));
        }

        if (($titulo['origem_tipo'] ?? '') === 'parcela') {
            $parcelaId = (int) $titulo['origem_id'];
            $parcela = $this->parcelas->findById($parcelaId);
            if ($parcela && ($parcela['status'] ?? '') === 'pago') {
                // Baixada manualmente antes (caixa, PIX...) e o boleto também foi pago: dinheiro em dobro.
                $this->abrirInconsistencia((int) $item['id'], (int) $titulo['id'], 'pagamento_duplicado', 'erro',
                    'O boleto foi pago no banco, mas a parcela já estava quitada por outro meio. Verifique devolução ao responsável.');
            }
            if ($parcela && ($parcela['status'] ?? '') !== 'pago') {
                $this->parcelas->markPaid($parcelaId, $valor, $data);
                $existePag = $this->db->fetch(
                    'SELECT id FROM finance_payments WHERE installment_id = :id LIMIT 1',
                    ['id' => $parcelaId]
                );
                if (!$existePag) {
                    $this->db->insert(
                        'INSERT INTO finance_payments (installment_id, valor, data_pagamento, forma_pagamento, referencia, observacoes, registrado_por)
                         VALUES (:i, :v, :d, \'boleto\', :ref, :obs, :ator)',
                        [
                            'i' => $parcelaId,
                            'v' => number_format($valor, 2, '.', ''),
                            'd' => $data,
                            'ref' => 'CNAB:' . ($item['identidade_evento'] ?? ''),
                            'obs' => 'Liquidação automática retorno CNAB',
                            'ator' => $atorId,
                        ]
                    );
                }
            }
        }
    }

    /** Código de motivo do BB (Segmento T, posições 214–223), em pares de 2 dígitos. @param array<string,mixed> $item */
    private function motivo(array $item): string
    {
        $raw = trim((string) ($item['codigo_ocorrencia'] ?? ''));
        if ($raw === '' || preg_match('/^0+$/', $raw)) {
            return 'não informado (consulte o arquivo de retorno)';
        }
        $pares = array_filter(str_split($raw, 2), static fn($p) => $p !== '00');
        return implode(', ', $pares) . ' (tabela de motivos do manual CNAB 240 BB)';
    }

    private function abrirInconsistencia(int $retornoItemId, ?int $tituloId, string $tipo, string $sev, string $msg): void
    {
        $this->db->insert(
            'INSERT INTO cnab_inconsistencias (retorno_item_id, titulo_id, tipo, severidade, mensagem)
             VALUES (:ri, :t, :tipo, :sev, :msg)',
            [
                'ri' => $retornoItemId,
                't' => $tituloId,
                'tipo' => $tipo,
                'sev' => $sev,
                'msg' => substr($msg, 0, 500),
            ]
        );
    }

    /** Carteira em homologação: remessas saem com TS e o retorno é de teste. */
    private function carteiraEmTeste(int $carteiraId): bool
    {
        $c = $this->db->fetch('SELECT ambiente_operacional FROM cnab_carteiras WHERE id = :id', ['id' => $carteiraId]);
        return ($c['ambiente_operacional'] ?? 'producao') === 'homologacao';
    }
}
