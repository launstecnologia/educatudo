<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Catalogo;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use InvalidArgumentException;
use PDO;

/**
 * Campanhas de marketing. Fluxo: rascunho → aguardando_aprovacao → aprovada → agendada → enviando
 * (lotes pelo cron) → concluida; pausada/cancelada a qualquer momento antes do fim.
 * O público é congelado (snapshot) no início do envio; exclusões ficam registradas por destinatário.
 */
final class CampanhaService
{
    public const LIMITE_PUBLICO = 50000;

    public const PUBLICOS = [
        'responsaveis' => 'Responsáveis',
        'alunos' => 'Alunos',
        'professores' => 'Professores',
        'administradores' => 'Equipe administrativa',
    ];

    public function __construct(private Contexto $ctx)
    {
    }

    public function obter(int $id): ?array
    {
        $st = $this->ctx->tenant->prepare('SELECT * FROM educamail_campanhas WHERE id = :id');
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listar(int $pagina, int $porPagina = 10): array
    {
        $st = $this->ctx->tenant->query('SELECT id, nome, estado, agendada_para, total_destinatarios, total_enfileirados, total_ignorados, criado_em
                FROM educamail_campanhas ORDER BY id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina));
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contar(): int
    {
        return (int) $this->ctx->tenant->query('SELECT COUNT(*) FROM educamail_campanhas')->fetchColumn();
    }

    public function salvar(?int $id, array $d, ?int $usuarioId): int
    {
        $nome = trim((string) ($d['nome'] ?? ''));
        $assunto = trim((string) ($d['assunto'] ?? ''));
        $html = ModeloService::purificar((string) ($d['html'] ?? ''));
        $texto = trim((string) ($d['texto'] ?? ''));
        $departamento = Catalogo::departamento((string) ($d['departamento'] ?? 'marketing'));
        $base = (string) ($d['base_legal'] ?? 'consentimento');
        if ($nome === '' || mb_strlen($nome) > 160) {
            throw new InvalidArgumentException('Informe o nome da campanha.');
        }
        if ($assunto === '' || mb_strlen($assunto) > 255 || preg_match('/[\r\n]/', $assunto)) {
            throw new InvalidArgumentException('Assunto inválido.');
        }
        if ($html === '' && $texto === '') {
            throw new InvalidArgumentException('Escreva o conteúdo da campanha.');
        }
        if (!isset(Catalogo::BASES_LEGAIS[$base])) {
            throw new InvalidArgumentException('Base legal inválida.');
        }
        $segmento = $this->segmento($d);
        $texto = $texto !== '' ? $texto : EducaMailService::textoDeHtml($html);
        $json = json_encode($segmento, JSON_UNESCAPED_UNICODE);
        if ($id) {
            $atual = $this->obter($id) ?? throw new InvalidArgumentException('Campanha não encontrada.');
            if (!in_array($atual['estado'], ['rascunho', 'aguardando_aprovacao'], true)) {
                throw new InvalidArgumentException('Só rascunhos podem ser editados.');
            }
            $this->ctx->tenant->prepare("UPDATE educamail_campanhas SET nome = :n, assunto = :a, html = :h, texto = :t, departamento = :d, base_legal = :b,
                    segmento_json = :s, estado = 'rascunho', editado_por = :u, aprovado_por = NULL, aprovado_em = NULL WHERE id = :id")
                ->execute([':n' => $nome, ':a' => $assunto, ':h' => $html, ':t' => $texto, ':d' => $departamento, ':b' => $base, ':s' => $json, ':u' => $usuarioId, ':id' => $id]);
        } else {
            $this->ctx->tenant->prepare('INSERT INTO educamail_campanhas (nome, assunto, html, texto, departamento, base_legal, segmento_json, criado_por, editado_por) VALUES (:n, :a, :h, :t, :d, :b, :s, :u, :u2)')
                ->execute([':n' => $nome, ':a' => $assunto, ':h' => $html, ':t' => $texto, ':d' => $departamento, ':b' => $base, ':s' => $json, ':u' => $usuarioId, ':u2' => $usuarioId]);
            $id = (int) $this->ctx->tenant->lastInsertId();
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'campanha_salva', '#' . $id . ' ' . $nome);
        return $id;
    }

    /** Público estimado com as exclusões que serão aplicadas. */
    public function previa(int $id): array
    {
        $c = $this->obter($id) ?? throw new InvalidArgumentException('Campanha não encontrada.');
        $publico = $this->publico(json_decode((string) $c['segmento_json'], true) ?: []);
        $supressao = new SupressaoService($this->ctx);
        $ok = 0;
        $excluidos = [];
        foreach ($publico as $p) {
            $motivo = $this->motivoExclusao($p['email'], (string) $c['base_legal'], $supressao);
            if ($motivo) {
                $excluidos[$motivo] = ($excluidos[$motivo] ?? 0) + 1;
            } else {
                $ok++;
            }
        }
        return ['total' => count($publico), 'elegiveis' => $ok, 'excluidos' => $excluidos];
    }

    public function enviarTeste(int $id, string $email, ?int $usuarioId): int
    {
        $c = $this->obter($id) ?? throw new InvalidArgumentException('Campanha não encontrada.');
        $email = ValidadorEmail::normalizar($email);
        if (!ValidadorEmail::endereco($email)) {
            throw new InvalidArgumentException('E-mail de teste inválido.');
        }
        $envio = new EducaMailService($this->ctx);
        $envio->exigirLimiteTestes();
        $r = $envio->enfileirar([
            'modulo' => 'educamail', 'evento' => 'campanha_teste', 'categoria' => 'transacional', 'departamento' => $c['departamento'],
            'para' => $email, 'assunto' => '[TESTE] ' . $c['assunto'], 'html' => $c['html'], 'texto' => $c['texto'],
            'chave_idempotencia' => 'campanha-teste-' . $id . '-' . bin2hex(random_bytes(6)), 'criado_por' => $usuarioId,
        ]);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'campanha_teste', '#' . $id);
        return $r[0]['id'];
    }

    public function solicitarAprovacao(int $id, ?int $usuarioId): void
    {
        $this->transicao($id, ['rascunho'], 'aguardando_aprovacao', $usuarioId);
    }

    public function aprovar(int $id, int $usuarioId, bool $podeAprovarPropria): void
    {
        $c = $this->obter($id) ?? throw new InvalidArgumentException('Campanha não encontrada.');
        $autor = (int) $c['criado_por'] === $usuarioId || (int) ($c['editado_por'] ?? 0) === $usuarioId;
        if ($autor && !$podeAprovarPropria) {
            throw new InvalidArgumentException('A aprovação precisa ser feita por outra pessoa.');
        }
        $st = $this->ctx->tenant->prepare("UPDATE educamail_campanhas SET estado = 'aprovada', aprovado_por = :u, aprovado_em = NOW() WHERE id = :id AND estado = 'aguardando_aprovacao'");
        $st->execute([':u' => $usuarioId, ':id' => $id]);
        if ($st->rowCount() !== 1) {
            throw new InvalidArgumentException('A campanha não está aguardando aprovação.');
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'campanha_aprovada', '#' . $id);
    }

    public function agendar(int $id, string $quando, ?int $usuarioId): void
    {
        $ts = strtotime($quando);
        if ($ts === false || $ts < time() - 60) {
            throw new InvalidArgumentException('Data de envio inválida ou no passado.');
        }
        $controle = (new ControleEscolaService($this->ctx->master()))->obter($this->ctx->escolaId);
        if (empty($controle['url_publica'])) {
            throw new InvalidArgumentException('Abra a configuração de e-mail uma vez para registrar o endereço público da escola (necessário para o descadastro).');
        }
        if (!(new ConfiguracaoEscolaService($this->ctx))->ativo()) {
            throw new InvalidArgumentException('A configuração de e-mail da escola precisa estar ativa.');
        }
        $st = $this->ctx->tenant->prepare("UPDATE educamail_campanhas SET estado = 'agendada', agendada_para = :q WHERE id = :id AND estado IN ('aprovada', 'agendada')");
        $st->execute([':q' => date('Y-m-d H:i:s', $ts), ':id' => $id]);
        if ($st->rowCount() !== 1) {
            throw new InvalidArgumentException('Só campanhas aprovadas podem ser agendadas.');
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'campanha_agendada', '#' . $id . ' ' . date('d/m/Y H:i', $ts));
    }

    public function pausar(int $id, ?int $usuarioId): void
    {
        $this->transicao($id, ['enviando', 'agendada'], 'pausada', $usuarioId);
        $this->devolverNaoEnviados($id);
    }

    public function retomar(int $id, ?int $usuarioId): void
    {
        $c = $this->obter($id) ?? throw new InvalidArgumentException('Campanha não encontrada.');
        $destino = $c['total_destinatarios'] > 0 ? 'enviando' : 'agendada';
        $this->transicao($id, ['pausada'], $destino, $usuarioId);
    }

    public function cancelar(int $id, ?int $usuarioId): void
    {
        $this->transicao($id, ['rascunho', 'aguardando_aprovacao', 'aprovada', 'agendada', 'enviando', 'pausada'], 'cancelada', $usuarioId);
        $this->devolverNaoEnviados($id);
        $this->ctx->tenant->prepare("UPDATE educamail_campanha_destinatarios SET estado = 'cancelado' WHERE campanha_id = :c AND estado = 'pendente'")->execute([':c' => $id]);
    }

    /** Cron: inicia campanhas vencidas e enfileira o próximo lote de cada uma. */
    public function processar(int $lote = 200): array
    {
        $resumo = ['iniciadas' => 0, 'enfileiradas' => 0, 'concluidas' => 0];
        $vencidas = $this->ctx->tenant->query("SELECT id FROM educamail_campanhas WHERE estado = 'agendada' AND agendada_para <= NOW()")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($vencidas as $id) {
            try {
                if ($this->congelarPublico((int) $id)) {
                    $resumo['iniciadas']++;
                }
            } catch (InvalidArgumentException $e) {
                $this->ctx->tenant->prepare("UPDATE educamail_campanhas SET estado = 'pausada' WHERE id = :id AND estado = 'agendada'")->execute([':id' => (int) $id]);
                AuditoriaService::escola($this->ctx->tenant, null, 'campanha_pausada', '#' . (int) $id . ' ' . $e->getMessage());
            }
        }
        $ativas = $this->ctx->tenant->query("SELECT * FROM educamail_campanhas WHERE estado = 'enviando'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($ativas as $c) {
            $resumo['enfileiradas'] += $this->enfileirarLote($c, $lote);
            if ($this->concluirSePronta((int) $c['id'])) {
                $resumo['concluidas']++;
            }
        }
        return $resumo;
    }

    public function relatorio(int $id): array
    {
        $st = $this->ctx->tenant->prepare('SELECT estado, COUNT(*) total FROM educamail_mensagens WHERE campanha_id = :c GROUP BY estado');
        $st->execute([':c' => $id]);
        $mensagens = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $st = $this->ctx->tenant->prepare('SELECT COALESCE(motivo, estado) chave, COUNT(*) total FROM educamail_campanha_destinatarios WHERE campanha_id = :c AND estado <> \'enfileirado\' GROUP BY COALESCE(motivo, estado)');
        $st->execute([':c' => $id]);
        $exclusoes = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $st = $this->ctx->tenant->prepare("SELECT e.tipo, COUNT(DISTINCT e.mensagem_id) FROM educamail_eventos e JOIN educamail_mensagens m ON m.id = e.mensagem_id
                WHERE m.campanha_id = :c AND e.tipo IN ('open', 'click', 'unsubscribe') GROUP BY e.tipo");
        $st->execute([':c' => $id]);
        return ['mensagens' => $mensagens, 'exclusoes' => $exclusoes, 'sinais' => $st->fetchAll(PDO::FETCH_KEY_PAIR)];
    }

    private function congelarPublico(int $id): bool
    {
        $t = $this->ctx->tenant;
        // Estado e público na mesma transação: queda no meio não deixa campanha "enviando" com público parcial.
        $t->beginTransaction();
        try {
            $st = $t->prepare("UPDATE educamail_campanhas SET estado = 'enviando' WHERE id = :id AND estado = 'agendada'");
            $st->execute([':id' => $id]);
            if ($st->rowCount() !== 1) {
                $t->rollBack();
                return false;
            }
            $c = $this->obter($id);
            $publico = $this->publico(json_decode((string) $c['segmento_json'], true) ?: []);
            $ins = $t->prepare('INSERT IGNORE INTO educamail_campanha_destinatarios (campanha_id, email, nome, usuario_id, estado, motivo) VALUES (:c, :e, :n, :u, :s, :m)');
            $supressao = new SupressaoService($this->ctx);
            $ignorados = 0;
            foreach ($publico as $p) {
                $motivo = $this->motivoExclusao($p['email'], (string) $c['base_legal'], $supressao);
                $ignorados += $motivo ? 1 : 0;
                $ins->execute([':c' => $id, ':e' => $p['email'], ':n' => $p['nome'], ':u' => $p['id'], ':s' => $motivo ? 'ignorado' : 'pendente', ':m' => $motivo]);
            }
            $t->prepare('UPDATE educamail_campanhas SET total_destinatarios = :t, total_ignorados = :i WHERE id = :id')->execute([':t' => count($publico), ':i' => $ignorados, ':id' => $id]);
            $t->commit();
        } catch (\Throwable $e) {
            if ($t->inTransaction()) {
                $t->rollBack();
            }
            throw $e;
        }
        return true;
    }

    private function enfileirarLote(array $c, int $lote): int
    {
        $st = $this->ctx->tenant->prepare("SELECT id, email, nome FROM educamail_campanha_destinatarios WHERE campanha_id = :c AND estado = 'pendente' ORDER BY id LIMIT " . (int) $lote);
        $st->execute([':c' => $c['id']]);
        $servico = new EducaMailService($this->ctx);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $estadoAtual = $this->ctx->tenant->prepare('SELECT estado FROM educamail_campanhas WHERE id = :id');
            $estadoAtual->execute([':id' => $c['id']]);
            if ($estadoAtual->fetchColumn() !== 'enviando') {
                break;
            }
            try {
                $r = $servico->enfileirar([
                    'modulo' => 'educamail', 'evento' => 'campanha', 'categoria' => 'marketing', 'departamento' => $c['departamento'],
                    'para' => [['email' => $d['email'], 'nome' => $d['nome']]], 'assunto' => $c['assunto'], 'html' => $c['html'], 'texto' => $c['texto'],
                    'chave_idempotencia' => 'campanha-' . $c['id'], 'campanha_id' => (int) $c['id'], 'criado_por' => $c['criado_por'],
                ]);
            } catch (InvalidArgumentException $e) {
                $this->ctx->tenant->prepare("UPDATE educamail_campanha_destinatarios SET estado = 'ignorado', motivo = :m WHERE id = :id")
                    ->execute([':m' => mb_substr(Sanitizador::erro($e->getMessage()), 0, 60), ':id' => $d['id']]);
                continue;
            }
            $this->ctx->tenant->prepare("UPDATE educamail_campanha_destinatarios SET estado = 'enfileirado', mensagem_id = :m WHERE id = :id")->execute([':m' => $r[0]['id'], ':id' => $d['id']]);
            $n++;
        }
        if ($n) {
            $this->ctx->tenant->prepare('UPDATE educamail_campanhas SET total_enfileirados = total_enfileirados + :n WHERE id = :id')->execute([':n' => $n, ':id' => $c['id']]);
        }
        return $n;
    }

    private function concluirSePronta(int $id): bool
    {
        $st = $this->ctx->tenant->prepare("SELECT
                (SELECT COUNT(*) FROM educamail_campanha_destinatarios WHERE campanha_id = :c1 AND estado = 'pendente') +
                (SELECT COUNT(*) FROM educamail_mensagens WHERE campanha_id = :c2 AND estado IN ('queued', 'deferred', 'processing'))");
        $st->execute([':c1' => $id, ':c2' => $id]);
        if ((int) $st->fetchColumn() > 0) {
            return false;
        }
        $up = $this->ctx->tenant->prepare("UPDATE educamail_campanhas SET estado = 'concluida' WHERE id = :id AND estado = 'enviando'");
        $up->execute([':id' => $id]);
        return $up->rowCount() === 1;
    }

    /** Mensagens ainda não enviadas voltam a pendente (para retomar) ou são canceladas com a campanha. */
    private function devolverNaoEnviados(int $id): void
    {
        $t = $this->ctx->tenant;
        $t->prepare("UPDATE educamail_campanha_destinatarios d JOIN educamail_mensagens m ON m.id = d.mensagem_id
                SET d.estado = 'pendente', d.mensagem_id = NULL WHERE d.campanha_id = :c AND m.estado IN ('queued', 'deferred')")->execute([':c' => $id]);
        $t->prepare("UPDATE educamail_mensagens SET estado = 'cancelled', erro_sanitizado = 'Campanha pausada ou cancelada.', chave_idempotencia = SHA2(CONCAT(chave_idempotencia, '-c', id), 256)
                WHERE campanha_id = :c AND estado IN ('queued', 'deferred')")->execute([':c' => $id]);
        $t->prepare("UPDATE educamail_destinatarios d JOIN educamail_mensagens m ON m.id = d.mensagem_id SET d.estado = m.estado WHERE m.campanha_id = :c AND d.estado <> m.estado")->execute([':c' => $id]);
        $t->prepare("UPDATE educamail_campanhas SET total_enfileirados = (SELECT COUNT(*) FROM educamail_campanha_destinatarios WHERE campanha_id = :c1 AND estado = 'enfileirado') WHERE id = :c2")
            ->execute([':c1' => $id, ':c2' => $id]);
    }

    private function transicao(int $id, array $de, string $para, ?int $usuarioId): void
    {
        $marc = implode(',', array_fill(0, count($de), '?'));
        $st = $this->ctx->tenant->prepare("UPDATE educamail_campanhas SET estado = ? WHERE id = ? AND estado IN ($marc)");
        $st->execute(array_merge([$para, $id], $de));
        if ($st->rowCount() !== 1) {
            throw new InvalidArgumentException('Ação indisponível no estado atual da campanha.');
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'campanha_' . $para, '#' . $id);
    }

    private function motivoExclusao(string $email, string $baseLegal, SupressaoService $supressao): ?string
    {
        if (!ValidadorEmail::endereco($email)) {
            return 'email_invalido';
        }
        $motivo = $supressao->motivo($email, 'marketing');
        if ($motivo) {
            return mb_substr($motivo, 0, 60);
        }
        if ($baseLegal === 'consentimento') {
            $st = $this->ctx->tenant->prepare("SELECT 1 FROM educamail_consentimentos WHERE email = :e AND base_legal = 'consentimento' AND revogado_em IS NULL");
            $st->execute([':e' => $email]);
            if (!$st->fetchColumn()) {
                return 'sem_consentimento';
            }
        }
        return null;
    }

    private function segmento(array $d): array
    {
        $publicos = array_values(array_intersect(array_keys(self::PUBLICOS), (array) ($d['publicos'] ?? [])));
        if ($publicos === []) {
            throw new InvalidArgumentException('Escolha ao menos um público.');
        }
        $turmas = array_values(array_unique(array_filter(array_map('intval', (array) ($d['turmas'] ?? [])))));
        return ['publicos' => $publicos, 'turmas' => array_slice($turmas, 0, 200)];
    }

    /** @return list<array{id:?int,email:string,nome:?string}> deduplicado por e-mail */
    public function publico(array $segmento): array
    {
        $t = $this->ctx->tenant;
        $turmas = array_values(array_filter(array_map('intval', $segmento['turmas'] ?? [])));
        $filtroTurma = $turmas ? ' AND a.turma_id IN (' . implode(',', $turmas) . ')' : '';
        $linhas = [];
        foreach ($segmento['publicos'] ?? [] as $publico) {
            $sql = match ($publico) {
                'responsaveis' => "SELECT DISTINCT r.id, r.email, r.nome FROM responsaveis r JOIN alunos_responsaveis ar ON ar.responsavel_id = r.id AND ar.ativo = 1 AND ar.recebe_notificacoes = 1
                                   JOIN alunos a ON a.id = ar.aluno_id AND a.ativo = 1 WHERE r.ativo = 1 AND r.email IS NOT NULL AND r.email <> ''" . $filtroTurma,
                'alunos' => "SELECT a.id, a.email, a.nome FROM alunos a WHERE a.ativo = 1 AND a.email IS NOT NULL AND a.email <> ''" . $filtroTurma,
                'professores' => "SELECT p.id, p.email, p.nome FROM professores p WHERE p.ativo = 1 AND p.email IS NOT NULL AND p.email <> ''",
                'administradores' => "SELECT u.id, u.email, u.nome FROM usuarios u WHERE u.ativo = 1 AND u.email IS NOT NULL AND u.email <> ''",
                default => null,
            };
            if ($sql === null) {
                continue;
            }
            $lista = $t->query($sql . ' LIMIT ' . (self::LIMITE_PUBLICO + 1))->fetchAll(PDO::FETCH_ASSOC);
            if (count($lista) > self::LIMITE_PUBLICO) {
                throw new InvalidArgumentException('Público acima de ' . number_format(self::LIMITE_PUBLICO, 0, ',', '.') . ' endereços: filtre por turma.');
            }
            foreach ($lista as $l) {
                $email = ValidadorEmail::normalizar((string) $l['email']);
                $linhas[$email] ??= ['id' => (int) $l['id'], 'email' => $email, 'nome' => $l['nome'] ? mb_substr((string) $l['nome'], 0, 120) : null];
            }
        }
        return array_values($linhas);
    }

    /** @return list<array{id:int,nome:string,ano_letivo:int}> */
    public function turmas(): array
    {
        return $this->ctx->tenant->query('SELECT id, nome, ano_letivo FROM turmas WHERE ativo = 1 ORDER BY ano_letivo DESC, nome LIMIT 500')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function registrarConsentimento(string $email, string $origem, ?int $usuarioId): void
    {
        $email = ValidadorEmail::normalizar($email);
        if (!ValidadorEmail::endereco($email) || trim($origem) === '') {
            throw new InvalidArgumentException('Informe e-mail e origem do consentimento.');
        }
        $this->ctx->tenant->prepare("INSERT INTO educamail_consentimentos (email, base_legal, origem, registrado_por) VALUES (:e, 'consentimento', :o, :u)
                ON DUPLICATE KEY UPDATE origem = VALUES(origem), registrado_por = VALUES(registrado_por), registrado_em = NOW(), revogado_em = NULL")
            ->execute([':e' => $email, ':o' => mb_substr(trim($origem), 0, 120), ':u' => $usuarioId]);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'consentimento_registrado', \App\Modulos\EducaMail\Suporte\Sanitizador::mascararEmail($email));
    }
}
