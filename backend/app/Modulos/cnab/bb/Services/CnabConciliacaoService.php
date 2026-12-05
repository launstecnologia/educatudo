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
            $this->db->execute(
                "UPDATE cnab_retorno_itens SET status_item = 'duplicado' WHERE id = :id",
                ['id' => (int) $item['id']]
            );
            return 'duplicado';
        }

        $tituloId = (int) ($item['titulo_id'] ?? 0);
        $tipo = (string) ($item['tipo_evento'] ?? 'desconhecido');
        if ($tituloId <= 0) {
            $this->abrirInconsistencia((int) $item['id'], null, 'titulo_nao_encontrado', 'erro', 'Não foi possível localizar o título pelo Nosso Número.');
            $this->db->execute(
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
                    $this->db->execute(
                        "UPDATE cnab_titulos SET status_bancario = 'registrado', registrado_em = NOW(), pdf_liberado = 1 WHERE id = :id",
                        ['id' => $tituloId]
                    );
                    break;
                case 'registro_rejeitado':
                    $this->db->execute(
                        "UPDATE cnab_titulos SET status_bancario = 'rejeitado', pdf_liberado = 0 WHERE id = :id",
                        ['id' => $tituloId]
                    );
                    break;
                case 'liquidacao':
                    $this->liquidar($titulo, $item, $atorId);
                    break;
                case 'baixa':
                    if (($titulo['status_financeiro'] ?? '') !== 'pago') {
                        $this->db->execute(
                            "UPDATE cnab_titulos SET status_bancario = 'baixado' WHERE id = :id",
                            ['id' => $tituloId]
                        );
                    }
                    break;
                case 'estorno':
                    $this->db->execute(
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
                    $this->db->execute(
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
                $this->db->execute(
                    "UPDATE cnab_retorno_itens SET status_item = 'aplicado' WHERE id = :id",
                    ['id' => (int) $item['id']]
                );
            }
            $this->db->commit();
            return $aplicado ? 'aplicado' : 'desconhecido';
        } catch (\Throwable $e) {
            $this->db->rollback();
            $this->abrirInconsistencia((int) $item['id'], $tituloId, 'erro_aplicacao', 'erro', $e->getMessage());
            $this->db->execute(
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

        $this->db->execute(
            "UPDATE cnab_titulos
             SET status_bancario = 'liquidado', status_financeiro = 'pago', liquidado_em = NOW()
             WHERE id = :id",
            ['id' => (int) $titulo['id']]
        );

        if (($titulo['origem_tipo'] ?? '') === 'parcela') {
            $parcelaId = (int) $titulo['origem_id'];
            $parcela = $this->parcelas->findById($parcelaId);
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
}
