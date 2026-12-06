<?php

namespace App\Modulos\EducaMail\Services;

use InvalidArgumentException;
use PDO;

/**
 * Modelos versionados. Placeholders {{variavel}} só da lista do modelo; valores sempre escapados
 * no HTML; variáveis *_url aceitam apenas http(s). HTML da escola passa pelo HTMLPurifier.
 */
final class ModeloService
{
    private static ?array $padroes = null;
    private static ?\HTMLPurifier $purificador = null;

    public function __construct(private PDO $tenant)
    {
    }

    public static function padroes(): array
    {
        return self::$padroes ??= require dirname(__DIR__) . '/Padroes/modelos.php';
    }

    /** Modelo efetivo: versão ativa mais recente da escola, senão o padrão. */
    public function efetivo(string $chave): array
    {
        $padrao = self::padroes()[$chave] ?? throw new InvalidArgumentException('Modelo desconhecido.');
        $st = $this->tenant->prepare('SELECT * FROM educamail_modelos WHERE chave = :c AND ativo = 1 ORDER BY versao DESC LIMIT 1');
        $st->execute([':c' => $chave]);
        $proprio = $st->fetch(PDO::FETCH_ASSOC);
        if ($proprio) {
            return ['chave' => $chave, 'versao' => (int) $proprio['versao'], 'origem' => 'escola', 'assunto' => $proprio['assunto'], 'html' => $proprio['html'], 'texto' => $proprio['texto'], 'variaveis' => $padrao['variaveis'], 'rotulo' => $padrao['rotulo'], 'modulo' => $padrao['modulo']];
        }
        return ['chave' => $chave, 'versao' => (int) $padrao['versao'], 'origem' => 'padrao'] + $padrao;
    }

    /** @return array{assunto:string,html:string,texto:string,versao:int,chave:string} */
    public function renderizar(string $chave, array $variaveis): array
    {
        $m = $this->efetivo($chave);
        return [
            'chave' => $chave,
            'versao' => $m['versao'],
            'assunto' => self::substituir($m['assunto'], $variaveis, $m['variaveis'], 'texto', true),
            'html' => self::substituir($m['html'], $variaveis, $m['variaveis'], 'html'),
            'texto' => self::substituir($m['texto'], $variaveis, $m['variaveis'], 'texto'),
        ];
    }

    /** Valores fictícios para prévia e teste controlado; nunca dados reais de aluno/família. */
    public static function exemplos(array $variaveis, string $nomeEscola = 'Escola Exemplo'): array
    {
        $fixos = ['nome' => 'Maria Exemplo', 'nome_escola' => $nomeEscola, 'validade' => '1 hora', 'modalidade' => 'EducaMail compartilhado', 'data_hora' => date('d/m/Y H:i')];
        $saida = [];
        foreach ($variaveis as $v) {
            $saida[$v] = $fixos[$v] ?? (str_ends_with($v, '_url') ? 'https://exemplo.invalid/' . $v : '[' . $v . ']');
        }
        return $saida;
    }

    /** @return array{assunto:string,html:string,texto:string,versao:int,chave:string} */
    public function previa(string $chave, string $nomeEscola = 'Escola Exemplo'): array
    {
        return $this->renderizar($chave, self::exemplos($this->efetivo($chave)['variaveis'], $nomeEscola));
    }

    /** Teste controlado: modelo efetivo com dados fictícios, só para o e-mail do próprio usuário. */
    public static function enviarTeste(Contexto $ctx, string $chave, string $emailUsuario, ?int $usuarioId): int
    {
        if (!(new ConfiguracaoEscolaService($ctx))->ativo()) {
            throw new InvalidArgumentException('Ative o envio da escola antes de testar modelos.');
        }
        $servico = new self($ctx->tenant);
        $modelo = $servico->efetivo($chave);
        $envio = new EducaMailService($ctx);
        $envio->exigirLimiteTestes();
        $r = $envio->enfileirar([
            'modulo' => 'educamail', 'evento' => 'teste_modelo', 'categoria' => 'transacional', 'departamento' => 'geral',
            'para' => $emailUsuario, 'modelo' => $chave,
            'variaveis' => self::exemplos($modelo['variaveis'], (new ControleEscolaService($ctx->master()))->nomeEscola($ctx->escolaId)),
            'chave_idempotencia' => 'teste-modelo-' . bin2hex(random_bytes(8)), 'criado_por' => $usuarioId,
        ]);
        AuditoriaService::escola($ctx->tenant, $usuarioId, 'modelo_teste', $chave . ' v' . $modelo['versao']);
        return (int) $r[0]['id'];
    }

    public function salvar(string $chave, string $assunto, string $html, string $texto, ?int $usuarioId): int
    {
        $padrao = self::padroes()[$chave] ?? throw new InvalidArgumentException('Modelo desconhecido.');
        $assunto = trim($assunto);
        if ($assunto === '' || mb_strlen($assunto) > 255 || preg_match('/[\r\n]/', $assunto)) {
            throw new InvalidArgumentException('Assunto inválido.');
        }
        if (trim($texto) === '') {
            throw new InvalidArgumentException('A versão em texto é obrigatória (clientes sem HTML).');
        }
        foreach ([$assunto, $html, $texto] as $parte) {
            self::validarPlaceholders($parte, $padrao['variaveis']);
        }
        $html = self::purificar($html);
        $this->tenant->beginTransaction();
        try {
            $st = $this->tenant->prepare('SELECT COALESCE(MAX(versao), :p) + 1 FROM educamail_modelos WHERE chave = :c');
            $st->execute([':c' => $chave, ':p' => (int) $padrao['versao']]);
            $versao = (int) $st->fetchColumn();
            $this->tenant->prepare('UPDATE educamail_modelos SET ativo = 0 WHERE chave = :c')->execute([':c' => $chave]);
            $this->tenant->prepare('INSERT INTO educamail_modelos (chave, versao, modulo, assunto, html, texto, ativo, criado_por) VALUES (:c, :v, :m, :a, :h, :t, 1, :u)')
                ->execute([':c' => $chave, ':v' => $versao, ':m' => $padrao['modulo'], ':a' => $assunto, ':h' => $html, ':t' => $texto, ':u' => $usuarioId]);
            $this->tenant->commit();
        } catch (\Throwable $e) {
            $this->tenant->rollBack();
            throw $e;
        }
        AuditoriaService::escola($this->tenant, $usuarioId, 'modelo_salvo', $chave . ' v' . $versao);
        return $versao;
    }

    public function restaurarPadrao(string $chave, ?int $usuarioId): void
    {
        if (!isset(self::padroes()[$chave])) {
            throw new InvalidArgumentException('Modelo desconhecido.');
        }
        $this->tenant->prepare('UPDATE educamail_modelos SET ativo = 0 WHERE chave = :c')->execute([':c' => $chave]);
        AuditoriaService::escola($this->tenant, $usuarioId, 'modelo_restaurado', $chave);
    }

    public function versoes(string $chave): array
    {
        $st = $this->tenant->prepare('SELECT id, versao, assunto, ativo, criado_por, criado_em FROM educamail_modelos WHERE chave = :c ORDER BY versao DESC LIMIT 50');
        $st->execute([':c' => $chave]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<string> $permitidas */
    public static function substituir(string $modelo, array $valores, array $permitidas, string $modo, bool $linhaUnica = false): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z][a-z0-9_]{0,40})\s*\}\}/', static function ($m) use ($valores, $permitidas, $modo, $linhaUnica) {
            $nome = $m[1];
            if (!in_array($nome, $permitidas, true)) {
                return '';
            }
            $valor = (string) ($valores[$nome] ?? '');
            if (str_ends_with($nome, '_url') && !preg_match('#^https?://[^\s"\'<>]+$#i', $valor)) {
                $valor = '';
            }
            if ($linhaUnica) {
                $valor = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $valor) ?? '');
            }
            return $modo === 'html' ? htmlspecialchars($valor, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $valor;
        }, $modelo);
    }

    /** @param list<string> $permitidas */
    public static function validarPlaceholders(string $texto, array $permitidas): void
    {
        preg_match_all('/\{\{\s*([^}]*)\s*\}\}/', $texto, $m);
        foreach ($m[1] as $nome) {
            if (!in_array(trim($nome), $permitidas, true)) {
                throw new InvalidArgumentException('Variável não permitida: {{' . trim($nome) . '}}. Use: ' . implode(', ', $permitidas) . '.');
            }
        }
    }

    /** HTML da escola: tags de e-mail seguras, links só http(s)/mailto. Placeholders sobrevivem como marcadores. */
    public static function purificar(string $html): string
    {
        $marcadores = [];
        $html = (string) preg_replace_callback('/\{\{\s*([a-z][a-z0-9_]{0,40})\s*\}\}/', static function ($m) use (&$marcadores) {
            $chave = 'EMVAR' . strtoupper(bin2hex($m[1])) . 'FIM';
            $marcadores[$chave] = '{{' . $m[1] . '}}';
            return $chave;
        }, $html);
        $limpo = self::purificador()->purify($html);
        $limpo = strtr($limpo, $marcadores);
        foreach ($marcadores as $chave => $valor) {
            $limpo = str_replace('https://educamail.invalid/' . $chave, $valor, $limpo);
        }
        return trim($limpo);
    }

    private static function purificador(): \HTMLPurifier
    {
        if (self::$purificador !== null) {
            return self::$purificador;
        }
        $config = \HTMLPurifier_Config::createDefault();
        $cache = dirname(__DIR__, 4) . '/storage/cache/htmlpurifier';
        if (!is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }
        if (is_dir($cache) && is_writable($cache)) {
            $config->set('Cache.SerializerPath', $cache);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }
        $config->set('HTML.Allowed', 'p[style],br,strong,b,em,i,u,a[href|title],ul,ol,li,h1,h2,h3,h4,blockquote,hr,span[style],div[style],img[src|alt|width|height],table[width|style],thead,tbody,tr,td[style|colspan|align],th[style|colspan|align]');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('CSS.AllowedProperties', ['color', 'background-color', 'font-size', 'font-weight', 'text-align', 'padding', 'margin', 'border', 'width']);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.DefinitionID', 'educamail-modelo-v1');
        $config->set('HTML.DefinitionRev', 1);
        return self::$purificador = new \HTMLPurifier($config);
    }
}
