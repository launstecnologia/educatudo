<?php

namespace App\Modulos\Financeiro\Services;

/**
 * Validação do que cada aba de Financeiro > Configurações pode gravar.
 * Sem acesso a banco: recebe o que veio do formulário e devolve valores limpos + erros.
 */
final class ConfiguracaoFinanceiraService
{
    public const ABAS = ['juros', 'multa', 'descontos', 'mensagens', 'regua', 'geral'];

    /**
     * Valida os campos numéricos/texto das abas simples (juros, multa, descontos, geral).
     *
     * @param array<string,mixed> $post
     * @return array{campos:array<string,mixed>,erros:list<string>}
     */
    public static function validarAba(string $aba, array $post): array
    {
        $campos = [];
        $erros = [];

        switch ($aba) {
            case 'juros':
                $campos['juros_mensal'] = self::decimal($post, 'juros_mensal', 'Juros mensal', 0.0, 100.0, $erros);
                break;
            case 'multa':
                $campos['multa_atraso'] = self::decimal($post, 'multa_atraso', 'Multa por atraso', 0.0, 100.0, $erros);
                break;
            case 'descontos':
                $campos['desconto_pontualidade_pct'] = self::decimal($post, 'desconto_pontualidade_pct', 'Desconto por pontualidade', 0.0, 100.0, $erros);
                $campos['desconto_pontualidade_dia'] = self::inteiro($post, 'desconto_pontualidade_dia', 'Dia limite do desconto', 1, 31, $erros);
                break;
            case 'geral':
                $campos['dia_vencimento_padrao'] = self::inteiro($post, 'dia_vencimento_padrao', 'Dia de vencimento padrão', 1, 31, $erros);
                $campos['dias_carencia'] = self::inteiro($post, 'dias_carencia', 'Dias de carência', 0, 30, $erros);
                $campos['gerar_debito_auto'] = !empty($post['gerar_debito_auto']) ? 1 : 0;

                $email = trim((string) ($post['email_remetente'] ?? ''));
                if ($email !== '' && (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                    $erros[] = 'E-mail remetente inválido.';
                }
                $campos['email_remetente'] = $email;

                $nome = trim(strip_tags((string) ($post['nome_escola_boleto'] ?? '')));
                if (mb_strlen($nome) > 200) {
                    $erros[] = 'O nome da escola no boleto pode ter no máximo 200 caracteres.';
                }
                $campos['nome_escola_boleto'] = $nome;
                break;
            default:
                $erros[] = 'Aba inválida.';
        }

        return ['campos' => $campos, 'erros' => $erros];
    }

    /**
     * Valida as etapas da régua (lembrete, boleto e cobrança) enviadas pelo formulário.
     *
     * @param mixed $bruto  $_POST['etapas'] (lista de linhas)
     * @return array{etapas:list<array<string,mixed>>,erros:list<string>}
     */
    public static function validarEtapas(mixed $bruto): array
    {
        $tipos = MensagemCobrancaService::tipos();
        $linhas = is_array($bruto) ? array_values($bruto) : [];
        $etapas = [];
        $erros = [];
        $vistos = [];

        if (count($linhas) > 40) {
            return ['etapas' => [], 'erros' => ['Máximo de 40 etapas na régua.']];
        }

        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $tipo = (string) ($linha['tipo'] ?? '');
            if (!isset($tipos[$tipo])) {
                $erros[] = 'Tipo de etapa inválido.';
                continue;
            }
            $rotulo = $tipos[$tipo]['rotulo'];
            $diasBruto = trim((string) ($linha['dias'] ?? ''));
            if ($diasBruto === '' || !ctype_digit($diasBruto)) {
                $erros[] = "{$rotulo}: informe a quantidade de dias.";
                continue;
            }
            $dias = (int) $diasBruto;
            if ($dias < $tipos[$tipo]['dias_min'] || $dias > $tipos[$tipo]['dias_max']) {
                $erros[] = "{$rotulo}: os dias devem ficar entre {$tipos[$tipo]['dias_min']} e {$tipos[$tipo]['dias_max']}.";
                continue;
            }
            $chave = $tipo . ':' . $dias;
            if (isset($vistos[$chave])) {
                $erros[] = "{$rotulo}: já existe uma etapa com {$dias} dia(s).";
                continue;
            }
            $vistos[$chave] = true;

            $usaWhatsapp = !empty($linha['usa_whatsapp']) ? 1 : 0;
            $usaSms = !empty($linha['usa_sms']) ? 1 : 0;
            $usaEmail = !empty($linha['usa_email']) ? 1 : 0;
            if ($usaWhatsapp + $usaSms + $usaEmail === 0) {
                $erros[] = "{$rotulo} ({$dias} dia(s)): escolha ao menos um canal de envio.";
                continue;
            }

            $etapas[] = [
                'id'           => (int) ($linha['id'] ?? 0),
                'tipo'         => $tipo,
                'dias'         => $dias,
                'usa_whatsapp' => $usaWhatsapp,
                'usa_sms'      => $usaSms,
                'usa_email'    => $usaEmail,
                'ativo'        => !empty($linha['ativo']) ? 1 : 0,
            ];
        }

        return ['etapas' => $etapas, 'erros' => $erros];
    }

    /** Aceita "1,5" e "1.5"; devolve 0.0 e registra erro quando fora da faixa. */
    private static function decimal(array $post, string $campo, string $rotulo, float $min, float $max, array &$erros): float
    {
        $bruto = str_replace(',', '.', trim((string) ($post[$campo] ?? '')));
        if ($bruto === '' || !is_numeric($bruto)) {
            $erros[] = "{$rotulo}: informe um número.";
            return 0.0;
        }
        $valor = round((float) $bruto, 2);
        if ($valor < $min || $valor > $max) {
            $erros[] = "{$rotulo}: use um valor entre " . self::formatar($min) . ' e ' . self::formatar($max) . '.';
            return 0.0;
        }
        return $valor;
    }

    private static function inteiro(array $post, string $campo, string $rotulo, int $min, int $max, array &$erros): int
    {
        $bruto = trim((string) ($post[$campo] ?? ''));
        if ($bruto === '' || !ctype_digit($bruto)) {
            $erros[] = "{$rotulo}: informe um número inteiro.";
            return $min;
        }
        $valor = (int) $bruto;
        if ($valor < $min || $valor > $max) {
            $erros[] = "{$rotulo}: use um valor entre {$min} e {$max}.";
            return $min;
        }
        return $valor;
    }

    private static function formatar(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
