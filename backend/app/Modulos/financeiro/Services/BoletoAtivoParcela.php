<?php

namespace App\Modulos\Financeiro\Services;

use App\Modulos\Bancario\Servicos\TravaTitulo;

/**
 * Uma parcela tem no máximo um boleto ativo, somando os canais: retorno CNAB (cnab_titulos)
 * e API bancária em produção (bancario_titulos). Teste no sandbox/homologação não conta:
 * não é cobrança real e não pode travar a escola.
 *
 * "Ativo" segue a regra que cada canal já usava para não duplicar o próprio boleto.
 */
final class BoletoAtivoParcela
{
    /** Título CNAB fora destes estados ainda segura a parcela (o CNAB já usava esta regra). */
    public const CNAB_INATIVOS = ['cancelado', 'rejeitado'];

    /** Estados ativos da API: os mesmos da trava do módulo bancário. */
    public const API_ATIVOS = TravaTitulo::ATIVOS;

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return array{canal:string,id:int,nosso_numero:?string}|null */
    public function existente(int $parcelaId, ?string $ignorarCanal = null): ?array
    {
        if ($ignorarCanal !== 'cnab' && $this->tabela('cnab_titulos')) {
            $linha = $this->primeira(
                "SELECT id, nosso_numero FROM cnab_titulos
                 WHERE origem_tipo = 'parcela' AND origem_id = ?
                   AND status_bancario NOT IN (" . $this->marcas(self::CNAB_INATIVOS) . ')
                 ORDER BY id DESC LIMIT 1',
                array_merge([$parcelaId], self::CNAB_INATIVOS)
            );
            if ($linha !== null) {
                return ['canal' => 'cnab', 'id' => (int) $linha['id'], 'nosso_numero' => $linha['nosso_numero'] ?? null];
            }
        }
        if ($ignorarCanal !== 'api' && $this->tabela('bancario_titulos')) {
            $linha = $this->primeira(
                "SELECT id, nosso_numero FROM bancario_titulos
                 WHERE origem_tipo = 'parcela' AND origem_id = ? AND ambiente = 'producao'
                   AND status IN (" . $this->marcas(self::API_ATIVOS) . ')
                 ORDER BY id DESC LIMIT 1',
                array_merge([$parcelaId], self::API_ATIVOS)
            );
            if ($linha !== null) {
                return ['canal' => 'api', 'id' => (int) $linha['id'], 'nosso_numero' => $linha['nosso_numero'] ?? null];
            }
        }
        return null;
    }

    /** Texto para a escola quando a emissão é recusada por já haver boleto em outro canal. */
    public static function motivo(array $existente): string
    {
        $canal = $existente['canal'] === 'cnab' ? 'pelo arquivo CNAB' : 'pela API do banco';
        $nn = trim((string) ($existente['nosso_numero'] ?? ''));
        return 'Já existe boleto ativo ' . $canal . ' para esta parcela' . ($nn !== '' ? ' (nosso número ' . $nn . ')' : '')
            . '. Baixe esse boleto antes de emitir outro.';
    }

    /** @param list<mixed> $params @return array<string,mixed>|null */
    private function primeira(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $linha = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $linha ?: null;
    }

    /** @param list<string> $valores */
    private function marcas(array $valores): string
    {
        return implode(',', array_fill(0, count($valores), '?'));
    }

    private function tabela(string $nome): bool
    {
        try {
            return $this->pdo->query('SELECT 1 FROM ' . $nome . ' LIMIT 1') !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
