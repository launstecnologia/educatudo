<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;

/**
 * Notas internas, eventos de sistema e preview da conversa.
 * Notas/sistema nunca entram na fila de despacho WhatsApp.
 */
final class MensagemService
{
    public function __construct(private PDO $tenant)
    {
    }

    /** @param array<string,mixed> $item */
    public static function serializar(array $item): array
    {
        $dados = json_decode((string) ($item['conteudo'] ?? ''), true);
        if (!is_array($dados)) {
            $dados = [];
        }
        $criada = (string) ($item['criada_em'] ?? '');
        $hora = '';
        $data = '';
        if ($criada !== '') {
            $ts = strtotime($criada . ' UTC');
            if ($ts !== false) {
                $hora = date('H:i', $ts);
                $data = date('Y-m-d', $ts);
            }
        }
        $tipo = (string) ($item['tipo'] ?? 'text');
        return [
            'id' => (int) ($item['id'] ?? 0),
            'tipo' => $tipo,
            'direcao' => (string) ($item['direcao'] ?? ''),
            'estado' => (string) ($item['estado'] ?? ''),
            'corpo' => (string) ($dados['body'] ?? ''),
            'autor_nome' => trim((string) ($dados['autor_nome'] ?? '')),
            'evento' => (string) ($dados['evento'] ?? ''),
            'hora' => $hora,
            'data' => $data,
            'anexo' => in_array($tipo, ['image', 'audio', 'video', 'document'], true)
                ? MidiaService::urlAnexo($tipo, (int) ($item['id'] ?? 0), (string) ($dados['mime'] ?? ''))
                : null,
            'editada' => !empty($dados['editada']),
            'editavel' => self::podeEditar($item, $dados),
        ];
    }

    /** Texto de saída ainda na fila, ou já no WhatsApp dentro da janela de edição. */
    public static function podeEditar(array $item, array $dados): bool
    {
        if ((string) ($item['direcao'] ?? '') !== 'saida' || (string) ($item['tipo'] ?? '') !== 'text') {
            return false;
        }
        if (trim((string) ($dados['body'] ?? '')) === '') {
            return false;
        }
        $estado = (string) ($item['estado'] ?? '');
        $idMeta = trim((string) ($item['id_meta'] ?? ''));
        if ($estado === 'queued' && $idMeta === '') {
            return true;
        }
        if ($idMeta === '' || in_array($estado, ['failed', 'unknown'], true)) {
            return false;
        }
        $ts = strtotime(((string) ($item['criada_em'] ?? '')) . ' UTC');
        return $ts !== false && $ts >= time() - 900;
    }

    public static function resumoDeMensagem(string $tipo, array $conteudo, string $direcao = ''): string
    {
        if ($tipo === 'nota_interna') {
            $corpo = trim((string) ($conteudo['body'] ?? ''));
            return mb_substr($corpo !== '' ? ('Nota: ' . $corpo) : 'Nota interna', 0, 160);
        }
        if ($tipo === 'sistema') {
            return mb_substr(trim((string) ($conteudo['body'] ?? 'Atualização do atendimento')), 0, 160);
        }
        if ($tipo === 'text') {
            return mb_substr(trim((string) ($conteudo['body'] ?? 'Mensagem')), 0, 160);
        }
        return match ($tipo) {
            'image' => 'Imagem',
            'audio' => 'Áudio',
            'video' => 'Vídeo',
            'document' => 'Documento',
            'template' => 'Template',
            default => mb_substr($tipo !== '' ? $tipo : 'Mensagem', 0, 160),
        };
    }

    public function atualizarPreview(int $conversaId, string $resumo, bool $entrada = false): void
    {
        if ($conversaId < 1 || !$this->colunaExiste('ultima_mensagem_em')) {
            return;
        }
        if ($entrada) {
            $this->tenant->prepare(
                'UPDATE ec_conversas
                 SET ultima_mensagem_em=UTC_TIMESTAMP(),
                     ultima_mensagem_resumo=?,
                     nao_lidas=nao_lidas+1
                 WHERE id=?'
            )->execute([mb_substr($resumo, 0, 160), $conversaId]);
            return;
        }
        $this->tenant->prepare(
            'UPDATE ec_conversas
             SET ultima_mensagem_em=UTC_TIMESTAMP(),
                 ultima_mensagem_resumo=?
             WHERE id=?'
        )->execute([mb_substr($resumo, 0, 160), $conversaId]);
    }

    public function marcarLidas(int $conversaId, int $usuarioId): bool
    {
        if ($conversaId < 1 || $usuarioId < 1) {
            return false;
        }
        if (!$this->colunaExiste('nao_lidas')) {
            return true;
        }
        $comando = $this->tenant->prepare(
            'UPDATE ec_conversas c
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             SET c.nao_lidas=0
             WHERE c.id=? AND e.usuario_id=?'
        );
        $comando->execute([$conversaId, $usuarioId]);
        return $comando->rowCount() > 0;
    }

    public function garantirProtocolo(int $conversaId): void
    {
        if ($conversaId < 1 || !$this->colunaExiste('protocolo')) {
            return;
        }
        $this->tenant->prepare(
            "UPDATE ec_conversas
             SET protocolo=CONCAT('EC', LPAD(id, 10, '0'))
             WHERE id=? AND (protocolo IS NULL OR protocolo='')"
        )->execute([$conversaId]);
    }

    private function colunaExiste(string $coluna): bool
    {
        static $cache = [];
        if (array_key_exists($coluna, $cache)) {
            return $cache[$coluna];
        }
        if (!preg_match('/^[a-z_]+$/', $coluna)) {
            return $cache[$coluna] = false;
        }
        $consulta = $this->tenant->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'ec_conversas\' AND COLUMN_NAME = ?'
        );
        $consulta->execute([$coluna]);
        return $cache[$coluna] = ((int) $consulta->fetchColumn()) > 0;
    }

    /**
     * @return array<string,mixed>|null mensagem serializada
     */
    public function registrarNotaInterna(int $conversaId, int $usuarioId, string $texto): ?array
    {
        $texto = trim($texto);
        if ($conversaId < 1 || $usuarioId < 1 || $texto === '' || mb_strlen($texto) > 4096) {
            return null;
        }
        $autorizada = $this->tenant->prepare(
            'SELECT c.id, c.numero_meta FROM ec_conversas c
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             WHERE c.id=? AND e.usuario_id=? LIMIT 1'
        );
        $autorizada->execute([$conversaId, $usuarioId]);
        $conversa = $autorizada->fetch(PDO::FETCH_ASSOC);
        if (!$conversa) {
            return null;
        }
        $nome = (new RespostaService($this->tenant))->nomeAtendente($usuarioId);
        $conteudo = [
            'body' => $texto,
            'autor' => $usuarioId,
            'autor_nome' => $nome,
        ];
        $this->tenant->prepare(
            "INSERT INTO ec_mensagens (conversa_id,numero_meta,direcao,tipo,conteudo,estado,criada_em)
             VALUES (?,?,?,?,?,'registrada',UTC_TIMESTAMP())"
        )->execute([
            $conversaId,
            (string) $conversa['numero_meta'],
            'interna',
            'nota_interna',
            json_encode($conteudo, JSON_THROW_ON_ERROR),
        ]);
        $id = (int) $this->tenant->lastInsertId();
        $this->atualizarPreview($conversaId, self::resumoDeMensagem('nota_interna', $conteudo), false);
        $msg = $this->tenant->prepare('SELECT id,tipo,direcao,conteudo,estado,criada_em FROM ec_mensagens WHERE id=?');
        $msg->execute([$id]);
        $row = $msg->fetch(PDO::FETCH_ASSOC);
        return $row ? self::serializar($row) : null;
    }

    /**
     * @param array<string,mixed> $extra
     * @return array<string,mixed>|null
     */
    public function registrarSistema(int $conversaId, string $evento, string $texto, int $usuarioId = 0, array $extra = []): ?array
    {
        $texto = trim($texto);
        if ($conversaId < 1 || $evento === '' || $texto === '') {
            return null;
        }
        $consulta = $this->tenant->prepare('SELECT id, numero_meta FROM ec_conversas WHERE id=? LIMIT 1');
        $consulta->execute([$conversaId]);
        $conversa = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$conversa) {
            return null;
        }
        $conteudo = array_merge([
            'body' => $texto,
            'evento' => $evento,
            'autor' => $usuarioId > 0 ? $usuarioId : null,
            'autor_nome' => $usuarioId > 0 ? (new RespostaService($this->tenant))->nomeAtendente($usuarioId) : '',
        ], $extra);
        $this->tenant->prepare(
            "INSERT INTO ec_mensagens (conversa_id,numero_meta,direcao,tipo,conteudo,estado,criada_em)
             VALUES (?,?,?,?,?,'registrada',UTC_TIMESTAMP())"
        )->execute([
            $conversaId,
            (string) $conversa['numero_meta'],
            'sistema',
            'sistema',
            json_encode($conteudo, JSON_THROW_ON_ERROR),
        ]);
        $id = (int) $this->tenant->lastInsertId();
        $this->atualizarPreview($conversaId, self::resumoDeMensagem('sistema', $conteudo), false);
        $msg = $this->tenant->prepare('SELECT id,tipo,direcao,conteudo,estado,criada_em FROM ec_mensagens WHERE id=?');
        $msg->execute([$id]);
        $row = $msg->fetch(PDO::FETCH_ASSOC);
        return $row ? self::serializar($row) : null;
    }
}
