<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Modulos\EducaMail\Services\AuditoriaService;
use App\Modulos\EducaMail\Services\FilaService;
use App\Modulos\EducaMail\Services\HistoricoService;

/** Histórico de envios, linha do tempo, reprocessamento, cancelamento, exportação e auditoria. */
final class HistoricoController extends EducaMailBaseController
{
    private const FILTROS = ['estado', 'categoria', 'modulo', 'email', 'de', 'ate', 'dlq'];

    public function index(): void
    {
        if (!$this->permitido('educamail_consultar')) {
            return;
        }
        $filtros = $this->filtros();
        $servico = new HistoricoService($this->ctx()->tenant);
        $this->render('historico/index', 'Histórico de envios', 'historico', [
            'filtros' => $filtros,
            'mensagens' => $servico->listar($filtros, $this->pagina(), self::POR_PAGINA),
            'pagination' => $this->paginacao($servico->contar($filtros)),
            'resumo' => $servico->resumo(),
            'pode_exportar' => $this->pode('educamail_exportar'),
        ]);
    }

    public function detalhe($id): void
    {
        if (!$this->permitido('educamail_consultar')) {
            return;
        }
        $mensagem = (new HistoricoService($this->ctx()->tenant))->detalhe((int) $id);
        if (!$mensagem) {
            $this->flash('error', 'Mensagem não encontrada.');
            $this->redirect('/admin/educamail/historico');
            return;
        }
        $this->render('historico/detalhe', 'Mensagem #' . (int) $id, 'historico', [
            'mensagem' => $mensagem,
            'pode_reprocessar' => $this->pode('educamail_reprocessar', 'alterar'),
        ]);
    }

    public function reprocessar($id): void
    {
        if (!$this->postPermitido('educamail_reprocessar')) {
            return;
        }
        $this->executar(
            fn() => (new FilaService($this->ctx()))->reprocessar((int) $id, $this->usuarioId(), ($_POST['aceito_duplicidade'] ?? '') === '1'),
            'Mensagem devolvida à fila.',
            '/admin/educamail/historico/' . (int) $id
        );
    }

    public function cancelar($id): void
    {
        if (!$this->postPermitido('educamail_reprocessar')) {
            return;
        }
        $this->executar(fn() => (new FilaService($this->ctx()))->cancelar((int) $id, $this->usuarioId()), 'Envio cancelado.', '/admin/educamail/historico/' . (int) $id);
    }

    public function exportar(): void
    {
        if (!$this->permitido('educamail_exportar')) {
            return;
        }
        $filtros = $this->filtros();
        AuditoriaService::escola($this->ctx()->tenant, $this->usuarioId(), 'historico_exportado', json_encode($filtros, JSON_UNESCAPED_UNICODE));
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="educamail-historico-' . date('Ymd-His') . '.csv"');
        header('Cache-Control: no-store');
        $saida = fopen('php://output', 'wb');
        fwrite($saida, "\xEF\xBB\xBF");
        (new HistoricoService($this->ctx()->tenant))->exportar($filtros, $saida);
        fclose($saida);
        exit;
    }

    public function auditoria(): void
    {
        if (!$this->permitido('educamail_consultar')) {
            return;
        }
        $tenant = $this->ctx()->tenant;
        $this->render('historico/auditoria', 'Auditoria do EducaMail', 'auditoria', [
            'registros' => AuditoriaService::listarEscola($tenant, $this->pagina(), self::POR_PAGINA),
            'pagination' => $this->paginacao(AuditoriaService::contar($tenant, 'escola')),
        ]);
    }

    private function filtros(): array
    {
        $f = [];
        foreach (self::FILTROS as $campo) {
            $valor = trim((string) ($_GET[$campo] ?? ''));
            if ($valor !== '') {
                $f[$campo] = mb_substr($valor, 0, 190);
            }
        }
        return $f;
    }
}
