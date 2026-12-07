<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * Regras puras da biblioteca. Não acessa banco.
 *
 * Decisões desta versão:
 * - Leitor aponta para alunos.id, professores.id ou usuarios.id. A turma
 *   atual é só exibida; o histórico fica no empréstimo.
 * - Aluno e professor retiram e reservam. Responsável não retira nesta versão.
 * - Prazo em dias corridos ou úteis (sábado, domingo e feriados informados).
 * - Atraso é conta de empréstimo ativo com vencimento anterior a hoje.
 * - Multa nasce desligada e não mexe no financeiro.
 * - Mudar a configuração não reescreve vencimento já gravado.
 */
class BibliotecaRegras
{
    public const STATUS_EXEMPLAR = ['disponivel', 'emprestado', 'reservado', 'danificado', 'perdido', 'baixado'];
    public const STATUS_EMPRESTIMO = ['ativo', 'devolvido', 'perdido', 'cancelado'];
    public const STATUS_RESERVA = ['aguardando', 'disponibilizada', 'atendida', 'cancelada', 'expirada'];

    public static function rotulo(string $valor): string
    {
        $mapa = [
            'disponivel' => 'Disponível',
            'emprestado' => 'Emprestado',
            'reservado' => 'Reservado',
            'danificado' => 'Danificado',
            'perdido' => 'Perdido',
            'baixado' => 'Baixado',
            'ativo' => 'Ativo',
            'devolvido' => 'Devolvido',
            'cancelado' => 'Cancelado',
            'aguardando' => 'Aguardando',
            'disponibilizada' => 'Disponibilizada',
            'atendida' => 'Atendida',
            'expirada' => 'Expirada',
            'aluno' => 'Aluno',
            'professor' => 'Professor',
            'usuario' => 'Equipe',
            'atraso' => 'Atraso',
            'multa' => 'Multa',
            'dano' => 'Dano',
            'perda' => 'Perda',
            'aberta' => 'Aberta',
            'regularizada' => 'Regularizada',
            'isentada' => 'Isenta',
            'conferido' => 'Conferido',
            'nao_localizado' => 'Não localizado',
            'divergente' => 'Divergente',
            'corridos' => 'Dias corridos',
            'uteis' => 'Dias úteis',
        ];

        return $mapa[$valor] ?? $valor;
    }

    /**
     * @return array{ok: bool, isbn: string, erro: string}
     */
    public static function normalizarIsbn(string $valor): array
    {
        $limpo = strtoupper(preg_replace('/[^0-9X]/', '', $valor) ?? '');
        if ($limpo === '') {
            return ['ok' => true, 'isbn' => '', 'erro' => ''];
        }
        if (strlen($limpo) === 10 && self::isbn10Valido($limpo)) {
            return ['ok' => true, 'isbn' => $limpo, 'erro' => ''];
        }
        if (strlen($limpo) === 13 && self::isbn13Valido($limpo)) {
            return ['ok' => true, 'isbn' => $limpo, 'erro' => ''];
        }

        return ['ok' => false, 'isbn' => '', 'erro' => 'ISBN inválido. Use ISBN-10 ou ISBN-13, ou deixe em branco.'];
    }

    public static function calcularVencimento(\DateTimeImmutable $inicio, int $dias, string $modo, array $semAula): \DateTimeImmutable
    {
        $dias = max(1, $dias);
        if ($modo !== 'uteis') {
            return $inicio->modify('+' . $dias . ' days');
        }

        $cursor = $inicio;
        $restantes = $dias;
        $guard = 0;
        while ($restantes > 0) {
            $cursor = $cursor->modify('+1 day');
            $guard++;
            if ($guard > 800) {
                throw new \InvalidArgumentException('Não foi possível calcular o vencimento com o calendário informado.');
            }
            $numero = (int) $cursor->format('N');
            if ($numero >= 6 || isset($semAula[$cursor->format('Y-m-d')])) {
                continue;
            }
            $restantes--;
        }

        return $cursor;
    }

    public static function manterVencimento(string $previstoRegistrado): string
    {
        return $previstoRegistrado;
    }

    public static function estaAtrasado(string $status, string $previstoPara, string $hoje): bool
    {
        return $status === 'ativo' && $previstoPara !== '' && $previstoPara < $hoje;
    }

    public static function diasAtraso(string $previstoPara, string $hoje): int
    {
        if ($previstoPara === '' || $hoje <= $previstoPara) {
            return 0;
        }
        $inicio = new \DateTimeImmutable($previstoPara);
        $fim = new \DateTimeImmutable($hoje);

        return (int) $inicio->diff($fim)->days;
    }

    public static function calcularMulta(bool $ativas, string $valorDia, int $dias, int $carencia = 0, ?string $teto = null): string
    {
        $dias = $dias - max(0, $carencia);
        if (!$ativas || $dias <= 0) {
            return '0.00';
        }
        $centavos = (int) round(((float) str_replace(',', '.', $valorDia)) * 100);
        if ($centavos < 0) {
            $centavos = 0;
        }
        $total = $centavos * $dias;
        if ($teto !== null && trim($teto) !== '') {
            $tetoCentavos = (int) round(((float) str_replace(',', '.', $teto)) * 100);
            if ($tetoCentavos >= 0 && $total > $tetoCentavos) {
                $total = $tetoCentavos;
            }
        }

        return number_format($total / 100, 2, '.', '');
    }

    public static function liberacaoVigente(?string $validaAte, string $hoje): bool
    {
        return $validaAte !== null && $validaAte !== '' && $hoje <= $validaAte;
    }

    public static function motivoBloqueio(bool $bloquearAtraso, bool $atrasado, bool $liberado, ?string $suspensoAte, string $hoje): ?string
    {
        if ($suspensoAte !== null && $suspensoAte !== '' && $hoje <= $suspensoAte) {
            return 'Suspenso até ' . $suspensoAte . '.';
        }
        if ($bloquearAtraso && $atrasado && !$liberado) {
            return 'Bloqueado por atraso.';
        }

        return null;
    }

    public static function fimSuspensao(string $hoje, int $diasAtraso, int $diasPorAtraso): ?string
    {
        $total = max(0, $diasAtraso) * max(0, $diasPorAtraso);
        if ($total <= 0) {
            return null;
        }

        return (new \DateTimeImmutable($hoje))->modify('+' . $total . ' days')->format('Y-m-d');
    }

    /**
     * @return array{acao: string, erro: string}
     */
    public static function decidirBalcao(string $status, ?int $leitorId, ?int $emprestadoPara, ?int $reservaPara): array
    {
        if ($status === 'emprestado') {
            return ['acao' => 'devolver', 'erro' => ''];
        }
        if ($leitorId === null || $leitorId <= 0) {
            return ['acao' => '', 'erro' => 'Leia a carteirinha antes do exemplar.'];
        }
        if ($status === 'reservado' && $reservaPara !== null && $reservaPara !== $leitorId) {
            return ['acao' => '', 'erro' => 'Este exemplar está reservado para outro leitor.'];
        }
        if ($status === 'reservado' && $reservaPara === $leitorId) {
            return ['acao' => 'retirar', 'erro' => ''];
        }
        if ($status === 'disponivel') {
            return ['acao' => 'sair', 'erro' => ''];
        }

        return ['acao' => '', 'erro' => 'Este exemplar não pode sair nem voltar agora.'];
    }

    public static function bloqueioExemplar(string $status, bool $danificadoEmpresta): ?string
    {
        if ($status === 'disponivel' || $status === 'reservado') {
            return null;
        }
        if ($status === 'danificado' && $danificadoEmpresta) {
            return null;
        }
        if ($status === 'danificado') {
            return 'Exemplar danificado não pode ser emprestado.';
        }
        if ($status === 'perdido') {
            return 'Exemplar perdido não pode ser emprestado.';
        }
        if ($status === 'baixado') {
            return 'Exemplar baixado não pode ser emprestado.';
        }
        if ($status === 'emprestado') {
            return 'Este exemplar já está emprestado.';
        }

        return 'Situação do exemplar não permite empréstimo.';
    }

    public static function transicaoEmprestimo(string $de, string $para): bool
    {
        $validas = [
            'ativo' => ['devolvido', 'perdido', 'cancelado'],
        ];

        return in_array($para, $validas[$de] ?? [], true);
    }

    public static function podeRenovar(int $jaFeitas, int $limite, bool $reservaDeOutro, bool $atrasado, bool $bloquearAtrasados): ?string
    {
        if ($jaFeitas >= $limite) {
            return 'Este empréstimo já atingiu o limite de renovações.';
        }
        if ($reservaDeOutro) {
            return 'Há uma reserva de outro leitor para esta obra.';
        }
        if ($atrasado && $bloquearAtrasados) {
            return 'Empréstimo atrasado não pode ser renovado.';
        }

        return null;
    }

    public static function excedeLimite(int $ativos, int $limite): bool
    {
        return $ativos >= $limite;
    }

    public static function reservaAtiva(string $status): bool
    {
        return $status === 'aguardando' || $status === 'disponibilizada';
    }

    public static function limiteDoPerfil(array $config, string $tipo): int
    {
        if ($tipo === 'professor') {
            return max(0, (int) ($config['limite_professor'] ?? 0));
        }
        if ($tipo === 'usuario') {
            return max(0, (int) ($config['limite_usuario'] ?? 0));
        }

        return max(0, (int) ($config['limite_aluno'] ?? 0));
    }

    public static function reservaHabilitada(array $config, string $tipo): bool
    {
        if ($tipo === 'professor') {
            return (int) ($config['reserva_professor'] ?? 0) === 1;
        }
        if ($tipo === 'usuario') {
            return (int) ($config['reserva_usuario'] ?? 0) === 1;
        }

        return (int) ($config['reserva_aluno'] ?? 0) === 1;
    }

    public static function mesmoLeitor(int $leitorId, int $donoId): bool
    {
        return $leitorId > 0 && $leitorId === $donoId;
    }

    public static function podeAlterarStatusManual(string $atual, string $novo): ?string
    {
        if ($atual === $novo) {
            return null;
        }
        if (in_array($atual, ['emprestado', 'reservado'], true)) {
            return 'A situação deste exemplar muda só por empréstimo, devolução ou reserva.';
        }
        if ($atual === 'baixado') {
            return 'Exemplar baixado não volta ao acervo por esta tela.';
        }
        if (!in_array($novo, ['disponivel', 'danificado', 'perdido'], true)) {
            return 'Situação manual inválida.';
        }

        return null;
    }

    /**
     * @param list<string> $datas Y-m-d
     * @return array<string, true>
     */
    public static function expandirIntervalos(array $intervalos): array
    {
        $saida = [];
        foreach ($intervalos as $intervalo) {
            $ini = (string) ($intervalo['data_inicio'] ?? '');
            $fim = (string) ($intervalo['data_fim'] ?? $ini);
            if ($ini === '') {
                continue;
            }
            if ($fim === '' || $fim < $ini) {
                $fim = $ini;
            }
            $cursor = new \DateTimeImmutable($ini);
            $limite = new \DateTimeImmutable($fim);
            $guard = 0;
            while ($cursor <= $limite && $guard < 400) {
                $saida[$cursor->format('Y-m-d')] = true;
                $cursor = $cursor->modify('+1 day');
                $guard++;
            }
        }

        return $saida;
    }

    private static function isbn10Valido(string $isbn): bool
    {
        $soma = 0;
        for ($i = 0; $i < 10; $i++) {
            $char = $isbn[$i];
            if ($i === 9 && $char === 'X') {
                $digito = 10;
            } elseif (ctype_digit($char)) {
                $digito = (int) $char;
            } else {
                return false;
            }
            $soma += $digito * (10 - $i);
        }

        return $soma % 11 === 0;
    }

    private static function isbn13Valido(string $isbn): bool
    {
        if (!ctype_digit($isbn)) {
            return false;
        }
        $soma = 0;
        for ($i = 0; $i < 13; $i++) {
            $peso = ($i % 2 === 0) ? 1 : 3;
            $soma += ((int) $isbn[$i]) * $peso;
        }

        return $soma % 10 === 0;
    }
}
