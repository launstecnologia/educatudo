<?php

namespace App\Modulos\Presenca\Services;

/**
 * Normaliza payloads de catraca (webhook genérico e aliases comuns de fornecedores).
 */
class PresencaConectorGenerico
{
    /**
     * Corpo é uma lista de passagens (InfoKings e outros) ou um envelope com a lista.
     *
     * @param array<mixed> $payload
     */
    public function payloadEhLote(array $payload): bool
    {
        if (array_is_list($payload)) {
            return true;
        }
        foreach (['passagens', 'eventos', 'events', 'data'] as $chave) {
            if (isset($payload[$chave]) && is_array($payload[$chave]) && array_is_list($payload[$chave])) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<mixed> $payload
     * @return list<array<string,mixed>>
     */
    public function eventosDoPayload(array $payload): array
    {
        if (array_is_list($payload)) {
            /** @var list<array<string,mixed>> $payload */
            return $payload;
        }
        foreach (['passagens', 'eventos', 'events', 'data'] as $chave) {
            if (isset($payload[$chave]) && is_array($payload[$chave]) && array_is_list($payload[$chave])) {
                /** @var list<array<string,mixed>> $lista */
                $lista = $payload[$chave];
                return $lista;
            }
        }
        if ($payload === []) {
            return [];
        }
        /** @var array<string,mixed> $payload */
        return [$payload];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{id_externo:string,tipo:string,ocorrido_em:string,identificador:string,tipo_identificador:?string,aluno_id:int}
     */
    public function normalizar(array $payload): array
    {
        $idExterno = trim((string) (
            $payload['id_externo']
            ?? $payload['id_evento']
            ?? $payload['event_id']
            ?? $payload['id']
            ?? $payload['uuid']
            ?? ''
        ));
        if ($idExterno === '' || mb_strlen($idExterno) > 160) {
            throw new \InvalidArgumentException('Informe id_evento (ou id_externo) da passagem.');
        }

        $tipoRaw = strtolower(trim((string) (
            $payload['tipo'] ?? $payload['operacao'] ?? $payload['kind'] ?? $payload['direction'] ?? $payload['event_type'] ?? ''
        )));
        $tipoMap = [
            'entrada' => 'entrada',
            'e' => 'entrada',
            'em' => 'entrada',
            'in' => 'entrada',
            'entry' => 'entrada',
            'checkin' => 'entrada',
            'check_in' => 'entrada',
            'saida' => 'saida',
            'saída' => 'saida',
            's' => 'saida',
            'sm' => 'saida',
            'out' => 'saida',
            'exit' => 'saida',
            'checkout' => 'saida',
            'check_out' => 'saida',
        ];
        $tipo = $tipoMap[$tipoRaw] ?? '';
        if ($tipo === '') {
            throw new \InvalidArgumentException('Informe operacao ENTRADA ou SAIDA.');
        }

        $quandoRaw = trim((string) (
            $payload['ocorrido_em'] ?? $payload['data_hora'] ?? $payload['event_at'] ?? $payload['timestamp'] ?? ''
        ));
        $fuso = new \DateTimeZone('America/Sao_Paulo');
        try {
            $quando = $quandoRaw !== ''
                ? new \DateTimeImmutable($quandoRaw)
                : new \DateTimeImmutable('now', $fuso);
            $quando = $quando->setTimezone($fuso);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('Data e horário inválidos.');
        }

        $alunoId = (int) ($payload['aluno_id'] ?? $payload['student_id'] ?? 0);
        $identificador = trim((string) (
            $payload['identificador']
            ?? $payload['card_id']
            ?? $payload['cartao']
            ?? $payload['ra']
            ?? $payload['codigo_aluno']
            ?? $payload['codigo']
            ?? $payload['external_id']
            ?? ''
        ));
        $tipoIdent = $payload['tipo_identificador'] ?? $payload['identifier_type'] ?? $payload['forma'] ?? null;
        $tipoIdent = is_string($tipoIdent) && $tipoIdent !== '' ? strtolower($tipoIdent) : null;

        return [
            'id_externo' => $idExterno,
            'tipo' => $tipo,
            'ocorrido_em' => $quando->format('Y-m-d H:i:s'),
            'identificador' => $identificador,
            'tipo_identificador' => $tipoIdent,
            'aluno_id' => $alunoId,
        ];
    }
}

if (!class_exists('PresencaConectorGenerico', false) && class_exists(__NAMESPACE__ . '\\PresencaConectorGenerico', false)) {
    class_alias(__NAMESPACE__ . '\\PresencaConectorGenerico', 'PresencaConectorGenerico');
}
