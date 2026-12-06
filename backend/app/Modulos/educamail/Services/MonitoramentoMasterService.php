<?php

namespace App\Modulos\EducaMail\Services;

use App\Core\DatabaseManager;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use PDO;

/** Leituras do painel Master: domínios, consumo, filas por escola, eventos OCI e supressões globais. */
final class MonitoramentoMasterService
{
    public function __construct(private PDO $master)
    {
    }

    public function dominios(int $pagina, int $porPagina = 10): array
    {
        return $this->master->query('SELECT d.*, e.nome AS escola FROM educamail_dominios d LEFT JOIN escolas e ON e.id = d.escola_id
                ORDER BY d.escola_id IS NOT NULL, d.dominio LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina))->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarDominios(): int
    {
        return (int) $this->master->query('SELECT COUNT(*) FROM educamail_dominios')->fetchColumn();
    }

    public function remetentesDoDominio(int $dominioId): array
    {
        $st = $this->master->prepare('SELECT email, oci_estado, escola_id, erro_sanitizado, atualizado_em FROM educamail_remetentes_aprovados WHERE dominio_id = :d ORDER BY email');
        $st->execute([':d' => $dominioId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Consumo do dia por categoria (global) e as escolas que mais enviaram. */
    public function consumo(string $dia): array
    {
        $st = $this->master->prepare("SELECT reservados, aceitos, falhas FROM educamail_uso_diario WHERE escola_id = 0 AND dia = :d AND categoria = 'global'");
        $st->execute([':d' => $dia]);
        $global = $st->fetch(PDO::FETCH_ASSOC) ?: ['reservados' => 0, 'aceitos' => 0, 'falhas' => 0];
        $st = $this->master->prepare('SELECT categoria, SUM(reservados) reservados, SUM(aceitos) aceitos, SUM(falhas) falhas FROM educamail_uso_diario WHERE escola_id > 0 AND dia = :d GROUP BY categoria');
        $st->execute([':d' => $dia]);
        $categorias = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $categorias[$l['categoria']] = $l;
        }
        $st = $this->master->prepare('SELECT u.escola_id, e.nome, SUM(u.aceitos) aceitos, SUM(u.falhas) falhas, SUM(u.reservados) reservados FROM educamail_uso_diario u
                JOIN escolas e ON e.id = u.escola_id WHERE u.escola_id > 0 AND u.dia = :d GROUP BY u.escola_id, e.nome ORDER BY aceitos DESC LIMIT 20');
        $st->execute([':d' => $dia]);
        $minuto = (int) $this->master->query("SELECT COALESCE(SUM(enviados), 0) FROM educamail_uso_minuto WHERE escola_id = 0 AND minuto >= DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:00')")->fetchColumn();
        return ['global' => $global, 'categorias' => $categorias, 'escolas' => $st->fetchAll(PDO::FETCH_ASSOC), 'minuto_atual' => $minuto];
    }

    /**
     * Fila de cada escola habilitada (conexão própria por tenant, sem trocar o singleton global).
     * @return list<array{escola_id:int,nome:string,estados:array<string,int>,mais_antiga:?string,erro:?string}>
     */
    public function filas(int $limiteEscolas = 50): array
    {
        $escolas = $this->master->query('SELECT c.escola_id, e.nome FROM educamail_escolas c JOIN escolas e ON e.id = c.escola_id WHERE c.habilitado = 1 ORDER BY e.nome LIMIT ' . (int) $limiteEscolas)->fetchAll(PDO::FETCH_ASSOC);
        $gerenciador = new DatabaseManager($this->master);
        $saida = [];
        foreach ($escolas as $e) {
            $linha = ['escola_id' => (int) $e['escola_id'], 'nome' => $e['nome'], 'estados' => [], 'mais_antiga' => null, 'dlq' => 0, 'erro' => null];
            try {
                $pdo = $gerenciador->getConnectionForTenant((int) $e['escola_id'])->getPdo();
                $linha['estados'] = array_map('intval', $pdo->query("SELECT estado, COUNT(*) FROM educamail_mensagens WHERE estado IN ('queued', 'processing', 'deferred', 'unknown') GROUP BY estado")->fetchAll(PDO::FETCH_KEY_PAIR));
                $linha['mais_antiga'] = $pdo->query("SELECT MIN(criado_em) FROM educamail_mensagens WHERE estado IN ('queued', 'deferred')")->fetchColumn() ?: null;
                $linha['dlq'] = (int) $pdo->query('SELECT COUNT(*) FROM educamail_mensagens WHERE na_dlq = 1')->fetchColumn();
            } catch (\Throwable $ex) {
                $linha['erro'] = 'Banco da escola indisponível ou migration do EducaMail não aplicada.';
            }
            $saida[] = $linha;
        }
        return $saida;
    }

    public function eventos(array $f, int $pagina, int $porPagina = 10): array
    {
        [$where, $p] = $this->filtroEventos($f);
        $st = $this->master->prepare("SELECT ev.id, ev.acao, ev.escola_id, ev.mensagem_id, ev.tipo_erro, ev.detalhe, ev.conciliado, ev.ocorrido_em, e.nome AS escola
                FROM educamail_eventos_oci ev LEFT JOIN escolas e ON e.id = ev.escola_id WHERE $where ORDER BY ev.ocorrido_em DESC, ev.id DESC
                LIMIT " . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarEventos(array $f): int
    {
        [$where, $p] = $this->filtroEventos($f);
        $st = $this->master->prepare("SELECT COUNT(*) FROM educamail_eventos_oci ev WHERE $where");
        $st->execute($p);
        return (int) $st->fetchColumn();
    }

    public function checkpoints(): array
    {
        return $this->master->query('SELECT fonte, ate, ultima_execucao_em, ultima_execucao_ok, mensagem FROM educamail_checkpoints')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function supressoesGlobais(string $busca, int $pagina, int $porPagina = 10): array
    {
        [$where, $p] = $this->filtroEmail($busca);
        $st = $this->master->prepare("SELECT s.id, s.email, s.motivo, s.origem, s.escola_origem_id, s.criado_em, e.nome AS escola FROM educamail_supressoes_globais s
                LEFT JOIN escolas e ON e.id = s.escola_origem_id WHERE $where ORDER BY s.id DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        $linhas = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($linhas as &$l) {
            $l['email_mascarado'] = Sanitizador::mascararEmail((string) $l['email']);
            unset($l['email']);
        }
        return $linhas;
    }

    public function contarSupressoesGlobais(string $busca): int
    {
        [$where, $p] = $this->filtroEmail($busca);
        $st = $this->master->prepare("SELECT COUNT(*) FROM educamail_supressoes_globais s WHERE $where");
        $st->execute($p);
        return (int) $st->fetchColumn();
    }

    /** Supressão vinda da OCI é removida também na conta OCI; se a OCI falhar, a local fica. */
    public function removerSupressaoGlobal(int $id, string $ator): void
    {
        $st = $this->master->prepare('SELECT email, motivo, oci_suppression_id FROM educamail_supressoes_globais WHERE id = :i');
        $st->execute([':i' => $id]);
        $linha = $st->fetch(PDO::FETCH_ASSOC);
        if (!$linha) {
            throw new \InvalidArgumentException('Supressão não encontrada.');
        }
        if ($linha['oci_suppression_id']) {
            (new ConfiguracaoMasterService($this->master))->clienteEmail()->excluirSupressao((string) $linha['oci_suppression_id']);
        }
        $this->master->prepare('DELETE FROM educamail_supressoes_globais WHERE id = :i')->execute([':i' => $id]);
        AuditoriaService::master($this->master, $ator, 'supressao_global_removida', null, Sanitizador::mascararEmail((string) $linha['email']) . ' (' . $linha['motivo'] . ')');
    }

    public function institucionais(int $limite = 20): array
    {
        return $this->master->query('SELECT finalidade, estado, erro_sanitizado, criado_em FROM educamail_envios_institucionais ORDER BY id DESC LIMIT ' . (int) $limite)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function filtroEventos(array $f): array
    {
        $where = ['1 = 1'];
        $p = [];
        if (!empty($f['acao']) && preg_match('/^[a-z_]{2,30}$/', (string) $f['acao'])) {
            $where[] = 'ev.acao = :acao';
            $p[':acao'] = $f['acao'];
        }
        if (!empty($f['escola'])) {
            $where[] = 'ev.escola_id = :escola';
            $p[':escola'] = (int) $f['escola'];
        }
        if (isset($f['conciliado']) && $f['conciliado'] !== '') {
            $where[] = 'ev.conciliado = :conc';
            $p[':conc'] = (int) $f['conciliado'] === 1 ? 1 : 0;
        }
        return [implode(' AND ', $where), $p];
    }

    private function filtroEmail(string $busca): array
    {
        $email = ValidadorEmail::normalizar($busca);
        return $email !== '' ? ['s.email_hash = :h', [':h' => Sanitizador::hashEmail($email)]] : ['1 = 1', []];
    }
}
