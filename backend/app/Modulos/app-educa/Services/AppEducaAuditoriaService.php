<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\AppEduca\Models\AppEducaLgpdModel;

/** Trilha de auditoria do App Educa. Nunca grava CPF, senha, token ou código de verificação. */
class AppEducaAuditoriaService
{
    private AppEducaLgpdModel $model;

    private const CHAVES_SENSIVEIS = '/senha|password|token|codigo|code|cpf|secret|authorization/i';

    public function __construct(?AppEducaLgpdModel $model = null)
    {
        $this->model = $model ?? new AppEducaLgpdModel();
    }

    /**
     * @param array{conta_id?:int|null,escola_id?:int|null,vinculo_id?:int|null,ator?:string,ator_id?:int|null,detalhes?:array<string,mixed>} $contexto
     */
    public function registrar(string $acao, array $contexto = []): void
    {
        try {
            $ator = (string) ($contexto['ator'] ?? 'conta');
            if (!in_array($ator, ['conta', 'escola', 'master', 'sistema'], true)) {
                $ator = 'sistema';
            }
            $this->model->gravarAuditoria(
                isset($contexto['conta_id']) ? (int) $contexto['conta_id'] : null,
                isset($contexto['escola_id']) ? (int) $contexto['escola_id'] : null,
                isset($contexto['vinculo_id']) ? (int) $contexto['vinculo_id'] : null,
                $acao,
                $ator,
                isset($contexto['ator_id']) ? (int) $contexto['ator_id'] : null,
                AppEducaLimiteTaxaService::ipCliente(),
                isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null,
                self::requestId(),
                $this->limpar($contexto['detalhes'] ?? [])
            );
        } catch (\Throwable $e) {
            // Auditoria nunca derruba a requisição.
            error_log('[AppEduca] falha ao auditar ' . $acao . ': ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $detalhes
     * @return array<string, mixed>|null
     */
    private function limpar(array $detalhes): ?array
    {
        if ($detalhes === []) {
            return null;
        }
        $saida = [];
        foreach ($detalhes as $chave => $valor) {
            if (preg_match(self::CHAVES_SENSIVEIS, (string) $chave)) {
                continue;
            }
            $saida[(string) $chave] = is_scalar($valor) || $valor === null ? $valor : '[omitido]';
        }
        return $saida === [] ? null : $saida;
    }

    private static function requestId(): ?string
    {
        $id = trim((string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
        return preg_match('/^[A-Za-z0-9._-]{8,80}$/', $id) === 1 ? $id : null;
    }
}
