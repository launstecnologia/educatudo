<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Modulos\Financeiro\Services\BoletoAtivoParcela;
use App\Modulos\Financeiro\Services\NossoNumeroConvenio;
use App\Core\Database;
use App\Modulos\Cnab\Bb\Layout\GeradorCnab240Bb;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Models\CnabSequencia;
use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;
use App\Modulos\Cnab\Bb\Util\CnabCampo;
use App\Modulos\Cnab\Bb\Util\CnabDigito;
use App\Modulos\Financeiro\Models\FinanceConfig;

class CnabTituloService
{
    /** @var Database */
    private $db;
    private CnabCarteira $carteiras;
    private CnabSequencia $sequencias;
    private ?CnabBeneficiarioService $beneficiarios = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->carteiras = new CnabCarteira();
        $this->sequencias = new CnabSequencia();
    }

    private function beneficiarios(): CnabBeneficiarioService
    {
        return $this->beneficiarios ??= new CnabBeneficiarioService();
    }

    /** @return list<int> */
    private function unidadesDaParcela(int $parcelaId): array
    {
        return $this->carteiras->suportaUnidade() ? $this->beneficiarios()->unidadesDaParcela($parcelaId) : [];
    }

    public function tabelasOk(): bool
    {
        return !empty($this->db->fetch("SHOW TABLES LIKE 'cnab_titulos'"));
    }

    /** @param array<string,mixed> $filtros @return list<array<string,mixed>> */
    public function listarCandidatos(array $filtros = []): array
    {
        $params = [];
        $where = ["fi.status IN ('pendente','vencido')"];
        if (!empty($filtros['vencimento_de'])) {
            $where[] = 'fi.data_vencimento >= :vde';
            $params['vde'] = $filtros['vencimento_de'];
        }
        if (!empty($filtros['vencimento_ate'])) {
            $where[] = 'fi.data_vencimento <= :vat';
            $params['vat'] = $filtros['vencimento_ate'];
        }
        if (!empty($filtros['q'])) {
            $where[] = '(a.nome LIKE :q OR fc.responsavel_nome LIKE :q2)';
            $params['q'] = '%' . $filtros['q'] . '%';
            $params['q2'] = '%' . $filtros['q'] . '%';
        }
        $sql = 'SELECT fi.id, fi.contract_id, fi.num_parcela, fi.categoria, fi.descricao,
                       fi.valor_cobrado, fi.valor_nominal, fi.valor_desconto, fi.data_vencimento, fi.status,
                       fc.aluno_id, fc.responsavel_nome, fc.responsavel_cpf, fc.responsavel_email,
                       a.nome AS aluno_nome,
                       (SELECT ct.id FROM cnab_titulos ct
                         WHERE ct.origem_tipo = \'parcela\' AND ct.origem_id = fi.id
                           AND ct.status_bancario NOT IN (\'cancelado\',\'rejeitado\')
                         LIMIT 1) AS titulo_existente_id,
                       ' . $this->tituloApiAtivo() . ' AS titulo_api_id
                FROM finance_installments fi
                JOIN finance_contracts fc ON fc.id = fi.contract_id AND fc.status = \'ativo\'
                LEFT JOIN alunos a ON a.id = fc.aluno_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY fi.data_vencimento ASC
                LIMIT 500';
        return $this->db->fetchAll($sql, $params) ?: [];
    }

    /** Boleto ativo pela API do banco (qualquer ambiente), ou NULL; tenant sem as tabelas da API devolve NULL. */
    private function tituloApiAtivo(): string
    {
        try {
            $existe = $this->db->getPdo()->query('SELECT 1 FROM bancario_titulos LIMIT 1') !== false;
        } catch (\Throwable $e) {
            $existe = false;
        }
        if (!$existe) {
            return 'NULL';
        }
        $ativos = "'" . implode("','", \App\Modulos\Bancario\Servicos\TravaTitulo::ATIVOS) . "'";
        return '(SELECT bt.id FROM bancario_titulos bt
                  WHERE bt.origem_tipo = \'parcela\' AND bt.origem_id = fi.id AND bt.status IN (' . $ativos . ')
                  ORDER BY bt.id DESC LIMIT 1)';
    }

    /**
     * @param list<int> $parcelaIds
     * @return array{criados:list<int>,invalidos:list<array{id:int,motivo:string}>}
     */
    public function criarDeParcelas(int $carteiraId, array $parcelaIds): array
    {
        $carteira = $this->carteiras->buscarPorId($carteiraId);
        if ($carteira === null) {
            throw new \InvalidArgumentException('Carteira não encontrada.');
        }
        $criados = [];
        $invalidos = [];
        foreach ($parcelaIds as $pid) {
            $pid = (int) $pid;
            if ($pid <= 0) {
                continue;
            }
            try {
                $criados[] = $this->criarDeParcela($carteira, $pid);
            } catch (\Throwable $e) {
                $invalidos[] = ['id' => $pid, 'motivo' => $e->getMessage()];
            }
        }
        return ['criados' => $criados, 'invalidos' => $invalidos];
    }

    /**
     * Garante título CNAB para a parcela (cria se necessário) e devolve o registro.
     *
     * @return array<string,mixed>
     */
    public function obterOuCriarParaParcela(int $parcelaId, ?int $carteiraId = null): array
    {
        $existente = $this->db->fetch(
            "SELECT * FROM cnab_titulos
             WHERE origem_tipo = 'parcela' AND origem_id = :oid
               AND status_bancario NOT IN ('cancelado','rejeitado')
             ORDER BY id DESC LIMIT 1",
            ['oid' => $parcelaId]
        );
        if ($existente) {
            return $existente;
        }

        if ($carteiraId !== null && $carteiraId > 0) {
            $carteira = $this->carteiras->buscarPorId($carteiraId);
        } else {
            $unidades = $this->unidadesDaParcela($parcelaId);
            $carteira = $this->carteiras->buscarOperacional(count($unidades) === 1 ? $unidades[0] : null);
        }
        if ($carteira === null) {
            throw new \InvalidArgumentException(
                'Nenhuma carteira BB ativa. Cadastre em Financeiro → Remessa e Retorno → Carteiras.'
            );
        }

        $id = $this->criarDeParcela($carteira, $parcelaId, $unidades ?? null);
        $titulo = $this->buscar($id);
        if ($titulo === null) {
            throw new \RuntimeException('Título CNAB criado, mas não foi possível recarregar.');
        }
        return $titulo;
    }

    /**
     * Dados de cobrança da parcela, iguais para o CNAB e para a API do banco: parcela aberta,
     * sem boleto ativo em nenhum canal, pagador com CPF/CNPJ válido, nome e endereço completos,
     * e encargos (multa, juros, desconto) pela configuração do Financeiro.
     *
     * @return array{parcela:array<string,mixed>,documento:string,nome:string,endereco:array<string,mixed>,encargos:array<string,mixed>}
     */
    public function dadosCobranca(int $parcelaId): array
    {
        $p = $this->parcela($parcelaId);
        if (!in_array($p['status'], ['pendente', 'vencido'], true)) {
            throw new \InvalidArgumentException('Parcela não está aberta.');
        }
        // Um boleto ativo por parcela, somando CNAB e API do banco.
        $existente = (new BoletoAtivoParcela($this->db->getPdo()))->existente($parcelaId);
        if ($existente !== null) {
            throw new \InvalidArgumentException(BoletoAtivoParcela::motivo($existente));
        }

        $dados = $this->completar($p);
        $doc = $dados['documento'];
        // O BB recusa CPF/CNPJ com dígito errado: barra aqui, antes de gastar um nosso número.
        if (!CnabDigito::documentoValido($doc)) {
            throw new \InvalidArgumentException(
                $doc === '' ? 'CPF/CNPJ do responsável financeiro não informado no contrato.'
                    : 'CPF/CNPJ do responsável financeiro inválido no contrato (' . $doc . '): confira os dígitos.'
            );
        }
        if ($dados['nome'] === '') {
            throw new \InvalidArgumentException('Nome do pagador ausente.');
        }
        // Endereço é exigido pelo BB no Segmento Q: valida antes de gastar um nosso número.
        if ($dados['endereco']['faltando'] !== []) {
            throw new \InvalidArgumentException(
                'Endereço do responsável incompleto no cadastro (' . implode(', ', $dados['endereco']['faltando']) . ').'
            );
        }
        return $dados;
    }

    /**
     * Os mesmos dados de dadosCobranca, só para ler (boleto já emitido, PDF): sem as travas de emissão.
     *
     * @return array{parcela:array<string,mixed>,documento:string,nome:string,endereco:array<string,mixed>,encargos:array<string,mixed>}
     */
    public function dadosDaParcela(int $parcelaId): array
    {
        return $this->completar($this->parcela($parcelaId));
    }

    /** @return array<string,mixed> */
    private function parcela(int $parcelaId): array
    {
        $p = $this->db->fetch(
            'SELECT fi.*, fc.aluno_id, fc.responsavel_id, fc.responsavel_nome, fc.responsavel_cpf,
                    fc.responsavel_email, a.nome AS aluno_nome
             FROM finance_installments fi
             JOIN finance_contracts fc ON fc.id = fi.contract_id
             LEFT JOIN alunos a ON a.id = fc.aluno_id
             WHERE fi.id = :id LIMIT 1',
            ['id' => $parcelaId]
        );
        if (!$p) {
            throw new \InvalidArgumentException('Parcela não encontrada.');
        }
        return $p;
    }

    /**
     * @param array<string,mixed> $p
     * @return array{parcela:array<string,mixed>,documento:string,nome:string,endereco:array<string,mixed>,encargos:array<string,mixed>}
     */
    private function completar(array $p): array
    {
        $doc = CnabDigito::normalizarDocumento((string) ($p['responsavel_cpf'] ?? ''));
        $endereco = GeradorCnab240Bb::enderecoPagador($this->enderecoResponsavel((int) ($p['responsavel_id'] ?? 0), $doc));
        // valor_cobrado já tem o desconto do contrato aplicado: não reenviar valor_desconto da parcela.
        $encargos = self::encargos(
            (string) $p['valor_cobrado'],
            (string) $p['data_vencimento'],
            (new FinanceConfig($this->db))->get()
        );
        return ['parcela' => $p, 'documento' => $doc, 'nome' => trim((string) ($p['responsavel_nome'] ?? '')), 'endereco' => $endereco, 'encargos' => $encargos];
    }

    /**
     * @param array<string,mixed> $carteira
     * @param list<int>|null $unidadesCobranca já resolvidas pelo chamador
     */
    public function criarDeParcela(array $carteira, int $parcelaId, ?array $unidadesCobranca = null): int
    {
        $dados = $this->dadosCobranca($parcelaId);
        $p = $dados['parcela'];
        $doc = $dados['documento'];
        $nome = $dados['nome'];
        $checagem = $dados['endereco'];
        $encargos = $dados['encargos'];

        $snapshotBeneficiario = null;
        $unidadeCobranca = null;
        if ((int) ($carteira['unidade_id'] ?? 0) > 0) {
            $unidadesCobranca ??= $this->unidadesDaParcela($parcelaId);
            $this->beneficiarios()->exigirCompatibilidade($carteira, $unidadesCobranca);
            $this->beneficiarios()->exigirCompleto($carteira);
            $unidadeCobranca = count($unidadesCobranca) === 1 ? $unidadesCobranca[0] : null;
            $snapshotBeneficiario = $this->beneficiarios()->snapshot($carteira);
        } elseif (!empty($carteira['documento_beneficiario'])) {
            $snapshotBeneficiario = $this->beneficiarios()->snapshot($carteira);
        }

        // O mesmo convênio pode emitir pela API: pula número que a API já usou em produção.
        $nosso = (new NossoNumeroConvenio($this->db->getPdo()))->proximoLivre(
            (string) ($carteira['convenio'] ?? ''),
            'cnab',
            fn (): int => $this->sequencias->reservarNossoNumero((int) $carteira['id'])
        );
        $seu = 'P' . $parcelaId;
        $snapshot = [
            'parcela_id' => $parcelaId,
            'valor_cobrado' => $p['valor_cobrado'],
            'descricao' => $p['descricao'],
            'aluno_nome' => $p['aluno_nome'] ?? null,
            'unidade_cobranca_id' => $unidadeCobranca,
            'beneficiario' => $snapshotBeneficiario,
            'encargos' => $encargos,
            'em' => date('c'),
        ];

        $colunas = [
            'carteira_id' => (int) $carteira['id'],
            'origem_tipo' => 'parcela',
            'origem_id' => $parcelaId,
            'nosso_numero' => CnabCampo::num((string) $nosso, 10),
            'seu_numero' => $seu,
            'valor_nominal' => $p['valor_cobrado'],
            'valor_desconto' => $encargos['valor_desconto'],
            'data_desconto' => $encargos['data_desconto'],
            'valor_juros_dia' => $encargos['valor_juros_dia'],
            'valor_multa' => $encargos['valor_multa'],
            'data_vencimento' => $p['data_vencimento'],
            'pagador_nome' => $nome,
            'pagador_documento' => $doc,
            'pagador_tipo_doc' => strlen($doc) > 11 ? 2 : 1,
            'pagador_logradouro' => $checagem['logradouro'],
            'pagador_bairro' => $checagem['bairro'] !== '' ? $checagem['bairro'] : null,
            'pagador_cep' => $checagem['cep'],
            'pagador_cidade' => $checagem['cidade'],
            'pagador_uf' => $checagem['uf'],
            'aluno_id' => $p['aluno_id'] ?? null,
            'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'status_bancario' => 'rascunho',
            'status_financeiro' => 'aberto',
        ];
        if ($this->temDatasEncargos()) {
            $colunas['data_juros'] = $encargos['data_juros'];
            $colunas['data_multa'] = $encargos['data_multa'];
        }

        $nomes = array_keys($colunas);
        return (int) $this->db->insert(
            'INSERT INTO cnab_titulos (' . implode(', ', $nomes) . ')
             VALUES (:' . implode(', :', $nomes) . ')',
            $colunas
        );
    }

    /**
     * Multa, juros e desconto de pontualidade a partir da configuração do Financeiro.
     * Multa e juros começam no dia seguinte ao vencimento (regra do BB). Desconto vale até o dia configurado
     * do mês do vencimento (nunca depois do vencimento).
     *
     * @param array<string,mixed> $cfg FinanceConfig::get()
     * @return array{valor_multa:string,data_multa:?string,valor_juros_dia:string,data_juros:?string,valor_desconto:string,data_desconto:?string}
     */
    public static function encargos(string $valorCobrado, string $vencimento, array $cfg, ?string $hoje = null): array
    {
        $hoje = new \DateTimeImmutable($hoje ?? 'today');
        $centavos = (int) CnabCampo::dinheiro($valorCobrado, 15);
        $fmt = static fn(int $c): string => number_format($c / 100, 2, '.', '');
        $venc = new \DateTimeImmutable($vencimento);
        // O BB só aceita multa a partir do vencimento ou do dia seguinte e não tem carência de juros
        // (manual BB 15.3R e 28.3P). A carência do Financeiro não vale para boleto BB registrado.
        $inicioEncargos = $venc->modify('+1 day')->format('Y-m-d');

        $multaPct = max(0.0, (float) ($cfg['multa_atraso'] ?? 0));
        $jurosMesPct = max(0.0, (float) ($cfg['juros_mensal'] ?? 0));
        $multa = (int) round($centavos * $multaPct / 100);
        $jurosDia = (int) round($centavos * $jurosMesPct / 100 / 30);

        $descPct = max(0.0, min(100.0, (float) ($cfg['desconto_pontualidade_pct'] ?? 0)));
        $desconto = 0;
        $dataDesconto = null;
        if ($descPct > 0) {
            $dia = max(1, min(31, (int) ($cfg['desconto_pontualidade_dia'] ?? 0)));
            $ultimo = (int) $venc->format('t');
            $limite = $venc->setDate((int) $venc->format('Y'), (int) $venc->format('m'), min($dia, $ultimo));
            if ($limite > $venc) {
                $limite = $venc;
            }
            // Prazo do desconto já passou: o título vai sem desconto.
            $desconto = $limite < $hoje ? 0 : (int) round($centavos * $descPct / 100);
            $dataDesconto = $desconto > 0 ? $limite->format('Y-m-d') : null;
        }

        return [
            'valor_multa' => $fmt($multa),
            'data_multa' => $multa > 0 ? $inicioEncargos : null,
            'valor_juros_dia' => $fmt($jurosDia),
            'data_juros' => $jurosDia > 0 ? $inicioEncargos : null,
            'valor_desconto' => $fmt($desconto),
            'data_desconto' => $dataDesconto,
        ];
    }

    /**
     * Endereço do responsável financeiro: pelo vínculo do contrato e, se faltar, pelo CPF.
     *
     * @return array<string,string>
     */
    private function enderecoResponsavel(int $responsavelId, string $documento): array
    {
        $sql = 'SELECT endereco, numero, complemento, bairro, cidade, uf, cep FROM responsaveis WHERE ';
        try {
            $r = null;
            if ($responsavelId > 0) {
                $r = $this->db->fetch($sql . 'id = :id LIMIT 1', ['id' => $responsavelId]);
            }
            if (!$r && $documento !== '') {
                $r = $this->db->fetch(
                    $sql . "REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), '/', '') = :doc LIMIT 1",
                    ['doc' => $documento]
                );
            }
        } catch (\Throwable $e) {
            $r = null;
        }
        if (!$r) {
            return [];
        }
        $logradouro = trim((string) ($r['endereco'] ?? ''));
        $numero = trim((string) ($r['numero'] ?? ''));
        $compl = trim((string) ($r['complemento'] ?? ''));
        if ($logradouro !== '' && $numero !== '') {
            $logradouro .= ', ' . $numero;
        }
        if ($logradouro !== '' && $compl !== '') {
            $logradouro .= ' ' . $compl;
        }
        return [
            'pagador_logradouro' => $logradouro,
            'pagador_bairro' => (string) ($r['bairro'] ?? ''),
            'pagador_cep' => (string) ($r['cep'] ?? ''),
            'pagador_cidade' => (string) ($r['cidade'] ?? ''),
            'pagador_uf' => (string) ($r['uf'] ?? ''),
        ];
    }

    private ?bool $temDatasEncargos = null;

    /** Migration 2026_12_09_cnab_bb_ajustes_homologacao pode ainda não ter rodado neste tenant. */
    private function temDatasEncargos(): bool
    {
        if ($this->temDatasEncargos === null) {
            try {
                $this->temDatasEncargos = !empty($this->db->fetch("SHOW COLUMNS FROM cnab_titulos LIKE 'data_multa'"));
            } catch (\Throwable $e) {
                $this->temDatasEncargos = false;
            }
        }
        return $this->temDatasEncargos;
    }

    /** @return list<array<string,mixed>> */
    public function listarPorCarteira(int $carteiraId, ?string $status = null): array
    {
        $sql = 'SELECT * FROM cnab_titulos WHERE carteira_id = :c';
        $params = ['c' => $carteiraId];
        if ($status) {
            $sql .= ' AND status_bancario = :s';
            $params['s'] = $status;
        }
        $sql .= ' ORDER BY data_vencimento ASC, id ASC';
        return $this->db->fetchAll($sql, $params) ?: [];
    }

    public function buscar(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM cnab_titulos WHERE id = :id LIMIT 1', ['id' => $id]) ?: null;
    }

    /**
     * Mapa parcela_id → título CNAB ativo (um por parcela).
     *
     * @param list<int> $parcelaIds
     * @return array<int, array<string,mixed>>
     */
    public function mapearPorParcelas(array $parcelaIds): array
    {
        if (!$this->tabelasOk()) {
            return [];
        }
        $ids = [];
        foreach ($parcelaIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $params = [];
        $ph = [];
        $i = 0;
        foreach ($ids as $id) {
            $k = 'p' . $i++;
            $ph[] = ':' . $k;
            $params[$k] = $id;
        }
        $rows = $this->db->fetchAll(
            'SELECT id, origem_id, status_bancario, pdf_liberado, nosso_numero
             FROM cnab_titulos
             WHERE origem_tipo = \'parcela\'
               AND origem_id IN (' . implode(',', $ph) . ')
               AND status_bancario NOT IN (\'cancelado\',\'rejeitado\')
             ORDER BY id DESC',
            $params
        ) ?: [];
        $mapa = [];
        foreach ($rows as $row) {
            $oid = (int) ($row['origem_id'] ?? 0);
            if ($oid > 0 && !isset($mapa[$oid])) {
                $mapa[$oid] = $row;
            }
        }
        return $mapa;
    }

    /** @param array<string,mixed> $titulo */
    public static function pdfDisponivel(array $titulo): bool
    {
        $status = (string) ($titulo['status_bancario'] ?? '');
        $liberado = !empty($titulo['pdf_liberado']);
        return $liberado && in_array($status, ['registrado', 'liquidado'], true);
    }

    /**
     * Localiza o título pelo nosso número do retorno (ex.: convênio 7 → "CCCCCCC" + sequencial de 10).
     * Número de outro convênio não casa: vira inconsistência em vez de baixar o título errado.
     */
    public function buscarPorNossoNumero(int $carteiraId, string $nossoNumero): ?array
    {
        $carteira = $this->carteiras->buscarPorId($carteiraId);
        if ($carteira === null) {
            return null;
        }
        try {
            $nn = CnabBoletoCodigo::sequencialDoRetorno($carteira, $nossoNumero);
        } catch (\InvalidArgumentException $e) {
            $nn = null;
        }
        if ($nn === null) {
            return null;
        }
        return $this->db->fetch(
            'SELECT * FROM cnab_titulos
             WHERE carteira_id = :c
               AND TRIM(LEADING \'0\' FROM nosso_numero) = :nn
             LIMIT 1',
            ['c' => $carteiraId, 'nn' => $nn]
        ) ?: null;
    }
}
