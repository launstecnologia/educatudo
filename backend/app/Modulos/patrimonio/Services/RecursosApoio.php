<?php

namespace App\Modulos\Patrimonio\Services;

use Throwable;

/**
 * Apoio comum aos controllers de Recursos (Almoxarifado e Patrimônio):
 * permissão sem redirecionar, paginação, busca, CSV e PDF.
 *
 * Usado dentro de controllers que estendem AdminBaseController.
 */
trait RecursosApoio
{
    /** Permissão do usuário sem redirecionar (para mostrar ou esconder botões). */
    protected function podeChave(string $chave, string $acao): bool
    {
        try {
            $perm = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?: []);

            return \App\Core\AdminPermissionMatrix::can($perm, $chave, $acao);
        } catch (Throwable $e) {
            return false;
        }
    }

    protected function usuarioId(): ?int
    {
        $user = $this->auth->getUser();

        return isset($user['id']) ? (int) $user['id'] : null;
    }

    /** Termo de busca do GET, sem curingas do LIKE. */
    protected function termo(string $chave): string
    {
        return str_replace(['%', '_'], '', trim((string) ($_GET[$chave] ?? '')));
    }

    protected function paginacao(int $total, int $porPagina = 20): array
    {
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = max(1, min((int) ($_GET['page'] ?? 1), $paginas));

        return [
            'total' => $total,
            'por_pagina' => $porPagina,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'offset' => ($pagina - 1) * $porPagina,
        ];
    }

    /**
     * Envia um CSV (UTF-8 com BOM, separador ";") e encerra.
     *
     * @param list<list<string|int|float|null>> $linhas primeira linha = cabeçalho
     */
    protected function enviarCsv(string $nome, array $linhas): void
    {
        $arquivo = $nome . '-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $arquivo . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($linhas as $linha) {
            fputcsv($out, array_map(static fn ($v) => self::celulaCsv((string) $v), $linha), ';', '"', '\\');
        }
        fclose($out);
        exit;
    }

    /** Evita que o Excel interprete a célula como fórmula. */
    protected static function celulaCsv(string $v): string
    {
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && !is_numeric(str_replace(',', '.', $v)) ? "'" . $v : $v;
    }

    /** Gera um PDF (dompdf) e envia para abrir no navegador. */
    protected function enviarPdf(string $html, string $nome, string $orientacao = 'portrait'): void
    {
        $antes = ini_get('display_errors');
        ini_set('display_errors', '0');
        try {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $opcoes = new \Dompdf\Options();
            $opcoes->set('isHtml5ParserEnabled', true);
            $opcoes->set('isRemoteEnabled', false);
            $opcoes->set('defaultFont', 'DejaVu Sans');
            $pdf = new \Dompdf\Dompdf($opcoes);
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4', $orientacao);
            $pdf->render();
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $nome . '.pdf"');
            header('Cache-Control: no-store');
            echo $pdf->output();
            exit;
        } finally {
            ini_set('display_errors', (string) $antes);
        }
    }

    /** Nome da escola configurado no sistema. */
    protected function nomeEscola(): string
    {
        $nome = '';
        if (class_exists(\App\Core\LayoutHelper::class)) {
            $nome = trim((string) \App\Core\LayoutHelper::getSystemTitle());
        }

        return $nome !== '' ? $nome : 'EducaTudo';
    }
}
