<?php

namespace App\Infra\Services;

/**
 * Expressão crontab de 5 campos (minuto hora dia mês dia-da-semana).
 *
 * Suporta: `*`, `n`, `a-b`, listas (`1,5,9`), passos (`*\/15`, `0-30/10`, `6-20/2`).
 * Dia do mês e dia da semana seguem o padrão do cron: se os dois estiverem
 * restritos, basta um deles casar. Fuso fixo: America/Sao_Paulo.
 */
final class CronExpressao
{
    public const FUSO = 'America/Sao_Paulo';

    /** @var array<string, array{0:int,1:int}> */
    private const LIMITES = [
        'minuto' => [0, 59],
        'hora' => [0, 23],
        'dia' => [1, 31],
        'mes' => [1, 12],
        'dia_semana' => [0, 7], // 7 = domingo, normalizado para 0
    ];

    /** @var array<string, array<int, true>> */
    private array $valores = [];

    private bool $diaRestrito;
    private bool $semanaRestrita;

    private \DateTimeZone $fuso;

    public function __construct(string $expressao)
    {
        $erro = self::validar($expressao);
        if ($erro !== null) {
            throw new \InvalidArgumentException($erro);
        }

        $campos = preg_split('/\s+/', trim($expressao)) ?: [];
        $nomes = array_keys(self::LIMITES);
        foreach ($nomes as $i => $nome) {
            $this->valores[$nome] = self::expandir($campos[$i], self::LIMITES[$nome]);
        }
        // 7 também representa domingo.
        if (isset($this->valores['dia_semana'][7])) {
            $this->valores['dia_semana'][0] = true;
            unset($this->valores['dia_semana'][7]);
        }

        $this->diaRestrito = !str_starts_with($campos[2], '*');
        $this->semanaRestrita = !str_starts_with($campos[4], '*');
        $this->fuso = new \DateTimeZone(self::FUSO);
    }

    private const DIAS_SEMANA = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

    /**
     * Descrição curta em português para os padrões comuns (ex.: "Todo dia às 03:30").
     * Retorna null para expressões válidas mas complexas, ou vazias/inválidas.
     */
    public static function descrever(string $expressao): ?string
    {
        $expressao = trim(preg_replace('/\s+/', ' ', $expressao) ?? '');
        if ($expressao === '' || self::validar($expressao) !== null) {
            return null;
        }
        [$min, $hora, $dia, $mes, $semana] = explode(' ', $expressao);

        if ($expressao === '* * * * *') {
            return 'A cada minuto';
        }
        if (preg_match('/^\*\/(\d+) \* \* \* \*$/', $expressao, $m)) {
            return 'A cada ' . (int) $m[1] . ' min';
        }

        $ehNumero = static fn (string $v): bool => ctype_digit($v);
        $horario = $ehNumero($min) && $ehNumero($hora)
            ? sprintf('%02d:%02d', (int) $hora, (int) $min)
            : null;

        if ($ehNumero($min) && $hora === '*' && $dia === '*' && $mes === '*' && $semana === '*') {
            return 'De hora em hora, no minuto ' . (int) $min;
        }
        if ($horario === null || $mes !== '*') {
            return null;
        }
        if ($dia === '*' && $semana === '*') {
            return 'Todo dia às ' . $horario;
        }
        if ($dia === '*' && $semana === '1-5') {
            return 'Dias úteis às ' . $horario;
        }
        if ($dia === '*' && $ehNumero($semana) && (int) $semana <= 7) {
            $nome = self::DIAS_SEMANA[(int) $semana % 7];
            // Sábado e domingo são masculinos; os demais são "segunda-feira", "terça-feira"...
            if (in_array($nome, ['Sábado', 'Domingo'], true)) {
                return 'Todo ' . strtolower($nome) . ' às ' . $horario;
            }
            return 'Toda ' . strtolower($nome) . '-feira às ' . $horario;
        }
        if ($ehNumero($dia) && $semana === '*') {
            return 'Todo dia ' . (int) $dia . ' do mês às ' . $horario;
        }
        return null;
    }

    /**
     * Retorna mensagem de erro em português, ou null se a expressão é válida.
     */
    public static function validar(string $expressao): ?string
    {
        $expressao = trim($expressao);
        if ($expressao === '') {
            return 'Informe a expressão ou deixe vazio para não agendar.';
        }
        $campos = preg_split('/\s+/', $expressao) ?: [];
        if (count($campos) !== 5) {
            return 'A expressão precisa ter 5 campos: minuto hora dia mês dia-da-semana.';
        }
        $nomes = ['minuto', 'hora', 'dia', 'mês', 'dia da semana'];
        $chaves = array_keys(self::LIMITES);
        foreach ($campos as $i => $campo) {
            $erro = self::validarCampo($campo, self::LIMITES[$chaves[$i]]);
            if ($erro !== null) {
                return 'Campo "' . $nomes[$i] . '" inválido: ' . $erro;
            }
        }
        return null;
    }

    /**
     * Verifica se o minuto do momento informado casa com a expressão.
     */
    public function casa(\DateTimeInterface $momento): bool
    {
        $t = \DateTimeImmutable::createFromInterface($momento)->setTimezone($this->fuso);
        return $this->casaMinuto($t) && $this->casaDia($t);
    }

    /**
     * Próximo minuto (após o informado) em que a expressão casa, ou null se não houver em $diasMax dias.
     */
    public function proxima(\DateTimeInterface $apos, int $diasMax = 400): ?\DateTimeImmutable
    {
        $base = \DateTimeImmutable::createFromInterface($apos)->setTimezone($this->fuso);
        $t = $base->setTime((int) $base->format('G'), (int) $base->format('i'), 0)->modify('+1 minute');
        $limite = $t->modify('+' . max(1, $diasMax) . ' days');

        while ($t <= $limite) {
            if (!$this->casaDia($t)) {
                $t = $t->modify('+1 day')->setTime(0, 0);
                continue;
            }
            if (!isset($this->valores['hora'][(int) $t->format('G')])) {
                $t = $t->setTime((int) $t->format('G') + 1, 0);
                continue;
            }
            if (!$this->casaMinuto($t)) {
                $t = $t->modify('+1 minute');
                continue;
            }
            return $t;
        }
        return null;
    }

    private function casaMinuto(\DateTimeImmutable $t): bool
    {
        return isset($this->valores['minuto'][(int) $t->format('i')])
            && isset($this->valores['hora'][(int) $t->format('G')]);
    }

    private function casaDia(\DateTimeImmutable $t): bool
    {
        if (!isset($this->valores['mes'][(int) $t->format('n')])) {
            return false;
        }
        $diaOk = isset($this->valores['dia'][(int) $t->format('j')]);
        $semanaOk = isset($this->valores['dia_semana'][(int) $t->format('w')]);
        if ($this->diaRestrito && $this->semanaRestrita) {
            return $diaOk || $semanaOk;
        }
        return $diaOk && $semanaOk;
    }

    /**
     * @param array{0:int,1:int} $limites
     */
    private static function validarCampo(string $campo, array $limites): ?string
    {
        foreach (explode(',', $campo) as $parte) {
            if (!preg_match('/^(\*|\d+(-\d+)?)(\/\d+)?$/', $parte, $m)) {
                return 'use números, "*", intervalos (a-b), listas (a,b) ou passos (/n).';
            }
            $base = explode('/', $parte, 2)[0];
            if (str_contains($parte, '/') && (int) explode('/', $parte, 2)[1] < 1) {
                return 'o passo precisa ser maior que zero.';
            }
            if ($base === '*') {
                continue;
            }
            $partes = explode('-', $base);
            foreach ($partes as $valor) {
                if ((int) $valor < $limites[0] || (int) $valor > $limites[1]) {
                    return 'valor fora do intervalo ' . $limites[0] . '-' . $limites[1] . '.';
                }
            }
            if (count($partes) === 2 && (int) $partes[0] > (int) $partes[1]) {
                return 'intervalo ao contrário (início maior que fim).';
            }
        }
        return null;
    }

    /**
     * @param array{0:int,1:int} $limites
     * @return array<int, true>
     */
    private static function expandir(string $campo, array $limites): array
    {
        $resultado = [];
        foreach (explode(',', $campo) as $parte) {
            $passo = 1;
            $temPasso = str_contains($parte, '/');
            if ($temPasso) {
                [$parte, $passoTexto] = explode('/', $parte, 2);
                $passo = (int) $passoTexto;
            }
            if ($parte === '*') {
                $inicio = $limites[0];
                $fim = $limites[1];
            } elseif (str_contains($parte, '-')) {
                [$inicio, $fim] = array_map('intval', explode('-', $parte, 2));
            } else {
                $inicio = (int) $parte;
                // "a/n" significa de "a" até o fim do campo, de n em n.
                $fim = $temPasso ? $limites[1] : $inicio;
            }
            for ($v = $inicio; $v <= $fim; $v += $passo) {
                $resultado[$v] = true;
            }
        }
        return $resultado;
    }
}
