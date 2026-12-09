<?php

namespace App\Dominio\Escola\Services;

use PDO;

/**
 * Resolve o beneficiário de uma cobrança a partir do cadastro de unidades.
 * API bancária e CNAB leem daqui. Não grava cópia do beneficiário: o snapshot
 * só vai para o título ou a remessa no momento da emissão.
 */
final class BeneficiarioUnidadeService
{
    /** Campos que o banco exige para registrar a cobrança. */
    private const OBRIGATORIOS = [
        'razao_social' => 'Razão social',
        'documento' => 'CNPJ ou CPF',
        'endereco' => 'Endereço',
        'bairro' => 'Bairro',
        'cep' => 'CEP',
        'municipio' => 'Município',
        'uf' => 'Estado',
    ];

    /** @var array<int,array<string,mixed>>|null */
    private ?array $cache = null;

    /**
     * @param list<array<string,mixed>>|null $unidadesFixas linhas de `unidades` já carregadas (teste sem banco)
     */
    public function __construct(
        private readonly ?PDO $pdo,
        private readonly ?array $unidadesFixas = null
    ) {
    }

    /** @param list<array<string,mixed>> $linhas */
    public static function emMemoria(array $linhas): self
    {
        return new self(null, $linhas);
    }

    /**
     * Unidades ativas da escola com o beneficiário já normalizado.
     *
     * @return list<array<string,mixed>>
     */
    public function listarAtivas(): array
    {
        $lista = [];
        foreach ($this->linhas() as $linha) {
            if ((int) ($linha['ativo'] ?? 1) !== 1) {
                continue;
            }
            $beneficiario = $this->normalizar($linha);
            $beneficiario['faltantes'] = $this->faltantes($beneficiario);
            $lista[] = $beneficiario;
        }
        return $lista;
    }

    /** @return array<string,mixed>|null */
    public function resolver(int $unidadeId): ?array
    {
        if ($unidadeId <= 0) {
            return null;
        }
        $linha = $this->linhas()[$unidadeId] ?? null;
        return $linha === null ? null : $this->normalizar($linha);
    }

    /**
     * Rótulos dos campos obrigatórios vazios no cadastro da unidade.
     *
     * @param array<string,mixed> $beneficiario
     * @return list<string>
     */
    public function faltantes(array $beneficiario): array
    {
        $faltam = [];
        foreach (self::OBRIGATORIOS as $campo => $rotulo) {
            $valor = trim((string) ($beneficiario[$campo] ?? ''));
            if ($campo === 'documento') {
                if (!in_array(strlen($valor), [11, 14], true)) {
                    $faltam[] = $rotulo;
                }
                continue;
            }
            if ($valor === '') {
                $faltam[] = $rotulo;
            }
        }
        return $faltam;
    }

    /**
     * Beneficiário completo da unidade ou exceção dizendo o que falta preencher.
     *
     * @return array<string,mixed>
     */
    public function exigirCompleto(int $unidadeId): array
    {
        $beneficiario = $this->resolver($unidadeId);
        if ($beneficiario === null) {
            throw new \DomainException('Unidade não encontrada no cadastro de unidades da escola.');
        }
        $faltam = $this->faltantes($beneficiario);
        if ($faltam !== []) {
            throw new \DomainException(
                'Complete o cadastro da unidade "' . $beneficiario['nome_fantasia'] . '" antes de continuar. Falta: '
                . implode(', ', $faltam) . '.'
            );
        }
        return $beneficiario;
    }

    /**
     * Registro histórico do beneficiário no momento da operação.
     *
     * @param array<string,mixed> $beneficiario
     * @return array<string,mixed>
     */
    public function snapshot(array $beneficiario, string $origem = 'unidades'): array
    {
        $campos = [
            'unidade_id', 'razao_social', 'nome_fantasia', 'documento', 'tipo_documento',
            'endereco', 'numero', 'complemento', 'bairro', 'cep', 'municipio', 'uf', 'telefone', 'email',
        ];
        $saida = [];
        foreach ($campos as $campo) {
            $saida[$campo] = $beneficiario[$campo] ?? null;
        }
        $saida['origem'] = $origem;
        $saida['capturado_em'] = date('c');
        return $saida;
    }

    /**
     * Mesma pessoa jurídica: mesma unidade ou mesmo CNPJ/CPF.
     */
    public function mesmaPessoaJuridica(int $unidadeA, int $unidadeB): bool
    {
        if ($unidadeA <= 0 || $unidadeB <= 0) {
            return false;
        }
        if ($unidadeA === $unidadeB) {
            return true;
        }
        $a = $this->resolver($unidadeA);
        $b = $this->resolver($unidadeB);
        if ($a === null || $b === null) {
            return false;
        }
        return $a['documento'] !== '' && $a['documento'] === $b['documento'];
    }

    /**
     * Unidades ativas com o mesmo CNPJ/CPF, para sugerir o vínculo de conta antiga.
     *
     * @return list<int>
     */
    public function unidadesPorDocumento(string $documento): array
    {
        $documento = self::documento($documento);
        if ($documento === '') {
            return [];
        }
        $ids = [];
        foreach ($this->listarAtivas() as $unidade) {
            if ($unidade['documento'] === $documento) {
                $ids[] = (int) $unidade['unidade_id'];
            }
        }
        return $ids;
    }

    public static function digitos(mixed $valor): string
    {
        return preg_replace('/\D+/', '', (string) $valor) ?? '';
    }

    /**
     * CPF/CNPJ sem pontuação, em maiúsculas. Mantém as letras do CNPJ alfanumérico (Receita, jul/2026),
     * que digitos() apagaria. CPF e CNPJ numéricos ficam iguais a digitos().
     */
    public static function documento(mixed $valor): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', strtoupper((string) $valor)) ?? '';
    }

    /** @param array<string,mixed> $linha @return array<string,mixed> */
    private function normalizar(array $linha): array
    {
        $documento = self::documento($linha['cnpj'] ?? '');
        $nome = trim((string) ($linha['nome'] ?? ''));
        return [
            'unidade_id' => (int) $linha['id'],
            'nome_fantasia' => $nome,
            'razao_social' => trim((string) ($linha['razao_social'] ?? '')),
            'documento' => $documento,
            'tipo_documento' => strlen($documento) === 11 ? 'cpf' : (strlen($documento) === 14 ? 'cnpj' : ''),
            'endereco' => trim((string) ($linha['endereco'] ?? '')),
            'numero' => trim((string) ($linha['numero'] ?? '')),
            'complemento' => trim((string) ($linha['complemento'] ?? '')),
            'bairro' => trim((string) ($linha['bairro'] ?? '')),
            'cep' => self::digitos($linha['cep'] ?? ''),
            'municipio' => trim((string) ($linha['cidade'] ?? '')),
            'uf' => strtoupper(trim((string) ($linha['uf'] ?? ''))),
            'telefone' => trim((string) ($linha['telefone'] ?? '')),
            'email' => trim((string) ($linha['email'] ?? '')),
            'tipo' => (string) ($linha['tipo'] ?? ''),
            'ativo' => (int) ($linha['ativo'] ?? 1),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function linhas(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $linhas = $this->unidadesFixas ?? $this->carregar();
        $this->cache = [];
        foreach ($linhas as $linha) {
            $id = (int) ($linha['id'] ?? 0);
            if ($id > 0) {
                $this->cache[$id] = $linha;
            }
        }
        return $this->cache;
    }

    /** @return list<array<string,mixed>> */
    private function carregar(): array
    {
        if (!$this->pdo instanceof PDO) {
            return [];
        }
        try {
            $existe = $this->pdo->query("SHOW TABLES LIKE 'unidades'")->fetchColumn();
            if ($existe === false) {
                return [];
            }
            $st = $this->pdo->query(
                "SELECT id, nome, tipo, razao_social, cnpj, endereco, numero, complemento, bairro,
                        cidade, uf, cep, telefone, email, ativo
                 FROM unidades
                 ORDER BY tipo = 'matriz' DESC, nome ASC"
            );
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            error_log('[beneficiario] cadastro de unidades indisponível: ' . $e->getMessage());
            return [];
        }
    }
}
