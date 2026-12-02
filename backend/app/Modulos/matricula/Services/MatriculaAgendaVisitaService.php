<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Models\MatriculaProcesso;

/**
 * Agenda de visitas: a coordenação libera ou trava horários; a recepção marca o lead.
 */
class MatriculaAgendaVisitaService
{
    private $db;
    private MatriculaProcesso $processos;
    private MatriculaInteracao $interacoes;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->processos = new MatriculaProcesso($this->db);
        $this->interacoes = new MatriculaInteracao($this->db);
    }

    public function schemaReady(): bool
    {
        try {
            return (bool) $this->db->fetch("SHOW TABLES LIKE 'matricula_visita_agenda'");
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return list<array{id:int,inicio:string,fim:string,situacao:string,processo_id:?int,resp_nome:?string}>
     */
    public function listar(string $de, string $ate): array
    {
        $this->exigirTabela();
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.inicio, a.fim, a.situacao, a.processo_id, p.resp_nome
             FROM matricula_visita_agenda a
             LEFT JOIN matricula_processos p ON p.id = a.processo_id
             WHERE a.inicio >= :de AND a.inicio < :ate
             ORDER BY a.inicio ASC",
            ['de' => $de, 'ate' => $ate]
        ) ?: [];
        $saida = [];
        foreach ($rows as $row) {
            $saida[] = [
                'id' => (int) $row['id'],
                'inicio' => (string) $row['inicio'],
                'fim' => (string) $row['fim'],
                'situacao' => (string) $row['situacao'],
                'processo_id' => isset($row['processo_id']) ? (int) $row['processo_id'] : null,
                'resp_nome' => $row['resp_nome'] ?? null,
            ];
        }
        return $saida;
    }

    /** @return list<array{id:int,inicio:string,fim:string,rotulo:string}> */
    public function listarLivres(int $dias = 21): array
    {
        $this->exigirTabela();
        $dias = max(1, min(60, $dias));
        $rows = $this->db->fetchAll(
            "SELECT id, inicio, fim FROM matricula_visita_agenda
             WHERE situacao = 'liberado' AND processo_id IS NULL AND inicio >= NOW()
               AND inicio < DATE_ADD(NOW(), INTERVAL {$dias} DAY)
             ORDER BY inicio ASC
             LIMIT 80"
        ) ?: [];
        $saida = [];
        foreach ($rows as $row) {
            $ts = strtotime((string) $row['inicio']);
            $saida[] = [
                'id' => (int) $row['id'],
                'inicio' => (string) $row['inicio'],
                'fim' => (string) $row['fim'],
                'rotulo' => $ts ? date('d/m/Y H:i', $ts) : (string) $row['inicio'],
            ];
        }
        return $saida;
    }

    /**
     * Clique da coordenação: cria liberado, passa a travado ou apaga.
     *
     * @return array{acao:string,id:?int,situacao:?string}
     */
    public function alternar(string $inicio, ?array $user): array
    {
        $this->exigirTabela();
        $inicioDt = $this->horaCheia($inicio);
        $fimDt = date('Y-m-d H:i:s', strtotime($inicioDt . ' +1 hour'));
        $atual = $this->db->fetch(
            'SELECT id, situacao, processo_id FROM matricula_visita_agenda WHERE inicio = :ini LIMIT 1',
            ['ini' => $inicioDt]
        );
        if (!$atual) {
            $id = (int) $this->db->insert(
                'INSERT INTO matricula_visita_agenda (inicio, fim, situacao, criado_por) VALUES (:ini, :fim, :sit, :quem)',
                [
                    'ini' => $inicioDt,
                    'fim' => $fimDt,
                    'sit' => 'liberado',
                    'quem' => isset($user['id']) ? (int) $user['id'] : null,
                ]
            );
            return ['acao' => 'criado', 'id' => $id, 'situacao' => 'liberado'];
        }
        if (!empty($atual['processo_id'])) {
            throw new \InvalidArgumentException('Este horário já tem uma visita marcada.');
        }
        if ((string) $atual['situacao'] === 'liberado') {
            $this->db->update(
                "UPDATE matricula_visita_agenda SET situacao = 'travado' WHERE id = :id",
                ['id' => (int) $atual['id']]
            );
            return ['acao' => 'travado', 'id' => (int) $atual['id'], 'situacao' => 'travado'];
        }
        $this->db->query('DELETE FROM matricula_visita_agenda WHERE id = :id', ['id' => (int) $atual['id']]);
        return ['acao' => 'removido', 'id' => null, 'situacao' => null];
    }

    /**
     * @return array{id:int,mensagem:string}
     */
    public function criarLead(array $input, ?array $user): array
    {
        $nome = mb_substr(trim((string) ($input['resp_nome'] ?? '')), 0, 255);
        $telefone = mb_substr(trim((string) ($input['resp_telefone'] ?? '')), 0, 30);
        $email = mb_substr(trim((string) ($input['resp_email'] ?? '')), 0, 255);
        if ($nome === '') {
            throw new \InvalidArgumentException('Informe o nome do responsável.');
        }
        if ($telefone === '' && $email === '') {
            throw new \InvalidArgumentException('Informe o telefone ou o e-mail.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail inválido.');
        }

        $id = $this->processos->create([
            'tipo' => 'nova',
            'status' => MatriculaEsteiraEstados::LEAD,
            'fluxo' => MatriculaEsteiraEstados::FLUXO,
            'etapa_alterada_em' => date('Y-m-d H:i:s'),
            'origem' => 'interno',
            'aluno_nome' => '',
            'resp_nome' => $nome,
            'resp_telefone' => $telefone !== '' ? $telefone : null,
            'resp_email' => $email !== '' ? $email : null,
            'criado_por' => isset($user['id']) ? (int) $user['id'] : null,
            'responsavel_usuario_id' => isset($user['id']) ? (int) $user['id'] : null,
        ]);
        $this->processos->transition($id, MatriculaEsteiraEstados::LEAD, $user, 'lead_criado');
        $this->interacoes->create(
            $id,
            'sistema',
            'Lead registrado. Aguardando horário de visita.',
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );

        $agendaId = (int) ($input['agenda_id'] ?? 0);
        if ($agendaId > 0) {
            $this->agendar($id, $agendaId, $user);
            return ['id' => $id, 'mensagem' => 'Visita marcada. O card foi para a coluna Visita.'];
        }
        return ['id' => $id, 'mensagem' => 'Lead registrado. Escolha um horário liberado para marcar a visita.'];
    }

    public function agendar(int $processoId, int $agendaId, ?array $user): void
    {
        $this->exigirTabela();
        if ($processoId <= 0 || $agendaId <= 0) {
            throw new \InvalidArgumentException('Escolha o lead e o horário.');
        }
        $this->db->beginTransaction();
        try {
            $slot = $this->db->fetch(
                'SELECT id, inicio, situacao, processo_id FROM matricula_visita_agenda WHERE id = :id FOR UPDATE',
                ['id' => $agendaId]
            );
            if (!$slot) {
                throw new \InvalidArgumentException('Horário não encontrado.');
            }
            if ((string) $slot['situacao'] !== 'liberado' || !empty($slot['processo_id'])) {
                throw new \InvalidArgumentException('Este horário não está liberado para visita.');
            }
            $proc = $this->processos->findById($processoId);
            if (!$proc || ($proc['fluxo'] ?? '') !== MatriculaEsteiraEstados::FLUXO) {
                throw new \InvalidArgumentException('Lead não encontrado.');
            }
            if ((string) ($proc['status'] ?? '') !== MatriculaEsteiraEstados::LEAD) {
                throw new \InvalidArgumentException('Este processo já saiu da coluna Lead.');
            }
            $this->db->update(
                'UPDATE matricula_visita_agenda SET processo_id = :pid WHERE id = :id',
                ['pid' => $processoId, 'id' => $agendaId]
            );
            $this->processos->update($processoId, ['visita_em' => (string) $slot['inicio']]);
            if (!$this->processos->transicionarSeStatus(
                $processoId,
                MatriculaEsteiraEstados::LEAD,
                MatriculaEsteiraEstados::VISITA_REGISTRADA,
                $user,
                'visita_agendada'
            )) {
                throw new \InvalidArgumentException('Não foi possível mover o lead para a visita.');
            }
            $quando = date('d/m/Y H:i', (int) strtotime((string) $slot['inicio']));
            $this->interacoes->create(
                $processoId,
                'visita',
                'Visita agendada para ' . $quando . '.',
                isset($user['id']) ? (int) $user['id'] : null,
                $user['nome'] ?? null
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function liberarDoProcesso(int $processoId): void
    {
        if (!$this->schemaReady() || $processoId <= 0) {
            return;
        }
        $this->db->update(
            'UPDATE matricula_visita_agenda SET processo_id = NULL WHERE processo_id = :pid',
            ['pid' => $processoId]
        );
    }

    private function horaCheia(string $inicio): string
    {
        $ts = strtotime(str_replace('T', ' ', trim($inicio)));
        if ($ts === false) {
            throw new \InvalidArgumentException('Horário inválido.');
        }
        $hora = (int) date('G', $ts);
        if ($hora < 8 || $hora > 17) {
            throw new \InvalidArgumentException('O horário de visita fica entre 8h e 17h.');
        }
        return date('Y-m-d H:00:00', $ts);
    }

    private function exigirTabela(): void
    {
        if (!$this->schemaReady()) {
            throw new \RuntimeException('A agenda de visitas ainda não está instalada.');
        }
    }
}
