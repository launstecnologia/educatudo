<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Layout\GeradorCnab240Bb;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Models\CnabSequencia;
use App\Modulos\Cnab\Bb\Util\CnabArmazenamento;

class CnabRemessaService
{
    /** @var Database */
    private $db;
    private CnabCarteira $carteiras;
    private CnabSequencia $sequencias;
    private GeradorCnab240Bb $gerador;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->carteiras = new CnabCarteira();
        $this->sequencias = new CnabSequencia();
        $this->gerador = new GeradorCnab240Bb();
    }

    /** @return list<array<string,mixed>> */
    public function listar(?int $carteiraId = null): array
    {
        if ($carteiraId) {
            return $this->db->fetchAll(
                'SELECT * FROM cnab_remessas WHERE carteira_id = :c ORDER BY id DESC LIMIT 200',
                ['c' => $carteiraId]
            ) ?: [];
        }
        return $this->db->fetchAll('SELECT * FROM cnab_remessas ORDER BY id DESC LIMIT 200') ?: [];
    }

    public function buscar(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM cnab_remessas WHERE id = :id LIMIT 1', ['id' => $id]) ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function itens(int $remessaId): array
    {
        return $this->db->fetchAll(
            'SELECT i.*, t.nosso_numero, t.seu_numero, t.valor_nominal, t.pagador_nome, t.data_vencimento
             FROM cnab_remessa_itens i
             JOIN cnab_titulos t ON t.id = i.titulo_id
             WHERE i.remessa_id = :r ORDER BY i.sequencial_lote ASC',
            ['r' => $remessaId]
        ) ?: [];
    }

    /**
     * @param list<int> $tituloIds
     * @return array{id:int,avisos:list<string>}
     */
    public function gerar(int $carteiraId, array $tituloIds, ?int $atorId): array
    {
        $carteira = $this->carteiras->buscarPorId($carteiraId);
        if ($carteira === null) {
            throw new \InvalidArgumentException('Carteira não encontrada.');
        }
        if (!in_array($carteira['status'], ['homologada', 'em_homologacao'], true)) {
            throw new \InvalidArgumentException('Carteira precisa estar em homologação ou homologada.');
        }
        if ($tituloIds === []) {
            throw new \InvalidArgumentException('Selecione ao menos um título.');
        }

        $titulos = [];
        foreach ($tituloIds as $tid) {
            $t = $this->db->fetch(
                'SELECT * FROM cnab_titulos WHERE id = :id AND carteira_id = :c LIMIT 1',
                ['id' => (int) $tid, 'c' => $carteiraId]
            );
            if (!$t) {
                throw new \InvalidArgumentException("Título {$tid} inválido.");
            }
            if ($t['status_bancario'] !== 'rascunho') {
                throw new \InvalidArgumentException("Título {$tid} não está disponível para remessa.");
            }
            $titulos[] = $t;
        }

        $carteira = (new CnabBeneficiarioService())->exigirCompleto($carteira);
        $documentoAtual = \App\Modulos\Cnab\Bb\Util\CnabDigito::normalizarDocumento((string) $carteira['documento_beneficiario']);
        foreach ($titulos as $t) {
            $snap = json_decode((string) ($t['snapshot_json'] ?? ''), true);
            $documentoEmissao = is_array($snap) && is_array($snap['beneficiario'] ?? null)
                ? (string) ($snap['beneficiario']['documento'] ?? '')
                : '';
            if ($documentoEmissao !== '' && $documentoEmissao !== $documentoAtual) {
                throw new \InvalidArgumentException(
                    "Título {$t['id']} foi emitido para outro CNPJ do beneficiário. Cancele e emita de novo pela unidade correta."
                );
            }
        }

        $seq = $this->sequencias->reservarRemessa($carteiraId);
        $arquivo = $this->gerador->gerar($carteira, $titulos, $seq);
        $nome = sprintf('CB%05d%s.rem', $seq, date('dmY'));
        $gravado = CnabArmazenamento::gravar('remessas', $nome, $arquivo['conteudo']);

        $valorTotal = array_sum(array_map(static fn($t) => (float) $t['valor_nominal'], $titulos));
        $this->db->beginTransaction();
        try {
            $remessaId = (int) $this->db->insert(
                'INSERT INTO cnab_remessas (
                    carteira_id, sequencia_arquivo, nome_arquivo, hash_sha256, caminho_relativo,
                    qtd_titulos, valor_total, status, criado_por
                 ) VALUES (
                    :carteira_id, :seq, :nome, :hash, :caminho, :qtd, :valor, \'gerada\', :ator
                 )',
                [
                    'carteira_id' => $carteiraId,
                    'seq' => $seq,
                    'nome' => $nome,
                    'hash' => $gravado['hash_sha256'],
                    'caminho' => $gravado['caminho_relativo'],
                    'qtd' => count($titulos),
                    'valor' => number_format($valorTotal, 2, '.', ''),
                    'ator' => $atorId,
                ]
            );
            $seqItem = 1;
            foreach ($titulos as $t) {
                $this->db->insert(
                    'INSERT INTO cnab_remessa_itens (remessa_id, titulo_id, movimento, sequencial_lote)
                     VALUES (:r, :t, \'01\', :s)',
                    ['r' => $remessaId, 't' => (int) $t['id'], 's' => $seqItem]
                );
                $this->db->query(
                    "UPDATE cnab_titulos SET status_bancario = 'incluido_remessa' WHERE id = :id",
                    ['id' => (int) $t['id']]
                );
                $seqItem++;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        return ['id' => $remessaId, 'avisos' => $arquivo['avisos']];
    }

    public function marcarExportada(int $id): void
    {
        $this->db->query(
            "UPDATE cnab_remessas SET status = 'exportada', exportado_em = NOW()
             WHERE id = :id AND status IN ('gerada','exportada')",
            ['id' => $id]
        );
    }

    public function informarEnvio(int $id, ?string $protocolo): void
    {
        $this->db->query(
            "UPDATE cnab_remessas
             SET status = 'envio_informado', protocolo_envio = :p, envio_informado_em = NOW()
             WHERE id = :id AND status IN ('gerada','exportada','envio_informado')",
            ['id' => $id, 'p' => $protocolo]
        );
        $itens = $this->itens($id);
        foreach ($itens as $item) {
            $this->db->query(
                "UPDATE cnab_titulos SET status_bancario = 'enviado'
                 WHERE id = :id AND status_bancario = 'incluido_remessa'",
                ['id' => (int) $item['titulo_id']]
            );
        }
    }

    public function bytesArquivo(int $id): array
    {
        $r = $this->buscar($id);
        if ($r === null) {
            throw new \InvalidArgumentException('Remessa não encontrada.');
        }
        $bin = CnabArmazenamento::ler((string) $r['caminho_relativo']);
        if (hash('sha256', $bin) !== $r['hash_sha256']) {
            throw new \RuntimeException('Integridade do arquivo comprometida.');
        }
        return ['nome' => $r['nome_arquivo'], 'conteudo' => $bin, 'hash' => $r['hash_sha256']];
    }
}
