<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;
use App\Infra\Services\MediaStorageService;

/**
 * Fotografias privadas do EducaClub. Regrava o arquivo para remover EXIF.
 */
class EducaClubMidiaService
{
    public const TIPO = 'educaclub';

    private MediaStorageService $storage;
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? $this->carregarConfig();
        $this->storage = new MediaStorageService($this->config);
    }

    /**
     * @param array<string, mixed> $arquivo um item de $_FILES normalizado
     * @return array{chave: string, miniatura_chave: string, mime: string, tamanho: int, largura: int, altura: int}
     */
    public function guardar(int $publicacaoId, int $anoLetivoId, array $arquivo, int $maxMb): array
    {
        return $this->guardarPasta(max(0, $anoLetivoId) . '/' . $publicacaoId, $arquivo, $maxMb);
    }

    /**
     * @param array<string, mixed> $arquivo
     * @return array{chave: string, miniatura_chave: string, mime: string, tamanho: int, largura: int, altura: int}
     */
    public function guardarPasta(string $pasta, array $arquivo, int $maxMb): array
    {
        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        $erro = (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($erro !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            throw new \InvalidArgumentException('Não foi possível receber a fotografia.');
        }
        $maxBytes = max(1, $maxMb) * 1024 * 1024;
        $tamanho = (int) ($arquivo['size'] ?? 0);
        if ($tamanho <= 0 || $tamanho > $maxBytes) {
            throw new \InvalidArgumentException('A fotografia passa do limite de ' . $maxMb . ' MB.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \InvalidArgumentException('Envie uma fotografia JPG, PNG ou WebP.');
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            throw new \RuntimeException('O servidor não consegue tratar a fotografia com segurança.');
        }

        $bin = (string) file_get_contents($tmp);
        $origem = @imagecreatefromstring($bin);
        if ($origem === false) {
            throw new \InvalidArgumentException('A fotografia está corrompida.');
        }
        $otimizada = $this->redimensionar($origem, 1600);
        if ($otimizada['imagem'] !== $origem) {
            imagedestroy($origem);
        }
        $miniatura = $this->redimensionar($otimizada['imagem'], 480);
        $arquivoCheio = $this->gravarJpeg($otimizada['imagem']);
        $arquivoMini = $this->gravarJpeg($miniatura['imagem']);
        $tamanhoFinal = (int) filesize($arquivoCheio);
        imagedestroy($otimizada['imagem']);
        if ($miniatura['imagem'] !== $otimizada['imagem']) {
            imagedestroy($miniatura['imagem']);
        }

        $pasta = trim($pasta, '/');
        $nome = bin2hex(random_bytes(16));
        $chave = $pasta . '/' . $nome . '.jpg';
        $chaveMini = $pasta . '/' . $nome . '_mini.jpg';
        $ok = $this->storage->put(self::TIPO, $chave, $arquivoCheio, 'image/jpeg')
            && $this->storage->put(self::TIPO, $chaveMini, $arquivoMini, 'image/jpeg');
        @unlink($arquivoCheio);
        @unlink($arquivoMini);
        if (!$ok) {
            throw new \RuntimeException('Não foi possível guardar a fotografia.');
        }

        return [
            'chave' => $chave,
            'miniatura_chave' => $chaveMini,
            'mime' => 'image/jpeg',
            'tamanho' => $tamanhoFinal > 0 ? $tamanhoFinal : $tamanho,
            'largura' => $otimizada['largura'],
            'altura' => $otimizada['altura'],
        ];
    }

    public function urlAssinada(string $chave, int $segundos = 300): ?string
    {
        if ($chave === '') {
            return null;
        }
        return $this->storage->getViewUrl(self::TIPO, $chave, basename($chave), $segundos);
    }

    public function entregar(string $chave, string $mime = 'image/jpeg'): void
    {
        $url = $this->urlAssinada($chave, 300);
        if (is_string($url) && $url !== '') {
            header('Cache-Control: private, max-age=60');
            header('Location: ' . $url, true, 302);
            exit;
        }
        if (!$this->transmitir($chave, $mime)) {
            http_response_code(404);
        }
        exit;
    }

    /**
     * Guarda o vídeo original. Duração e miniatura ficam para o cron.
     *
     * @param array<string, mixed> $arquivo
     * @return array{chave: string, miniatura_chave: ?string, mime: string, tamanho: int, largura: int, altura: int}
     */
    public function guardarVideo(string $pasta, array $arquivo, int $maxMb): array
    {
        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        $erro = (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($erro !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            throw new \InvalidArgumentException('Não foi possível receber o vídeo.');
        }
        $tamanho = (int) ($arquivo['size'] ?? 0);
        if ($tamanho <= 0 || $tamanho > max(1, $maxMb) * 1024 * 1024) {
            throw new \InvalidArgumentException('O vídeo passa do limite de ' . $maxMb . ' MB.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $extensoes = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];
        if (!isset($extensoes[$mime])) {
            throw new \InvalidArgumentException('Envie um vídeo MP4, WebM ou MOV.');
        }
        $chave = trim($pasta, '/') . '/' . bin2hex(random_bytes(16)) . '.' . $extensoes[$mime];
        if (!$this->storage->put(self::TIPO, $chave, $tmp, $mime)) {
            throw new \RuntimeException('Não foi possível guardar o vídeo.');
        }
        return [
            'chave' => $chave,
            'miniatura_chave' => null,
            'mime' => $mime,
            'tamanho' => $tamanho,
            'largura' => 0,
            'altura' => 0,
        ];
    }

    public function processarVideos($db, int $maxSegundos): int
    {
        $rows = $db->fetchAll(
            "SELECT id, chave, story_id FROM educaclub_midias WHERE tipo = 'video' AND status = 'processando' ORDER BY id ASC LIMIT 5"
        );
        $feitos = 0;
        foreach ($rows as $row) {
            try {
            $local = $this->caminhoLocal((string) $row['chave']);
            $duracao = $this->duracao($local);
            if ($duracao !== null && $duracao > $maxSegundos) {
                $db->update(
                    "UPDATE educaclub_midias SET status = 'falha' WHERE id = :id",
                    ['id' => (int) $row['id']]
                );
                @unlink($local);
                $feitos++;
                continue;
            }
            $mini = $this->miniaturaVideo($local, (string) $row['chave']);
            $db->update(
                "UPDATE educaclub_midias
                 SET status = 'pronta', duracao_segundos = :duracao, miniatura_chave = COALESCE(:mini, miniatura_chave)
                 WHERE id = :id",
                [
                    'id' => (int) $row['id'],
                    'duracao' => $duracao !== null ? (int) round($duracao) : null,
                    'mini' => $mini,
                ]
            );
            if (!is_file((string) $this->storage->getLocalPath(self::TIPO, (string) $row['chave']))) {
                @unlink($local);
            }
            if (!empty($row['story_id'])) {
                $story = $db->fetch('SELECT * FROM educaclub_stories WHERE id = :id', ['id' => (int) $row['story_id']]);
                if ($story && ($story['status'] ?? '') === 'publicada') {
                    (new EducaClubNotificacaoService($db))->avisarAlcance(
                        (string) $story['alcance'],
                        'educaclub_story_publicos',
                        'story_id',
                        (int) $story['id'],
                        'Novo story da turma.',
                        '/educaclub'
                    );
                }
            }
            $feitos++;
            } catch (\Throwable $e) {
                $db->update("UPDATE educaclub_midias SET status = 'falha' WHERE id = :id", ['id' => (int) $row['id']]);
            }
        }
        return $feitos;
    }

    private function caminhoLocal(string $chave): string
    {
        $local = $this->storage->getLocalPath(self::TIPO, $chave);
        if (is_string($local) && is_file($local)) {
            return $local;
        }
        $bin = $this->storage->getContents(self::TIPO, $chave);
        $tmp = tempnam(sys_get_temp_dir(), 'esvid');
        if ($tmp === false || !is_string($bin) || file_put_contents($tmp, $bin) === false) {
            throw new \RuntimeException('Não foi possível ler o vídeo para processar.');
        }
        return $tmp;
    }

    private function duracao(string $arquivo): ?float
    {
        $ffprobe = trim((string) shell_exec('command -v ffprobe 2>/dev/null'));
        if ($ffprobe === '') {
            return null;
        }
        $comando = escapeshellarg($ffprobe) . ' -v error -show_entries format=duration -of default=nw=1:nk=1 ' . escapeshellarg($arquivo);
        $saida = trim((string) shell_exec($comando . ' 2>/dev/null'));
        return is_numeric($saida) ? (float) $saida : null;
    }

    private function miniaturaVideo(string $arquivo, string $chave): ?string
    {
        $ffmpeg = trim((string) shell_exec('command -v ffmpeg 2>/dev/null'));
        if ($ffmpeg === '') {
            return null;
        }
        $destino = tempnam(sys_get_temp_dir(), 'esthumb');
        if ($destino === false) {
            return null;
        }
        $jpg = $destino . '.jpg';
        $comando = escapeshellarg($ffmpeg) . ' -y -ss 1 -i ' . escapeshellarg($arquivo) . ' -frames:v 1 -vf scale=480:-1 ' . escapeshellarg($jpg);
        shell_exec($comando . ' 2>/dev/null');
        @unlink($destino);
        if (!is_file($jpg)) {
            return null;
        }
        $miniChave = preg_replace('/\.[a-z0-9]+$/i', '_mini.jpg', $chave) ?: ($chave . '_mini.jpg');
        $ok = $this->storage->put(self::TIPO, $miniChave, $jpg, 'image/jpeg');
        @unlink($jpg);
        return $ok ? $miniChave : null;
    }

    public function transmitir(string $chave, string $mime = 'image/jpeg'): bool
    {
        return $this->storage->streamInline(self::TIPO, $chave, basename($chave), $mime);
    }

    /**
     * @return array{imagem: \GdImage, largura: int, altura: int}
     */
    private function redimensionar(\GdImage $origem, int $maximo): array
    {
        $largura = imagesx($origem);
        $altura = imagesy($origem);
        if ($largura <= $maximo && $altura <= $maximo) {
            return ['imagem' => $origem, 'largura' => $largura, 'altura' => $altura];
        }
        $razao = min($maximo / $largura, $maximo / $altura);
        $novaLargura = max(1, (int) round($largura * $razao));
        $novaAltura = max(1, (int) round($altura * $razao));
        $destino = imagecreatetruecolor($novaLargura, $novaAltura);
        $branco = imagecolorallocate($destino, 255, 255, 255);
        imagefill($destino, 0, 0, $branco);
        imagecopyresampled($destino, $origem, 0, 0, 0, 0, $novaLargura, $novaAltura, $largura, $altura);
        return ['imagem' => $destino, 'largura' => $novaLargura, 'altura' => $novaAltura];
    }

    private function gravarJpeg(\GdImage $imagem): string
    {
        $caminho = tempnam(sys_get_temp_dir(), 'esimg');
        if ($caminho === false || !imagejpeg($imagem, $caminho, 82)) {
            throw new \RuntimeException('Não foi possível comprimir a fotografia.');
        }
        return $caminho;
    }

    private function carregarConfig(): array
    {
        $caminho = dirname(__DIR__, 4) . '/config/app.php';
        $config = is_file($caminho) ? require $caminho : [];
        return is_array($config) ? $config : [];
    }
}
