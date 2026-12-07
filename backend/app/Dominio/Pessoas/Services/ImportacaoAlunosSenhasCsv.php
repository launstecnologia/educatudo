<?php

namespace App\Dominio\Pessoas\Services;

/**
 * Download CSV de senhas temporárias após importação de alunos (sem gravar senha em log).
 */
class ImportacaoAlunosSenhasCsv
{
    /**
     * @param list<array{nome?:string,login?:string,ra?:string,senha?:string}> $linhas
     */
    public static function enviarDownload(array $linhas): void
    {
        $nomeArquivo = 'senhas_importacao_alunos_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
        $out = fopen('php://output', 'w');
        if ($out === false) {
            return;
        }
        fprintf($out, "\xEF\xBB\xBF");
        fputcsv($out, ['nome', 'login', 'senha'], ';');
        foreach ($linhas as $row) {
            if (!is_array($row)) {
                continue;
            }
            $login = trim((string) ($row['login'] ?? $row['ra'] ?? ''));
            fputcsv($out, [
                (string) ($row['nome'] ?? ''),
                $login,
                (string) ($row['senha'] ?? ''),
            ], ';');
        }
        fclose($out);
        exit;
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array{nome:string,login:string,senha:string}>
     */
    public static function normalizarLinhas(array $linhas): array
    {
        $out = [];
        foreach ($linhas as $row) {
            if (!is_array($row)) {
                continue;
            }
            $senha = (string) ($row['senha'] ?? '');
            if ($senha === '') {
                continue;
            }
            $out[] = [
                'nome' => (string) ($row['nome'] ?? ''),
                'login' => (string) ($row['login'] ?? $row['ra'] ?? ''),
                'senha' => $senha,
            ];
        }

        return $out;
    }
}