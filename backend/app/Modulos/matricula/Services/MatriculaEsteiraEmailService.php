<?php

namespace App\Modulos\Matricula\Services;

use App\Core\LayoutHelper;
use App\Infra\Services\EmailService;

/**
 * E-mails transacionais da esteira (termo, ficha, contrato, código OTP).
 * Layout em Views/emails; todo texto dinâmico passa por htmlspecialchars nas views.
 */
class MatriculaEsteiraEmailService
{
    private ?EmailService $email = null;

    public function estaConfigurado(): bool
    {
        try {
            return $this->email()->isConfigured();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * $categoria/$validadeSegundos só valem quando a escola usa o EducaMail (código OTP = 'critica' com expiração).
     *
     * @throws \RuntimeException quando o SMTP da escola não está configurado ou o envio falha
     */
    public function enviar(string $para, string $assunto, string $titulo, array $paragrafos, ?string $linkUrl = null, ?string $linkTexto = null, string $evento = 'esteira', string $categoria = 'transacional', ?int $validadeSegundos = null): void
    {
        $para = trim($para);
        if ($para === '' || !filter_var($para, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do responsável inválido ou não informado.');
        }
        if (!$this->estaConfigurado()) {
            throw new \RuntimeException('O envio de e-mail não está configurado nesta escola.');
        }

        $html = $this->renderizar('generico.php', [
            'nome_escola' => $this->nomeEscola(),
            'logo_url' => $this->urlLogoAbsoluta(),
            'cor_primaria' => $this->corPrimaria(),
            'cor_primaria_texto' => $this->corPrimariaTexto(),
            'titulo' => $titulo,
            'paragrafos' => $paragrafos,
            'link_url' => $linkUrl,
            'link_texto' => $linkTexto,
        ]);

        try {
            $this->email()
                ->comContexto('matricula', $evento, $categoria, 'matriculas', null, $validadeSegundos ? date('Y-m-d H:i:s', time() + $validadeSegundos) : null)
                ->send($para, $assunto, $html, true);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraEmail] ' . $e->getMessage());
            throw new \RuntimeException('Não foi possível enviar o e-mail agora. Tente novamente em instantes.');
        }
    }

    /**
     * Variáveis compartilhadas de marca para views otp/link_familia.
     *
     * @return array{nome_escola:string,logo_url:string,cor_primaria:string,cor_primaria_texto:string}
     */
    public function contextoMarca(): array
    {
        return [
            'nome_escola' => $this->nomeEscola(),
            'logo_url' => $this->urlLogoAbsoluta(),
            'cor_primaria' => $this->corPrimaria(),
            'cor_primaria_texto' => $this->corPrimariaTexto(),
        ];
    }

    /**
     * @param array<string,mixed> $vars
     */
    public function renderizar(string $arquivoView, array $vars): string
    {
        $arquivo = basename($arquivoView);
        if (!preg_match('/^[a-z][a-z0-9_]*\.php$/i', $arquivo) || str_starts_with($arquivo, '_')) {
            throw new \InvalidArgumentException('View de e-mail inválida.');
        }
        $caminho = dirname(__DIR__) . '/Views/emails/' . $arquivo;
        if (!is_file($caminho)) {
            throw new \RuntimeException('Template de e-mail não encontrado.');
        }

        extract($vars, EXTR_SKIP);
        ob_start();
        require $caminho;
        return (string) ob_get_clean();
    }

    private function nomeEscola(): string
    {
        try {
            $nome = trim((string) ((new MatriculaProcessoService())->getEscola()['nome'] ?? ''));
            if ($nome !== '' && !$this->pareceMarcaPlataforma($nome)) {
                return $nome;
            }
        } catch (\Throwable $e) {
            // fallback abaixo
        }
        try {
            foreach (['escola_nome', 'nome_escola'] as $chave) {
                $nome = trim((string) LayoutHelper::get($chave, ''));
                if ($nome !== '' && !$this->pareceMarcaPlataforma($nome)) {
                    return $nome;
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }
        return 'Escola';
    }

    private function pareceMarcaPlataforma(string $texto): bool
    {
        $n = mb_strtolower(trim(preg_replace('/\s+/', ' ', $texto) ?? $texto));
        return $n === 'educatudo' || $n === 'educa tudo';
    }

    private function corPrimaria(): string
    {
        try {
            if (method_exists(LayoutHelper::class, 'getButtonPrimaryColor')) {
                $cor = (string) LayoutHelper::getButtonPrimaryColor();
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) {
                    return $cor;
                }
            }
            $cor = (string) LayoutHelper::get('primary_color', '#0B2447');
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) {
                return $cor;
            }
        } catch (\Throwable $e) {
            // padrão
        }
        return '#0B2447';
    }

    private function corPrimariaTexto(): string
    {
        try {
            $cor = trim((string) LayoutHelper::get('primary_text_color', '#ffffff'));
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) {
                return $cor;
            }
        } catch (\Throwable $e) {
            // padrão
        }
        return '#ffffff';
    }

    /**
     * Logo absoluta só a partir da config da escola (nunca de input do request).
     * Prefere a "Padrão do sistema" (documentos/PDFs) — a mesma do admin em Imagens.
     * Path relativo do tenant → baseUrl; http(s) só se o host bater com a URL da escola.
     */
    public function urlLogoAbsoluta(): string
    {
        $bruta = '';
        try {
            // getDocumentLogoUrl = logo_url (padrão) → horizontal → login
            foreach (['getDocumentLogoUrl', 'getLogoUrl', 'getLogoHorizontalUrl', 'getLoginLogoUrl', 'getLogo1x1Url'] as $metodo) {
                if (!method_exists(LayoutHelper::class, $metodo)) {
                    continue;
                }
                $cand = trim((string) LayoutHelper::{$metodo}());
                if ($cand === '' || $this->ehLogoMarcaPlataforma($cand)) {
                    continue;
                }
                $bruta = $cand;
                break;
            }
        } catch (\Throwable $e) {
            return '';
        }

        return $this->absolutizarUrlMidia($bruta);
    }

    /** Evita embutir a marca EducaTudo quando a escola ainda tem fallback de plataforma. */
    private function ehLogoMarcaPlataforma(string $url): bool
    {
        $lower = strtolower($url);
        return str_contains($lower, 'logo-educatudo')
            || str_contains($lower, '/assets/logos/logo-educatudo')
            || str_contains($lower, '/static/images/logo-educatudo');
    }

    private function absolutizarUrlMidia(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $lower = strtolower($url);
        if (
            str_contains($lower, 'javascript:')
            || str_contains($lower, 'data:')
            || str_contains($lower, 'file:')
            || str_contains($url, '..')
            || str_contains($url, '\\')
        ) {
            return '';
        }

        $base = self::baseUrl();
        if ($base === '') {
            return '';
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $base . $url;
        }

        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }

        $partes = parse_url($url);
        $basePartes = parse_url($base);
        if (!is_array($partes) || !is_array($basePartes)) {
            return '';
        }
        $host = strtolower((string) ($partes['host'] ?? ''));
        $baseHost = strtolower((string) ($basePartes['host'] ?? ''));
        if ($host === '' || $baseHost === '' || $host !== $baseHost) {
            return '';
        }

        $path = (string) ($partes['path'] ?? '');
        $query = isset($partes['query']) ? '?' . $partes['query'] : '';
        if ($path === '' || str_contains($path, '..')) {
            return '';
        }

        return $base . $path . $query;
    }

    private function email(): EmailService
    {
        if ($this->email === null) {
            $this->email = new EmailService();
        }
        return $this->email;
    }

    public static function baseUrl(): string
    {
        return defined('URL') ? rtrim((string) URL, '/') : '';
    }
}

if (!class_exists('MatriculaEsteiraEmailService', false) && class_exists(__NAMESPACE__ . '\\MatriculaEsteiraEmailService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEsteiraEmailService', 'MatriculaEsteiraEmailService');
}
