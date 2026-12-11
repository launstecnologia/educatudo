<?php

namespace App\Modulos\Financeiro\Services;

/**
 * O nosso número identifica o boleto dentro do convênio no BB. CNAB e API usam o mesmo convênio,
 * então um número já usado em um canal não pode sair no outro.
 *
 * - CNAB guarda a sequência de 10 dígitos por carteira (cnab_titulos.nosso_numero).
 * - API guarda o numeroTituloCliente de 20 dígitos: "000" + convênio (7) + sequência (10).
 * Só a API em produção conta: o teste no sandbox usa o convênio de teste do BB.
 */
final class NossoNumeroConvenio
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** Canal que já usa a sequência neste convênio ("cnab" ou "api"), ou null se está livre. */
    public function emUso(string $convenio, int $sequencia, ?string $ignorarCanal = null): ?string
    {
        $convenio = ltrim(preg_replace('/\D+/', '', $convenio) ?? '', '0');
        if ($convenio === '' || $sequencia < 1) {
            return null;
        }
        $seq10 = str_pad((string) $sequencia, 10, '0', STR_PAD_LEFT);

        if ($ignorarCanal !== 'cnab' && $this->tabela('cnab_titulos') && $this->tabela('cnab_carteiras')) {
            $carteiras = [];
            foreach ($this->todas('SELECT id, convenio FROM cnab_carteiras') as $c) {
                if (ltrim(preg_replace('/\D+/', '', (string) $c['convenio']) ?? '', '0') === $convenio) {
                    $carteiras[] = (int) $c['id'];
                }
            }
            if ($carteiras !== []) {
                $marcas = implode(',', array_fill(0, count($carteiras), '?'));
                if ($this->todas("SELECT id FROM cnab_titulos WHERE carteira_id IN ($marcas) AND nosso_numero = ? LIMIT 1", array_merge($carteiras, [$seq10])) !== []) {
                    return 'cnab';
                }
            }
        }

        if ($ignorarCanal !== 'api' && $this->tabela('bancario_titulos') && strlen($convenio) <= 7) {
            $numero = '000' . str_pad($convenio, 7, '0', STR_PAD_LEFT) . $seq10;
            if ($this->todas("SELECT id FROM bancario_titulos WHERE ambiente = 'producao' AND nosso_numero = ? LIMIT 1", [$numero]) !== []) {
                return 'api';
            }
        }
        return null;
    }

    /**
     * Reserva números pela sequência do canal até achar um que o outro canal não usou.
     * @param callable():int $reservar
     */
    public function proximoLivre(string $convenio, string $canal, callable $reservar, int $limite = 1000): int
    {
        for ($i = 0; $i < $limite; $i++) {
            $numero = $reservar();
            if ($this->emUso($convenio, $numero, $canal) === null) {
                return $numero;
            }
        }
        throw new \RuntimeException('Não há nosso número livre na sequência: confira a faixa usada pelo outro canal neste convênio.');
    }

    /** @param list<mixed> $params @return list<array<string,mixed>> */
    private function todas(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function tabela(string $nome): bool
    {
        try {
            return $this->pdo->query('SELECT 1 FROM ' . $nome . ' LIMIT 1') !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
