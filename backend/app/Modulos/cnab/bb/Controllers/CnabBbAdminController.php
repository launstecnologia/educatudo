<?php

namespace App\Modulos\Cnab\Bb\Controllers;

use App\Modulos\Cnab\Bb\Services\CnabBoletoService;
use App\Modulos\Cnab\Bb\Services\CnabCarteiraService;
use App\Modulos\Cnab\Bb\Services\CnabHomologacaoService;
use App\Modulos\Cnab\Bb\Services\CnabInconsistenciaService;
use App\Modulos\Cnab\Bb\Services\CnabRemessaService;
use App\Modulos\Cnab\Bb\Services\CnabRetornoService;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;

if (!class_exists(__NAMESPACE__ . '\\CnabBbAdminController', false)) {
class CnabBbAdminController extends \App\Controllers\Admin\AdminBaseController
{
    public function index(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $resumo = $this->servicoCarteiras()->resumo();
        $inc = (new CnabInconsistenciaService())->contarAbertas();
        $this->tela('admin/cnab/index', 'Remessa e Retorno', [
            'ativo' => 'visao',
            'resumo' => $resumo,
            'carteiras' => $resumo['carteiras'],
            'inconsistencias_abertas' => $inc,
            'ultimas_remessas' => (new CnabRemessaService())->listar(),
            'ultimos_retornos' => (new CnabRetornoService())->listar(),
        ]);
    }

    public function carteiras(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $this->tela('admin/cnab/carteiras', 'Carteiras CNAB', [
            'ativo' => 'carteiras',
            'carteiras' => $this->servicoCarteiras()->listar(),
        ]);
    }

    public function novaCarteira(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $this->tela('admin/cnab/carteira_form', 'Nova carteira BB', [
            'ativo' => 'carteiras', 'carteira' => null, 'rascunho' => [], 'erros' => [],
        ] + $this->dadosUnidade());
    }

    public function editarCarteira($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        $carteira = $this->servicoCarteiras()->buscar((int) $id);
        if ($carteira === null) {
            $this->setFlashMessage('Carteira não encontrada.', 'error');
            $this->redirect('/admin/finance/cnab/carteiras');
            return;
        }
        $this->tela('admin/cnab/carteira_form', 'Editar carteira BB', [
            'ativo' => 'carteiras', 'carteira' => $carteira, 'rascunho' => [], 'erros' => [],
        ] + $this->dadosUnidade());
    }

    public function salvarCarteira(): void
    {
        if (!$this->postOk('/admin/finance/cnab/carteiras')) {
            return;
        }
        $r = $this->servicoCarteiras()->salvar($_POST, $this->atorId());
        if ($r['erros'] !== []) {
            $id = (int) ($_POST['id'] ?? 0);
            $this->tela('admin/cnab/carteira_form', $id > 0 ? 'Editar carteira BB' : 'Nova carteira BB', [
                'ativo' => 'carteiras',
                'carteira' => $id > 0 ? $this->servicoCarteiras()->buscar($id) : null,
                'rascunho' => $this->rascunho($_POST),
                'erros' => $r['erros'],
            ] + $this->dadosUnidade());
            return;
        }
        $this->setFlashMessage('Carteira salva.', 'success');
        $this->redirect('/admin/finance/cnab/carteiras/' . $r['id'] . '/editar');
    }

    public function titulos(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $carteiraId = (int) ($_GET['carteira_id'] ?? 0);
        $carteiras = $this->servicoCarteiras()->listar();
        if ($carteiraId <= 0 && $carteiras !== []) {
            $carteiraId = (int) ($carteiras[0]['id'] ?? 0);
        }
        $titulosSvc = new CnabTituloService();
        $this->tela('admin/cnab/titulos', 'Títulos bancários', [
            'ativo' => 'titulos',
            'carteiras' => $carteiras,
            'carteira_id' => $carteiraId,
            'candidatos' => $titulosSvc->listarCandidatos([
                'vencimento_de' => $_GET['vencimento_de'] ?? null,
                'vencimento_ate' => $_GET['vencimento_ate'] ?? null,
                'q' => $_GET['q'] ?? null,
            ]),
            'titulos' => $carteiraId > 0 ? $titulosSvc->listarPorCarteira($carteiraId) : [],
        ]);
    }

    public function criarTitulos(): void
    {
        if (!$this->postOk('/admin/finance/cnab/titulos')) {
            return;
        }
        $carteiraId = (int) ($_POST['carteira_id'] ?? 0);
        $ids = array_map('intval', (array) ($_POST['parcela_ids'] ?? []));
        try {
            $r = (new CnabTituloService())->criarDeParcelas($carteiraId, $ids);
            $msg = count($r['criados']) . ' título(s) criado(s).';
            if ($r['invalidos'] !== []) {
                $msg .= ' ' . count($r['invalidos']) . ' recusado(s):';
                // Mostra o motivo de cada parcela (CPF, endereço...) para quem cadastra corrigir.
                foreach (array_slice($r['invalidos'], 0, 5) as $inv) {
                    $msg .= ' parcela #' . (int) $inv['id'] . ' — ' . $inv['motivo'];
                }
                if (count($r['invalidos']) > 5) {
                    $msg .= ' (e mais ' . (count($r['invalidos']) - 5) . ')';
                }
            }
            $this->setFlashMessage($msg, $r['criados'] !== [] ? 'success' : 'error');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/cnab/titulos?carteira_id=' . $carteiraId);
    }

    public function remessas(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $this->tela('admin/cnab/remessas', 'Remessas', [
            'ativo' => 'remessas',
            'remessas' => (new CnabRemessaService())->listar(),
            'carteiras' => $this->servicoCarteiras()->listar(),
        ]);
    }

    public function novaRemessa(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $carteiraId = (int) ($_GET['carteira_id'] ?? 0);
        $carteiras = $this->servicoCarteiras()->listar();
        if ($carteiraId <= 0 && $carteiras !== []) {
            $carteiraId = (int) $carteiras[0]['id'];
        }
        $titulos = $carteiraId > 0
            ? (new CnabTituloService())->listarPorCarteira($carteiraId, 'rascunho')
            : [];
        $this->tela('admin/cnab/remessa_nova', 'Nova remessa', [
            'ativo' => 'remessas',
            'carteiras' => $carteiras,
            'carteira_id' => $carteiraId,
            'titulos' => $titulos,
        ]);
    }

    public function gerarRemessa(): void
    {
        if (!$this->postOk('/admin/finance/cnab/remessas')) {
            return;
        }
        try {
            $r = (new CnabRemessaService())->gerar(
                (int) ($_POST['carteira_id'] ?? 0),
                array_map('intval', (array) ($_POST['titulo_ids'] ?? [])),
                $this->atorId()
            );
            $carteira = $this->servicoCarteiras()->buscar((int) ($_POST['carteira_id'] ?? 0));
            $msg = 'Remessa gerada. Exportar não confirma envio ao banco.';
            if (is_array($carteira) && \App\Modulos\Cnab\Bb\Layout\GeradorCnab240Bb::ehArquivoTeste($carteira)) {
                $msg .= ' ARQUIVO DE TESTE (TS): carteira em homologação. O BB devolve retorno de teste e não registra'
                    . ' os boletos. A agência precisa ter mudado o intercâmbio da escola para TESTE.';
            }
            $this->setFlashMessage($msg, 'success');
            $this->redirect('/admin/finance/cnab/remessas/' . $r['id']);
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/cnab/remessas/nova');
        }
    }

    public function verRemessa($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        $svc = new CnabRemessaService();
        $remessa = $svc->buscar((int) $id);
        if (!$remessa) {
            $this->setFlashMessage('Remessa não encontrada.', 'error');
            $this->redirect('/admin/finance/cnab/remessas');
            return;
        }
        $this->tela('admin/cnab/remessa_show', 'Remessa #' . (int) $id, [
            'ativo' => 'remessas',
            'remessa' => $remessa,
            'itens' => $svc->itens((int) $id),
        ]);
    }

    public function downloadRemessa($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        try {
            $svc = new CnabRemessaService();
            $arq = $svc->bytesArquivo((int) $id);
            $svc->marcarExportada((int) $id);
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $arq['nome'] . '"');
            header('X-Content-SHA256: ' . $arq['hash']);
            echo $arq['conteudo'];
            exit;
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/cnab/remessas/' . (int) $id);
        }
    }

    public function marcarExportada($id): void
    {
        if (!$this->postOk('/admin/finance/cnab/remessas/' . (int) $id)) {
            return;
        }
        (new CnabRemessaService())->marcarExportada((int) $id);
        $this->setFlashMessage('Exportação registrada (envio ainda não confirmado).', 'success');
        $this->redirect('/admin/finance/cnab/remessas/' . (int) $id);
    }

    public function informarEnvio($id): void
    {
        if (!$this->postOk('/admin/finance/cnab/remessas/' . (int) $id)) {
            return;
        }
        (new CnabRemessaService())->informarEnvio((int) $id, trim((string) ($_POST['protocolo'] ?? '')) ?: null);
        $this->setFlashMessage('Envio informado. Aguardando retorno do banco.', 'success');
        $this->redirect('/admin/finance/cnab/remessas/' . (int) $id);
    }

    public function retornos(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $this->tela('admin/cnab/retornos', 'Retornos', [
            'ativo' => 'retornos',
            'retornos' => (new CnabRetornoService())->listar(),
        ]);
    }

    public function importarRetorno(): void
    {
        if (!$this->postOk('/admin/finance/cnab/retornos')) {
            return;
        }
        try {
            if (empty($_FILES['arquivo']['tmp_name']) || !is_uploaded_file($_FILES['arquivo']['tmp_name'])) {
                throw new \InvalidArgumentException('Selecione o arquivo de retorno.');
            }
            $bin = file_get_contents($_FILES['arquivo']['tmp_name']);
            if ($bin === false) {
                throw new \RuntimeException('Falha ao ler upload.');
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['arquivo']['tmp_name']) ?: '';
            if (!in_array($mime, ['text/plain', 'application/octet-stream', 'text/x-c', 'inode/x-empty'], true)
                && !str_starts_with($mime, 'text/')) {
                // aceita text/* e octet-stream
                if ($mime !== 'application/octet-stream') {
                    throw new \InvalidArgumentException('Tipo de arquivo inválido.');
                }
            }
            $r = (new CnabRetornoService())->importar(
                (string) ($_FILES['arquivo']['name'] ?? 'retorno.ret'),
                $bin,
                $this->atorId()
            );
            $this->setFlashMessage('Retorno importado. Confira a prévia antes de processar.', 'success');
            $this->redirect('/admin/finance/cnab/retornos/' . $r['id']);
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/cnab/retornos');
        }
    }

    public function verRetorno($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        $svc = new CnabRetornoService();
        $ret = $svc->buscar((int) $id);
        if (!$ret) {
            $this->setFlashMessage('Retorno não encontrado.', 'error');
            $this->redirect('/admin/finance/cnab/retornos');
            return;
        }
        $this->tela('admin/cnab/retorno_show', 'Retorno #' . (int) $id, [
            'ativo' => 'retornos',
            'retorno' => $ret,
            'itens' => $svc->itens((int) $id),
        ]);
    }

    public function processarRetorno($id): void
    {
        if (!$this->postOk('/admin/finance/cnab/retornos/' . (int) $id)) {
            return;
        }
        try {
            $stats = (new CnabRetornoService())->processar((int) $id, $this->atorId());
            $this->setFlashMessage('Processamento concluído: ' . json_encode($stats), 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/cnab/retornos/' . (int) $id);
    }

    public function inconsistencias(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $this->tela('admin/cnab/inconsistencias', 'Inconsistências', [
            'ativo' => 'inconsistencias',
            'itens' => (new CnabInconsistenciaService())->listar('aberta'),
        ]);
    }

    public function resolverInconsistencia($id): void
    {
        if (!$this->postOk('/admin/finance/cnab/inconsistencias')) {
            return;
        }
        try {
            (new CnabInconsistenciaService())->resolver((int) $id, (string) ($_POST['status'] ?? 'resolvida'), $this->atorId());
            $this->setFlashMessage('Inconsistência atualizada.', 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/cnab/inconsistencias');
    }

    public function homologacao(): void
    {
        if (!$this->operacional()) {
            return;
        }
        $carteiras = $this->servicoCarteiras()->listar();
        $carteiraId = (int) ($_GET['carteira_id'] ?? ($carteiras[0]['id'] ?? 0));
        $painel = $carteiraId > 0 ? (new CnabHomologacaoService())->painel($carteiraId) : ['itens' => [], 'evidencias' => [], 'pode_homologar' => false];
        $this->tela('admin/cnab/homologacao', 'Homologação', [
            'ativo' => 'homologacao',
            'carteiras' => $carteiras,
            'carteira_id' => $carteiraId,
            'painel' => $painel,
        ]);
    }

    public function homologacaoItem(): void
    {
        if (!$this->postOk('/admin/finance/cnab/homologacao')) {
            return;
        }
        (new CnabHomologacaoService())->marcarItem(
            (int) ($_POST['carteira_id'] ?? 0),
            (string) ($_POST['chave'] ?? ''),
            !empty($_POST['concluido']),
            $this->atorId(),
            trim((string) ($_POST['observacao'] ?? '')) ?: null
        );
        $this->setFlashMessage('Checklist atualizado.', 'success');
        $this->redirect('/admin/finance/cnab/homologacao?carteira_id=' . (int) ($_POST['carteira_id'] ?? 0));
    }

    public function homologacaoEvidencia(): void
    {
        if (!$this->postOk('/admin/finance/cnab/homologacao')) {
            return;
        }
        try {
            if (empty($_FILES['arquivo']['tmp_name'])) {
                throw new \InvalidArgumentException('Selecione o arquivo de evidência.');
            }
            $bin = file_get_contents($_FILES['arquivo']['tmp_name']);
            (new CnabHomologacaoService())->anexarEvidencia(
                (int) ($_POST['carteira_id'] ?? 0),
                (string) ($_POST['chave'] ?? ''),
                (string) ($_FILES['arquivo']['name'] ?? 'evidencia'),
                (string) $bin,
                $this->atorId()
            );
            $this->setFlashMessage('Evidência anexada.', 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/cnab/homologacao?carteira_id=' . (int) ($_POST['carteira_id'] ?? 0));
    }

    public function homologarCarteira(): void
    {
        if (!$this->postOk('/admin/finance/cnab/homologacao')) {
            return;
        }
        try {
            (new CnabHomologacaoService())->homologar((int) ($_POST['carteira_id'] ?? 0), $this->atorId());
            $this->setFlashMessage('Carteira homologada.', 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/cnab/homologacao?carteira_id=' . (int) ($_POST['carteira_id'] ?? 0));
    }

    public function boletoPdf($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        try {
            $teste = (($_GET['teste'] ?? '') === '1');
            $pdf = (new CnabBoletoService())->pdf((int) $id, $teste);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="boleto-cnab-' . (int) $id . '.pdf"');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/cnab/titulos');
        }
    }

    /** Pré-visualização com marca d'água NÃO PAGÁVEL (antes do registro). */
    public function boletoTeste($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        try {
            $pdf = (new CnabBoletoService())->pdf((int) $id, true);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="boleto-teste-' . (int) $id . '.pdf"');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/cnab/titulos');
        }
    }

    public function boletoLinha($id): void
    {
        if (!$this->operacional()) {
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        try {
            $teste = (($_GET['teste'] ?? '') === '1');
            $dados = (new CnabBoletoService())->preparar((int) $id, $teste);
            echo json_encode([
                'ok' => true,
                'modo' => $dados['modo'],
                'nao_pagavel' => $dados['modo'] === 'teste',
                'aviso' => $dados['modo'] === 'teste'
                    ? 'Linha de TESTE (NÃO PAGÁVEL). Use apenas para conferência antes do registro.'
                    : null,
                'linha_digitavel' => $dados['boleto']['linha_digitavel'],
                'linha_digitavel_numeros' => $dados['boleto']['linha_digitavel_numeros'],
                'codigo_barras' => $dados['boleto']['codigo_barras'],
                'nosso_numero' => $dados['boleto']['nosso_numero_impresso'],
                'sequencial' => $dados['boleto']['sequencial'],
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    public function boletoLote(): void
    {
        if (!$this->operacional()) {
            return;
        }
        if (!$this->postOk('/admin/finance/cnab/titulos')) {
            return;
        }
        try {
            $ids = array_map('intval', (array) ($_POST['titulo_ids'] ?? []));
            $formato = (($_POST['formato'] ?? '') === 'carne') ? 'carne' : 'a4';
            $teste = (($_POST['teste'] ?? '') === '1');
            $pdf = (new CnabBoletoService())->pdfLote($ids, $teste, $formato);
            $nome = $formato === 'carne' ? 'carne-bb.pdf' : 'lote-boletos-bb.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $nome . '"');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/cnab/titulos?carteira_id=' . (int) ($_POST['carteira_id'] ?? 0));
        }
    }

    private function operacional(): bool
    {
        if (!$this->servicoCarteiras()->pronto() || !(new CnabTituloService())->tabelasOk()) {
            $this->viewWithLayout('admin', 'admin/cnab/pendente', [
                'title' => 'Remessa e Retorno — EducaTudo',
                'page_title' => 'Remessa e Retorno',
                'user' => $this->auth->getUser(),
                'current_page' => 'finance_cnab',
                'csrf_token' => $this->generateCsrfToken(),
            ]);
            return false;
        }
        return true;
    }

    private function postOk(string $redirect): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página.', 'error');
            $this->redirect($redirect);
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $dados */
    private function tela(string $view, string $titulo, array $dados): void
    {
        $this->viewWithLayout('admin', $view, $dados + [
            'title' => $titulo . ' — EducaTudo',
            'page_title' => $titulo,
            'user' => $this->auth->getUser(),
            'current_page' => 'finance_cnab',
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $this->getFlashMessage(),
        ]);
    }

    /** @return array{unidades:list<array<string,mixed>>,pode_editar_unidade:bool,migracao_unidade_pendente:bool} */
    private function dadosUnidade(): array
    {
        $servico = $this->servicoCarteiras();
        return [
            'unidades' => $servico->unidades(),
            'pode_editar_unidade' => \App\Core\AdminPermissionMatrix::can(
                \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?? []),
                'unidades',
                'alterar'
            ),
            'migracao_unidade_pendente' => !$servico->suportaUnidade(),
        ];
    }

    /** @param array<string,mixed> $post @return array<string,string> */
    private function rascunho(array $post): array
    {
        unset($post['_token']);
        $limpo = [];
        foreach ($post as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $limpo[$k] = substr((string) $v, 0, 500);
            }
        }
        return $limpo;
    }

    private function atorId(): ?int
    {
        $id = (int) ($this->auth->getUser()['id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    private function servicoCarteiras(): CnabCarteiraService
    {
        return new CnabCarteiraService();
    }
}
}
