<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaCirculacaoService
{
    private BibliotecaModel $model;

    public function __construct(?BibliotecaModel $model = null)
    {
        $this->model = $model ?? new BibliotecaModel();
    }

    public function model(): BibliotecaModel
    {
        return $this->model;
    }

    public function sugerirPrevistoPara(?string $hoje = null): string
    {
        $inicio = new \DateTimeImmutable($hoje ?: 'today');

        return $this->vencimento($inicio, $this->model->config(BibliotecaContexto::id()));
    }

    public function liberarRetirada(int $reservaId, string $codigo, int $operadorId): array
    {
        $codigo = strtoupper(trim($codigo));
        $reserva = $this->model->obterReserva($reservaId);
        if (!$reserva || $reserva['status'] !== 'disponibilizada') {
            return ['ok' => false, 'erro' => 'A reserva não está pronta para retirada.'];
        }
        $id = (int) $reserva['exemplar_id'];
        if (!$codigo || $this->model->exemplarUnicoPorCodigo($codigo) !== $id) {
            return ['ok' => false, 'erro' => 'Código incorreto ou ambíguo. Leia a etiqueta do exemplar reservado.'];
        }

        return $this->emprestar($id, (int) $reserva['leitor_id'], $operadorId, 'admin', false, '', null, $reservaId, $codigo);
    }

    public function emprestar(
        int $exemplarId,
        int $leitorId,
        int $operadorId,
        string $operadorTipo,
        bool $excecao,
        string $motivo,
        ?string $previstoPara = null,
        ?int $reservaId = null,
        ?string $codigoLido = null
    ): array {
        $this->expirarReservas();

        return $this->transacao(function () use ($exemplarId, $leitorId, $operadorId, $operadorTipo, $excecao, $motivo, $previstoPara, $reservaId, $codigoLido) {
            $exemplar = $this->model->obterExemplar($exemplarId, true);
            if ($exemplar === null || (int) $exemplar['ativo'] !== 1) {
                throw new BibliotecaOperacaoException('Exemplar não encontrado.');
            }
            if ((int) $exemplar['obra_ativa'] !== 1) {
                throw new BibliotecaOperacaoException('A obra deste exemplar está desativada.');
            }
            $this->exigirBiblioteca($exemplar);
            $bibliotecaId = $this->bibliotecaId($exemplar);
            $config = $this->model->config($bibliotecaId);
            $bloqueio = BibliotecaRegras::bloqueioExemplar((string) $exemplar['status'], (int) ($config['danificado_empresta'] ?? 0) === 1);
            if ($bloqueio !== null) {
                throw new BibliotecaOperacaoException($bloqueio);
            }
            if ($this->model->emprestimoAtivoDoExemplar($exemplarId, true) !== null) {
                throw new BibliotecaOperacaoException('Este exemplar já está emprestado.');
            }

            $leitor = $this->model->obterLeitor($leitorId, true);
            if ($leitor === null || (int) $leitor['ativo'] !== 1) {
                throw new BibliotecaOperacaoException('Leitor inativo ou inexistente.');
            }
            $this->validarExcecao($excecao, $motivo);
            $hoje = date('Y-m-d');
            if (!$excecao) {
                $this->validarLimites($leitor, $config, $hoje, $bibliotecaId);
            }

            $fila = $this->model->filaObra((int) $exemplar['obra_id'], true);
            $reservaDesteExemplar = null;
            $primeiroAguardando = null;
            foreach ($fila as $reserva) {
                if ($reserva['status'] === 'disponibilizada' && (int) ($reserva['exemplar_id'] ?? 0) === $exemplarId) {
                    $reservaDesteExemplar = $reserva;
                }
                if ($primeiroAguardando === null && $reserva['status'] === 'aguardando') {
                    $primeiroAguardando = $reserva;
                }
            }
            $seguraEste = $reservaDesteExemplar !== null && (int) $reservaDesteExemplar['leitor_id'] === $leitorId;
            if ($exemplar['status'] === 'reservado' && !$seguraEste && !$excecao) {
                throw new BibliotecaOperacaoException('Este exemplar está guardado para outro leitor da fila.');
            }
            if ($exemplar['status'] === 'reservado' && !$seguraEste && $reservaDesteExemplar !== null) {
                $this->model->atualizarReserva((int) $reservaDesteExemplar['id'], [
                    'status' => 'aguardando',
                    'exemplar_id' => null,
                    'disponibilizado_em' => null,
                    'expira_em' => null,
                    'atendido_em' => null,
                ]);
                $reservaDesteExemplar = null;
            }
            $reservaParaAtender = null;
            if ($reservaDesteExemplar !== null && $seguraEste) {
                $reservaParaAtender = $reservaDesteExemplar;
            } elseif ($exemplar['status'] === 'disponivel') {
                if ($primeiroAguardando !== null && (int) $primeiroAguardando['leitor_id'] !== $leitorId && !$excecao) {
                    throw new BibliotecaOperacaoException('Há reserva na fila desta obra. O exemplar deve ir para o primeiro leitor.');
                }
                if ($primeiroAguardando !== null && (int) $primeiroAguardando['leitor_id'] === $leitorId) {
                    $reservaParaAtender = $primeiroAguardando;
                }
            }

            if ($reservaId !== null && (
                !$seguraEste || $exemplar['status'] !== 'reservado'
                || (int) $reservaDesteExemplar['id'] !== $reservaId
                || (string) $reservaDesteExemplar['expira_em'] < date('Y-m-d H:i:s')
                || !in_array($codigoLido, [strtoupper($exemplar['tombo']), strtoupper($exemplar['codigo_barras'] ?? '')], true)
            )) {
                throw new BibliotecaOperacaoException('Reserva ou etiqueta alterada. Confira novamente o exemplar.');
            }

            $previsto = $this->normalizarPrevisto($previstoPara, $hoje, $config);
            $id = $this->model->inserirEmprestimo([
                'exemplar_id' => $exemplarId,
                'leitor_id' => $leitorId,
                'emprestado_em' => date('Y-m-d H:i:s'),
                'previsto_para' => $previsto,
                'excecao_motivo' => $excecao ? $motivo : null,
                'operador_id' => $operadorId,
                'operador_tipo' => $operadorTipo,
                'biblioteca_id' => $bibliotecaId,
            ]);
            $this->model->atualizarStatusExemplar($exemplarId, 'emprestado');
            if ($reservaParaAtender !== null) {
                $this->model->atualizarReserva((int) $reservaParaAtender['id'], [
                    'status' => 'atendida',
                    'exemplar_id' => $exemplarId,
                    'disponibilizado_em' => $reservaParaAtender['disponibilizado_em'],
                    'expira_em' => $reservaParaAtender['expira_em'],
                    'atendido_em' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->model->auditar('emprestimo', $id, 'emprestar', $operadorId, null, [
                'exemplar_id' => $exemplarId,
                'leitor_id' => $leitorId,
                'previsto_para' => $previsto,
                'excecao' => $excecao ? $motivo : null,
            ]);

            return ['ok' => true, 'id' => $id, 'previsto_para' => $previsto, 'tombo' => $exemplar['tombo'], 'titulo' => $exemplar['obra_titulo']];
        });
    }

    public function devolver(int $emprestimoId, string $condicao, string $observacao, int $operadorId): array
    {
        $this->expirarReservas();

        return $this->transacao(function () use ($emprestimoId, $condicao, $observacao, $operadorId) {
            $emprestimo = $this->model->obterEmprestimo($emprestimoId, false);
            if ($emprestimo === null) {
                throw new BibliotecaOperacaoException('Empréstimo não encontrado.');
            }
            $this->model->obterExemplar((int) $emprestimo['exemplar_id'], true);
            $emprestimo = $this->model->obterEmprestimo($emprestimoId, true);
            if ($emprestimo === null || $emprestimo['status'] !== 'ativo') {
                throw new BibliotecaOperacaoException('Este empréstimo já foi encerrado.');
            }
            if (!in_array($condicao, ['bom', 'regular', 'danificado', 'perdido'], true)) {
                throw new BibliotecaOperacaoException('Informe a condição do exemplar na devolução.');
            }
            $this->exigirBiblioteca($emprestimo);
            $bibliotecaId = $this->bibliotecaId($emprestimo);
            $config = $this->model->config($bibliotecaId);
            $hoje = date('Y-m-d');
            $status = $condicao === 'perdido' ? 'perdido' : 'devolvido';
            if (!BibliotecaRegras::transicaoEmprestimo('ativo', $status)) {
                throw new BibliotecaOperacaoException('Transição de empréstimo inválida.');
            }
            $this->model->encerrarEmprestimo($emprestimoId, $status, $condicao, $observacao !== '' ? $observacao : null);

            $dias = BibliotecaRegras::diasAtraso((string) $emprestimo['previsto_para'], $hoje);
            $ate = BibliotecaRegras::fimSuspensao($hoje, $dias, (int) ($config['suspensao_dias_por_atraso'] ?? 0));
            if ($ate !== null && $bibliotecaId !== null && $status === 'devolvido') {
                $this->model->inserirSuspensao($bibliotecaId, (int) $emprestimo['leitor_id'], $ate, $dias . ' dia(s) de atraso');
            }
            if ($dias > 0 && (int) ($config['multas_ativas'] ?? 0) === 1 && $status === 'devolvido') {
                $valor = BibliotecaRegras::calcularMulta(
                    true,
                    (string) $config['valor_multa_dia'],
                    $dias,
                    (int) ($config['carencia_multa_dias'] ?? 0),
                    isset($config['teto_multa']) ? (string) $config['teto_multa'] : null
                );
                if ($valor !== '0.00') {
                    $this->model->inserirPendencia([
                        'leitor_id' => (int) $emprestimo['leitor_id'],
                        'emprestimo_id' => $emprestimoId,
                        'tipo' => 'multa',
                        'valor' => $valor,
                        'motivo' => $dias . ' dia(s) de atraso',
                        'biblioteca_id' => $bibliotecaId,
                    ]);
                }
            }
            if ($condicao === 'danificado') {
                $this->model->inserirPendencia([
                    'leitor_id' => (int) $emprestimo['leitor_id'],
                    'emprestimo_id' => $emprestimoId,
                    'tipo' => 'dano',
                    'valor' => '0.00',
                    'motivo' => $observacao !== '' ? $observacao : 'Exemplar devolvido danificado',
                    'biblioteca_id' => $bibliotecaId,
                ]);
                $this->model->atualizarStatusExemplar((int) $emprestimo['exemplar_id'], 'danificado');
            } elseif ($condicao === 'perdido') {
                $this->model->inserirPendencia([
                    'leitor_id' => (int) $emprestimo['leitor_id'],
                    'emprestimo_id' => $emprestimoId,
                    'tipo' => 'perda',
                    'valor' => '0.00',
                    'motivo' => $observacao !== '' ? $observacao : 'Exemplar declarado perdido',
                    'biblioteca_id' => $bibliotecaId,
                ]);
                $this->model->atualizarStatusExemplar((int) $emprestimo['exemplar_id'], 'perdido');
            } else {
                $this->entregarAFila((int) $emprestimo['obra_id'], (int) $emprestimo['exemplar_id'], $config);
            }
            $this->model->auditar('emprestimo', $emprestimoId, 'devolver', $operadorId, ['status' => 'ativo'], [
                'status' => $status,
                'condicao' => $condicao,
            ]);

            return ['ok' => true, 'id' => $emprestimoId];
        });
    }

    public function renovar(int $emprestimoId, int $operadorId): array
    {
        return $this->transacao(function () use ($emprestimoId, $operadorId) {
            $resumo = $this->model->obterEmprestimo($emprestimoId, false);
            if ($resumo === null) {
                throw new BibliotecaOperacaoException('Empréstimo não encontrado.');
            }
            $this->model->obterExemplar((int) $resumo['exemplar_id'], true);
            $emprestimo = $this->model->obterEmprestimo($emprestimoId, true);
            if ($emprestimo === null || $emprestimo['status'] !== 'ativo') {
                throw new BibliotecaOperacaoException('Só um empréstimo ativo pode ser renovado.');
            }
            $this->exigirBiblioteca($emprestimo);
            $config = $this->model->config($this->bibliotecaId($emprestimo));
            $hoje = date('Y-m-d');
            $fila = $this->model->filaObra((int) $emprestimo['obra_id'], true);
            $reservaDeOutro = false;
            foreach ($fila as $reserva) {
                if ((int) $reserva['leitor_id'] !== (int) $emprestimo['leitor_id']) {
                    $reservaDeOutro = true;
                    break;
                }
            }
            $erro = BibliotecaRegras::podeRenovar(
                $this->model->contarRenovacoes($emprestimoId),
                (int) $config['limite_renovacoes'],
                $reservaDeOutro,
                BibliotecaRegras::estaAtrasado('ativo', (string) $emprestimo['previsto_para'], $hoje),
                (int) ($config['bloquear_atrasados'] ?? 0) === 1
            );
            if ($erro !== null) {
                throw new BibliotecaOperacaoException($erro);
            }
            $base = (string) $emprestimo['previsto_para'] < $hoje ? $hoje : (string) $emprestimo['previsto_para'];
            $novo = $this->vencimento(new \DateTimeImmutable($base), $config);
            $this->model->inserirRenovacao($emprestimoId, (string) $emprestimo['previsto_para'], $novo, $operadorId);
            $this->model->atualizarVencimento($emprestimoId, $novo);
            $this->model->auditar('emprestimo', $emprestimoId, 'renovar', $operadorId, [
                'previsto_para' => $emprestimo['previsto_para'],
            ], ['previsto_para' => $novo]);

            return ['ok' => true, 'previsto_para' => $novo];
        });
    }

    public function cancelarEmprestimo(int $emprestimoId, int $operadorId, string $motivo): array
    {
        return $this->transacao(function () use ($emprestimoId, $operadorId, $motivo) {
            if (mb_strlen(trim($motivo)) < 5) {
                throw new BibliotecaOperacaoException('Informe o motivo do cancelamento.');
            }
            $resumo = $this->model->obterEmprestimo($emprestimoId, false);
            if ($resumo === null) {
                throw new BibliotecaOperacaoException('Empréstimo não encontrado.');
            }
            $this->model->obterExemplar((int) $resumo['exemplar_id'], true);
            $emprestimo = $this->model->obterEmprestimo($emprestimoId, true);
            if ($emprestimo === null || !BibliotecaRegras::transicaoEmprestimo((string) $emprestimo['status'], 'cancelado')) {
                throw new BibliotecaOperacaoException('Este empréstimo não pode ser cancelado.');
            }
            $this->exigirBiblioteca($emprestimo);
            $this->model->encerrarEmprestimo($emprestimoId, 'cancelado', null, trim($motivo));
            $this->entregarAFila((int) $emprestimo['obra_id'], (int) $emprestimo['exemplar_id'], $this->model->config($this->bibliotecaId($emprestimo)));
            $this->model->auditar('emprestimo', $emprestimoId, 'cancelar', $operadorId, ['status' => 'ativo'], ['motivo' => trim($motivo)]);

            return ['ok' => true];
        });
    }

    public function reservar(int $obraId, int $leitorId, int $operadorId, bool $portal): array
    {
        $this->expirarReservas();

        return $this->transacao(function () use ($obraId, $leitorId, $operadorId, $portal) {
            $obra = $this->model->db()->fetch(
                'SELECT id, titulo, ativo FROM biblioteca_obras WHERE id = :id FOR UPDATE',
                ['id' => $obraId]
            );
            if (!is_array($obra) || (int) $obra['ativo'] !== 1) {
                throw new BibliotecaOperacaoException('Obra não encontrada.');
            }
            $bibliotecaId = $this->model->bibliotecaDaObra($obraId);
            if (!BibliotecaContexto::aceita($bibliotecaId)) {
                throw new BibliotecaOperacaoException('Esta obra pertence a outra biblioteca.');
            }
            $leitor = $this->model->obterLeitor($leitorId, true);
            if ($leitor === null || (int) $leitor['ativo'] !== 1) {
                throw new BibliotecaOperacaoException('Leitor inativo ou inexistente.');
            }
            $config = $this->model->config($bibliotecaId);
            if ($portal && !BibliotecaRegras::reservaHabilitada($config, (string) $leitor['tipo_referencia'])) {
                throw new BibliotecaOperacaoException('Reservas não estão habilitadas para este perfil.');
            }
            if ($this->model->reservaAtiva($obraId, $leitorId) !== null) {
                throw new BibliotecaOperacaoException('Você já tem uma reserva ativa desta obra.');
            }
            if ($portal) {
                $hoje = date('Y-m-d');
                $motivoBloqueio = BibliotecaRegras::motivoBloqueio(
                    (int) ($config['bloquear_atrasados'] ?? 0) === 1,
                    $this->model->temAtraso($leitorId, $hoje, $bibliotecaId),
                    $this->model->liberacaoVigente($leitorId, $bibliotecaId, $hoje),
                    $this->model->suspensaoAte($leitorId, $bibliotecaId, $hoje),
                    $hoje
                );
                if ($motivoBloqueio !== null) {
                    throw new BibliotecaOperacaoException(str_starts_with($motivoBloqueio, 'Suspenso') ? $motivoBloqueio : 'Reservas bloqueadas enquanto houver atraso.');
                }
                if ($this->model->pendenciasAbertas($leitorId, $bibliotecaId) > 0) {
                    throw new BibliotecaOperacaoException('Reservas bloqueadas enquanto houver pendência.');
                }
            }
            $exemplar = $this->model->exemplarDisponivelDaObra($obraId, true);
            $fila = $this->model->filaObra($obraId, true);
            $temAguardando = false;
            foreach ($fila as $reserva) {
                if ($reserva['status'] === 'aguardando') {
                    $temAguardando = true;
                    break;
                }
            }
            $status = 'aguardando';
            $exemplarId = null;
            $disponibilizado = null;
            $expira = null;
            if ($exemplar !== null && $temAguardando) {
                $this->entregarAFila($obraId, (int) $exemplar['id'], $config);
            } elseif ($exemplar !== null) {
                $status = 'disponibilizada';
                $exemplarId = (int) $exemplar['id'];
                $disponibilizado = date('Y-m-d H:i:s');
                $expira = $this->expiraRetirada($config);
                $this->model->atualizarStatusExemplar($exemplarId, 'reservado');
            }
            $id = $this->model->inserirReserva([
                'obra_id' => $obraId,
                'leitor_id' => $leitorId,
                'exemplar_id' => $exemplarId,
                'status' => $status,
                'disponibilizado_em' => $disponibilizado,
                'expira_em' => $expira,
                'operador_id' => $operadorId,
                'biblioteca_id' => $bibliotecaId,
            ]);
            $this->model->auditar('reserva', $id, 'reservar', $operadorId, null, [
                'obra_id' => $obraId,
                'leitor_id' => $leitorId,
                'status' => $status,
            ]);

            return ['ok' => true, 'id' => $id, 'status' => $status, 'expira_em' => $expira];
        });
    }

    public function cancelarReserva(int $reservaId, int $operadorId, ?int $somenteLeitorId = null): array
    {
        return $this->transacao(function () use ($reservaId, $operadorId, $somenteLeitorId) {
            $reserva = $this->model->obterReserva($reservaId, true);
            if ($reserva === null || !BibliotecaRegras::reservaAtiva((string) $reserva['status'])) {
                throw new BibliotecaOperacaoException('Esta reserva não está mais ativa.');
            }
            $bibliotecaReserva = (int) ($reserva['biblioteca_id'] ?? 0);
            if ($bibliotecaReserva <= 0) {
                $bibliotecaReserva = (int) ($this->model->bibliotecaDaObra((int) $reserva['obra_id']) ?? 0);
            }
            if (!BibliotecaContexto::aceita($bibliotecaReserva > 0 ? $bibliotecaReserva : null)) {
                throw new BibliotecaOperacaoException('Esta reserva pertence a outra biblioteca.');
            }
            if ($somenteLeitorId !== null && !BibliotecaRegras::mesmoLeitor((int) $reserva['leitor_id'], $somenteLeitorId)) {
                throw new BibliotecaOperacaoException('Você não pode cancelar a reserva de outro leitor.');
            }
            $exemplarId = (int) ($reserva['exemplar_id'] ?? 0);
            $this->model->atualizarReserva($reservaId, [
                'status' => 'cancelada',
                'exemplar_id' => $exemplarId > 0 ? $exemplarId : null,
                'disponibilizado_em' => $reserva['disponibilizado_em'],
                'expira_em' => $reserva['expira_em'],
                'atendido_em' => null,
            ]);
            if ($exemplarId > 0) {
                $exemplar = $this->model->obterExemplar($exemplarId, true);
                if ($exemplar !== null && $exemplar['status'] === 'reservado') {
                    $this->entregarAFila((int) $reserva['obra_id'], $exemplarId, $this->model->config($this->model->bibliotecaDaObra((int) $reserva['obra_id'])));
                }
            }
            $this->model->auditar('reserva', $reservaId, 'cancelar', $operadorId, ['status' => $reserva['status']], ['status' => 'cancelada']);

            return ['ok' => true];
        });
    }

    public function expirarReservas(): void
    {
        if (!$this->model->esquemaPronto()) {
            return;
        }
        $ids = $this->model->reservasExpiradas();
        foreach ($ids as $row) {
            $this->transacao(function () use ($row) {
                $reserva = $this->model->obterReserva((int) $row['id'], true);
                if ($reserva === null || $reserva['status'] !== 'disponibilizada' || (string) $reserva['expira_em'] >= date('Y-m-d H:i:s')) {
                    return ['ok' => true];
                }
                $this->model->atualizarReserva((int) $reserva['id'], [
                    'status' => 'expirada',
                    'exemplar_id' => $reserva['exemplar_id'],
                    'disponibilizado_em' => $reserva['disponibilizado_em'],
                    'expira_em' => $reserva['expira_em'],
                    'atendido_em' => null,
                ]);
                $exemplarId = (int) ($reserva['exemplar_id'] ?? 0);
                if ($exemplarId > 0) {
                    $exemplar = $this->model->obterExemplar($exemplarId, true);
                    if ($exemplar !== null && $exemplar['status'] === 'reservado') {
                        $this->entregarAFila((int) $reserva['obra_id'], $exemplarId, $this->model->config($this->model->bibliotecaDaObra((int) $reserva['obra_id'])));
                    }
                }
                $this->model->auditar('reserva', (int) $reserva['id'], 'expirar', null, ['status' => 'disponibilizada'], ['status' => 'expirada']);

                return ['ok' => true];
            });
        }
    }

    public function liberarBloqueio(int $leitorId, string $justificativa, string $modo, string $ate, int $operadorId): array
    {
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 5) {
            return ['ok' => false, 'erro' => 'A justificativa precisa de pelo menos 5 caracteres.'];
        }
        $bibliotecaId = BibliotecaContexto::id();
        if ($bibliotecaId === null || $bibliotecaId <= 0 || !$this->model->temTabela('biblioteca_liberacoes_bloqueio')) {
            return ['ok' => false, 'erro' => 'Atualize o banco e escolha a biblioteca para liberar o bloqueio.'];
        }
        $leitor = $this->model->obterLeitor($leitorId);
        if ($leitor === null) {
            return ['ok' => false, 'erro' => 'Leitor não encontrado.'];
        }
        $hoje = date('Y-m-d');
        if ($modo === 'hoje') {
            $ate = $hoje;
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) || $ate < $hoje) {
            return ['ok' => false, 'erro' => 'Informe uma data de validade a partir de hoje.'];
        }
        $this->model->inserirLiberacao((int) $bibliotecaId, $leitorId, $ate, $justificativa, $operadorId);
        $this->model->auditar('leitor', $leitorId, 'liberar_bloqueio', $operadorId, null, [
            'valida_ate' => $ate,
            'justificativa' => $justificativa,
        ]);

        return ['ok' => true];
    }

    public function regularizarPendencia(int $id, string $acao, string $motivo, int $operadorId, string $forma = ''): array
    {
        if (!in_array($acao, ['regularizada', 'isentada'], true)) {
            return ['ok' => false, 'erro' => 'Ação inválida.'];
        }
        if (mb_strlen(trim($motivo)) < 5) {
            return ['ok' => false, 'erro' => 'Informe o motivo da regularização.'];
        }
        $pendencia = $this->model->obterPendencia($id);
        if ($pendencia === null || $pendencia['status'] !== 'aberta') {
            return ['ok' => false, 'erro' => 'Pendência já regularizada.'];
        }
        $bibliotecaPendencia = (int) ($pendencia['biblioteca_id'] ?? 0);
        if (!BibliotecaContexto::aceita($bibliotecaPendencia > 0 ? $bibliotecaPendencia : null)) {
            return ['ok' => false, 'erro' => 'Esta pendência pertence a outra biblioteca.'];
        }
        $forma = $acao === 'isentada' ? 'isento' : $forma;
        if (!in_array($forma, ['dinheiro', 'pix', 'outro', 'isento'], true)) {
            $forma = 'outro';
        }
        $this->model->regularizarPendencia($id, $acao, $operadorId, trim($motivo), $forma);
        $this->model->auditar('pendencia', $id, $acao, $operadorId, ['status' => 'aberta', 'valor' => $pendencia['valor']], [
            'status' => $acao,
            'motivo' => trim($motivo),
        ]);

        return ['ok' => true];
    }

    private function entregarAFila(int $obraId, int $exemplarId, array $config): void
    {
        $fila = $this->model->filaObra($obraId, true);
        foreach ($fila as $reserva) {
            if ($reserva['status'] !== 'aguardando') {
                continue;
            }
            $this->model->atualizarReserva((int) $reserva['id'], [
                'status' => 'disponibilizada',
                'exemplar_id' => $exemplarId,
                'disponibilizado_em' => date('Y-m-d H:i:s'),
                'expira_em' => $this->expiraRetirada($config),
                'atendido_em' => null,
            ]);
            $this->model->atualizarStatusExemplar($exemplarId, 'reservado');

            return;
        }
        $this->model->atualizarStatusExemplar($exemplarId, 'disponivel');
    }

    private function validarLimites(array $leitor, array $config, string $hoje, ?int $bibliotecaId = null): void
    {
        $limite = BibliotecaRegras::limiteDoPerfil($config, (string) $leitor['tipo_referencia']);
        if (BibliotecaRegras::excedeLimite($this->model->contarEmprestimosAtivos((int) $leitor['id'], $bibliotecaId), $limite)) {
            throw new BibliotecaOperacaoException('O leitor atingiu o limite de empréstimos simultâneos.');
        }
        $motivo = BibliotecaRegras::motivoBloqueio(
            (int) ($config['bloquear_atrasados'] ?? 0) === 1,
            $this->model->temAtraso((int) $leitor['id'], $hoje, $bibliotecaId),
            $this->model->liberacaoVigente((int) $leitor['id'], $bibliotecaId, $hoje),
            $this->model->suspensaoAte((int) $leitor['id'], $bibliotecaId, $hoje),
            $hoje
        );
        if ($motivo !== null) {
            throw new BibliotecaOperacaoException($motivo);
        }
        if ($this->model->pendenciasAbertas((int) $leitor['id'], $bibliotecaId) > 0) {
            throw new BibliotecaOperacaoException('O leitor tem pendência em aberto.');
        }
    }

    private function bibliotecaId(array $row): ?int
    {
        $id = (int) ($row['biblioteca_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private function exigirBiblioteca(array $row): void
    {
        if (!BibliotecaContexto::aceita($this->bibliotecaId($row))) {
            throw new BibliotecaOperacaoException('Este registro pertence a outra biblioteca.');
        }
    }

    private function validarExcecao(bool $excecao, string $motivo): void
    {
        if ($excecao && mb_strlen(trim($motivo)) < 5) {
            throw new BibliotecaOperacaoException('A exceção precisa de um motivo.');
        }
    }

    private function normalizarPrevisto(?string $previstoPara, string $hoje, array $config): string
    {
        $candidato = trim((string) $previstoPara);
        if ($candidato !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidato)) {
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $candidato);
            if ($dt instanceof \DateTimeImmutable && $dt->format('Y-m-d') === $candidato && $candidato >= $hoje) {
                return $candidato;
            }
            throw new BibliotecaOperacaoException('A data de devolução precisa ser hoje ou uma data futura.');
        }

        return $this->vencimento(new \DateTimeImmutable($hoje), $config);
    }

    private function vencimento(\DateTimeImmutable $inicio, array $config): string
    {
        $semAula = [];
        if (($config['contagem_prazo'] ?? 'corridos') === 'uteis') {
            $fim = $inicio->modify('+400 days')->format('Y-m-d');
            $semAula = BibliotecaRegras::expandirIntervalos($this->model->feriados($inicio->format('Y-m-d'), $fim));
        }

        return BibliotecaRegras::calcularVencimento(
            $inicio,
            (int) ($config['prazo_dias'] ?? 14),
            (string) ($config['contagem_prazo'] ?? 'corridos'),
            $semAula
        )->format('Y-m-d');
    }

    private function expiraRetirada(array $config): string
    {
        $dias = max(1, (int) ($config['prazo_retirada_dias'] ?? 2));

        return (new \DateTimeImmutable('today'))->modify('+' . $dias . ' days')->format('Y-m-d') . ' 23:59:59';
    }

    private function transacao(callable $fn): array
    {
        $db = $this->model->db();
        $db->beginTransaction();
        try {
            $resultado = $fn();
            if ($db->inTransaction()) {
                $db->commit();
            }

            return $resultado;
        } catch (BibliotecaOperacaoException $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }

            return ['ok' => false, 'erro' => $e->getMessage()];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            if ($this->conflito($e)) {
                return ['ok' => false, 'erro' => 'Outra operação alterou este registro ao mesmo tempo. Tente de novo.'];
            }
            throw $e;
        }
    }

    private function conflito(\Throwable $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, '1062')
            || str_contains($msg, '1213')
            || str_contains($msg, 'Deadlock')
            || str_contains($msg, 'chave_emprestimo_ativo')
            || str_contains($msg, 'chave_reserva_ativa')
            || str_contains($msg, 'chave_exemplar_reservado');
    }
}
