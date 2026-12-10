<?php

namespace App\Modulos\Bancario\Repositorios;

use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\TravaTitulo;

final class NucleoMemoria implements NucleoBancarioInterface
{
    /** @var array<int,array<string,mixed>> */
    public array $operacoes = [];

    /** @var array<int,array<string,mixed>> */
    public array $titulos = [];

    /** @var array<string,array<string,mixed>> */
    public array $webhooks = [];

    /** @var list<array<string,mixed>> */
    public array $conciliacoes = [];

    /** @var list<array<string,mixed>> */
    public array $transacoes = [];

    /** @var list<array<string,mixed>> */
    public array $eventosTitulo = [];

    private int $seqOperacao = 1;
    private int $seqTitulo = 1;

    public function operacao(int $integracaoId, string $ambiente, string $origemTipo, int $origemId, int $versao, string $operacao): ?array
    {
        foreach ($this->operacoes as $row) {
            if ((int) $row['integracao_id'] === $integracaoId
                && $row['ambiente'] === $ambiente
                && $row['origem_tipo'] === $origemTipo
                && (int) $row['origem_id'] === $origemId
                && (int) $row['versao'] === $versao
                && $row['operacao'] === $operacao) {
                return $row;
            }
        }
        return null;
    }

    public function reservarOperacao(array $dados): array
    {
        $existente = $this->operacao(
            (int) $dados['integracao_id'],
            (string) $dados['ambiente'],
            (string) $dados['origem_tipo'],
            (int) $dados['origem_id'],
            (int) $dados['versao'],
            (string) $dados['operacao']
        );
        if ($existente !== null) {
            return $existente;
        }
        $id = $this->seqOperacao++;
        $dados['id'] = $id;
        $dados['status'] = $dados['status'] ?? 'reservada';
        $this->operacoes[$id] = $dados;
        return $dados;
    }

    public function atualizarOperacao(int $id, array $campos): void
    {
        $this->operacoes[$id] = array_merge($this->operacoes[$id], $campos);
    }

    /** @var array<string,array{canal:string,id:int,nosso_numero:?string}> Boletos de outro canal (teste). */
    public array $boletosForaDaApi = [];

    public function boletoAtivoForaDaApi(string $origemTipo, int $origemId): ?array
    {
        return $this->boletosForaDaApi[$origemTipo . '|' . $origemId] ?? null;
    }

    public function tituloAtivo(string $origemTipo, int $origemId, string $ambiente): ?array
    {
        foreach ($this->titulos as $titulo) {
            $trava = TravaTitulo::calcular($origemTipo, $origemId, $ambiente, (string) $titulo['status']);
            if ($trava !== null
                && $titulo['origem_tipo'] === $origemTipo
                && (int) $titulo['origem_id'] === $origemId
                && $titulo['ambiente'] === $ambiente) {
                return $titulo;
            }
        }
        return null;
    }

    public function inserirTitulo(array $dados): int
    {
        $trava = TravaTitulo::calcular(
            (string) $dados['origem_tipo'],
            (int) $dados['origem_id'],
            (string) $dados['ambiente'],
            (string) $dados['status']
        );
        if ($trava !== null) {
            foreach ($this->titulos as $titulo) {
                $outra = TravaTitulo::calcular(
                    (string) $titulo['origem_tipo'],
                    (int) $titulo['origem_id'],
                    (string) $titulo['ambiente'],
                    (string) $titulo['status']
                );
                if ($outra === $trava) {
                    throw new BancarioException('titulo_ativo_duplicado', 'Já existe título ativo para esta origem e ambiente.');
                }
            }
        }
        $id = $this->seqTitulo++;
        $dados['id'] = $id;
        $this->titulos[$id] = $dados;
        return $id;
    }

    public function atualizarTitulo(int $id, array $campos): void
    {
        $atual = array_merge($this->titulos[$id], $campos);
        $trava = TravaTitulo::calcular(
            (string) $atual['origem_tipo'],
            (int) $atual['origem_id'],
            (string) $atual['ambiente'],
            (string) $atual['status']
        );
        if ($trava !== null) {
            foreach ($this->titulos as $outroId => $titulo) {
                if ($outroId === $id) {
                    continue;
                }
                $outra = TravaTitulo::calcular(
                    (string) $titulo['origem_tipo'],
                    (int) $titulo['origem_id'],
                    (string) $titulo['ambiente'],
                    (string) $titulo['status']
                );
                if ($outra === $trava) {
                    throw new BancarioException('titulo_ativo_duplicado', 'Já existe título ativo para esta origem e ambiente.');
                }
            }
        }
        $this->titulos[$id] = $atual;
    }

    public function titulo(int $id): ?array
    {
        return $this->titulos[$id] ?? null;
    }

    public function titulosPorNossoNumero(int $integracaoId, string $ambiente, string $nossoNumero): array
    {
        $achados = [];
        foreach ($this->titulos as $titulo) {
            if ((int) $titulo['integracao_id'] === $integracaoId
                && (string) $titulo['ambiente'] === $ambiente
                && (string) ($titulo['nosso_numero'] ?? '') === $nossoNumero) {
                $achados[] = $titulo;
            }
        }
        return $achados;
    }

    public function registrarEventoWebhook(array $dados): bool
    {
        $chave = $dados['integracao_id'] . '|' . $dados['ambiente'] . '|' . $dados['chave_dedup'];
        if (isset($this->webhooks[$chave])) {
            return false;
        }
        $this->webhooks[$chave] = $dados;
        return true;
    }

    public function registrarConciliacao(array $dados): int
    {
        $this->conciliacoes[] = $dados;
        return count($this->conciliacoes);
    }

    public function registrarTransacao(array $dados): int
    {
        foreach ($this->transacoes as $transacao) {
            if ((int) $transacao['integracao_id'] === (int) $dados['integracao_id']
                && $transacao['ambiente'] === $dados['ambiente']
                && $transacao['id_transacao_externa'] === $dados['id_transacao_externa']) {
                throw new BancarioException('transacao_duplicada', 'Transação externa já registrada.');
            }
        }
        $this->transacoes[] = $dados;
        return count($this->transacoes);
    }

    public function registrarEventoTitulo(array $dados): void
    {
        $this->eventosTitulo[] = $dados;
    }
}
