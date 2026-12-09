<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Layout\ParserCnab240Bb;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Util\CnabArmazenamento;

class CnabRetornoService
{
    /** @var Database */
    private $db;
    private ParserCnab240Bb $parser;
    private CnabCarteira $carteiras;
    private CnabTituloService $titulos;
    private CnabConciliacaoService $conciliacao;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->parser = new ParserCnab240Bb();
        $this->carteiras = new CnabCarteira();
        $this->titulos = new CnabTituloService();
        $this->conciliacao = new CnabConciliacaoService();
    }

    /** @return list<array<string,mixed>> */
    public function listar(): array
    {
        return $this->db->fetchAll('SELECT * FROM cnab_retornos ORDER BY id DESC LIMIT 200') ?: [];
    }

    public function buscar(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM cnab_retornos WHERE id = :id LIMIT 1', ['id' => $id]) ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function itens(int $retornoId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM cnab_retorno_itens WHERE retorno_id = :r ORDER BY id ASC',
            ['r' => $retornoId]
        ) ?: [];
    }

    /** @return array{id:int,erros:list<string>} */
    public function importar(string $nomeOriginal, string $conteudoBinario, ?int $atorId): array
    {
        if (strlen($conteudoBinario) > 8 * 1024 * 1024) {
            throw new \InvalidArgumentException('Arquivo excede 8MB.');
        }
        $hash = hash('sha256', $conteudoBinario);
        $dup = $this->db->fetch('SELECT id FROM cnab_retornos WHERE hash_sha256 = :h LIMIT 1', ['h' => $hash]);
        if ($dup) {
            throw new \InvalidArgumentException('Arquivo já importado (hash duplicado). ID ' . $dup['id']);
        }

        $parse = $this->parser->interpretar($conteudoBinario);
        if (!$parse['ok'] && $parse['itens'] === []) {
            $nome = 'RET_ERR_' . date('YmdHis') . '.ret';
            $grav = CnabArmazenamento::gravar('retornos', $nome, $conteudoBinario);
            $id = (int) $this->db->insert(
                'INSERT INTO cnab_retornos (nome_arquivo, hash_sha256, caminho_relativo, status, mensagem, importado_por)
                 VALUES (:n, :h, :c, \'rejeitado_estrutura\', :m, :ator)',
                [
                    'n' => $nomeOriginal,
                    'h' => $hash,
                    'c' => $grav['caminho_relativo'],
                    'm' => substr(implode('; ', $parse['erros']), 0, 250),
                    'ator' => $atorId,
                ]
            );
            return ['id' => $id, 'erros' => $parse['erros']];
        }

        $carteira = $this->resolverCarteira($parse);
        if ($carteira === null) {
            throw new \InvalidArgumentException('Arquivo de outro convênio/conta ou carteira não cadastrada.');
        }

        $nome = 'RET_' . date('YmdHis') . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $nomeOriginal);
        $grav = CnabArmazenamento::gravar('retornos', $nome, $conteudoBinario);
        $valorTotal = 0.0;
        foreach ($parse['itens'] as $it) {
            $valorTotal += (float) ($it['valor_pago'] ?? $it['valor_nominal'] ?? 0);
        }

        $this->db->beginTransaction();
        try {
            $retornoId = (int) $this->db->insert(
                'INSERT INTO cnab_retornos (
                    carteira_id, nome_arquivo, hash_sha256, caminho_relativo, banco_codigo, convenio,
                    qtd_registros, valor_total, status, importado_por
                 ) VALUES (
                    :carteira_id, :nome, :hash, :caminho, :banco, :convenio, :qtd, :valor, \'previa\', :ator
                 )',
                [
                    'carteira_id' => (int) $carteira['id'],
                    'nome' => $nomeOriginal,
                    'hash' => $hash,
                    'caminho' => $grav['caminho_relativo'],
                    'banco' => $parse['banco'],
                    'convenio' => $parse['convenio'],
                    'qtd' => count($parse['itens']),
                    'valor' => number_format($valorTotal, 2, '.', ''),
                    'ator' => $atorId,
                ]
            );

            foreach ($parse['itens'] as $it) {
                $nn = (string) ($it['nosso_numero'] ?? '');
                $titulo = $this->titulos->buscarPorNossoNumero((int) $carteira['id'], $nn);
                $this->db->insert(
                    'INSERT INTO cnab_retorno_itens (
                        retorno_id, titulo_id, lote, sequencial, nosso_numero, seu_numero,
                        codigo_movimento, codigo_ocorrencia, valor_nominal, valor_pago, valor_desconto,
                        valor_juros, valor_tarifa, valor_liquido, data_ocorrencia, data_credito,
                        identidade_evento, status_item, raw_segmentos
                     ) VALUES (
                        :retorno_id, :titulo_id, :lote, :sequencial, :nosso_numero, :seu_numero,
                        :codigo_movimento, :codigo_ocorrencia, :valor_nominal, :valor_pago, :valor_desconto,
                        :valor_juros, :valor_tarifa, :valor_liquido, :data_ocorrencia, :data_credito,
                        :identidade_evento, \'pendente\', :raw_segmentos
                     )',
                    [
                        'retorno_id' => $retornoId,
                        'titulo_id' => $titulo['id'] ?? null,
                        'lote' => $it['lote'] ?? null,
                        'sequencial' => $it['sequencial'] ?? null,
                        'nosso_numero' => $nn,
                        'seu_numero' => $it['seu_numero'] ?? null,
                        'codigo_movimento' => $it['codigo_movimento'] ?? null,
                        'codigo_ocorrencia' => $it['codigo_ocorrencia'] ?? null,
                        'valor_nominal' => $it['valor_nominal'] ?? null,
                        'valor_pago' => $it['valor_pago'] ?? null,
                        'valor_desconto' => $it['valor_desconto'] ?? null,
                        'valor_juros' => $it['valor_juros'] ?? null,
                        'valor_tarifa' => $it['valor_tarifa'] ?? null,
                        'valor_liquido' => $it['valor_liquido'] ?? null,
                        'data_ocorrencia' => $it['data_ocorrencia'] ?? null,
                        'data_credito' => $it['data_credito'] ?? null,
                        'identidade_evento' => $it['identidade_evento'],
                        'raw_segmentos' => json_encode([
                            't' => $it['raw_t'] ?? null,
                            'u' => $it['raw_u'] ?? null,
                            'tipo_evento' => $it['tipo_evento'] ?? null,
                        ], JSON_UNESCAPED_UNICODE),
                    ]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        return ['id' => $retornoId, 'erros' => $parse['erros']];
    }

    public function processar(int $retornoId, ?int $atorId): array
    {
        $ret = $this->buscar($retornoId);
        if ($ret === null) {
            throw new \InvalidArgumentException('Retorno não encontrado.');
        }
        if (!in_array($ret['status'], ['previa', 'processando', 'processado_parcial'], true)) {
            throw new \InvalidArgumentException('Retorno não está pronto para processar.');
        }

        $this->db->query(
            "UPDATE cnab_retornos SET status = 'processando', progresso_pct = 0 WHERE id = :id",
            ['id' => $retornoId]
        );

        $itens = $this->itens($retornoId);
        $total = max(1, count($itens));
        $i = 0;
        $stats = ['aplicado' => 0, 'duplicado' => 0, 'revisao' => 0, 'erro' => 0, 'desconhecido' => 0];
        foreach ($itens as $item) {
            if (($item['status_item'] ?? '') !== 'pendente') {
                $i++;
                continue;
            }
            $raw = json_decode((string) ($item['raw_segmentos'] ?? '{}'), true) ?: [];
            $item['tipo_evento'] = $raw['tipo_evento'] ?? 'desconhecido';
            $res = $this->conciliacao->aplicarItem($item, $atorId);
            if (isset($stats[$res])) {
                $stats[$res]++;
            }
            $i++;
            $pct = (int) floor(($i / $total) * 100);
            $this->db->query(
                'UPDATE cnab_retornos SET progresso_pct = :p WHERE id = :id',
                ['p' => $pct, 'id' => $retornoId]
            );
        }

        $pendentes = (int) ($this->db->fetch(
            "SELECT COUNT(*) AS c FROM cnab_retorno_itens WHERE retorno_id = :r AND status_item = 'pendente'",
            ['r' => $retornoId]
        )['c'] ?? 0);
        $statusFinal = $pendentes > 0 ? 'processado_parcial' : 'processado';
        $this->db->query(
            'UPDATE cnab_retornos SET status = :s, progresso_pct = 100, processado_por = :ator, processado_em = NOW() WHERE id = :id',
            ['s' => $statusFinal, 'ator' => $atorId, 'id' => $retornoId]
        );
        return $stats + ['status' => $statusFinal];
    }

    /** @param array<string,mixed> $parse */
    private function resolverCarteira(array $parse): ?array
    {
        $lista = $this->carteiras->listar();
        $conv = preg_replace('/\D+/', '', (string) ($parse['convenio'] ?? '')) ?? '';
        foreach ($lista as $c) {
            $cConv = preg_replace('/\D+/', '', (string) $c['convenio']) ?? '';
            if ($conv !== '' && $cConv !== '' && ltrim($conv, '0') === ltrim($cConv, '0')) {
                return $c;
            }
        }
        // Arquivo traz convênio que não é nosso: recusa, em vez de baixar títulos na carteira errada.
        if (ltrim($conv, '0') !== '') {
            return null;
        }
        // Sem convênio no header: só aceita se houver uma carteira padrão ativa.
        foreach ($lista as $c) {
            if (!empty($c['padrao']) && !empty($c['ativo'])) {
                return $c;
            }
        }
        return null;
    }
}
