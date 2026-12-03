<?php

namespace App\Modulos\EducaShop\Services;

use App\Core\Database;

class EducaShopEstoqueService
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public static function disponivel(array $produto): int
    {
        if (empty($produto['controla_estoque'])) {
            return PHP_INT_MAX;
        }
        $fisico = max(0, (int) ($produto['estoque_fisico'] ?? 0));
        $reservado = max(0, (int) ($produto['estoque_reservado'] ?? 0));
        return max(0, $fisico - $reservado);
    }

    /**
     * @return array{success:bool,error?:string,produto?:array}
     */
    public function ajustar(int $produtoId, int $novoFisico, string $motivo, string $usuarioTipo, int $usuarioId): array
    {
        if ($novoFisico < 0) {
            return ['success' => false, 'error' => 'Estoque físico não pode ser negativo.'];
        }
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM educashop_produtos WHERE id = ? FOR UPDATE');
            $st->execute([$produtoId]);
            $produto = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$produto) {
                $pdo->rollBack();
                return ['success' => false, 'error' => 'Produto não encontrado.'];
            }
            $reservado = (int) $produto['estoque_reservado'];
            if ($novoFisico < $reservado) {
                $pdo->rollBack();
                return ['success' => false, 'error' => 'Estoque físico não pode ser menor que o reservado (' . $reservado . ').'];
            }
            $delta = $novoFisico - (int) $produto['estoque_fisico'];
            $tipo = $delta >= 0 ? 'entrada' : 'saida';
            if ($delta === 0) {
                $tipo = 'ajuste';
            }
            $pdo->prepare(
                'UPDATE educashop_produtos SET estoque_fisico = ?, updated_at = NOW() WHERE id = ?'
            )->execute([$novoFisico, $produtoId]);
            $this->registrarMovimento($pdo, $produtoId, $tipo, abs($delta) ?: 0, $novoFisico, $reservado, null, $motivo, $usuarioTipo, $usuarioId);
            $pdo->commit();
            $produto['estoque_fisico'] = $novoFisico;
            return ['success' => true, 'produto' => $produto];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['success' => false, 'error' => 'Falha ao ajustar estoque.'];
        }
    }

    /**
     * Reserva quantidade (deve rodar dentro de transação externa com produto já locked).
     * @param \PDO $pdo
     */
    public function reservar(\PDO $pdo, array $produto, int $quantidade, int $pedidoId): void
    {
        if (empty($produto['controla_estoque'])) {
            return;
        }
        $q = max(0, $quantidade);
        if ($q <= 0) {
            return;
        }
        $fisico = (int) $produto['estoque_fisico'];
        $reservado = (int) $produto['estoque_reservado'];
        $disp = $fisico - $reservado;
        if ($q > $disp) {
            throw new \RuntimeException('Estoque insuficiente para ' . ($produto['nome'] ?? 'produto') . '.');
        }
        $novoReservado = $reservado + $q;
        $pdo->prepare(
            'UPDATE educashop_produtos SET estoque_reservado = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$novoReservado, (int) $produto['id']]);
        $this->registrarMovimento(
            $pdo,
            (int) $produto['id'],
            'reserva',
            $q,
            $fisico,
            $novoReservado,
            $pedidoId,
            'Reserva checkout',
            null,
            null
        );
    }

    public function liberarReserva(\PDO $pdo, int $produtoId, int $quantidade, int $pedidoId): void
    {
        $q = max(0, $quantidade);
        if ($q <= 0) {
            return;
        }
        $st = $pdo->prepare('SELECT * FROM educashop_produtos WHERE id = ? FOR UPDATE');
        $st->execute([$produtoId]);
        $produto = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$produto || empty($produto['controla_estoque'])) {
            return;
        }
        $fisico = (int) $produto['estoque_fisico'];
        $reservado = max(0, (int) $produto['estoque_reservado'] - $q);
        $pdo->prepare(
            'UPDATE educashop_produtos SET estoque_reservado = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$reservado, $produtoId]);
        $this->registrarMovimento($pdo, $produtoId, 'libera_reserva', $q, $fisico, $reservado, $pedidoId, 'Libera reserva', null, null);
    }

    public function baixarVenda(\PDO $pdo, int $produtoId, int $quantidade, int $pedidoId): void
    {
        $q = max(0, $quantidade);
        if ($q <= 0) {
            return;
        }
        $st = $pdo->prepare('SELECT * FROM educashop_produtos WHERE id = ? FOR UPDATE');
        $st->execute([$produtoId]);
        $produto = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$produto || empty($produto['controla_estoque'])) {
            return;
        }
        $fisico = max(0, (int) $produto['estoque_fisico'] - $q);
        $reservado = max(0, (int) $produto['estoque_reservado'] - $q);
        $pdo->prepare(
            'UPDATE educashop_produtos SET estoque_fisico = ?, estoque_reservado = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$fisico, $reservado, $produtoId]);
        $this->registrarMovimento($pdo, $produtoId, 'baixa_venda', $q, $fisico, $reservado, $pedidoId, 'Baixa pagamento', null, null);
    }

    private function registrarMovimento(
        \PDO $pdo,
        int $produtoId,
        string $tipo,
        int $quantidade,
        int $fisicoApos,
        int $reservadoApos,
        ?int $pedidoId,
        ?string $motivo,
        ?string $usuarioTipo,
        ?int $usuarioId
    ): void {
        $pdo->prepare(
            'INSERT INTO educashop_estoque_movimentos
                (produto_id, tipo, quantidade, saldo_fisico_apos, saldo_reservado_apos, pedido_id, motivo, usuario_tipo, usuario_id)
             VALUES (?,?,?,?,?,?,?,?,?)'
        )->execute([
            $produtoId,
            $tipo,
            $quantidade,
            $fisicoApos,
            $reservadoApos,
            $pedidoId,
            $motivo,
            $usuarioTipo,
            $usuarioId,
        ]);
    }
}
