<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Repositorios\LeituraFiscal;

/**
 * Filtros, totais e ficha da central. Não emite e não baixa arquivo.
 */
final class CentralFiscal
{
    public const POR_PAGINA = 10;

    /** @var list<string> */
    private const PENDENCIAS = ['na_fila', 'transmitindo', 'processando', 'desconhecido', 'cancelamento_pendente'];

    public function __construct(private readonly LeituraFiscal $leitura)
    {
    }

    /**
     * @param array<string,mixed> $entrada
     * @return array{itens:list<array<string,mixed>>,totais:array<string,int>,pendencias:int,paginacao:array{total:int,per_page:int,page:int,total_pages:int},filtro:array<string,mixed>}
     */
    public function listar(array $entrada): array
    {
        $filtro = self::normalizar($entrada);
        $totais = $this->leitura->totais($filtro);
        $total = isset($filtro['situacao'])
            ? (int) ($totais[(string) $filtro['situacao']] ?? 0)
            : array_sum($totais);
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = min(self::pagina($entrada), $paginas);
        $itens = [];
        foreach ($this->leitura->documentos($filtro, self::POR_PAGINA, ($pagina - 1) * self::POR_PAGINA) as $documento) {
            $itens[] = self::linha($documento);
        }
        $pendencias = 0;
        foreach (self::PENDENCIAS as $situacao) {
            $pendencias += (int) ($totais[$situacao] ?? 0);
        }
        return [
            'itens' => $itens,
            'totais' => $totais,
            'pendencias' => $pendencias,
            'paginacao' => [
                'total' => $total,
                'per_page' => self::POR_PAGINA,
                'page' => $pagina,
                'total_pages' => $paginas,
            ],
            'filtro' => $filtro,
        ];
    }

    /** @return array<string,mixed>|null */
    public function detalhe(int $id, bool $dadosPessoais): ?array
    {
        $documento = $this->leitura->documento($id);
        if ($documento === null) {
            return null;
        }
        $snapshot = is_array($documento['snapshot'] ?? null) ? $documento['snapshot'] : [];
        $linha = self::linha($documento);
        $linha['integracao_id'] = (int) ($documento['integracao_id'] ?? 0);
        $linha['base_tributavel'] = (string) ($documento['base_tributavel'] ?? '');
        $linha['protocolo'] = isset($documento['protocolo']) ? (string) $documento['protocolo'] : '';
        $linha['chave_acesso'] = isset($documento['chave_acesso']) ? (string) $documento['chave_acesso'] : '';
        $linha['itens'] = self::itens($snapshot);
        $linha['pessoas'] = self::pessoas($snapshot, $dadosPessoais);
        $linha['timeline'] = [];
        foreach ($this->leitura->eventos($id) as $evento) {
            $linha['timeline'][] = [
                'tipo' => (string) ($evento['tipo'] ?? ''),
                'situacao' => (string) ($evento['situacao'] ?? ''),
                'protocolo' => isset($evento['protocolo']) ? (string) $evento['protocolo'] : '',
                'ocorrido_em' => (string) ($evento['ocorrido_em'] ?? ''),
            ];
        }
        $linha['tem_xml'] = self::caminho($this->leitura->eventos($id)) !== null;
        return $linha;
    }

    /** @param array<string,mixed> $entrada @return array<string,mixed> */
    public static function normalizar(array $entrada): array
    {
        $filtro = [];
        $empresa = (int) ($entrada['empresa_id'] ?? 0);
        if ($empresa > 0) {
            $filtro['empresa_id'] = $empresa;
        }
        $aluno = (int) ($entrada['aluno_id'] ?? 0);
        if ($aluno > 0) {
            $filtro['aluno_id'] = $aluno;
        }
        $tipo = (string) ($entrada['tipo'] ?? '');
        if (in_array($tipo, ['nfse', 'nfsen', 'nfe', 'nfce'], true)) {
            $filtro['tipo'] = $tipo;
        }
        $situacao = (string) ($entrada['situacao'] ?? '');
        if (in_array($situacao, [
            'rascunho', 'validado', 'na_fila', 'transmitindo', 'processando',
            'desconhecido', 'autorizado', 'rejeitado', 'cancelamento_pendente', 'cancelado',
        ], true)) {
            $filtro['situacao'] = $situacao;
        }
        $origem = (string) ($entrada['origem'] ?? '');
        if (in_array($origem, ['fin', 'shop', 'pdv'], true)) {
            $filtro['origem'] = $origem;
        }
        $referencia = trim((string) ($entrada['referencia'] ?? ''));
        if ($referencia !== '' && preg_match('/^[A-Za-z0-9]{1,64}$/', $referencia)) {
            $filtro['referencia'] = $referencia;
        }
        foreach (['competencia_de', 'competencia_ate'] as $campo) {
            $valor = (string) ($entrada[$campo] ?? '');
            if (preg_match('/^\d{4}-\d{2}$/', $valor)) {
                $filtro[$campo] = $valor;
            }
        }
        if (($entrada['somente_publicados'] ?? false) === true) {
            $filtro['somente_publicados'] = true;
        }
        return $filtro;
    }

    public static function pagina(array $entrada): int
    {
        $pagina = (int) ($entrada['page'] ?? 1);
        return $pagina > 0 ? $pagina : 1;
    }

    /** @param list<array<string,mixed>> $eventos */
    public static function caminho(array $eventos): ?string
    {
        $caminho = null;
        foreach ($eventos as $evento) {
            $payload = is_array($evento['payload'] ?? null) ? $evento['payload'] : [];
            $candidato = ArquivoNfse::caminhoXml($payload['caminho_xml'] ?? null);
            if ($candidato !== null) {
                $caminho = $candidato;
            }
        }
        return $caminho;
    }

    /** @param array<string,mixed> $documento @return array<string,mixed> */
    private static function linha(array $documento): array
    {
        $chave = (string) ($documento['chave_negocio'] ?? '');
        $origem = str_starts_with($chave, 'fin:') ? 'fin' : (str_starts_with($chave, 'shop:') ? 'shop' : (str_starts_with($chave, 'pdv:') ? 'pdv' : ''));
        return [
            'id' => (int) $documento['id'],
            'empresa_id' => (int) ($documento['empresa_id'] ?? 0),
            'razao_social' => (string) ($documento['razao_social'] ?? ''),
            'tipo' => (string) ($documento['tipo'] ?? ''),
            'referencia' => (string) ($documento['referencia'] ?? ''),
            'origem' => $origem,
            'situacao' => (string) ($documento['situacao'] ?? ''),
            'competencia' => (string) ($documento['competencia'] ?? ''),
            'total' => (string) ($documento['total'] ?? ''),
            'aluno_id' => isset($documento['aluno_id']) ? (int) $documento['aluno_id'] : null,
            'ambiente' => (string) ($documento['ambiente'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $snapshot @return list<array{descricao:string,valor:string}> */
    private static function itens(array $snapshot): array
    {
        $itens = [];
        if (isset($snapshot['items']) && is_array($snapshot['items'])) {
            foreach ($snapshot['items'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $itens[] = [
                    'descricao' => (string) ($item['descricao'] ?? ''),
                    'valor' => (string) ($item['valor_bruto'] ?? ''),
                ];
            }
        }
        if ($itens === [] && isset($snapshot['servico']) && is_array($snapshot['servico'])) {
            $itens[] = [
                'descricao' => (string) ($snapshot['servico']['discriminacao'] ?? ''),
                'valor' => (string) ($snapshot['servico']['valor_servicos'] ?? ''),
            ];
        }
        if ($itens === [] && isset($snapshot['descricao_servico'])) {
            $itens[] = [
                'descricao' => (string) $snapshot['descricao_servico'],
                'valor' => (string) ($snapshot['valor_servico'] ?? ''),
            ];
        }
        return $itens;
    }

    /** @param array<string,mixed> $snapshot @return list<array{campo:string,valor:string}> */
    private static function pessoas(array $snapshot, bool $dadosPessoais): array
    {
        $pessoas = [];
        $pilha = [$snapshot];
        while ($pilha !== []) {
            $atual = array_pop($pilha);
            foreach ($atual as $chave => $valor) {
                if (is_array($valor)) {
                    $pilha[] = $valor;
                    continue;
                }
                if (!is_string($chave) || !str_contains(strtolower($chave), 'cpf') || !is_scalar($valor)) {
                    continue;
                }
                $digitos = preg_replace('/\D+/', '', (string) $valor) ?? '';
                $pessoas[] = [
                    'campo' => $chave,
                    'valor' => $dadosPessoais ? $digitos : (strlen($digitos) >= 2 ? '***.***.***-' . substr($digitos, -2) : '[redigido]'),
                ];
            }
        }
        return $pessoas;
    }
}
