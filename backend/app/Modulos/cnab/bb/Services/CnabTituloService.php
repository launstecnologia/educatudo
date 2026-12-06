<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Models\CnabSequencia;
use App\Modulos\Cnab\Bb\Util\CnabCampo;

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
                         LIMIT 1) AS titulo_existente_id
                FROM finance_installments fi
                JOIN finance_contracts fc ON fc.id = fi.contract_id AND fc.status = \'ativo\'
                LEFT JOIN alunos a ON a.id = fc.aluno_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY fi.data_vencimento ASC
                LIMIT 500';
        return $this->db->fetchAll($sql, $params) ?: [];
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
     * @param array<string,mixed> $carteira
     * @param list<int>|null $unidadesCobranca já resolvidas pelo chamador
     */
    public function criarDeParcela(array $carteira, int $parcelaId, ?array $unidadesCobranca = null): int
    {
        $p = $this->db->fetch(
            'SELECT fi.*, fc.aluno_id, fc.responsavel_nome, fc.responsavel_cpf,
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
        if (!in_array($p['status'], ['pendente', 'vencido'], true)) {
            throw new \InvalidArgumentException('Parcela não está aberta.');
        }
        $existente = $this->db->fetch(
            "SELECT id FROM cnab_titulos
             WHERE origem_tipo = 'parcela' AND origem_id = :oid
               AND status_bancario NOT IN ('cancelado','rejeitado') LIMIT 1",
            ['oid' => $parcelaId]
        );
        if ($existente) {
            throw new \InvalidArgumentException('Já existe título ativo para esta parcela.');
        }

        $doc = preg_replace('/\D+/', '', (string) ($p['responsavel_cpf'] ?? '')) ?? '';
        $nome = trim((string) ($p['responsavel_nome'] ?? ''));
        if ($doc === '' || strlen($doc) < 11) {
            throw new \InvalidArgumentException('CPF/CNPJ do pagador inválido.');
        }
        if ($nome === '') {
            throw new \InvalidArgumentException('Nome do pagador ausente.');
        }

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

        $nosso = $this->sequencias->reservarNossoNumero((int) $carteira['id']);
        $seu = 'P' . $parcelaId;
        $snapshot = [
            'parcela_id' => $parcelaId,
            'valor_cobrado' => $p['valor_cobrado'],
            'descricao' => $p['descricao'],
            'aluno_nome' => $p['aluno_nome'] ?? null,
            'unidade_cobranca_id' => $unidadeCobranca,
            'beneficiario' => $snapshotBeneficiario,
            'em' => date('c'),
        ];

        return (int) $this->db->insert(
            'INSERT INTO cnab_titulos (
                carteira_id, origem_tipo, origem_id, nosso_numero, seu_numero,
                valor_nominal, valor_desconto, data_vencimento,
                pagador_nome, pagador_documento, pagador_tipo_doc,
                aluno_id, snapshot_json, status_bancario, status_financeiro
             ) VALUES (
                :carteira_id, \'parcela\', :origem_id, :nosso_numero, :seu_numero,
                :valor_nominal, :valor_desconto, :data_vencimento,
                :pagador_nome, :pagador_documento, :pagador_tipo_doc,
                :aluno_id, :snapshot_json, \'rascunho\', \'aberto\'
             )',
            [
                'carteira_id' => (int) $carteira['id'],
                'origem_id' => $parcelaId,
                'nosso_numero' => CnabCampo::num((string) $nosso, 10),
                'seu_numero' => $seu,
                'valor_nominal' => $p['valor_cobrado'],
                'valor_desconto' => $p['valor_desconto'] ?? 0,
                'data_vencimento' => $p['data_vencimento'],
                'pagador_nome' => $nome,
                'pagador_documento' => $doc,
                'pagador_tipo_doc' => strlen($doc) > 11 ? 2 : 1,
                'aluno_id' => $p['aluno_id'] ?? null,
                'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            ]
        );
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

    public function buscarPorNossoNumero(int $carteiraId, string $nossoNumero): ?array
    {
        $nn = preg_replace('/\D+/', '', $nossoNumero) ?? '';
        $nn = ltrim($nn, '0');
        return $this->db->fetch(
            'SELECT * FROM cnab_titulos
             WHERE carteira_id = :c
               AND TRIM(LEADING \'0\' FROM nosso_numero) = :nn
             LIMIT 1',
            ['c' => $carteiraId, 'nn' => $nn === '' ? '0' : $nn]
        ) ?: null;
    }
}
