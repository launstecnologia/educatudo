<?php

namespace App\Modulos\Financeiro\Models;


use App\Core\Database;
class FinanceConfig
{
    private $db;
    private static ?array $cache = null;
    /** Conexão a que o cache pertence: crons multi-tenant trocam de escola no mesmo processo. */
    private static ?\WeakReference $cacheConexao = null;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function get(): array
    {
        if (self::$cache !== null && self::$cacheConexao?->get() === $this->db) {
            return self::$cache;
        }
        $row = $this->db->fetch("SELECT * FROM finance_config WHERE id = 1");
        self::$cacheConexao = \WeakReference::create($this->db);
        self::$cache = $row ?: [
            'juros_mensal'                => 1.00,
            'multa_atraso'                => 2.00,
            'dias_carencia'               => 0,
            'dia_vencimento_padrao'       => 10,
            'gerar_debito_auto'           => 1,
            'email_remetente'             => null,
            'nome_escola_boleto'          => null,
            'desconto_pontualidade_pct'   => 0.00,
            'desconto_pontualidade_dia'   => 5,
            'regua_ativa'                 => 0,
        ];
        return self::$cache;
    }

    /** Colunas que cada aba pode gravar, com o tipo de cada uma. Só estas entram no UPDATE. */
    private const COLUNAS = [
        'juros_mensal'              => 'decimal',
        'multa_atraso'              => 'decimal',
        'dias_carencia'             => 'int',
        'dia_vencimento_padrao'     => 'int',
        'gerar_debito_auto'         => 'bool',
        'email_remetente'           => 'texto',
        'nome_escola_boleto'        => 'texto',
        'desconto_pontualidade_pct' => 'decimal',
        'desconto_pontualidade_dia' => 'int',
        'regua_ativa'               => 'bool',
    ];

    /**
     * Grava só os campos recebidos, sem tocar nas outras colunas (cada aba da tela salva a sua parte).
     * Valores já chegam validados; aqui só o tipo é forçado.
     *
     * @param array<string,mixed> $campos
     */
    public function salvarParcial(array $campos): void
    {
        $campos = array_intersect_key($campos, self::COLUNAS);
        if ($campos === []) {
            return;
        }
        if (array_key_exists('regua_ativa', $campos) && !$this->temColuna('regua_ativa')) {
            throw new \RuntimeException('Rode a migration 2026_12_06_financeiro_regua_mensagens para ligar a régua.');
        }
        $atribuicoes = [];
        $parametros = [];
        foreach ($campos as $coluna => $valor) {
            $atribuicoes[] = $coluna . ' = :' . $coluna;
            $parametros[$coluna] = match (self::COLUNAS[$coluna]) {
                'decimal' => (float) $valor,
                'int'     => (int) $valor,
                'bool'    => !empty($valor) ? 1 : 0,
                default   => ($valor === null || trim((string) $valor) === '') ? null : trim((string) $valor),
            };
        }
        self::$cache = null;
        $this->db->query('INSERT IGNORE INTO finance_config (id) VALUES (1)');
        $this->db->update('UPDATE finance_config SET ' . implode(', ', $atribuicoes) . ' WHERE id = 1', $parametros);
    }

    private function temColuna(string $coluna): bool
    {
        $linha = $this->db->fetch(
            'SELECT COUNT(*) AS total FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tabela AND COLUMN_NAME = :coluna',
            ['tabela' => 'finance_config', 'coluna' => $coluna]
        );
        return (int) ($linha['total'] ?? 0) > 0;
    }

    public function schemaReady(): bool
    {
        try {
            $r = $this->db->fetch(
                "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
                ['finance_config']
            );
            return !empty($r);
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!class_exists('FinanceConfig', false) && class_exists(__NAMESPACE__ . '\\FinanceConfig', false)) {
    class_alias(__NAMESPACE__ . '\\FinanceConfig', 'FinanceConfig');
}
