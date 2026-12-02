<?php

namespace App\Modulos\Matricula\Controllers;

/**
 * Renderização das telas públicas da matrícula (portal da família e assinatura) no layout público.
 * Usado por controllers que estendem BaseController.
 */
trait MatriculaPublicoRenderizacao
{
    private function moduloPublicoDisponivel(): bool
    {
        $esteira = new \App\Modulos\Matricula\Services\MatriculaEsteiraService();
        if (!$esteira->schemaReady()) {
            return false;
        }
        if (!class_exists('LayoutHelper', false)) {
            $helper = dirname(__DIR__, 3) . '/Core/LayoutHelper.php';
            if (is_file($helper)) {
                require_once $helper;
            }
        }
        return !class_exists('LayoutHelper', false) || \App\Core\LayoutHelper::isModuleEnabled('processo_matricula');
    }

    private function renderPublico(string $view, array $data = []): void
    {
        $viewPath = dirname(__DIR__) . '/Views/publico/' . $view . '.php';
        if (!is_file($viewPath)) {
            http_response_code(500);
            echo '<p>Tela indisponível no momento.</p>';
            return;
        }
        $data = $this->enriquecerDadosCsp($data);
        extract($data);
        ob_start();
        require $viewPath;
        $content = ob_get_clean();
        $layout = dirname(__DIR__, 3) . '/Views/layouts/public_enrollment.php';
        if (is_file($layout)) {
            ob_start();
            require $layout;
            $content = ob_get_clean();
        }
        echo \App\Core\CspPolitica::prepararHtmlCsp((string) $content);
    }

    private function renderErroPublico(string $mensagem, int $status = 400): void
    {
        http_response_code($status);
        echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Não foi possível continuar</title></head>'
            . '<body style="font-family:sans-serif;padding:40px;text-align:center;">'
            . '<h1>Não foi possível continuar</h1><p>' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    }

    private function ipCliente(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    private function userAgentCliente(): ?string
    {
        $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        return $ua !== '' ? mb_substr($ua, 0, 255) : null;
    }

    private function enviarPdf(string $caminhoAbsoluto, string $nomeArquivo): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^a-z0-9_.-]/i', '_', $nomeArquivo) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($caminhoAbsoluto);
        exit;
    }
}
