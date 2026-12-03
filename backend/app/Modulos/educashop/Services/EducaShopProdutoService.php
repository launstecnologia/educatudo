<?php

namespace App\Modulos\EducaShop\Services;

use App\Modulos\EducaShop\Models\EducaShopProdutoModel;

class EducaShopProdutoService
{
    private EducaShopProdutoModel $model;

    public function __construct(?EducaShopProdutoModel $model = null)
    {
        $this->model = $model ?? new EducaShopProdutoModel();
    }

    public function findById(int $id): ?array
    {
        $p = $this->model->findById($id);
        return $p ? $this->enriquecer($p) : null;
    }

    /** @return list<array<string,mixed>> */
    public function listarAdmin(?string $status = null): array
    {
        return array_map([$this, 'enriquecer'], $this->model->listarAdmin($status));
    }

    /** @return list<array<string,mixed>> */
    public function listarVitrine(): array
    {
        $lista = [];
        foreach ($this->model->listarVitrine() as $p) {
            $e = $this->enriquecer($p);
            if (!empty($e['controla_estoque']) && (int) $e['disponivel'] <= 0) {
                $e['esgotado'] = true;
            } else {
                $e['esgotado'] = false;
            }
            $lista[] = $e;
        }
        return $lista;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{success:bool,error?:string,id?:int}
     */
    public function salvar(?int $id, array $input): array
    {
        $nome = trim((string) ($input['nome'] ?? ''));
        if ($nome === '') {
            return ['success' => false, 'error' => 'Nome é obrigatório.'];
        }
        $tipo = (string) ($input['tipo'] ?? 'fisico');
        if (!in_array($tipo, ['fisico', 'digital', 'servico'], true)) {
            $tipo = 'fisico';
        }
        $status = (string) ($input['status'] ?? 'rascunho');
        if (!in_array($status, ['rascunho', 'ativo', 'inativo', 'arquivado'], true)) {
            $status = 'rascunho';
        }
        $entrega = (string) ($input['entrega_tipo'] ?? 'retirada');
        if (!in_array($entrega, ['retirada', 'digital', 'servico'], true)) {
            $entrega = $tipo === 'digital' ? 'digital' : ($tipo === 'servico' ? 'servico' : 'retirada');
        }
        $precoCentavos = 0;
        if (isset($input['preco_reais']) && trim((string) $input['preco_reais']) !== '') {
            $raw = trim((string) $input['preco_reais']);
            $raw = str_replace(['R$', ' '], '', $raw);
            if (str_contains($raw, ',')) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            }
            $precoCentavos = max(0, (int) round(((float) $raw) * 100));
        } elseif (isset($input['preco_centavos'])) {
            $precoCentavos = max(0, (int) $input['preco_centavos']);
        }
        if ($precoCentavos <= 0) {
            return ['success' => false, 'error' => 'Preço deve ser maior que zero.'];
        }

        $slugBase = $this->slugify((string) ($input['slug'] ?? $nome));
        $slug = $this->slugUnico($slugBase, $id);
        if (!empty($input['controla_estoque_enviado'])) {
            $controla = !empty($input['controla_estoque']) ? 1 : 0;
        } else {
            $controla = $tipo === 'digital' ? 0 : 1;
        }
        $destaque = !empty($input['destaque_enviado'])
            ? (!empty($input['destaque']) ? 1 : 0)
            : (!empty($input['destaque']) ? 1 : 0);
        $dados = [
            'nome' => mb_substr($nome, 0, 200),
            'slug' => $slug,
            'tipo' => $tipo,
            'descricao_curta' => mb_substr(trim((string) ($input['descricao_curta'] ?? '')), 0, 500) ?: null,
            'descricao' => trim((string) ($input['descricao'] ?? '')) ?: null,
            'sku' => trim((string) ($input['sku'] ?? '')) ?: null,
            'preco_centavos' => $precoCentavos,
            'controla_estoque' => $controla,
            'estoque_minimo' => max(0, (int) ($input['estoque_minimo'] ?? 0)),
            'status' => $status,
            'destaque' => $destaque,
            'imagem_url' => $this->sanitizarUrl(trim((string) ($input['imagem_url'] ?? ''))),
            'entrega_tipo' => $entrega,
        ];

        $arquivo = is_array($input['imagem_arquivo'] ?? null) ? $input['imagem_arquivo'] : null;
        $temUpload = $arquivo !== null
            && (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($temUpload) {
            $upload = $this->guardarFoto($arquivo);
            if (!($upload['success'] ?? false)) {
                return ['success' => false, 'error' => $upload['error'] ?? 'Falha no upload da foto.'];
            }
            $dados['imagem_url'] = $upload['url'];
        } elseif (!empty($input['remover_imagem'])) {
            $dados['imagem_url'] = null;
        }

        if ($id === null || $id <= 0) {
            $dados['estoque_fisico'] = max(0, (int) ($input['estoque_fisico'] ?? 0));
            $novoId = $this->model->criar($dados);
            return ['success' => true, 'id' => $novoId];
        }

        $existente = $this->model->findById($id);
        if (!$existente) {
            return ['success' => false, 'error' => 'Produto não encontrado.'];
        }
        if ($dados['imagem_url'] === null && empty($input['remover_imagem']) && !$temUpload) {
            $dados['imagem_url'] = $existente['imagem_url'] ?? null;
        }
        $this->model->atualizar($id, $dados);
        return ['success' => true, 'id' => $id];
    }

    public function enriquecer(array $p): array
    {
        $centavos = max(0, (int) ($p['preco_centavos'] ?? 0));
        $p['preco_reais'] = $centavos / 100;
        $p['preco_display'] = 'R$ ' . number_format($centavos / 100, 2, ',', '.');
        $p['disponivel'] = EducaShopEstoqueService::disponivel($p);
        $img = trim((string) ($p['imagem_url'] ?? ''));
        if ($img !== '' && str_starts_with($img, '/')) {
            $p['imagem_src'] = rtrim((string) (defined('URL') ? URL : ''), '/') . $img;
        } else {
            $p['imagem_src'] = $img !== '' ? $img : null;
        }
        return $p;
    }

    /**
     * @param array<string,mixed> $file $_FILES['imagem']
     * @return array{success:bool,error?:string,url?:string}
     */
    public function guardarFoto(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['success' => false, 'error' => 'Nenhuma imagem enviada.'];
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'Falha no upload da imagem.'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0) {
            return ['success' => false, 'error' => 'Arquivo inválido.'];
        }
        if ($size > 5 * 1024 * 1024) {
            return ['success' => false, 'error' => 'A foto deve ter no máximo 5 MB.'];
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) ($finfo->file($tmp) ?: '');
        $mapa = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($mapa[$mime])) {
            return ['success' => false, 'error' => 'Use JPG, PNG, WEBP ou GIF.'];
        }
        $slug = defined('TENANT_SLUG') ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) TENANT_SLUG) : '';
        if ($slug === '') {
            return ['success' => false, 'error' => 'Tenant inválido para upload.'];
        }
        $relDir = 'uploads/' . $slug . '/educashop';
        $absDir = dirname(__DIR__, 4) . '/public/' . $relDir;
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            return ['success' => false, 'error' => 'Não foi possível criar a pasta de fotos.'];
        }
        $nome = 'prod_' . bin2hex(random_bytes(12)) . '.' . $mapa[$mime];
        $abs = $absDir . '/' . $nome;
        if (!move_uploaded_file($tmp, $abs)) {
            return ['success' => false, 'error' => 'Não foi possível salvar a foto.'];
        }
        return ['success' => true, 'url' => '/' . $relDir . '/' . $nome];
    }

    public function slugify(string $texto): string
    {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        $t = strtolower((string) $t);
        $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? '';
        $t = trim($t, '-');
        return $t !== '' ? mb_substr($t, 0, 200) : 'produto';
    }

    private function slugUnico(string $base, ?int $ignoreId): string
    {
        $slug = $base;
        $i = 2;
        while (true) {
            $found = $this->model->findBySlug($slug);
            if (!$found || ($ignoreId && (int) $found['id'] === $ignoreId)) {
                return $slug;
            }
            $slug = mb_substr($base, 0, 190) . '-' . $i;
            $i++;
        }
    }

    private function sanitizarUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $url)) {
            return mb_substr($url, 0, 512);
        }
        // Upload local: só do tenant atual
        $slug = defined('TENANT_SLUG') ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) TENANT_SLUG) : '';
        if ($slug !== '' && preg_match('#^/uploads/' . preg_quote($slug, '#') . '/educashop/[a-zA-Z0-9._-]+$#', $url)) {
            return mb_substr($url, 0, 512);
        }
        return null;
    }
}
