<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Catalogo;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use InvalidArgumentException;
use PDO;

/**
 * Porta de entrada dos módulos. Grava na outbox (educamail_mensagens), dentro da transação
 * do chamador quando houver. Nunca chama o provedor na requisição.
 *
 * Pedido: modulo, evento, categoria (critica|transacional|marketing), departamento, para (string ou
 * lista de {email,nome}), assunto/html/texto OU modelo + variaveis, chave_idempotencia, expira_em,
 * anexos [{caminho,nome}], campanha_id, criado_por.
 */
final class EducaMailService
{
    public const LIMITE_ANEXOS_BYTES = 10 * 1024 * 1024;
    public const LIMITE_TESTES_HORA = 10;
    public const MIMES_ANEXO = ['application/pdf', 'image/png', 'image/jpeg', 'text/plain', 'text/csv', 'application/zip',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

    /** @var array<string,true> */
    private array $locksAnexos = [];

    public function __construct(private Contexto $ctx)
    {
    }

    /** @return list<array{email:string,id:int,estado:string,duplicada:bool}> */
    public function enfileirar(array $p): array
    {
        $modulo = self::identificador($p['modulo'] ?? '', 'módulo');
        $evento = self::identificador($p['evento'] ?? '', 'evento');
        $categoria = Catalogo::categoria((string) ($p['categoria'] ?? 'transacional'));
        $departamento = Catalogo::departamento((string) ($p['departamento'] ?? 'geral'));
        $destinatarios = self::destinatarios($p['para'] ?? []);
        if ($destinatarios === []) {
            throw new InvalidArgumentException('Nenhum destinatário válido.');
        }

        if (!empty($p['modelo'])) {
            $r = (new ModeloService($this->ctx->tenant))->renderizar((string) $p['modelo'], (array) ($p['variaveis'] ?? []));
            [$assunto, $html, $texto, $modeloChave, $modeloVersao] = [$r['assunto'], $r['html'], $r['texto'], $r['chave'], $r['versao']];
        } else {
            $assunto = trim((string) ($p['assunto'] ?? ''));
            $html = (string) ($p['html'] ?? '');
            $texto = (string) ($p['texto'] ?? '');
            $modeloChave = null;
            $modeloVersao = null;
        }
        $assunto = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $assunto) ?? '');
        if ($assunto === '' || mb_strlen($assunto) > 255) {
            throw new InvalidArgumentException('Assunto obrigatório (até 255 caracteres).');
        }
        if ($html === '' && $texto === '') {
            throw new InvalidArgumentException('Mensagem sem conteúdo.');
        }
        if ($texto === '') {
            $texto = self::textoDeHtml($html);
        }
        $replyTo = isset($p['reply_to']) ? ValidadorEmail::normalizar((string) $p['reply_to']) : null;
        if ($replyTo !== null && $replyTo !== '' && !ValidadorEmail::endereco($replyTo)) {
            throw new InvalidArgumentException('Responder-para inválido.');
        }
        $expira = self::data($p['expira_em'] ?? null);
        try {
            $anexos = $this->prepararAnexos((array) ($p['anexos'] ?? []));
        } catch (\Throwable $e) {
            $this->liberarAnexos();
            throw $e;
        }
        $baseIdem = isset($p['chave_idempotencia']) && $p['chave_idempotencia'] !== '' ? (string) $p['chave_idempotencia'] : bin2hex(random_bytes(16));
        $supressao = new SupressaoService($this->ctx);

        $propria = !$this->ctx->tenant->inTransaction();
        if ($propria) {
            $this->ctx->tenant->beginTransaction();
        }
        $resultado = [];
        try {
            foreach ($destinatarios as $d) {
                $chave = hash('sha256', implode('|', [$this->ctx->escolaId, $modulo, $evento, $baseIdem, $d['email']]));
                $existente = $this->porChave($chave);
                if ($existente) {
                    $resultado[] = ['email' => $d['email'], 'id' => (int) $existente['id'], 'estado' => $existente['estado'], 'duplicada' => true];
                    continue;
                }
                $motivo = $supressao->motivo($d['email'], $categoria);
                $estado = $motivo ? 'suppressed' : 'queued';
                $this->ctx->tenant->prepare('INSERT INTO educamail_mensagens (chave_idempotencia, origem_modulo, evento, categoria, departamento, modelo_chave, modelo_versao,
                        reply_to, assunto, corpo_html, corpo_texto, prioridade, estado, expira_em, campanha_id, criado_por, erro_sanitizado)
                        VALUES (:k, :mod, :ev, :cat, :dep, :mc, :mv, :rt, :a, :h, :t, :p, :s, :x, :c, :u, :err)')
                    ->execute([
                        ':k' => $chave, ':mod' => $modulo, ':ev' => $evento, ':cat' => $categoria, ':dep' => $departamento,
                        ':mc' => $modeloChave, ':mv' => $modeloVersao, ':rt' => $replyTo ?: null, ':a' => $assunto, ':h' => $html ?: null, ':t' => $texto,
                        ':p' => Catalogo::PRIORIDADE[$categoria], ':s' => $estado, ':x' => $expira, ':c' => isset($p['campanha_id']) ? (int) $p['campanha_id'] : null,
                        ':u' => isset($p['criado_por']) ? (int) $p['criado_por'] : null, ':err' => $motivo ? 'Destinatário suprimido: ' . $motivo : null,
                    ]);
                $id = (int) $this->ctx->tenant->lastInsertId();
                $this->ctx->tenant->prepare('INSERT INTO educamail_destinatarios (mensagem_id, email, nome, estado) VALUES (:m, :e, :n, :s)')
                    ->execute([':m' => $id, ':e' => $d['email'], ':n' => $d['nome'], ':s' => $estado]);
                foreach ($anexos as $a) {
                    $this->ctx->tenant->prepare('INSERT INTO educamail_anexos (mensagem_id, nome, mime, tamanho, caminho_relativo, sha256) VALUES (:m, :n, :t, :b, :c, :h)')
                        ->execute([':m' => $id, ':n' => $a['nome'], ':t' => $a['mime'], ':b' => $a['tamanho'], ':c' => $a['caminho_relativo'], ':h' => $a['sha256']]);
                }
                $this->evento($id, $estado === 'queued' ? 'queued' : 'suppressed', 'educamail', $motivo);
                $resultado[] = ['email' => $d['email'], 'id' => $id, 'estado' => $estado, 'duplicada' => false];
            }
            if ($propria) {
                $this->ctx->tenant->commit();
            }
        } catch (\Throwable $e) {
            if ($propria && $this->ctx->tenant->inTransaction()) {
                $this->ctx->tenant->rollBack();
                $this->removerAnexosNovosSemUso($anexos);
            }
            throw $e;
        } finally {
            $this->liberarAnexos();
        }
        return $resultado;
    }

    /**
     * Lock nomeado por arquivo de anexo (no banco da escola): a retenção só apaga um arquivo com o lock,
     * e o enfileiramento o segura da checagem do arquivo até o commit da referência.
     */
    public static function nomeLockAnexo(string $caminhoRelativo): string
    {
        return 'em_anexo_' . sha1($caminhoRelativo);
    }

    private function travarAnexo(string $caminhoRelativo): void
    {
        $nome = self::nomeLockAnexo($caminhoRelativo);
        if (isset($this->locksAnexos[$nome])) {
            return;
        }
        $st = $this->ctx->tenant->prepare('SELECT GET_LOCK(:n, 10)');
        $st->execute([':n' => $nome]);
        if ((int) $st->fetchColumn() !== 1) {
            throw new \RuntimeException('Anexo em manutenção. Tente novamente.');
        }
        $this->locksAnexos[$nome] = true;
    }

    private function liberarAnexos(): void
    {
        $st = $this->ctx->tenant->prepare('SELECT RELEASE_LOCK(:n)');
        foreach (array_keys($this->locksAnexos) as $nome) {
            $st->execute([':n' => $nome]);
            $st->fetchColumn();
        }
        $this->locksAnexos = [];
    }

    private function removerAnexosNovosSemUso(array $anexos): void
    {
        $base = realpath(self::diretorioAnexos());
        $emUso = $this->ctx->tenant->prepare('SELECT 1 FROM educamail_anexos WHERE caminho_relativo = :c LIMIT 1');
        foreach ($anexos as $a) {
            if (empty($a['novo'])) {
                continue;
            }
            $emUso->execute([':c' => $a['caminho_relativo']]);
            $arquivo = $base ? realpath($base . '/' . $a['caminho_relativo']) : false;
            if (!$emUso->fetchColumn() && $arquivo && str_starts_with($arquivo, $base . DIRECTORY_SEPARATOR)) {
                @unlink($arquivo);
            }
        }
    }

    /** Envios de teste (configuração, modelo, campanha) por escola: protege reputação e quota. */
    public function exigirLimiteTestes(): void
    {
        $st = $this->ctx->tenant->query("SELECT COUNT(*) FROM educamail_mensagens WHERE origem_modulo = 'educamail'
                AND evento IN ('teste_configuracao', 'teste_modelo', 'campanha_teste') AND criado_em > NOW() - INTERVAL 1 HOUR");
        if ((int) $st->fetchColumn() >= self::LIMITE_TESTES_HORA) {
            throw new InvalidArgumentException('Limite de ' . self::LIMITE_TESTES_HORA . ' envios de teste por hora atingido. Tente mais tarde.');
        }
    }

    public function evento(int $mensagemId, string $tipo, string $origem, ?string $detalhe = null, ?string $externo = null, ?string $quando = null): void
    {
        $this->ctx->tenant->prepare('INSERT IGNORE INTO educamail_eventos (mensagem_id, tipo, origem, evento_externo_id, detalhe, ocorrido_em) VALUES (:m, :t, :o, :x, :d, :q)')
            ->execute([':m' => $mensagemId, ':t' => $tipo, ':o' => $origem, ':x' => $externo, ':d' => $detalhe !== null ? Sanitizador::erro($detalhe) : null, ':q' => $quando ?? date('Y-m-d H:i:s')]);
    }

    public static function diretorioAnexos(): string
    {
        return dirname(__DIR__, 4) . '/storage/educamail';
    }

    private function porChave(string $chave): ?array
    {
        $st = $this->ctx->tenant->prepare('SELECT id, estado FROM educamail_mensagens WHERE chave_idempotencia = :k');
        $st->execute([':k' => $chave]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Copia anexos para storage privado da escola, valida MIME real e tamanho. */
    private function prepararAnexos(array $anexos): array
    {
        if ($anexos === []) {
            return [];
        }
        $slug = defined('TENANT_SLUG') && TENANT_SLUG ? preg_replace('/[^a-z0-9_-]/i', '', (string) TENANT_SLUG) : 'escola-' . $this->ctx->escolaId;
        $relDir = $slug . '/anexos/' . date('Y/m');
        $dir = self::diretorioAnexos() . '/' . $relDir;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Não foi possível preparar o armazenamento de anexos.');
        }
        $total = 0;
        $saida = [];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        foreach ($anexos as $a) {
            $origem = is_array($a) ? (string) ($a['caminho'] ?? $a['path'] ?? '') : (string) $a;
            $nome = is_array($a) ? (string) ($a['nome'] ?? $a['name'] ?? '') : '';
            $real = realpath($origem);
            if ($real === false || !is_file($real) || !is_readable($real)) {
                throw new InvalidArgumentException('Anexo não encontrado.');
            }
            $mime = (string) finfo_file($finfo, $real);
            if (!in_array($mime, self::MIMES_ANEXO, true)) {
                throw new InvalidArgumentException('Tipo de anexo não permitido: ' . $mime);
            }
            $tamanho = (int) filesize($real);
            $total += $tamanho;
            if ($total > self::LIMITE_ANEXOS_BYTES) {
                throw new InvalidArgumentException('Anexos acima de 10 MB.');
            }
            $nome = $nome !== '' ? $nome : basename($real);
            $nome = mb_substr(preg_replace('/[^\pL\pN._ -]/u', '_', $nome) ?? 'anexo', 0, 190);
            $hash = hash_file('sha256', $real);
            $arquivo = $hash . '.bin';
            $destino = $dir . '/' . $arquivo;
            $this->travarAnexo($relDir . '/' . $arquivo);
            $novo = false;
            if (!is_file($destino)) {
                if (!copy($real, $destino)) {
                    throw new \RuntimeException('Falha ao guardar o anexo.');
                }
                $novo = true;
            }
            $saida[] = ['nome' => $nome, 'mime' => $mime, 'tamanho' => $tamanho, 'caminho_relativo' => $relDir . '/' . $arquivo, 'sha256' => $hash, 'novo' => $novo];
        }
        finfo_close($finfo);
        return $saida;
    }

    /** @return list<array{email:string,nome:?string}> */
    private static function destinatarios(mixed $para): array
    {
        $lista = is_string($para) ? [['email' => $para]] : (array) $para;
        $saida = [];
        foreach ($lista as $chave => $item) {
            if (is_string($item)) {
                $item = is_string($chave) ? ['email' => $chave, 'nome' => $item] : ['email' => $item];
            }
            $email = ValidadorEmail::normalizar((string) ($item['email'] ?? ''));
            $nome = trim((string) ($item['nome'] ?? ''));
            if (!ValidadorEmail::endereco($email)) {
                throw new InvalidArgumentException('Destinatário inválido.');
            }
            if (!ValidadorEmail::textoCabecalho($nome, 120)) {
                $nome = '';
            }
            $saida[$email] = ['email' => $email, 'nome' => $nome ?: null];
        }
        return array_values($saida);
    }

    private static function identificador(string $v, string $rotulo): string
    {
        if (!preg_match('/^[a-z0-9_.-]{2,60}$/D', $v)) {
            throw new InvalidArgumentException('Identificador de ' . $rotulo . ' inválido.');
        }
        return $v;
    }

    private static function data(mixed $v): ?string
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i:s');
        }
        if (is_string($v) && $v !== '' && strtotime($v) !== false) {
            return date('Y-m-d H:i:s', strtotime($v));
        }
        return null;
    }

    public static function textoDeHtml(string $html): string
    {
        $html = preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/div|/h[1-6]|/li|/tr)[^>]*>#i', "\n", $html) ?? $html;
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $texto) ?? $texto) ?? $texto);
    }
}
