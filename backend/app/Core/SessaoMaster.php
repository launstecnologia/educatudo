<?php

namespace App\Core;

/**
 * Sessão do painel master: 1 dia desde a última requisição.
 *
 * O cookie EDUCATUDO_SESSION é o mesmo da escola (SESSION_DOMAIN).
 * O prazo de 1 dia não muda o lifetime desse cookie nem o gc das
 * sessões que não têm master_user_id. Só a sessão já autenticada
 * no master grava o Redis com TTL de 1 dia — inclusive numa página
 * da escola, para o acesso de lá não encurtar o master de volta
 * para os 1440s padrão.
 */
class SessaoMaster
{
    public const DURACAO_SEGUNDOS = 86400;

    public const CHAVE_ATIVIDADE = 'master_atividade_em';

    /** @var list<string> */
    private const CHAVES = [
        'master_user_id',
        'master_user_email',
        'master_user_nome',
        'master_user_avatar',
        'master_atividade_em',
    ];

    /**
     * @param array<string, mixed> $sessao
     */
    public static function renovar(array &$sessao, int $agora): bool
    {
        if (empty($sessao['master_user_id'])) {
            return false;
        }

        $atividade = (int) ($sessao[self::CHAVE_ATIVIDADE] ?? 0);
        if ($atividade > 0 && ($agora - $atividade) > self::DURACAO_SEGUNDOS) {
            self::limpar($sessao);
            return false;
        }

        $sessao[self::CHAVE_ATIVIDADE] = $agora;
        return true;
    }

    /**
     * @param array<string, mixed> $sessao
     */
    public static function limpar(array &$sessao): void
    {
        foreach (self::CHAVES as $chave) {
            unset($sessao[$chave]);
        }
    }

    public static function duracaoArmazenamento(int $atual): int
    {
        return max($atual, self::DURACAO_SEGUNDOS);
    }

    /**
     * Redis usa session.gc_maxlifetime como TTL. Com a sessão aberta o PHP
     * recusa a mudança; fechar, ajustar e reabrir.
     */
    public static function aplicarDuracaoNoArmazenamento(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $atual = (int) ini_get('session.gc_maxlifetime');
        $nova = self::duracaoArmazenamento($atual);
        if ($nova !== $atual) {
            ini_set('session.gc_maxlifetime', (string) $nova);
        }
    }

    public static function prolongarArmazenamento(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        session_write_close();
        self::aplicarDuracaoNoArmazenamento();
        session_start();
    }
}
