<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\BibliotecaContexto;
use App\Modulos\Biblioteca\Services\BibliotecaEtiquetaService;

require_once __DIR__ . '/BibliotecaAdminAjuda.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaEtiquetasAdminController', false)) {
class BibliotecaEtiquetasAdminController extends \App\Painel\Admin\Controllers\AdminBaseController
{
    use BibliotecaAdminAjuda;

    public function index(): void
    {
        if (!$this->pronto('biblioteca_exemplares')) {
            return;
        }
        $aba = (string) ($_GET['aba'] ?? 'fila');
        if (!in_array($aba, ['fila', 'todos', 'periodo', 'tombo', 'obra'], true)) {
            $aba = 'fila';
        }
        $selecionados = $this->ids('exemplares');
        $nomes = $this->nomes();
        $config = $this->etiquetas()->config(BibliotecaContexto::id(), $nomes['escola'], $nomes['biblioteca']);
        $this->viewWithLayout('admin', 'admin/biblioteca/etiquetas', $this->dados('Etiquetas', 'biblioteca_etiquetas') + [
            'pronta' => $this->etiquetas()->pronta(),
            'faixa_ligada' => (int) ($config['mostrar_faixa_cor'] ?? 1) === 1,
            'aba' => $aba,
            'itens' => $this->etiquetas()->listar($aba, $_GET, BibliotecaContexto::id()),
            'selecionados' => $selecionados,
            'posicao' => max(1, min(14, (int) ($_GET['posicao'] ?? 1))),
            'filtros' => $_GET,
        ]);
    }

    public function fila(): void
    {
        $voltar = $this->voltar();
        if (!$this->pronto('biblioteca_exemplares', 'cadastrar') || !$this->csrfOk()) {
            $this->redirect($voltar);
            return;
        }
        $bibliotecaId = (int) (BibliotecaContexto::id() ?? 0);
        $n = $this->etiquetas()->enfileirar($this->ids('exemplares'), $bibliotecaId, $this->operadorId());
        $this->setFlashMessage($n > 0 ? $n . ' exemplar(es) na fila.' : 'Nada novo para a fila.', $n > 0 ? 'success' : 'error');
        $this->redirect($voltar);
    }

    public function remover(): void
    {
        if (!$this->pronto('biblioteca_exemplares', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/etiquetas');
            return;
        }
        $this->etiquetas()->removerFila($this->ids('fila'), (int) (BibliotecaContexto::id() ?? 0));
        $this->setFlashMessage('Item retirado da fila.', 'success');
        $this->redirect('/admin/biblioteca/etiquetas');
    }

    public function pdf(): void
    {
        if (!$this->pronto('biblioteca_exemplares')) {
            return;
        }
        $this->enviarPdf(false);
    }

    public function teste(): void
    {
        if (!$this->pronto('biblioteca_configuracoes')) {
            return;
        }
        $this->enviarPdf(true);
    }

    public function impresso(): void
    {
        if (!$this->pronto('biblioteca_exemplares', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/etiquetas');
            return;
        }
        $this->etiquetas()->marcarImpresso($this->ids('exemplares'), (int) (BibliotecaContexto::id() ?? 0));
        $this->setFlashMessage('Fila marcada como impressa.', 'success');
        $this->redirect('/admin/biblioteca/etiquetas');
    }

    public function config(): void
    {
        if (!$this->pronto('biblioteca_configuracoes')) {
            return;
        }
        $nomes = $this->nomes();
        $this->viewWithLayout('admin', 'admin/biblioteca/etiqueta_config', $this->dados('Etiqueta', 'biblioteca_configuracoes') + [
            'pronta' => $this->etiquetas()->pronta(),
            'config' => $this->etiquetas()->config(BibliotecaContexto::id(), $nomes['escola'], $nomes['biblioteca']),
            'modelos' => $this->etiquetas()->modelos(),
        ]);
    }

    public function salvarConfig(): void
    {
        if (!$this->pronto('biblioteca_configuracoes', 'alterar') || !$this->csrfOk()) {
            $this->redirect('/admin/biblioteca/configuracoes/etiqueta');
            return;
        }
        $bibliotecaId = (int) (BibliotecaContexto::id() ?? 0);
        if ($bibliotecaId <= 0) {
            $this->setFlashMessage('Escolha a biblioteca ativa.', 'error');
            $this->redirect('/admin/biblioteca/configuracoes/etiqueta');
            return;
        }
        $nomes = $this->nomes();
        $this->concluir(
            $this->etiquetas()->salvarConfig($bibliotecaId, $_POST, $_FILES['logo'] ?? null, $nomes['escola'], $nomes['biblioteca']),
            'Etiqueta salva.',
            '/admin/biblioteca/configuracoes/etiqueta'
        );
    }

    private function enviarPdf(bool $teste): void
    {
        $nomes = $this->nomes();
        $config = $this->etiquetas()->config(BibliotecaContexto::id(), $nomes['escola'], $nomes['biblioteca']);
        $quantidades = is_array($_GET['qtd'] ?? null) ? $_GET['qtd'] : [];
        $resultado = $this->etiquetas()->pdf($this->ids('exemplares'), max(1, min(14, (int) ($_GET['posicao'] ?? 1))), BibliotecaContexto::id(), $config, $teste, $quantidades);
        if (empty($resultado['ok'])) {
            $this->setFlashMessage((string) ($resultado['erro'] ?? 'Não foi possível gerar o PDF.'), 'error');
            $this->redirect('/admin/biblioteca/etiquetas');
            return;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="etiquetas-biblioteca.pdf"');
        echo $resultado['binario'];
        exit;
    }

    /**
     * @return list<int>
     */
    private function ids(string $chave): array
    {
        $bruto = $_POST[$chave] ?? $_GET[$chave] ?? [];
        if (!is_array($bruto)) {
            $bruto = explode(',', (string) $bruto);
        }
        $ids = [];
        foreach ($bruto as $item) {
            $id = (int) $item;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function voltar(): string
    {
        $voltar = (string) ($_POST['voltar'] ?? '/admin/biblioteca/etiquetas');
        if (!str_starts_with($voltar, '/admin/biblioteca')) {
            return '/admin/biblioteca/etiquetas';
        }

        return $voltar;
    }

    /**
     * @return array{escola: string, biblioteca: string}
     */
    private function nomes(): array
    {
        // Nome da escola: o configurado para a escola ou, como nos outros módulos, o título do sistema.
        $escola = '';
        if (class_exists(\App\Core\LayoutHelper::class)) {
            $escola = trim((string) \App\Core\LayoutHelper::get('escola_nome', ''))
                ?: trim((string) \App\Core\LayoutHelper::getSystemTitle());
        }
        $escola = $escola !== '' ? $escola : 'Escola';
        $biblioteca = 'Biblioteca';
        $id = (int) (BibliotecaContexto::id() ?? 0);
        if ($id > 0) {
            $row = $this->catalogo()->model()->obterBiblioteca($id);
            if (is_array($row) && trim((string) ($row['nome'] ?? '')) !== '') {
                $biblioteca = (string) $row['nome'];
            }
        }

        return ['escola' => $escola, 'biblioteca' => $biblioteca];
    }

    private function etiquetas(): BibliotecaEtiquetaService
    {
        return new BibliotecaEtiquetaService($this->catalogo()->model());
    }
}
}
