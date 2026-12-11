<?php

namespace App\Modulos\Bancario\Repositorios;

use App\Modulos\Financeiro\Services\BoletoAtivoParcela;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\TravaTitulo;

/**
 * Persistência do título no banco da escola. Não grava financeiro.
 */
final class NucleoPdo implements NucleoBancarioInterface
{
    /** @var list<string> */
    private const STATUS_TITULO = [
        'pendente', 'processando', 'emitido', 'vencido', 'parcialmente_pago', 'pago', 'liquidado',
        'cancelamento_solicitado', 'desconhecido', 'cancelado', 'expirado', 'falhou',
    ];

    /** @var list<string> */
    private const STATUS_OPERACAO = ['reservada', 'enviada', 'desconhecido', 'concluida', 'falha', 'falha_configuracao'];

    /** @var list<string> */
    private const CAMPOS_TITULO = [
        'status', 'id_externo', 'nosso_numero', 'seu_numero', 'linha_digitavel', 'codigo_barras',
        'pix_copia_cola', 'status_provedor', 'valor_pago',
    ];

    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function operacao(int $integracaoId, string $ambiente, string $origemTipo, int $origemId, int $versao, string $operacao): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, origem_tipo, origem_id, versao, operacao, chave_idempotencia, status, titulo_id
             FROM bancario_operacoes
             WHERE integracao_id = :integracao AND ambiente = :ambiente AND origem_tipo = :origem
               AND origem_id = :origem_id AND versao = :versao AND operacao = :operacao'
        );
        $st->execute([
            'integracao' => $integracaoId,
            'ambiente' => $ambiente,
            'origem' => $origemTipo,
            'origem_id' => $origemId,
            'versao' => $versao,
            'operacao' => $operacao,
        ]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function reservarOperacao(array $dados): array
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_operacoes
                (integracao_id, ambiente, origem_tipo, origem_id, versao, operacao, chave_idempotencia, status, titulo_id)
             VALUES
                (:integracao, :ambiente, :origem, :origem_id, :versao, :operacao, :chave, :status, :titulo)'
        );
        try {
            $st->execute([
                'integracao' => (int) $dados['integracao_id'],
                'ambiente' => (string) $dados['ambiente'],
                'origem' => (string) $dados['origem_tipo'],
                'origem_id' => (int) $dados['origem_id'],
                'versao' => (int) $dados['versao'],
                'operacao' => (string) $dados['operacao'],
                'chave' => (string) $dados['chave_idempotencia'],
                'status' => (string) ($dados['status'] ?? 'reservada'),
                'titulo' => $dados['titulo_id'] ?? null,
            ]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
        }
        $row = $this->operacao(
            (int) $dados['integracao_id'],
            (string) $dados['ambiente'],
            (string) $dados['origem_tipo'],
            (int) $dados['origem_id'],
            (int) $dados['versao'],
            (string) $dados['operacao']
        );
        if ($row === null) {
            throw new BancarioException('operacao_em_andamento', 'Não foi possível reservar a operação.');
        }
        return $row;
    }

    public function atualizarOperacao(int $id, array $campos): void
    {
        $sets = [];
        $params = ['id' => $id];
        if (array_key_exists('titulo_id', $campos)) {
            $sets[] = 'titulo_id = :titulo_id';
            $params['titulo_id'] = $campos['titulo_id'] === null ? null : (int) $campos['titulo_id'];
        }
        if (isset($campos['status'])) {
            $status = (string) $campos['status'];
            if (!in_array($status, self::STATUS_OPERACAO, true)) {
                throw new BancarioException('evento_invalido', 'Status de operação fora da lista.');
            }
            $sets[] = 'status = :status';
            $params['status'] = $status;
        }
        if ($sets === []) {
            return;
        }
        $st = $this->pdo->prepare('UPDATE bancario_operacoes SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $st->execute($params);
    }

    public function tituloAtivo(string $origemTipo, int $origemId, string $ambiente): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, status, nosso_numero, valor_original
             FROM bancario_titulos
             WHERE origem_tipo = :origem AND origem_id = :origem_id AND ambiente = :ambiente
               AND status IN (' . $this->marcadores(TravaTitulo::ATIVOS) . ')
             LIMIT 1'
        );
        $params = ['origem' => $origemTipo, 'origem_id' => $origemId, 'ambiente' => $ambiente];
        foreach (TravaTitulo::ATIVOS as $i => $status) {
            $params['s' . $i] = $status;
        }
        $st->execute($params);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function boletoAtivoForaDaApi(string $origemTipo, int $origemId): ?array
    {
        if ($origemTipo !== 'parcela') {
            return null;
        }
        return (new BoletoAtivoParcela($this->pdo))->existente($origemId, 'api');
    }

    public function inserirTitulo(array $dados): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO bancario_titulos
                (integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, id_externo, nosso_numero, seu_numero,
                 valor_original, valor_desconto, valor_multa, valor_juros, data_vencimento, status, snapshot_regras)
             VALUES
                (:integracao, :ambiente, :origem, :origem_id, :versao, :metodo, :id_externo, :nosso, :seu,
                 :original, :desconto, :multa, :juros, :vencimento, :status, :snapshot)'
        );
        try {
            $st->execute([
                'integracao' => (int) $dados['integracao_id'],
                'ambiente' => (string) $dados['ambiente'],
                'origem' => (string) $dados['origem_tipo'],
                'origem_id' => (int) $dados['origem_id'],
                'versao' => (int) $dados['versao'],
                'metodo' => (string) $dados['metodo'],
                'id_externo' => $this->nulo($dados['id_externo'] ?? null),
                'nosso' => $this->nulo($dados['nosso_numero'] ?? null),
                'seu' => $this->nulo($dados['seu_numero'] ?? null),
                'original' => (string) $dados['valor_original'],
                'desconto' => (string) $dados['valor_desconto'],
                'multa' => (string) $dados['valor_multa'],
                'juros' => (string) $dados['valor_juros'],
                'vencimento' => (string) $dados['data_vencimento'],
                'status' => (string) $dados['status'],
                'snapshot' => $this->nulo($dados['snapshot_regras'] ?? null),
            ]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new BancarioException('titulo_ativo_duplicado', 'Já existe título ativo para esta referência no sandbox.');
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function atualizarTitulo(int $id, array $campos): void
    {
        $sets = [];
        $params = ['id' => $id];
        foreach (self::CAMPOS_TITULO as $campo) {
            if (!array_key_exists($campo, $campos)) {
                continue;
            }
            if ($campo === 'status' && !in_array((string) $campos[$campo], self::STATUS_TITULO, true)) {
                throw new BancarioException('evento_invalido', 'Status de título fora da lista.');
            }
            $sets[] = $campo . ' = :' . $campo;
            if ($campo === 'status_provedor') {
                $params[$campo] = $this->cortar($this->nulo($campos[$campo]), 40);
            } elseif ($campo === 'id_externo') {
                $params[$campo] = $this->cortar($this->nulo($campos[$campo]), 64);
            } elseif ($campo === 'nosso_numero' || $campo === 'seu_numero') {
                $params[$campo] = $this->cortar($this->nulo($campos[$campo]), 30);
            } elseif ($campo === 'linha_digitavel') {
                $params[$campo] = $this->cortar($this->nulo($campos[$campo]), 60);
            } elseif ($campo === 'codigo_barras') {
                $params[$campo] = $this->cortar($this->nulo($campos[$campo]), 54);
            } else {
                $params[$campo] = $this->nulo($campos[$campo]);
            }
        }
        if (isset($campos['status']) && $campos['status'] === 'emitido') {
            $sets[] = 'emitido_em = COALESCE(emitido_em, NOW())';
        }
        if ($sets === []) {
            return;
        }
        $st = $this->pdo->prepare('UPDATE bancario_titulos SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $st->execute($params);
    }

    public function titulo(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, status, nosso_numero,
                    valor_original, valor_desconto, valor_multa, valor_juros, data_vencimento,
                    linha_digitavel, codigo_barras, pix_copia_cola, status_provedor, valor_pago, pago_em
             FROM bancario_titulos WHERE id = :id'
        );
        $st->bindValue(':id', $id, \PDO::PARAM_INT);
        $st->execute();
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function titulosPorNossoNumero(int $integracaoId, string $ambiente, string $nossoNumero): array
    {
        $st = $this->pdo->prepare(
            'SELECT id, integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, status, nosso_numero, valor_original
             FROM bancario_titulos
             WHERE integracao_id = :integracao AND ambiente = :ambiente AND nosso_numero = :nosso'
        );
        $st->execute([
            'integracao' => $integracaoId,
            'ambiente' => $ambiente,
            'nosso' => $nossoNumero,
        ]);
        return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function registrarEventoWebhook(array $dados): bool
    {
        throw new BancarioException('operacao_nao_suportada', 'Emissão de sandbox não grava webhook.');
    }

    public function registrarConciliacao(array $dados): int
    {
        throw new BancarioException('operacao_nao_suportada', 'Emissão de sandbox não grava conciliação.');
    }

    public function registrarTransacao(array $dados): int
    {
        throw new BancarioException('operacao_nao_suportada', 'Emissão de sandbox não grava transação.');
    }

    public function registrarEventoTitulo(array $dados): void
    {
        throw new BancarioException('operacao_nao_suportada', 'Emissão de sandbox não grava evento de título.');
    }

    /** @param list<string> $valores */
    private function marcadores(array $valores): string
    {
        $nomes = [];
        foreach ($valores as $i => $valor) {
            $nomes[] = ':s' . $i;
            unset($valor);
        }
        return implode(', ', $nomes);
    }

    private function nulo(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $texto = (string) $valor;
        return $texto === '' ? null : $texto;
    }

    private function cortar(?string $valor, int $limite): ?string
    {
        if ($valor === null || strlen($valor) <= $limite) {
            return $valor;
        }
        return substr($valor, 0, $limite);
    }
}
