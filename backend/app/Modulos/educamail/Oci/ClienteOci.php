<?php

namespace App\Modulos\EducaMail\Oci;

/**
 * Base dos clientes OCI: assina, envia, repete com backoff+jitter só quando é seguro
 * (leitura ou criação com opc-retry-token) e converte erro HTTP em ErroOci sanitizado.
 */
abstract class ClienteOci
{
    /** @var callable(int):void */
    private $dormir;

    public function __construct(
        protected CredencialOci $credencial,
        protected ClienteHttp $http,
        protected int $timeout = 20,
        protected int $tentativas = 3,
        ?callable $dormir = null
    ) {
        $this->dormir = $dormir ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /**
     * @param array<string,scalar|null> $query
     * @param array<string,string> $headers
     */
    protected function requisitar(string $metodo, string $base, string $caminho, array $query = [], ?string $corpo = null, array $headers = [], bool $repetivel = true): RespostaHttp
    {
        $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
        $url = $base . $caminho . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $corpo ??= '';
        $assinador = new AssinadorOci($this->credencial);
        $ultimo = null;
        for ($tentativa = 1; $tentativa <= $this->tentativas; $tentativa++) {
            $finais = $assinador->assinar($metodo, $url, $headers + ['accept' => 'application/json'], $corpo);
            try {
                $resposta = $this->http->enviar($metodo, $url, $finais, $corpo, $this->timeout);
            } catch (ErroTransporteHttp $e) {
                if (!$repetivel || $tentativa === $this->tentativas) {
                    throw $e;
                }
                $ultimo = $e;
                ($this->dormir)(self::espera($tentativa));
                continue;
            }
            if ($resposta->status >= 200 && $resposta->status < 300) {
                return $resposta;
            }
            $erro = ErroOci::deResposta($resposta);
            if (!$repetivel || !$erro->transitorio() || $tentativa === $this->tentativas) {
                throw $erro;
            }
            $ultimo = $erro;
            $retry = (int) ($resposta->header('retry-after') ?? 0);
            ($this->dormir)($retry > 0 ? min($retry, 30) * 1000 : self::espera($tentativa));
        }
        throw $ultimo ?? new \RuntimeException('Falha sem resposta da OCI.');
    }

    public static function espera(int $tentativa): int
    {
        $base = (int) min(30000, 500 * (2 ** ($tentativa - 1)));
        return $base + random_int(0, (int) ($base / 2));
    }

    /** Percorre todas as páginas seguindo opc-next-page. */
    protected function paginar(string $base, string $caminho, array $query, int $limitePaginas = 50): array
    {
        $itens = [];
        $pagina = null;
        for ($i = 0; $i < $limitePaginas; $i++) {
            $resposta = $this->requisitar('GET', $base, $caminho, $query + ['page' => $pagina, 'limit' => 100]);
            $dados = $resposta->json();
            $lista = array_is_list($dados) ? $dados : ($dados['items'] ?? []);
            foreach ($lista as $item) {
                $itens[] = $item;
            }
            $pagina = $resposta->header('opc-next-page');
            if (!$pagina) {
                break;
            }
        }
        return $itens;
    }

    protected static function segmento(string $id): string
    {
        return rawurlencode($id);
    }
}
