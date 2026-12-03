<?php

namespace App\Modulos\Presenca\Services;

/**
 * Grava um lote de passagens da catraca. Cada id_evento é idempotente.
 */
class PresencaLoteService
{
    public const LIMITE = 500;

    private PresencaConectorGenerico $conector;
    private PresencaEventoService $eventos;

    public function __construct(?PresencaConectorGenerico $conector = null, ?PresencaEventoService $eventos = null)
    {
        $this->conector = $conector ?? new PresencaConectorGenerico();
        $this->eventos = $eventos ?? new PresencaEventoService();
    }

    /**
     * @param list<mixed> $brutos
     * @param array<string,mixed> $integracao
     * @return array{aceitos:int,duplicados:int,sem_aluno:int,recusados:int,resultados:list<array<string,mixed>>}
     */
    public function processar(array $brutos, array $integracao): array
    {
        $aceitos = 0;
        $duplicados = 0;
        $semAluno = 0;
        $recusados = 0;
        $resultados = [];
        $mapa = (string) ($integracao['mapeamento_identificador'] ?? 'ra');
        $integracaoId = (int) ($integracao['id'] ?? 0);

        foreach ($brutos as $bruto) {
            if (!is_array($bruto)) {
                $recusados++;
                $resultados[] = ['id_evento' => null, 'status' => 'recusado', 'erro' => 'Evento inválido.'];
                continue;
            }
            try {
                $normalizado = $this->conector->normalizar($bruto);
            } catch (\InvalidArgumentException $e) {
                $recusados++;
                $resultados[] = [
                    'id_evento' => $this->idBruto($bruto),
                    'status' => 'recusado',
                    'erro' => $e->getMessage(),
                ];
                continue;
            }

            $resultado = $this->eventos->registrar([
                'aluno_id' => $normalizado['aluno_id'],
                'tipo' => $normalizado['tipo'],
                'ocorrido_em' => $normalizado['ocorrido_em'],
                'origem' => 'integracao',
                'id_externo' => 'wh:' . $integracaoId . ':' . $normalizado['id_externo'],
                'integracao_id' => $integracaoId,
                'identificador_bruto' => $normalizado['identificador'] !== '' ? $normalizado['identificador'] : null,
                'mapeamento' => $mapa,
            ]);

            if (!empty($resultado['duplicado'])) {
                $duplicados++;
                $status = 'duplicado';
            } elseif (empty($resultado['aluno_id'])) {
                $semAluno++;
                $status = 'aluno_nao_encontrado';
            } else {
                $aceitos++;
                $status = 'aceito';
            }
            $resultados[] = [
                'id_evento' => $normalizado['id_externo'],
                'status' => $status,
                'aluno_id' => $resultado['aluno_id'],
            ];
        }

        return [
            'aceitos' => $aceitos,
            'duplicados' => $duplicados,
            'sem_aluno' => $semAluno,
            'recusados' => $recusados,
            'resultados' => $resultados,
        ];
    }

    /**
     * @param array<string,mixed> $bruto
     */
    private function idBruto(array $bruto): ?string
    {
        $id = trim((string) ($bruto['id_evento'] ?? $bruto['id_externo'] ?? $bruto['event_id'] ?? $bruto['id'] ?? ''));
        return $id !== '' ? $id : null;
    }
}

if (!class_exists('PresencaLoteService', false) && class_exists(__NAMESPACE__ . '\\PresencaLoteService', false)) {
    class_alias(__NAMESPACE__ . '\\PresencaLoteService', 'PresencaLoteService');
}
