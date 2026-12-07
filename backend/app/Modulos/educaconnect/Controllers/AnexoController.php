<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Core\Database;
use App\Core\FeatureGate;
use App\Painel\Admin\Controllers\AdminBaseController;
use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use App\Modulos\EducaConnect\Services\IntegracaoMetaService as Meta;
use App\Modulos\EducaConnect\Services\MidiaService;
use App\Modulos\EducaConnect\Services\RespostaService;

final class AnexoController extends AdminBaseController
{
    private function permitido(string $acao): bool
    {
        if (!defined('TENANT_ID') || !TENANT_ID || !FeatureGate::isModuleEnabled('educaconnect')) {
            http_response_code(403);
            return false;
        }
        return $this->enforceAdminPermissionKey('educaconnect_' . $acao);
    }

    private function token(string $numero): string
    {
        $consulta = Database::createMasterPdo()->prepare("SELECT credencial_cifrada FROM ec_ativos WHERE escola_id=? AND tipo='numero' AND identificador=? AND ativo=1");
        $consulta->execute([TENANT_ID, $numero]);
        $valor = $consulta->fetchColumn();
        if (!$valor) {
            throw new \RuntimeException('Número desconectado.');
        }
        return Meta::decifrar($valor);
    }

    public function enviar(): void
    {
        if (!$this->permitido('enviar')) {
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(403);
            return;
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        $usuario = (int) $this->auth->getUser()['id'];
        $elegivel = $this->db->fetch(
            "SELECT c.numero_meta FROM ec_conversas c
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id
             WHERE c.id=? AND c.atendente_id=?
               AND (c.numero_meta LIKE 'qr:%' OR c.ultima_entrada>UTC_TIMESTAMP()-INTERVAL 24 HOUR)",
            [$id, $usuario]
        );
        $arquivo = $_FILES['arquivo']['tmp_name'] ?? '';
        $numeroMeta = (string) ($elegivel['numero_meta'] ?? '');
        $ehQr = str_starts_with($numeroMeta, 'qr:');
        $ehOficial = ctype_digit($numeroMeta);
        if (!$elegivel || (!$ehQr && !$ehOficial) || !is_uploaded_file($arquivo)) {
            $this->json(['erro' => 'Anexo ou atendimento indisponível.'], 422);
            return;
        }
        try {
            if ($ehQr) {
                $dados = MidiaService::armazenar($this->config, $arquivo);
                $nome = basename((string) ($_FILES['arquivo']['name'] ?? 'anexo'));
                $nome = preg_replace('/[^\w.\- ()\[\]]+/u', '_', $nome) ?? 'anexo';
                if ($nome !== '') {
                    $dados['nome_arquivo'] = mb_substr($nome, 0, 120);
                }
                $mimeGravacao = in_array((string) ($dados['mime'] ?? ''), ['audio/webm', 'audio/ogg', 'video/webm'], true);
                if (!empty($_POST['ptt']) && ($dados['tipo'] ?? '') === 'audio' && $mimeGravacao) {
                    $dados['ptt'] = true;
                }
            } else {
                [$mime] = MidiaService::tipo($arquivo);
                $metaId = (new Meta())->carregarMidia($numeroMeta, $this->token($numeroMeta), $arquivo, $mime);
                $dados = MidiaService::armazenar($this->config, $arquivo);
                $dados['id'] = $metaId;
            }
            if (!(new RespostaService($this->db->getPdo(), is_array($this->config) ? $this->config : []))->enfileirar(
                $id,
                $usuario,
                'Anexo',
                $this->chaveCliente(),
                $dados
            )) {
                throw new \RuntimeException('Atendimento alterado.');
            }
        } catch (\RuntimeException $e) {
            $this->json(['erro' => 'Não foi possível validar ou enviar o anexo.'], 422);
            return;
        }

        if ($ehQr) {
            $this->agendarDespachoQr();
        }

        $querJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
        if ($querJson) {
            $chave = $this->chaveCliente();
            $msg = $this->db->fetch(
                'SELECT id,tipo,direcao,conteudo,estado,criada_em FROM ec_mensagens WHERE conversa_id=? AND chave_cliente=? LIMIT 1',
                [$id, $chave]
            );
            $this->json([
                'ok' => true,
                'conversa' => $id,
                'mensagem' => $msg ? $this->serializarMensagem($msg) : null,
            ]);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa=' . $id);
    }

    private function chaveCliente(): string
    {
        return (string) ($_POST['chave'] ?? '');
    }

    /** @param array<string,mixed> $item */
    private function serializarMensagem(array $item): array
    {
        $conteudo = json_decode((string) ($item['conteudo'] ?? ''), true);
        if (!is_array($conteudo)) {
            $conteudo = [];
        }
        $criada = (string) ($item['criada_em'] ?? '');
        $hora = '';
        if ($criada !== '') {
            $ts = strtotime($criada . ' UTC');
            if ($ts !== false) {
                $hora = date('H:i', $ts);
            }
        }
        return [
            'id' => (int) $item['id'],
            'tipo' => (string) ($item['tipo'] ?? 'document'),
            'direcao' => (string) ($item['direcao'] ?? 'saida'),
            'estado' => (string) ($item['estado'] ?? 'queued'),
            'corpo' => (string) ($conteudo['body'] ?? 'Anexo'),
            'autor_nome' => trim((string) ($conteudo['autor_nome'] ?? '')),
            'hora' => $hora,
            'anexo' => MidiaService::urlAnexo((string) ($item['tipo'] ?? ''), (int) $item['id'], (string) ($conteudo['mime'] ?? '')),
        ];
    }

    private function agendarDespachoQr(): void
    {
        $escola = (int) TENANT_ID;
        $pdo = $this->db->getPdo();
        $config = is_array($this->config) ? $this->config : [];
        register_shutdown_function(static function () use ($escola, $pdo, $config): void {
            if ($escola < 1) {
                return;
            }
            try {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                $canal = CanalQrTesteService::daEscola($escola);
                if (!$canal) {
                    return;
                }
                $servico = new RespostaService($pdo, $config);
                for ($i = 0; $i < 5; ++$i) {
                    if (!$servico->despachar($canal->identificador(), '', $canal)) {
                        break;
                    }
                }
            } catch (\Throwable $erro) {
                // Cron educaconnect_enviar cobre falhas.
            }
        });
    }

    /**
     * @param array<string,mixed> $mensagem
     * @param array<string,mixed> $dados
     * @return array<string,mixed>
     */
    private function guardarMidiaRemota(int $id, array $mensagem, array $dados): array
    {
        $trava = fopen(sys_get_temp_dir() . '/ec-midia-' . $id . '.lock', 'c');
        if ($trava === false) {
            throw new \RuntimeException('Anexo indisponível.');
        }
        $tmp = '';
        try {
            flock($trava, LOCK_EX);
            $atual = $this->db->fetch('SELECT numero_meta,conteudo,id_meta FROM ec_mensagens WHERE id=?', [$id]);
            $gravado = json_decode((string) ($atual['conteudo'] ?? ''), true);
            if (!is_array($gravado)) {
                $gravado = $dados;
            }
            if (!empty($gravado['chave']) && preg_match('/^[a-f0-9]{48}$/D', (string) $gravado['chave'])) {
                return $gravado;
            }
            if (!empty($gravado['indisponivel'])) {
                throw new \RuntimeException('Anexo indisponível.');
            }
            $idRemoto = trim((string) ($gravado['id'] ?? $atual['id_meta'] ?? ''));
            $numero = (string) ($atual['numero_meta'] ?? $mensagem['numero_meta'] ?? '');
            if ($idRemoto === '') {
                throw new \RuntimeException('Anexo indisponível.');
            }
            try {
                if (str_starts_with($numero, 'qr:')) {
                    $canal = CanalQrTesteService::daEscola((int) TENANT_ID);
                    if (!$canal) {
                        throw new \RuntimeException('Anexo indisponível.');
                    }
                    $tmp = $canal->copiarMidia($idRemoto);
                    $salvo = MidiaService::armazenar(is_array($this->config) ? $this->config : [], $tmp, MidiaService::LIMITE_RECEBIDA, true);
                } else {
                    $tmp = tempnam(sys_get_temp_dir(), 'ec_') ?: '';
                    if ($tmp === '') {
                        throw new \RuntimeException('Anexo indisponível.');
                    }
                    (new Meta())->baixarMidia($numero, $this->token($numero), $idRemoto, $tmp);
                    $salvo = MidiaService::armazenar(is_array($this->config) ? $this->config : [], $tmp, MidiaService::LIMITE, true);
                }
            } catch (\RuntimeException $erro) {
                $mensagemErro = $erro->getMessage();
                if (str_contains($mensagemErro, 'não permitido') || str_contains($mensagemErro, 'grande demais') || str_contains($mensagemErro, '5 MiB')) {
                    $gravado['indisponivel'] = true;
                    $this->db->getPdo()->prepare('UPDATE ec_mensagens SET conteudo=? WHERE id=?')->execute([
                        json_encode($gravado, JSON_THROW_ON_ERROR),
                        $id,
                    ]);
                }
                throw $erro;
            }
            $gravado = array_merge($gravado, $salvo);
            $this->db->getPdo()->prepare('UPDATE ec_mensagens SET conteudo=? WHERE id=?')->execute([
                json_encode($gravado, JSON_THROW_ON_ERROR),
                $id,
            ]);
            return $gravado;
        } finally {
            if ($tmp !== '' && is_file($tmp)) {
                unlink($tmp);
            }
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }

    public function baixar(string $arquivo = ''): void
    {
        if (!$this->permitido('visualizar')) {
            return;
        }
        $id = (int) ($_GET['id'] ?? 0);
        if (preg_match('/^(\d+)\.(m4a|mp3|aac)$/', $arquivo, $encaixe)) {
            $id = (int) $encaixe[1];
        }
        $m = $this->db->fetch(
            "SELECT m.numero_meta,m.conteudo,m.direcao FROM ec_mensagens m
             JOIN ec_conversas c ON c.id=m.conversa_id
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             WHERE m.id=? AND e.usuario_id=? AND m.tipo IN ('image','audio','video','document')",
            [$id, $this->auth->getUser()['id']]
        );
        if (!$m) {
            http_response_code(404);
            return;
        }
        $dados = json_decode($m['conteudo'], true);
        if (!is_array($dados)) {
            $dados = [];
        }
        try {
            if (empty($dados['chave'])) {
                $dados = $this->guardarMidiaRemota($id, $m, $dados);
            }
            $bytes = MidiaService::ler($this->config, $dados['chave']);
        } catch (\RuntimeException $e) {
            http_response_code(422);
            return;
        }
        $permitidos = [
            'image/png' => 'image',
            'image/jpeg' => 'image',
            'image/webp' => 'image',
            'image/gif' => 'image',
            'application/pdf' => 'document',
            'audio/mpeg' => 'audio',
            'audio/ogg' => 'audio',
            'audio/webm' => 'audio',
            'audio/mp4' => 'audio',
            'audio/aac' => 'audio',
            'audio/x-m4a' => 'audio',
            'video/webm' => 'audio',
            'video/mp4' => 'video',
        ];
        $mime = (string) ($dados['mime'] ?? '');
        if ($mime === 'audio/x-m4a') {
            $mime = 'audio/mp4';
        }
        $tipoMidia = $permitidos[$mime] ?? '';
        if ($tipoMidia === '') {
            $mime = 'application/octet-stream';
        }
        if ($tipoMidia === 'audio') {
            [$bytes, $mime] = $this->audioParaReproducao($id, is_array($dados) ? $dados : [], $bytes, $mime);
        }
        $inline = in_array($tipoMidia, ['image', 'audio', 'video'], true);
        $nome = match ($mime) {
            'audio/mp4' => 'audio.m4a',
            'audio/mpeg' => 'audio.mp3',
            'audio/aac' => 'audio.aac',
            'audio/ogg' => 'audio.ogg',
            'audio/webm' => 'audio.webm',
            default => 'anexo-' . $id,
        };
        $this->responderMidia($bytes, $mime, $inline, $nome);
    }

    /**
     * WebM e Ogg não tocam no Safari. A versão em m4a é gravada uma vez e reaproveitada.
     * @param array<string,mixed> $dados
     * @return array{0:string,1:string}
     */
    private function audioParaReproducao(int $id, array $dados, string $bytes, string $mime): array
    {
        if (!in_array($mime, ['audio/webm', 'video/webm', 'audio/ogg'], true)) {
            return [$bytes, $mime === 'video/webm' ? 'audio/webm' : $mime];
        }
        $chave = (string) ($dados['chave_reproducao'] ?? '');
        if (preg_match('/^[a-f0-9]{48}$/D', $chave)) {
            try {
                return [MidiaService::ler(is_array($this->config) ? $this->config : [], $chave), 'audio/mp4'];
            } catch (\RuntimeException $e) {
                $chave = '';
            }
        }
        $trava = fopen(sys_get_temp_dir() . '/ec-audio-' . $id . '.lock', 'c');
        if ($trava === false) {
            return [$bytes, $mime === 'video/webm' ? 'audio/webm' : $mime];
        }
        try {
            flock($trava, LOCK_EX);
            $atual = $this->db->fetch('SELECT conteudo FROM ec_mensagens WHERE id=?', [$id]);
            $gravado = json_decode((string) ($atual['conteudo'] ?? ''), true);
            if (!is_array($gravado)) {
                $gravado = $dados;
            }
            $chave = (string) ($gravado['chave_reproducao'] ?? '');
            if (preg_match('/^[a-f0-9]{48}$/D', $chave)) {
                try {
                    return [MidiaService::ler(is_array($this->config) ? $this->config : [], $chave), 'audio/mp4'];
                } catch (\RuntimeException $e) {
                    unset($gravado['chave_reproducao']);
                }
            }
            $pronto = $this->converterParaM4a($bytes);
            if ($pronto === null) {
                return [$bytes, $mime === 'video/webm' ? 'audio/webm' : $mime];
            }
            $this->guardarReproducao($id, $gravado, $pronto);
            return [$pronto, 'audio/mp4'];
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }

    /** @param array<string,mixed> $dados */
    private function guardarReproducao(int $id, array $dados, string $m4a): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ecm');
        if ($tmp === false || file_put_contents($tmp, $m4a) === false) {
            if (is_string($tmp) && is_file($tmp)) {
                unlink($tmp);
            }
            return;
        }
        try {
            $guardado = MidiaService::armazenar(is_array($this->config) ? $this->config : [], $tmp);
        } catch (\RuntimeException $e) {
            return;
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        $dados['chave_reproducao'] = $guardado['chave'];
        $this->db->getPdo()->prepare('UPDATE ec_mensagens SET conteudo=? WHERE id=?')
            ->execute([json_encode($dados, JSON_UNESCAPED_UNICODE), $id]);
    }

    private function converterParaM4a(string $bytes): ?string
    {
        if (!function_exists('proc_open')) {
            return null;
        }
        $ffmpeg = $this->caminhoFfmpeg();
        if ($ffmpeg === null) {
            return null;
        }
        $origem = tempnam(sys_get_temp_dir(), 'eca');
        if ($origem === false) {
            return null;
        }
        $destino = $origem . '.m4a';
        if (file_put_contents($origem, $bytes) === false) {
            unlink($origem);
            return null;
        }
        $processo = proc_open(
            [$ffmpeg, '-y', '-i', $origem, '-vn', '-c:a', 'aac', '-b:a', '64k', '-movflags', '+faststart', $destino],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']],
            $pipes
        );
        $pronto = null;
        if (is_resource($processo)) {
            $limite = time() + 20;
            do {
                $estado = proc_get_status($processo);
                if (!$estado['running']) {
                    break;
                }
                if (time() >= $limite) {
                    proc_terminate($processo);
                    break;
                }
                usleep(100000);
            } while (true);
            $codigo = proc_close($processo);
            if ($codigo === 0 && is_file($destino)) {
                $lido = file_get_contents($destino);
                $pronto = is_string($lido) && $lido !== '' ? $lido : null;
            }
        }
        if (is_file($origem)) {
            unlink($origem);
        }
        if (is_file($destino)) {
            unlink($destino);
        }
        return $pronto;
    }

    private function caminhoFfmpeg(): ?string
    {
        foreach (['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg', '/opt/homebrew/bin/ffmpeg'] as $caminho) {
            if (is_executable($caminho)) {
                return $caminho;
            }
        }
        if (!function_exists('exec')) {
            return null;
        }
        $saida = [];
        $codigo = 1;
        exec('command -v ffmpeg 2>/dev/null', $saida, $codigo);
        $candidato = trim((string) ($saida[0] ?? ''));
        return ($codigo === 0 && $candidato !== '' && is_executable($candidato)) ? $candidato : null;
    }

    private function responderMidia(string $bytes, string $mime, bool $inline, string $nome): void
    {
        $tamanho = strlen($bytes);
        $inicio = 0;
        $fim = max(0, $tamanho - 1);
        $parcial = false;
        $faixa = trim((string) ($_SERVER['HTTP_RANGE'] ?? ''));
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $faixa, $m) && ($m[1] !== '' || $m[2] !== '')) {
            $parcial = true;
            if ($m[1] === '') {
                $inicio = max(0, $tamanho - (int) $m[2]);
            } else {
                $inicio = (int) $m[1];
                if ($m[2] !== '') {
                    $fim = min($fim, (int) $m[2]);
                }
            }
            if ($tamanho === 0 || $inicio > $fim || $inicio >= $tamanho) {
                header('Content-Range: bytes */' . $tamanho);
                http_response_code(416);
                return;
            }
        }
        $trecho = substr($bytes, $inicio, $fim - $inicio + 1);
        header('X-Content-Type-Options: nosniff');
        header('Accept-Ranges: bytes');
        header('Cache-Control: private, no-cache');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nome . '"');
        header('Content-Length: ' . strlen($trecho));
        if ($parcial) {
            header('Content-Range: bytes ' . $inicio . '-' . $fim . '/' . $tamanho);
            http_response_code(206);
        }
        echo $trecho;
    }
}
