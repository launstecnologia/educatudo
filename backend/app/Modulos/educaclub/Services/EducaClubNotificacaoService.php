<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;
use App\Infra\Services\FirebaseMessagingService;
use App\Infra\Services\MobileDeviceService;
use App\Modulos\Notificacoes\Models\PushNotification;

/**
 * Aviso de publicação nova, fora da request. O texto não leva nome nem foto de aluno.
 */
class EducaClubNotificacaoService
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    public function enfileirarAviso(string $tipo, int $destinoId, string $titulo, string $corpo, string $url): void
    {
        if ($destinoId <= 0) {
            return;
        }
        $existe = $this->db->fetch(
            "SELECT id FROM educaclub_avisos
             WHERE destino_id = :destino AND url = :url AND status = 'pendente' LIMIT 1",
            ['destino' => $destinoId, 'url' => $url]
        );
        if ($existe) {
            return;
        }
        $this->db->insert(
            'INSERT INTO educaclub_avisos (tipo, destino_tipo, destino_id, titulo, corpo, url)
             VALUES (:tipo, \'responsavel\', :destino, :titulo, :corpo, :url)',
            [
                'tipo' => mb_substr($tipo, 0, 40),
                'destino' => $destinoId,
                'titulo' => mb_substr($titulo, 0, 80),
                'corpo' => mb_substr($corpo, 0, 180),
                'url' => mb_substr($url, 0, 200),
            ]
        );
    }

    public function avisarAlcance(string $alcance, string $tabela, string $fk, int $id, string $corpo, string $url): void
    {
        foreach ($this->responsaveisDe($tabela, $fk, $id, $alcance) as $paiId) {
            $this->enfileirarAviso('publico', $paiId, 'EducaClub', $corpo, $url);
        }
    }

    public function processarAvisos(int $limite = 30): int
    {
        $itens = $this->db->fetchAll(
            "SELECT * FROM educaclub_avisos WHERE status = 'pendente' ORDER BY id ASC LIMIT " . (int) $limite
        );
        $feitos = 0;
        $devices = new MobileDeviceService($this->db);
        $firebase = new FirebaseMessagingService();
        $push = new PushNotification();
        foreach ($itens as $item) {
            $paiId = (int) $item['destino_id'];
            $notificacaoId = $push->create(
                (string) $item['titulo'],
                (string) $item['corpo'],
                (string) $item['url'],
                'pais',
                null,
                0
            );
            $tokens = [];
            foreach ($devices->enabledTokensForParents([$paiId]) as $device) {
                $tokens[] = (string) $device['fcm_token'];
            }
            $tracking = $push->addEnvio($notificacaoId, $paiId, 'pai');
            foreach ($tokens as $token) {
                if (!$firebase->isConfigured()) {
                    break;
                }
                $resultado = $firebase->sendToToken($token, (string) $item['titulo'], (string) $item['corpo'], [
                    'tracking_token' => (string) $tracking,
                    'route' => '/educaclub',
                ]);
                if (!empty($resultado['invalid_token'])) {
                    $devices->disableToken($token);
                }
            }
            $this->db->update(
                "UPDATE educaclub_avisos SET status = 'concluida' WHERE id = :id",
                ['id' => (int) $item['id']]
            );
            $feitos++;
        }
        return $feitos;
    }

    public function enfileirar(int $publicacaoId): void
    {
        if ($publicacaoId <= 0) {
            return;
        }
        $this->db->query(
            "INSERT INTO educaclub_fila (tipo, publicacao_id, status)
             VALUES ('notificacao', :id, 'pendente')
             ON DUPLICATE KEY UPDATE status = IF(status = 'falha', 'pendente', status)",
            ['id' => $publicacaoId]
        );
    }

    public function publicarAgendadas(): int
    {
        $rows = $this->db->fetchAll(
            "SELECT id, enviar_notificacao FROM educaclub_publicacoes
             WHERE status = 'agendada' AND agendada_para IS NOT NULL AND agendada_para <= NOW()
             ORDER BY agendada_para ASC
             LIMIT 50"
        );
        $total = 0;
        foreach ($rows as $row) {
            $afetou = $this->db->update(
                "UPDATE educaclub_publicacoes
                 SET status = 'publicada', publicada_em = NOW()
                 WHERE id = :id AND status = 'agendada'",
                ['id' => (int) $row['id']]
            );
            if ($afetou < 1) {
                continue;
            }
            $this->db->insert(
                "INSERT INTO educaclub_eventos (publicacao_id, status_anterior, status_novo, usuario_tipo, usuario_id, detalhe)
                 VALUES (:id, 'agendada', 'publicada', 'sistema', 0, 'Publicação no horário agendado')",
                ['id' => (int) $row['id']]
            );
            if (!empty($row['enviar_notificacao'])) {
                $this->enfileirar((int) $row['id']);
            }
            $total++;
        }
        return $total;
    }

    public function processarFila(int $limite = 20): int
    {
        $this->db->update(
            "UPDATE educaclub_fila
             SET status = 'pendente'
             WHERE status = 'processando' AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $itens = $this->db->fetchAll(
            "SELECT * FROM educaclub_fila WHERE status = 'pendente' ORDER BY id ASC LIMIT " . (int) $limite
        );
        $feitos = 0;
        foreach ($itens as $item) {
            $id = (int) $item['id'];
            $travou = $this->db->update(
                "UPDATE educaclub_fila SET status = 'processando', tentativas = tentativas + 1 WHERE id = :id AND status = 'pendente'",
                ['id' => $id]
            );
            if (!$travou) {
                continue;
            }
            try {
                $this->enviar((int) $item['publicacao_id']);
                $this->db->update(
                    "UPDATE educaclub_fila SET status = 'concluida', processada_em = NOW() WHERE id = :id",
                    ['id' => $id]
                );
                $feitos++;
            } catch (\Throwable $e) {
                $this->db->update(
                    "UPDATE educaclub_fila SET status = 'falha', payload = :erro WHERE id = :id",
                    ['id' => $id, 'erro' => mb_substr($e->getMessage(), 0, 500)]
                );
            }
        }
        return $feitos;
    }

    private function enviar(int $publicacaoId): void
    {
        $publicacao = $this->db->fetch(
            "SELECT * FROM educaclub_publicacoes WHERE id = :id AND status = 'publicada'",
            ['id' => $publicacaoId]
        );
        if (!$publicacao) {
            return;
        }
        $url = '/educaclub?publicacao=' . $publicacaoId;
        $jaExiste = $this->db->fetch(
            'SELECT id FROM notificacoes_push WHERE url = :url LIMIT 1',
            ['url' => $url]
        );
        if ($jaExiste) {
            return;
        }
        $pais = $this->responsaveis($publicacao);
        if ($pais === []) {
            return;
        }
        $push = new PushNotification();
        $notificacaoId = $push->create(
            'EducaClub',
            'Nova publicação da turma.',
            $url,
            'pais',
            null,
            (int) $publicacao['autor_id']
        );
        $devices = new MobileDeviceService($this->db);
        $tokens = [];
        foreach ($devices->enabledTokensForParents($pais) as $device) {
            $tokens[(int) $device['parent_id']][] = (string) $device['fcm_token'];
        }
        $firebase = new FirebaseMessagingService();
        foreach ($pais as $paiId) {
            $tracking = $push->addEnvio($notificacaoId, $paiId, 'pai');
            foreach ($tokens[$paiId] ?? [] as $token) {
                if (!$firebase->isConfigured()) {
                    break;
                }
                $resultado = $firebase->sendToToken($token, 'EducaClub', 'Nova publicação da turma.', [
                    'tracking_token' => (string) $tracking,
                    'notificacao_id' => (string) $notificacaoId,
                    'route' => '/educaclub',
                    'publicacao_id' => (string) $publicacaoId,
                ]);
                if (!empty($resultado['success'])) {
                    $push->marcarEntregueDestinatario($notificacaoId, $paiId, 'pai');
                } elseif (!empty($resultado['invalid_token'])) {
                    $devices->disableToken($token);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $publicacao
     * @return list<int>
     */
    private function responsaveis(array $publicacao): array
    {
        return $this->responsaveisDe(
            'educaclub_publicacao_publicos',
            'publicacao_id',
            (int) $publicacao['id'],
            (string) $publicacao['alcance']
        );
    }

    /**
     * @return list<int>
     */
    private function responsaveisDe(string $tabela, string $fk, int $id, string $alcance): array
    {
        $permitidas = [
            'educaclub_publicacao_publicos' => 'publicacao_id',
            'educaclub_album_publicos' => 'album_id',
            'educaclub_story_publicos' => 'story_id',
        ];
        if (($permitidas[$tabela] ?? '') !== $fk) {
            return [];
        }
        $publicos = $this->db->fetchAll(
            "SELECT referencia_id, referencia_texto FROM {$tabela} WHERE {$fk} = :id",
            ['id' => $id]
        );
        $where = '1 = 0';
        $params = [];
        if ($alcance === 'escola') {
            $where = 'a.ativo = 1';
        } elseif ($alcance === 'turma' || $alcance === 'aluno') {
            $ids = array_values(array_filter(array_map(static fn ($row) => (int) $row['referencia_id'], $publicos)));
            if ($ids === []) {
                return [];
            }
            [$marcas, $params] = $this->inNomeado('ref', $ids);
            $coluna = $alcance === 'turma' ? 'a.turma_id' : 'a.id';
            $where = "a.ativo = 1 AND {$coluna} IN ({$marcas})";
        } elseif ($alcance === 'serie') {
            $ids = array_values(array_filter(array_map(static fn ($row) => (int) $row['referencia_id'], $publicos)));
            if ($ids === []) {
                return [];
            }
            [$marcas, $params] = $this->inNomeado('ref', $ids);
            $where = "a.ativo = 1 AND a.turma_id IN (SELECT id FROM turmas t WHERE t.serie_id IN ({$marcas}))";
        } elseif ($alcance === 'curso') {
            $ids = array_values(array_filter(array_map(static fn ($row) => (int) $row['referencia_id'], $publicos)));
            if ($ids === []) {
                return [];
            }
            [$marcas, $params] = $this->inNomeado('ref', $ids);
            [$marcasB, $paramsB] = $this->inNomeado('refb', $ids);
            $where = "a.ativo = 1 AND a.turma_id IN (SELECT id FROM turmas t WHERE t.curso_novo_id IN ({$marcas}) OR t.curso_id IN ({$marcasB}))";
            $params += $paramsB;
        } elseif ($alcance === 'etapa') {
            $textos = array_values(array_filter(array_map(static fn ($row) => (string) $row['referencia_texto'], $publicos)));
            if ($textos === []) {
                return [];
            }
            $partes = [];
            foreach ($textos as $i => $texto) {
                $partes[] = ':etapa' . $i;
                $params['etapa' . $i] = $texto;
            }
            $where = 'a.ativo = 1 AND a.turma_id IN (SELECT id FROM turmas WHERE tipo_ensino IN (' . implode(', ', $partes) . '))';
        }
        $legado = $this->db->fetchAll(
            "SELECT DISTINCT a.responsavel_id AS parent_id
             FROM alunos a
             INNER JOIN responsaveis r ON r.id = a.responsavel_id AND r.ativo = 1
             WHERE {$where} AND a.responsavel_id IS NOT NULL",
            $params
        );
        $vinculo = $this->db->fetchAll(
            "SELECT DISTINCT ar.responsavel_id AS parent_id
             FROM alunos a
             INNER JOIN alunos_responsaveis ar ON ar.aluno_id = a.id AND ar.ativo = 1
             INNER JOIN responsaveis r ON r.id = ar.responsavel_id AND r.ativo = 1
             WHERE {$where}",
            $params
        );
        $rows = array_merge($legado, $vinculo);
        return array_values(array_unique(array_map('intval', array_column($rows, 'parent_id'))));
    }

    /**
     * @param list<int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function inNomeado(string $prefixo, array $ids): array
    {
        $partes = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $nome = $prefixo . $i;
            $partes[] = ':' . $nome;
            $params[$nome] = (int) $id;
        }
        return [implode(', ', $partes), $params];
    }
}
