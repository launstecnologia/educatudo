<?php

namespace App\Modulos\Cnab\Bb\Layout;

/**
 * Parser de retorno CNAB 240 (segmentos T/U).
 */
final class ParserCnab240Bb
{
    /**
     * @return array{
     *   ok:bool,banco:?string,convenio:?string,agencia:?string,conta:?string,
     *   itens:list<array<string,mixed>>,erros:list<string>
     * }
     */
    public function interpretar(string $conteudo): array
    {
        $erros = [];
        // Não usar trim() no arquivo: o trailer termina em brancos e perderia as posições finais.
        $conteudo = rtrim($conteudo, "\x1A"); // EOF de alguns sistemas Windows
        $linhas = preg_split("/\r\n|\n|\r/", $conteudo) ?: [];
        $linhas = array_values(array_filter($linhas, static fn($l) => trim($l) !== ''));
        if ($linhas === []) {
            return $this->falha(['Arquivo vazio.']);
        }

        $banco = null;
        $convenio = null;
        $agencia = null;
        $conta = null;
        $itens = [];
        $pendenteT = null;

        foreach ($linhas as $i => $linha) {
            $linha = rtrim($linha, "\r\n");
            if (strlen($linha) !== 240) {
                $erros[] = 'Linha ' . ($i + 1) . ' com ' . strlen($linha) . ' bytes (esperado 240).';
                continue;
            }
            $tipo = $linha[7] ?? '';
            if ($tipo === '0') {
                $banco = substr($linha, 0, 3);
                $convenio = trim(substr($linha, 32, 9));
                $agencia = trim(substr($linha, 52, 5));
                $conta = trim(substr($linha, 58, 12));
            }
            if ($tipo === '1') {
                $banco = $banco ?: substr($linha, 0, 3);
                $convenio = $convenio ?: trim(substr($linha, 33, 9));
            }
            if ($tipo === '3') {
                $seg = $linha[13] ?? '';
                if ($seg === 'T') {
                    if ($pendenteT !== null) {
                        $itens[] = $pendenteT;
                    }
                    $pendenteT = [
                        'lote' => (int) substr($linha, 3, 4),
                        'sequencial' => (int) substr($linha, 8, 5),
                        'nosso_numero' => trim(substr($linha, 37, 20)),
                        'seu_numero' => trim(substr($linha, 58, 15)),
                        'codigo_movimento' => trim(substr($linha, 15, 2)),
                        'valor_nominal' => $this->money(substr($linha, 81, 15)),
                        'valor_tarifa' => $this->money(substr($linha, 198, 15)),
                        'codigo_ocorrencia' => trim(substr($linha, 213, 10)),
                        'raw_t' => $linha,
                    ];
                } elseif ($seg === 'U' && $pendenteT !== null) {
                    $pendenteT['valor_pago'] = $this->money(substr($linha, 77, 15));
                    $pendenteT['valor_liquido'] = $this->money(substr($linha, 92, 15));
                    $pendenteT['valor_desconto'] = $this->money(substr($linha, 32, 15));
                    $pendenteT['valor_juros'] = $this->money(substr($linha, 17, 15));
                    $pendenteT['data_ocorrencia'] = $this->data(substr($linha, 137, 8));
                    $pendenteT['data_credito'] = $this->data(substr($linha, 145, 8));
                    $pendenteT['raw_u'] = $linha;
                    $itens[] = $pendenteT;
                    $pendenteT = null;
                }
            }
        }
        if ($pendenteT !== null) {
            $itens[] = $pendenteT;
        }

        if ($banco !== null && $banco !== '001') {
            $erros[] = 'Arquivo não é do Banco do Brasil (001).';
        }
        if ($erros !== [] && $itens === []) {
            return $this->falha($erros, $banco, $convenio);
        }

        foreach ($itens as &$item) {
            $nn = preg_replace('/\D+/', '', (string) ($item['nosso_numero'] ?? '')) ?? '';
            $mov = (string) ($item['codigo_movimento'] ?? '');
            $ocr = (string) ($item['codigo_ocorrencia'] ?? '');
            $data = (string) ($item['data_ocorrencia'] ?? '');
            $pago = (string) ($item['valor_pago'] ?? '0');
            $item['identidade_evento'] = hash('sha256', $banco . '|' . $nn . '|' . $mov . '|' . $ocr . '|' . $data . '|' . $pago);
            $item['tipo_evento'] = $this->mapearEvento($mov);
        }
        unset($item);

        return [
            'ok' => $erros === [],
            'banco' => $banco,
            'convenio' => $convenio,
            'agencia' => $agencia,
            'conta' => $conta,
            'itens' => $itens,
            'erros' => $erros,
        ];
    }

    private function mapearEvento(string $movimento): string
    {
        // Códigos de movimento do retorno (FEBRABAN CNAB 240, nota C044).
        return match ($movimento) {
            '02' => 'registro_aceito', // Entrada confirmada
            '03' => 'registro_rejeitado', // Entrada rejeitada (antes era tratada como aceita)
            '06', '17' => 'liquidacao', // Liquidação / liquidação após baixa
            '09', '25' => 'baixa', // Baixa / protestado e baixado
            '28' => 'tarifa', // Débito de tarifas/custas
            // Confirmações de instrução: não mudam o título, só ficam no histórico.
            '07', '08', '11', '12', '13', '14', '19', '20', '23', '24', '27' => 'alteracao',
            // 26 (instrução rejeitada), 30 (alteração rejeitada), 15 (franco de pagamento) e demais: revisão manual.
            default => 'desconhecido',
        };
    }

    private function money(string $raw): string
    {
        $n = (int) ltrim($raw, '0');
        if ($raw === '' || preg_match('/^0+$/', $raw)) {
            return '0.00';
        }
        return number_format(((int) $raw) / 100, 2, '.', '');
    }

    private function data(string $dma): ?string
    {
        if (!preg_match('/^\d{8}$/', $dma) || $dma === '00000000') {
            return null;
        }
        return substr($dma, 4, 4) . '-' . substr($dma, 2, 2) . '-' . substr($dma, 0, 2);
    }

    /** @param list<string> $erros */
    private function falha(array $erros, ?string $banco = null, ?string $convenio = null): array
    {
        return [
            'ok' => false,
            'banco' => $banco,
            'convenio' => $convenio,
            'agencia' => null,
            'conta' => null,
            'itens' => [],
            'erros' => $erros,
        ];
    }
}
