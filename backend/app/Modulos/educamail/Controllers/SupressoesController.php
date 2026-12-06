<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Modulos\EducaMail\Services\CampanhaService;
use App\Modulos\EducaMail\Services\SupressaoService;

/** Supressões (bounce, reclamação, manual), descadastros e consentimentos para campanhas. */
final class SupressoesController extends EducaMailBaseController
{
    private const LISTAS = ['supressoes', 'descadastros', 'consentimentos'];

    public function index(): void
    {
        if (!$this->permitido('educamail_supressoes')) {
            return;
        }
        $lista = in_array($_GET['lista'] ?? '', self::LISTAS, true) ? $_GET['lista'] : 'supressoes';
        $busca = trim((string) ($_GET['email'] ?? ''));
        $servico = new SupressaoService($this->ctx());
        $this->render('supressoes', 'Supressões e consentimentos', 'supressoes', [
            'lista' => $lista,
            'busca' => $busca,
            'linhas' => $servico->listar($lista, $busca, $this->pagina(), self::POR_PAGINA),
            'pagination' => $this->paginacao($servico->contar($lista, $busca)),
            'pode_alterar' => $this->pode('educamail_supressoes', 'alterar'),
        ]);
    }

    public function adicionar(): void
    {
        if (!$this->postPermitido('educamail_supressoes')) {
            return;
        }
        $this->executar(fn() => (new SupressaoService($this->ctx()))->adicionarManual((string) ($_POST['email'] ?? ''), $this->usuarioId()), 'E-mail adicionado à supressão.', '/admin/educamail/supressoes');
    }

    public function remover(): void
    {
        if (!$this->postPermitido('educamail_supressoes', 'excluir')) {
            return;
        }
        $this->executar(
            fn() => (new SupressaoService($this->ctx()))->remover((int) ($_POST['id'] ?? 0), $this->usuarioId()) ? 'Supressão removida.' : throw new \InvalidArgumentException('Supressão não encontrada.'),
            '',
            '/admin/educamail/supressoes'
        );
    }

    public function consentimento(): void
    {
        if (!$this->postPermitido('educamail_supressoes')) {
            return;
        }
        $this->executar(
            fn() => (new CampanhaService($this->ctx()))->registrarConsentimento((string) ($_POST['email'] ?? ''), (string) ($_POST['origem'] ?? ''), $this->usuarioId()),
            'Consentimento registrado.',
            '/admin/educamail/supressoes?lista=consentimentos'
        );
    }

    public function revogarConsentimento(): void
    {
        if (!$this->postPermitido('educamail_supressoes')) {
            return;
        }
        $this->executar(fn() => (new SupressaoService($this->ctx()))->revogarConsentimento((int) ($_POST['id'] ?? 0), $this->usuarioId()), 'Consentimento revogado.', '/admin/educamail/supressoes?lista=consentimentos');
    }
}
