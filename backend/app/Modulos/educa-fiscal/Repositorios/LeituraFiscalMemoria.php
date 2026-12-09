<?php

namespace App\Modulos\EducaFiscal\Repositorios;

/**
 * Leitura em memória para a central e o portal, sem banco.
 */
final class LeituraFiscalMemoria implements LeituraFiscal
{
    /** @var list<array{id:int,razao_social:string,cnpj:string}> */
    public array $empresas = [];

    /** @var array<int,array<string,mixed>> */
    public array $documentos = [];

    /** @var list<array<string,mixed>> */
    public array $eventos = [];

    public function empresas(): array
    {
        return $this->empresas;
    }

    public function documentos(array $filtro, int $limite, int $offset): array
    {
        $lista = $this->filtrar($filtro, true);
        return array_slice($lista, max(0, $offset), max(0, $limite));
    }

    public function totais(array $filtro): array
    {
        $totais = [];
        foreach ($this->filtrar($filtro, false) as $documento) {
            $situacao = (string) $documento['situacao'];
            $totais[$situacao] = ($totais[$situacao] ?? 0) + 1;
        }
        return $totais;
    }

    public function documento(int $id): ?array
    {
        return $this->documentos[$id] ?? null;
    }

    public function eventos(int $id): array
    {
        $lista = [];
        foreach ($this->eventos as $evento) {
            if ((int) ($evento['documento_id'] ?? 0) === $id) {
                $lista[] = $evento;
            }
        }
        return $lista;
    }

    /** @param array<string,mixed> $filtro @return list<array<string,mixed>> */
    private function filtrar(array $filtro, bool $comSituacao): array
    {
        $lista = array_values($this->documentos);
        usort($lista, static function (array $a, array $b): int {
            $competencia = strcmp((string) $b['competencia'], (string) $a['competencia']);
            return $competencia !== 0 ? $competencia : ((int) $b['id'] <=> (int) $a['id']);
        });
        $saida = [];
        foreach ($lista as $documento) {
            if (!$this->aceita($documento, $filtro, $comSituacao)) {
                continue;
            }
            $saida[] = $documento;
        }
        return $saida;
    }

    /** @param array<string,mixed> $documento @param array<string,mixed> $filtro */
    private function aceita(array $documento, array $filtro, bool $comSituacao): bool
    {
        if (isset($filtro['empresa_id']) && (int) $documento['empresa_id'] !== (int) $filtro['empresa_id']) {
            return false;
        }
        if (isset($filtro['aluno_id']) && (int) ($documento['aluno_id'] ?? 0) !== (int) $filtro['aluno_id']) {
            return false;
        }
        if (isset($filtro['tipo']) && (string) $documento['tipo'] !== (string) $filtro['tipo']) {
            return false;
        }
        if ($comSituacao && isset($filtro['situacao']) && (string) $documento['situacao'] !== (string) $filtro['situacao']) {
            return false;
        }
        if (isset($filtro['referencia']) && (string) $documento['referencia'] !== (string) $filtro['referencia']) {
            return false;
        }
        if (isset($filtro['competencia_de']) && strcmp((string) $documento['competencia'], (string) $filtro['competencia_de']) < 0) {
            return false;
        }
        if (isset($filtro['competencia_ate']) && strcmp((string) $documento['competencia'], (string) $filtro['competencia_ate']) > 0) {
            return false;
        }
        if (isset($filtro['origem']) && !str_starts_with((string) $documento['chave_negocio'], (string) $filtro['origem'] . ':')) {
            return false;
        }
        if (($filtro['somente_publicados'] ?? false) === true && !in_array((string) $documento['situacao'], ['autorizado', 'cancelado'], true)) {
            return false;
        }
        return true;
    }
}
