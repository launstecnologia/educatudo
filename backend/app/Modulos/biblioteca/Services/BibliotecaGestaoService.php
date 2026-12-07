<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaGestaoService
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

    public function salvarConfig(array $post, int $operadorId): array
    {
        $bibliotecaId = BibliotecaContexto::id();
        if ($this->model->temEscopo() && ($bibliotecaId === null || $bibliotecaId <= 0)) {
            return ['ok' => false, 'erro' => 'Selecione a biblioteca antes de salvar as regras.'];
        }
        $antes = $this->model->config($bibliotecaId);
        $prazo = (int) ($post['prazo_dias'] ?? 14);
        $retirada = (int) ($post['prazo_retirada_dias'] ?? 2);
        $renovacoes = (int) ($post['limite_renovacoes'] ?? 2);
        if ($prazo < 1 || $prazo > 365 || $retirada < 1 || $retirada > 30 || $renovacoes < 0 || $renovacoes > 20) {
            return ['ok' => false, 'erro' => 'Revise os prazos e o limite de renovações.'];
        }
        $contagem = (string) ($post['contagem_prazo'] ?? 'corridos');
        if (!in_array($contagem, ['corridos', 'uteis'], true)) {
            $contagem = 'corridos';
        }
        $valor = str_replace(',', '.', trim((string) ($post['valor_multa_dia'] ?? '0')));
        if (!is_numeric($valor) || (float) $valor < 0) {
            return ['ok' => false, 'erro' => 'Valor da multa inválido.'];
        }
        $dados = [
            'prazo_dias' => $prazo,
            'limite_aluno' => $this->limite($post['limite_aluno'] ?? 3),
            'limite_professor' => $this->limite($post['limite_professor'] ?? 5),
            'limite_usuario' => $this->limite($post['limite_usuario'] ?? 3),
            'limite_renovacoes' => $renovacoes,
            'prazo_retirada_dias' => $retirada,
            'bloquear_atrasados' => !empty($post['bloquear_atrasados']) ? 1 : 0,
            'multas_ativas' => !empty($post['multas_ativas']) ? 1 : 0,
            'valor_multa_dia' => number_format((float) $valor, 2, '.', ''),
            'contagem_prazo' => $contagem,
            'reserva_aluno' => !empty($post['reserva_aluno']) ? 1 : 0,
            'reserva_professor' => !empty($post['reserva_professor']) ? 1 : 0,
            'reserva_usuario' => !empty($post['reserva_usuario']) ? 1 : 0,
            'danificado_empresta' => !empty($post['danificado_empresta']) ? 1 : 0,
        ];
        $carencia = max(0, min(60, (int) ($post['carencia_multa_dias'] ?? 0)));
        $suspensao = max(0, min(30, (int) ($post['suspensao_dias_por_atraso'] ?? 0)));
        $tetoBruto = str_replace(',', '.', trim((string) ($post['teto_multa'] ?? '')));
        $teto = $tetoBruto === '' ? null : number_format(max(0, (float) $tetoBruto), 2, '.', '');
        $this->model->salvarConfig($dados, $operadorId, $bibliotecaId);
        $this->model->salvarAjustesCirculacao($bibliotecaId, [
            'carencia_multa_dias' => $carencia,
            'teto_multa' => $teto,
            'suspensao_dias_por_atraso' => $suspensao,
        ]);
        $this->model->auditar('configuracao', ($bibliotecaId ?? 0) > 0 ? (int) $bibliotecaId : 1, 'atualizar', $operadorId, [
            'prazo_dias' => $antes['prazo_dias'] ?? null,
            'multas_ativas' => $antes['multas_ativas'] ?? null,
        ], $dados);

        return ['ok' => true];
    }

    public function abrirInventario(string $observacao, int $operadorId): array
    {
        if ($this->model->inventarioAberto() !== null) {
            return ['ok' => false, 'erro' => 'Já existe um inventário em aberto.'];
        }
        try {
            $id = $this->model->inserirInventario($operadorId, trim($observacao));
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '1062') || str_contains($msg, 'chave_inventario_aberto')) {
                return ['ok' => false, 'erro' => 'Já existe um inventário em aberto.'];
            }
            throw $e;
        }
        $this->model->auditar('inventario', $id, 'abrir', $operadorId, null, ['status' => 'aberta']);

        return ['ok' => true, 'id' => $id];
    }

    public function registrarItens(int $inventarioId, array $situacoes, array $locais, array $observacoes): array
    {
        $sessao = $this->model->obterInventario($inventarioId);
        if ($sessao === null || $sessao['status'] !== 'aberta') {
            return ['ok' => false, 'erro' => 'Inventário fechado.'];
        }
        $bibliotecaInventario = (int) ($sessao['biblioteca_id'] ?? 0);
        if (!BibliotecaContexto::aceita($bibliotecaInventario > 0 ? $bibliotecaInventario : null)) {
            return ['ok' => false, 'erro' => 'Este inventário pertence a outra biblioteca.'];
        }
        foreach ($situacoes as $exemplarId => $situacao) {
            $exemplarId = (int) $exemplarId;
            if ($exemplarId <= 0 || !in_array($situacao, ['conferido', 'nao_localizado', 'divergente'], true)) {
                continue;
            }
            $this->model->gravarItemInventario(
                $inventarioId,
                $exemplarId,
                $situacao,
                trim((string) ($locais[$exemplarId] ?? '')),
                trim((string) ($observacoes[$exemplarId] ?? ''))
            );
        }

        return ['ok' => true];
    }

    public function fecharInventario(int $id, int $operadorId): array
    {
        $sessao = $this->model->obterInventario($id);
        if ($sessao === null || $sessao['status'] !== 'aberta') {
            return ['ok' => false, 'erro' => 'Inventário já fechado.'];
        }
        $bibliotecaInventario = (int) ($sessao['biblioteca_id'] ?? 0);
        if (!BibliotecaContexto::aceita($bibliotecaInventario > 0 ? $bibliotecaInventario : null)) {
            return ['ok' => false, 'erro' => 'Este inventário pertence a outra biblioteca.'];
        }
        $this->model->fecharInventario($id);
        $this->model->auditar('inventario', $id, 'fechar', $operadorId, ['status' => 'aberta'], ['status' => 'fechada']);

        return ['ok' => true];
    }

    public function csvEmprestimos(array $filtros): string
    {
        $filtros['hoje'] = date('Y-m-d');
        $linhas = $this->model->listarEmprestimos($filtros, 5000, 0);
        $saida = fopen('php://temp', 'r+');
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, ['Empréstimo', 'Título', 'Tombo', 'Leitor', 'Tipo', 'Turma', 'Emprestado em', 'Previsto para', 'Devolvido em', 'Situação'], ';');
        foreach ($linhas as $linha) {
            $situacao = $linha['status'];
            if (BibliotecaRegras::estaAtrasado((string) $linha['status'], (string) $linha['previsto_para'], $filtros['hoje'])) {
                $situacao = 'atrasado';
            }
            fputcsv($saida, [
                $linha['id'],
                $linha['titulo'],
                $linha['tombo'],
                $linha['nome'],
                BibliotecaRegras::rotulo((string) $linha['tipo_referencia']),
                $linha['turma_nome'] ?? '',
                $linha['emprestado_em'],
                $linha['previsto_para'],
                $linha['devolvido_em'] ?? '',
                BibliotecaRegras::rotulo($situacao),
            ], ';');
        }
        rewind($saida);
        $csv = stream_get_contents($saida) ?: '';
        fclose($saida);

        return $csv;
    }

    private function limite($valor): int
    {
        $n = (int) $valor;
        if ($n < 0) {
            return 0;
        }
        if ($n > 100) {
            return 100;
        }

        return $n;
    }
}
