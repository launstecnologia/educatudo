<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Perfil do produto. A contabilidade aprova; o código não escolhe alíquota nem classificação.
 * IBS/CBS: ibs-e-cbs.md, NT 2025.002-RTC, consulta em 04/12/2026.
 * Item de produto: emitir_nfe.md, schema ItemNFe, consulta em 04/12/2026.
 */
final class PerfilTributarioFiscal
{
    /** @var list<string> */
    private const REDUCAO = [
        'ibs_uf_percentual_reducao_aliquota',
        'ibs_uf_aliquota_efetiva',
        'ibs_mun_percentual_reducao_aliquota',
        'ibs_mun_aliquota_efetiva',
        'cbs_percentual_reducao_aliquota',
        'cbs_aliquota_efetiva',
    ];

    /** @var list<string> */
    private const ALIQUOTAS = [
        'ibs_uf_aliquota',
        'ibs_mun_aliquota',
        'cbs_aliquota',
    ];

    /** @var list<string> */
    private const VALORES = [
        'ibs_cbs_base_calculo',
        'ibs_uf_valor',
        'ibs_mun_valor',
        'cbs_valor',
    ];

    /** @param array<string,mixed> $perfil @return array<string,mixed> */
    public static function conferir(array $perfil): array
    {
        $produtoId = (int) ($perfil['produto_id'] ?? 0);
        $versao = (int) ($perfil['versao'] ?? 0);
        if ($produtoId <= 0 || $versao <= 0) {
            throw new FiscalException('perfil_invalido', 'O perfil precisa de produto e versão.');
        }
        $item = is_array($perfil['item'] ?? null) ? $perfil['item'] : [];
        $vigenteDe = self::data($perfil['vigente_de'] ?? null, 'vigente_de');
        $vigenteAte = self::dataFinal($perfil['vigente_ate'] ?? null);
        if ($vigenteAte !== null && $vigenteAte < $vigenteDe) {
            throw new FiscalException('vigencia_invalida', 'A vigência final é anterior ao início.');
        }
        return [
            'produto_id' => $produtoId,
            'versao' => $versao,
            'vigente_de' => $vigenteDe,
            'vigente_ate' => $vigenteAte,
            'contexto' => self::contextoDe(is_array($perfil['contexto'] ?? null) ? $perfil['contexto'] : []),
            'aprovado_por' => self::aprovador($perfil['aprovado_por'] ?? null),
            'aprovado_em' => self::aprovadoEm($perfil['aprovado_em'] ?? null, $perfil['aprovado_por'] ?? null),
            'item' => self::item($item),
        ];
    }

    /** @param array<string,mixed> $perfil @return array<string,mixed> */
    public static function aprovar(array $perfil, int $aprovadorId, \DateTimeImmutable $quando): array
    {
        if ($aprovadorId <= 0) {
            throw new FiscalException('aprovacao_ausente', 'A aprovação contábil precisa de um responsável.');
        }
        $conferido = self::conferir($perfil);
        if ($conferido['aprovado_por'] !== null) {
            throw new FiscalException('perfil_ja_aprovado', 'Perfil aprovado não é reescrito. Grave outra versão.');
        }
        $conferido['aprovado_por'] = $aprovadorId;
        $conferido['aprovado_em'] = $quando->format('Y-m-d H:i:s');
        return $conferido;
    }

    /** @param array<string,mixed> $item @return array<string,mixed> */
    private static function item(array $item): array
    {
        $ncm = (string) ($item['codigo_ncm'] ?? '');
        $cfop = (string) ($item['cfop'] ?? '');
        if (!preg_match('/^\d{8}$/', $ncm) || !preg_match('/^\d{4}$/', $cfop)) {
            throw new FiscalException('perfil_invalido', 'O produto precisa de NCM de 8 dígitos e CFOP de 4 dígitos.');
        }
        $permitidos = array_merge(
            ['codigo_ncm', 'cfop', 'icms_origem', 'icms_situacao_tributaria', 'pis_situacao_tributaria', 'cofins_situacao_tributaria', 'ibs_valor_total'],
            ['ibs_cbs_situacao_tributaria', 'ibs_cbs_classificacao_tributaria', 'ibs_cbs_indicacao_doacao'],
            self::ALIQUOTAS,
            self::VALORES,
            self::REDUCAO
        );
        foreach (array_keys($item) as $campo) {
            if (!in_array($campo, $permitidos, true)) {
                throw new FiscalException('campo_recusado', 'Campo fora do perfil tributário.');
            }
        }
        $saida = ['codigo_ncm' => $ncm, 'cfop' => $cfop];
        if (array_key_exists('icms_origem', $item)) {
            $origem = $item['icms_origem'];
            if (!is_int($origem) || $origem < 0 || $origem > 7) {
                throw new FiscalException('perfil_invalido', 'A origem do ICMS vai de 0 a 7.');
            }
            $saida['icms_origem'] = $origem;
        }
        foreach (['icms_situacao_tributaria', 'pis_situacao_tributaria', 'cofins_situacao_tributaria'] as $campo) {
            if (!array_key_exists($campo, $item)) {
                continue;
            }
            $valor = (string) $item[$campo];
            if (!preg_match('/^\d{2,3}$/', $valor)) {
                throw new FiscalException('perfil_invalido', 'A situação tributária informada está fora do formato.');
            }
            $saida[$campo] = $valor;
        }
        return array_merge($saida, self::ibs($item));
    }

    /** @param array<string,mixed> $item @return array<string,mixed> */
    private static function ibs(array $item): array
    {
        $conhecidos = array_merge(
            ['ibs_cbs_situacao_tributaria', 'ibs_cbs_classificacao_tributaria', 'ibs_cbs_indicacao_doacao'],
            self::ALIQUOTAS,
            self::VALORES,
            self::REDUCAO
        );
        if (array_key_exists('ibs_valor_total', $item)) {
            throw new FiscalException('campo_calculado', 'O valor total de IBS é calculado pela Focus e não entra no perfil.');
        }
        $presentes = array_values(array_intersect(array_keys($item), $conhecidos));
        $temReducao = false;
        foreach (self::REDUCAO as $campo) {
            if (array_key_exists($campo, $item)) {
                $temReducao = true;
            }
        }
        $classeInformada = (string) ($item['ibs_cbs_classificacao_tributaria'] ?? '');
        if ($temReducao && !preg_match('/^\d{6}$/', $classeInformada)) {
            throw new FiscalException('reducao_sem_classificacao', 'Redução sem cClassTrib não é aplicada.');
        }
        if ($presentes === []) {
            return [];
        }
        $cst = (string) ($item['ibs_cbs_situacao_tributaria'] ?? '');
        $classe = $classeInformada;
        if (!preg_match('/^\d{3}$/', $cst) || !preg_match('/^\d{6}$/', $classe) || !str_starts_with($classe, $cst)) {
            throw new FiscalException('classificacao_ausente', 'IBS/CBS precisa de CST e cClassTrib coerentes.');
        }
        $saida = [
            'ibs_cbs_situacao_tributaria' => $cst,
            'ibs_cbs_classificacao_tributaria' => $classe,
        ];
        if (array_key_exists('ibs_cbs_indicacao_doacao', $item)) {
            $doacao = (string) $item['ibs_cbs_indicacao_doacao'];
            if (!in_array($doacao, ['0', '1'], true)) {
                throw new FiscalException('perfil_invalido', 'A indicação de doação aceita 0 ou 1.');
            }
            $saida['ibs_cbs_indicacao_doacao'] = $doacao;
        }
        foreach (self::REDUCAO as $campo) {
            if (!array_key_exists($campo, $item)) {
                continue;
            }
            if (in_array($cst, ['000', '410'], true)) {
                throw new FiscalException('grupo_indevido', 'Essa CST não leva grupo de redução no guia consultado.');
            }
            $saida[$campo] = self::percentual((string) $item[$campo]);
        }
        foreach (self::ALIQUOTAS as $campo) {
            if (array_key_exists($campo, $item)) {
                $saida[$campo] = self::percentual((string) $item[$campo]);
            }
        }
        foreach (self::VALORES as $campo) {
            if (array_key_exists($campo, $item)) {
                $saida[$campo] = DinheiroFiscal::normalizar((string) $item[$campo]);
            }
        }
        return $saida;
    }

    private static function percentual(string $valor): string
    {
        if (!preg_match('/^\d+\.\d{2,4}$/', $valor)) {
            throw new FiscalException('perfil_invalido', 'Alíquota e redução ficam em texto, com 2 a 4 casas.');
        }
        return $valor;
    }

    /** @param array<string,mixed> $contexto @return array{uf_origem:string,uf_destino:string,consumidor:bool,regime:string,operacao:string} */
    public static function contextoDe(array $contexto): array
    {
        $origem = strtoupper((string) ($contexto['uf_origem'] ?? ''));
        $destino = strtoupper((string) ($contexto['uf_destino'] ?? ''));
        $regime = trim((string) ($contexto['regime'] ?? ''));
        $operacao = trim((string) ($contexto['operacao'] ?? ''));
        if (!preg_match('/^[A-Z]{2}$/', $origem) || !preg_match('/^[A-Z]{2}$/', $destino) || $regime === '' || $operacao === '') {
            throw new FiscalException('contexto_incompleto', 'O perfil precisa de origem, destino, regime e operação.');
        }
        if (!is_bool($contexto['consumidor'] ?? null)) {
            throw new FiscalException('contexto_incompleto', 'O perfil precisa dizer se o destinatário é consumidor.');
        }
        return [
            'uf_origem' => $origem,
            'uf_destino' => $destino,
            'consumidor' => $contexto['consumidor'],
            'regime' => $regime,
            'operacao' => $operacao,
        ];
    }

    private static function aprovador(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $id = (int) $valor;
        if ($id <= 0) {
            throw new FiscalException('aprovacao_ausente', 'A aprovação contábil precisa de um responsável.');
        }
        return $id;
    }

    private static function aprovadoEm(mixed $quando, mixed $aprovador): ?string
    {
        if ($aprovador === null || $aprovador === '') {
            return null;
        }
        if (!is_string($quando) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $quando)) {
            throw new FiscalException('aprovacao_ausente', 'A aprovação precisa da data e da hora.');
        }
        return $quando;
    }

    private static function data(mixed $valor, string $campo): string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            throw new FiscalException('vigencia_invalida', 'A vigência ' . $campo . ' usa AAAA-MM-DD.');
        }
        return $valor;
    }

    private static function dataFinal(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        return self::data($valor, 'vigente_ate');
    }
}
