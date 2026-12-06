<?php

namespace App\Modulos\EducaConnect\Services;

use DomainException;
use PDO;

final class OrcamentoService
{
    public function __construct(private PDO $pdo)
    {
    }

    /** A mensagem e a reserva precisam pertencer à mesma transação. */
    public function reservar(int $mensagem, string $contato, string $categoria): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new \LogicException('A reserva exige transação.');
        }
        $limite = $this->pdo->query('SELECT teto,moeda FROM ec_orcamento WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        $tarifa = $this->pdo->prepare('SELECT t.id,t.preco FROM ec_tarifas t JOIN ec_contatos c ON c.mercado=t.mercado
            WHERE c.telefone=? AND t.categoria=? AND t.moeda=? AND t.vigencia<=UTC_DATE() ORDER BY t.vigencia DESC LIMIT 1');
        $tarifa->execute([$contato,$categoria,$limite['moeda']]);
        $valor = $tarifa->fetch(PDO::FETCH_ASSOC);
        if (!$valor) {
            throw new DomainException('Cadastre o mercado do contato e a tarifa vigente antes de enviar.');
        }
        $inserir = $this->pdo->prepare("INSERT INTO ec_reservas (mensagem_id,tarifa_id,competencia,estimado)
            SELECT ?,?,DATE_FORMAT(UTC_DATE(),'%Y-%m-01'),? FROM ec_orcamento o WHERE o.id=1 AND
            o.teto >= CAST(? AS DECIMAL(16,6)) + (SELECT COALESCE(SUM(COALESCE(conciliado,estimado)),0) FROM ec_reservas
            WHERE competencia=DATE_FORMAT(UTC_DATE(),'%Y-%m-01') AND estado<>'liberado')");
        $inserir->execute([$mensagem,$valor['id'],$valor['preco'],$valor['preco']]);
        if ($inserir->rowCount() !== 1) {
            throw new DomainException('O envio excede o orçamento mensal disponível.');
        }
    }

    public static function valorValido(string $valor): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,6})?$/D', $valor) === 1;
    }
}
