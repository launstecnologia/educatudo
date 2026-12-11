<?php

namespace App\Core;

/**
 * Escopo do Item 2 (Matheus, 11/12/2026): as mudanças das decisões 23 a 29 valem só na escola com o
 * padrão Educa (a Escola Educa, onde ele é montado, e as escolas novas). As escolas que já usavam a
 * Educa seguem com as regras delas: sem a chave, nada muda para elas, nem texto, nem conta, nem trava.
 *
 * A chave nasce com a escola criada do zero (MysqlProvisioningService::ligarPadraoEduca) e,
 * na Escola Educa, pelo script database/padrao_educa/2026_12_18_ligar_escola_educa.sql. Fonte única: todo comportamento novo
 * do Item 2 pergunta aqui.
 */
final class PadraoEduca
{
    public const CHAVE = 'padrao_educa';

    /** @var bool|null forçado nos testes com definir() */
    private static ?bool $ativo = null;

    /** @var \WeakMap<Database,bool>|null uma leitura por conexão (cada escola tem a sua) */
    private static ?\WeakMap $porConexao = null;

    /**
     * Lê direto do config_layout da escola da conexão atual, e não do LayoutHelper: no cron que
     * passa por várias escolas o cache em memória do LayoutHelper não troca de escola, e uma escola
     * antiga herdaria a chave da anterior.
     */
    public static function ativo(): bool
    {
        if (self::$ativo !== null) {
            return self::$ativo;
        }
        try {
            $db = Database::getInstance();
            self::$porConexao ??= new \WeakMap();
            if (!isset(self::$porConexao[$db])) {
                $row = $db->fetch('SELECT config_value FROM config_layout WHERE config_key = :k LIMIT 1', ['k' => self::CHAVE]);
                self::$porConexao[$db] = is_array($row) && (string) ($row['config_value'] ?? '') === '1';
            }

            return self::$porConexao[$db];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Para testes: força ligado/desligado; null volta a ler a escola. */
    public static function definir(?bool $ativo): void
    {
        self::$ativo = $ativo;
        self::$porConexao = null;
    }
}
