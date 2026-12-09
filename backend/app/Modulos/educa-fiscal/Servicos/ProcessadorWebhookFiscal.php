<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalRepositorio;

/**
 * Aplica o webhook já gravado. Evento atrasado não regride autorização nem cancelamento.
 */
final class ProcessadorWebhookFiscal
{
    public function __construct(
        private readonly WebhookFiscalRepositorio $repositorio,
        private readonly MaquinaEstadoFiscal $maquina = new MaquinaEstadoFiscal()
    ) {
    }

    public function processar(string $quando, int $limite = 20): int
    {
        return $this->repositorio->consumirPendencias($limite, $quando, function (array $evento) use ($quando): void {
            $this->aplicar($evento, $quando);
        });
    }

    /** @param array<string,mixed> $evento */
    private function aplicar(array $evento, string $quando): void
    {
        $payload = is_array($evento['payload'] ?? null) ? $evento['payload'] : [];
        $ref = (string) ($payload['ref'] ?? '');
        $status = (string) ($payload['status'] ?? '');
        $documento = $this->repositorio->documentoPorReferencia((int) $evento['integracao_id'], $ref);
        if ($documento === null) {
            return;
        }
        $this->aplicarDecisao((int) $documento['id'], $ref, $status, $payload, $quando);
    }

    /** @param array<string,mixed> $payload */
    private function aplicarDecisao(int $documentoId, string $ref, string $status, array $payload, string $quando): void
    {
        $gravou = $this->repositorio->decidirDocumento($documentoId, function (array $atual) use ($ref, $status, $payload, $quando): ?array {
            return $this->decidir($atual, $ref, $status, $payload, $quando);
        });
        if ($gravou) {
            return;
        }
        $this->repositorio->decidirDocumento($documentoId, function (array $atual) use ($ref, $status, $payload, $quando): ?array {
            return $this->decidir($atual, $ref, $status, $payload, $quando);
        });
    }

    /**
     * @param array<string,mixed> $atual
     * @param array<string,mixed> $payload
     * @return array{situacao:string,status:?string,protocolo:?string,chave:?string}|null
     */
    private function decidir(array $atual, string $ref, string $status, array $payload, string $quando): ?array
    {
        try {
            $destino = $this->maquina->aplicarStatusProvedor((string) $atual['situacao'], $status);
        } catch (FiscalException) {
            $this->repositorio->registrarEventoDocumento(
                (int) $atual['id'],
                'webhook_ignorado',
                (string) $atual['situacao'],
                null,
                ['ref' => $ref, 'status' => $status],
                $quando
            );
            return null;
        }
        if ($destino === (string) $atual['situacao'] && in_array($destino, ['autorizado', 'cancelado'], true)) {
            return null;
        }
        $protocolo = $this->protocolo($payload['protocolo'] ?? null) ?? (isset($atual['protocolo']) ? (string) $atual['protocolo'] : null);
        $chave = $this->chave($payload['chave_nfe'] ?? null) ?? (isset($atual['chave_acesso']) ? (string) $atual['chave_acesso'] : null);
        $this->repositorio->registrarEventoDocumento(
            (int) $atual['id'],
            'webhook',
            $destino,
            $protocolo,
            ['ref' => (string) $atual['referencia'], 'status' => $status],
            $quando
        );
        return [
            'situacao' => $destino,
            'status' => $status,
            'protocolo' => $protocolo,
            'chave' => $chave,
        ];
    }

    private function protocolo(mixed $valor): ?string
    {
        if (!is_string($valor) || !preg_match('/^[A-Za-z0-9]{1,60}$/', $valor)) {
            return null;
        }
        return $valor;
    }

    private function chave(mixed $valor): ?string
    {
        if (!is_string($valor) || !preg_match('/^(?:NFe)?(\d{44})$/', $valor, $encontrado)) {
            return null;
        }
        return $encontrado[1];
    }
}
