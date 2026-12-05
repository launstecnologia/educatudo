<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Util\CnabArmazenamento;

class CnabHomologacaoService
{
    /** @var list<array{chave:string,label:string,obrigatorio:int}> */
    private const CHECKLIST = [
        ['chave' => 'dados_convenio', 'label' => 'Dados e convênio confirmados com o gerente BB', 'obrigatorio' => 1],
        ['chave' => 'layout_vigente', 'label' => 'Layout CNAB 240 vigente conferido', 'obrigatorio' => 1],
        ['chave' => 'remessa_teste', 'label' => 'Remessa de teste gerada', 'obrigatorio' => 1],
        ['chave' => 'validador_bb', 'label' => 'Arquivo validado no Validador BB', 'obrigatorio' => 1],
        ['chave' => 'boleto_validado', 'label' => 'Boleto (barras/linha) validado', 'obrigatorio' => 1],
        ['chave' => 'registro_aceito', 'label' => 'Registro aceito no retorno de teste', 'obrigatorio' => 1],
        ['chave' => 'retorno_importado', 'label' => 'Retorno de teste importado', 'obrigatorio' => 1],
        ['chave' => 'pagamento_teste', 'label' => 'Pagamento de teste autorizado conciliado', 'obrigatorio' => 1],
        ['chave' => 'liberacao_bb', 'label' => 'Confirmação do procedimento de liberação pelo BB', 'obrigatorio' => 1],
    ];

    /** @var Database */
    private $db;
    private CnabCarteira $carteiras;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->carteiras = new CnabCarteira();
    }

    public function garantirChecklist(int $carteiraId): void
    {
        foreach (self::CHECKLIST as $item) {
            $this->db->execute(
                'INSERT IGNORE INTO cnab_homologacao_itens (carteira_id, chave, label, obrigatorio)
                 VALUES (:c, :chave, :label, :ob)',
                [
                    'c' => $carteiraId,
                    'chave' => $item['chave'],
                    'label' => $item['label'],
                    'ob' => $item['obrigatorio'],
                ]
            );
        }
    }

    /** @return array{itens:list<array<string,mixed>>,evidencias:list<array<string,mixed>>,pode_homologar:bool} */
    public function painel(int $carteiraId): array
    {
        $this->garantirChecklist($carteiraId);
        $itens = $this->db->fetchAll(
            'SELECT * FROM cnab_homologacao_itens WHERE carteira_id = :c ORDER BY id ASC',
            ['c' => $carteiraId]
        ) ?: [];
        $evidencias = $this->db->fetchAll(
            'SELECT * FROM cnab_homologacao_evidencias WHERE carteira_id = :c ORDER BY id DESC',
            ['c' => $carteiraId]
        ) ?: [];
        $faltando = array_filter($itens, static fn($i) => !empty($i['obrigatorio']) && empty($i['concluido']));
        return [
            'itens' => $itens,
            'evidencias' => $evidencias,
            'pode_homologar' => $faltando === [],
        ];
    }

    public function marcarItem(int $carteiraId, string $chave, bool $concluido, ?int $atorId, ?string $obs): void
    {
        $this->db->execute(
            'UPDATE cnab_homologacao_itens
             SET concluido = :ok, concluido_por = :ator, concluido_em = IF(:ok2 = 1, NOW(), NULL), observacao = :obs
             WHERE carteira_id = :c AND chave = :chave',
            [
                'ok' => $concluido ? 1 : 0,
                'ok2' => $concluido ? 1 : 0,
                'ator' => $atorId,
                'obs' => $obs,
                'c' => $carteiraId,
                'chave' => $chave,
            ]
        );
    }

    public function anexarEvidencia(int $carteiraId, string $chave, string $nome, string $bin, ?int $atorId): void
    {
        if (strlen($bin) > 5 * 1024 * 1024) {
            throw new \InvalidArgumentException('Evidência excede 5MB.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bin) ?: 'application/octet-stream';
        $ok = in_array($mime, ['application/pdf', 'image/png', 'image/jpeg', 'text/plain'], true);
        if (!$ok) {
            throw new \InvalidArgumentException('Tipo de evidência não permitido.');
        }
        $arquivo = 'EV_' . $chave . '_' . date('YmdHis') . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $nome);
        $grav = CnabArmazenamento::gravar('homologacao', $arquivo, $bin);
        $this->db->insert(
            'INSERT INTO cnab_homologacao_evidencias (carteira_id, item_chave, nome_arquivo, hash_sha256, caminho_relativo, enviado_por)
             VALUES (:c, :chave, :nome, :hash, :caminho, :ator)',
            [
                'c' => $carteiraId,
                'chave' => $chave,
                'nome' => $nome,
                'hash' => $grav['hash_sha256'],
                'caminho' => $grav['caminho_relativo'],
                'ator' => $atorId,
            ]
        );
    }

    public function homologar(int $carteiraId, ?int $atorId): void
    {
        $painel = $this->painel($carteiraId);
        if (!$painel['pode_homologar']) {
            throw new \InvalidArgumentException('Checklist obrigatório incompleto. Não homologar só marcando itens sem evidência.');
        }
        $ev = count($painel['evidencias']);
        if ($ev < 1) {
            throw new \InvalidArgumentException('Anexe ao menos uma evidência antes de homologar.');
        }
        $this->db->execute(
            "UPDATE cnab_carteiras SET status = 'homologada', atualizado_por = :ator WHERE id = :id",
            ['ator' => $atorId, 'id' => $carteiraId]
        );
    }
}
