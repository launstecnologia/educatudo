<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\AdminPermissionMatrix;
use App\Core\FeatureGate;
use App\Modulos\EducaConnect\Services\OperacaoService;
use App\Painel\Admin\Controllers\AdminBaseController;

final class GestaoController extends AdminBaseController
{
    private function autorizado(string $permissao): bool
    {
        if (!defined('TENANT_ID') || (int) TENANT_ID < 1 || !FeatureGate::isModuleEnabled('educaconnect')) {
            http_response_code(403);
            return false;
        }
        return $this->enforceAdminPermissionKey('educaconnect_' . $permissao);
    }

    private function mutacao(string $permissao): bool
    {
        if (!$this->autorizado($permissao)) {
            return false;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(403);
            return false;
        }
        return true;
    }

    public function index(): void
    {
        if (!$this->autorizado('configurar')) {
            return;
        }
        $pdo = $this->db->getPdo();
        $this->tela('gestao', [
            'etiquetas' => $pdo->query('SELECT id,nome,cor FROM ec_etiquetas ORDER BY nome')->fetchAll(\PDO::FETCH_ASSOC) ?: [],
            'respostas' => $pdo->query('SELECT id,atalho,titulo,texto FROM ec_respostas_rapidas ORDER BY atalho')->fetchAll(\PDO::FETCH_ASSOC) ?: [],
            'motivos' => $pdo->query('SELECT id,nome,ativo FROM ec_motivos_encerramento ORDER BY nome')->fetchAll(\PDO::FETCH_ASSOC) ?: [],
            'horarios' => $pdo->query('SELECT dia,inicio,fim,ativo FROM ec_horarios ORDER BY dia')->fetchAll(\PDO::FETCH_ASSOC) ?: [],
            'departamentos' => $pdo->query('SELECT id,nome,sla_minutos,distribuicao FROM ec_departamentos ORDER BY nome')->fetchAll(\PDO::FETCH_ASSOC) ?: [],
            'auditoria' => $pdo->query('SELECT a.acao,a.detalhe,a.criada_em,a.conversa_id,u.nome AS usuario FROM ec_auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id ORDER BY a.id DESC LIMIT 30')->fetchAll(\PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    public function contatos(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $linhas = $this->db->fetchAll(
                'SELECT telefone,nome,mercado,usuario_vinculado FROM ec_contatos
                 WHERE telefone LIKE :q OR nome LIKE :q2
                 ORDER BY nome LIMIT 100',
                ['q' => '%' . $q . '%', 'q2' => '%' . $q . '%']
            );
        } else {
            $linhas = $this->db->fetchAll('SELECT telefone,nome,mercado,usuario_vinculado FROM ec_contatos ORDER BY nome LIMIT 100');
        }
        $perms = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?? []);
        $this->tela('contatos', [
            'contatos' => $linhas,
            'q' => $q,
            'ec_pode_enviar' => AdminPermissionMatrix::can($perms, 'educaconnect_enviar', 'alterar'),
        ]);
    }

    public function relatorios(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        $pdo = $this->db->getPdo();
        $porEstado = $pdo->query("SELECT estado, COUNT(*) AS total FROM ec_conversas GROUP BY estado")->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $porAtendente = $pdo->query(
            "SELECT u.nome, COUNT(*) AS total FROM ec_conversas c
             JOIN usuarios u ON u.id=c.atendente_id
             WHERE c.estado='atribuida'
             GROUP BY c.atendente_id, u.nome
             ORDER BY total DESC"
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $sla = (int) ($pdo->query("SELECT COUNT(*) FROM ec_conversas WHERE estado='aguardando' AND sla_vence_em IS NOT NULL AND sla_vence_em < UTC_TIMESTAMP()")->fetchColumn() ?: 0);
        $this->tela('relatorios', [
            'por_estado' => $porEstado,
            'por_atendente' => $porAtendente,
            'sla_vencido' => $sla,
        ]);
    }

    public function monitoramento(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        $linhas = $this->db->fetchAll(
            "SELECT u.id,u.nome, COUNT(c.id) AS abertas
             FROM ec_equipe e
             JOIN usuarios u ON u.id=e.usuario_id
             LEFT JOIN ec_conversas c ON c.atendente_id=u.id AND c.estado='atribuida'
             GROUP BY u.id, u.nome
             ORDER BY abertas DESC, u.nome"
        );
        $this->tela('monitoramento', ['atendentes' => $linhas]);
    }

    public function respostas(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        header('Cache-Control: no-store');
        $this->json(['respostas' => (new OperacaoService($this->db->getPdo()))->respostasRapidas()]);
    }

    public function salvarEtiqueta(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $cor = (string) ($_POST['cor'] ?? '#64748b');
        if ($nome === '' || mb_strlen($nome) > 40 || !preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) {
            $this->json(['erro' => 'Informe um nome e uma cor válidos.'], 422);
            return;
        }
        $this->db->getPdo()->prepare('INSERT INTO ec_etiquetas (nome,cor) VALUES (?,?) ON DUPLICATE KEY UPDATE cor=VALUES(cor)')
            ->execute([$nome, $cor]);
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function excluirEtiqueta(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $id = (int) ($_POST['id'] ?? 0);
        $this->db->getPdo()->prepare('DELETE FROM ec_conversa_etiquetas WHERE etiqueta_id=?')->execute([$id]);
        $this->db->getPdo()->prepare('DELETE FROM ec_etiquetas WHERE id=?')->execute([$id]);
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function salvarResposta(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $atalho = strtolower(trim((string) ($_POST['atalho'] ?? '')));
        $titulo = trim((string) ($_POST['titulo'] ?? ''));
        $texto = trim((string) ($_POST['texto'] ?? ''));
        if (!preg_match('/^[a-z0-9_]{2,32}$/', $atalho) || $titulo === '' || $texto === '' || mb_strlen($texto) > 4096) {
            $this->json(['erro' => 'Atalho (letras, números, _), título e texto são obrigatórios.'], 422);
            return;
        }
        $this->db->getPdo()->prepare(
            'INSERT INTO ec_respostas_rapidas (atalho,titulo,texto) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE titulo=VALUES(titulo), texto=VALUES(texto)'
        )->execute([$atalho, mb_substr($titulo, 0, 80), $texto]);
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function excluirResposta(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $this->db->getPdo()->prepare('DELETE FROM ec_respostas_rapidas WHERE id=?')->execute([(int) ($_POST['id'] ?? 0)]);
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function salvarMotivo(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $nome = trim((string) ($_POST['nome'] ?? ''));
        if ($nome === '' || mb_strlen($nome) > 80) {
            $this->json(['erro' => 'Informe o motivo.'], 422);
            return;
        }
        $this->db->getPdo()->prepare('INSERT INTO ec_motivos_encerramento (nome,ativo) VALUES (?,1) ON DUPLICATE KEY UPDATE ativo=1')
            ->execute([$nome]);
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function salvarHorario(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            for ($dia = 0; $dia <= 6; $dia++) {
                $inicio = (string) ($_POST['inicio'][$dia] ?? '08:00');
                $fim = (string) ($_POST['fim'][$dia] ?? '18:00');
                if (!preg_match('/^\d{2}:\d{2}$/', $inicio) || !preg_match('/^\d{2}:\d{2}$/', $fim)) {
                    throw new \RuntimeException('Horário inválido.');
                }
                $ativo = !empty($_POST['ativo'][$dia]) ? 1 : 0;
                $pdo->prepare(
                    'INSERT INTO ec_horarios (dia,inicio,fim,ativo) VALUES (?,?,?,?)
                     ON DUPLICATE KEY UPDATE inicio=VALUES(inicio), fim=VALUES(fim), ativo=VALUES(ativo)'
                )->execute([$dia, $inicio . ':00', $fim . ':00', $ativo]);
            }
            $pdo->commit();
        } catch (\Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->json(['erro' => 'Não foi possível salvar os horários.'], 422);
            return;
        }
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function salvarDepartamento(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $id = (int) ($_POST['departamento'] ?? 0);
        $sla = $_POST['sla_minutos'] ?? '';
        $slaValor = $sla === '' ? null : max(0, (int) $sla);
        $distribuicao = (string) ($_POST['distribuicao'] ?? 'manual');
        if (!in_array($distribuicao, ['manual', 'rodizio'], true)) {
            $distribuicao = 'manual';
        }
        $this->db->getPdo()->prepare('UPDATE ec_departamentos SET sla_minutos=?, distribuicao=? WHERE id=?')
            ->execute([$slaValor, $distribuicao, $id]);
        $this->redirect('/admin/educaconnect/gestao');
    }

    public function etiqueta(): void
    {
        if (!$this->mutacao('enviar')) {
            return;
        }
        $ok = (new OperacaoService($this->db->getPdo()))->alternarEtiqueta(
            (int) ($_POST['conversa'] ?? 0),
            (int) ($_POST['etiqueta'] ?? 0),
            (int) $this->auth->getUser()['id']
        );
        if (!$ok) {
            $this->json(['erro' => 'Não foi possível alterar a etiqueta.'], 422);
            return;
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id]);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa=' . $id);
    }

    public function prioridade(): void
    {
        if (!$this->mutacao('assumir')) {
            return;
        }
        $prioridade = (string) ($_POST['prioridade'] ?? 'normal');
        if (!in_array($prioridade, ['baixa', 'normal', 'alta'], true)) {
            $prioridade = 'normal';
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        $usuario = (int) $this->auth->getUser()['id'];
        $this->db->getPdo()->prepare(
            'UPDATE ec_conversas c
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             SET c.prioridade=?
             WHERE c.id=? AND e.usuario_id=?'
        )->execute([$prioridade, $id, $usuario]);
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id]);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa=' . $id);
    }

    public function agendar(): void
    {
        if (!$this->mutacao('enviar')) {
            return;
        }
        $ok = (new OperacaoService($this->db->getPdo()))->agendar(
            (int) ($_POST['conversa'] ?? 0),
            (int) $this->auth->getUser()['id'],
            (string) ($_POST['texto'] ?? ''),
            (string) ($_POST['enviar_em'] ?? '')
        );
        $id = (int) ($_POST['conversa'] ?? 0);
        if (!$ok) {
            if ($this->querJson()) {
                $this->json(['erro' => 'Não foi possível agendar. Confira se você é o atendente e a data é futura.'], 422);
                return;
            }
            $this->setFlashMessage('Não foi possível agendar. Confira se você é o atendente e a data é futura.', 'error');
        } elseif ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id, 'mensagem' => 'Mensagem agendada.']);
            return;
        } else {
            $this->setFlashMessage('Mensagem agendada.', 'success');
        }
        $this->redirect('/admin/educaconnect?conversa=' . $id);
    }

    private function querJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
    }

    /** @param array<string,mixed> $dados */
    private function tela(string $nome, array $dados): void
    {
        $this->viewWithLayout('admin', 'admin/educaconnect/' . $nome, $dados + [
            'title' => 'EducaConnect',
            'page_title' => 'EducaConnect',
            'current_page' => 'educaconnect',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $this->getFlashMessage(),
            'ec_nav' => $nome === 'gestao' ? 'gestao' : $nome,
        ]);
    }
}
