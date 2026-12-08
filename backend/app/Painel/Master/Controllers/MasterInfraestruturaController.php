<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Painel\Master\Services\Infraestrutura\ConsultasLentasService;
use App\Painel\Master\Services\Infraestrutura\MapaInfraestruturaService;
use App\Painel\Master\Services\Infraestrutura\SuporteInfraestrutura;
use App\Painel\Master\Services\Infraestrutura\TrafegoCloudflareService;

/**
 * Painel Master — mapa da infraestrutura em tempo real.
 *
 * GET /master/infraestrutura        tela do mapa
 * GET /master/infraestrutura/fluxo  Server-Sent Events: um snapshot a cada 2 s por até 55 s
 *                                   (o navegador reconecta sozinho)
 * GET /master/infraestrutura/dados  snapshot único em JSON (fallback quando SSE é bloqueado)
 * GET /master/infraestrutura/consultas?ordem=total|media|vezes|linhas  consultas mais pesadas do MySQL
 * GET /master/infraestrutura/trafego?periodo=1h|24h|7d  IPs, caminhos e erros na borda da Cloudflare
 */
class MasterInfraestruturaController extends BaseController
{
    private const SESSION_MASTER_USER_ID = 'master_user_id';
    private const DURACAO_FLUXO = 55;
    private const INTERVALO_FLUXO = 2;

    private function requireMaster(bool $json = false): void
    {
        if (empty($_SESSION[self::SESSION_MASTER_USER_ID])) {
            if ($json) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo '{"erro":"sessao_expirada"}';
                exit;
            }
            header('Location: ' . URL . '/master');
            exit;
        }
    }

    public function index()
    {
        $this->requireMaster();

        $this->viewWithLayout('master', 'master/infraestrutura/index', [
            'title' => 'Infraestrutura - Painel Master',
            'page_title' => 'Infraestrutura em tempo real',
            'current_page' => 'infraestrutura',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'url_presenca' => SuporteInfraestrutura::env('INFRA_WS_URL', 'wss://ws.educatudo.com'),
            'nome_vm' => SuporteInfraestrutura::env('INFRA_NOME_VM', 'VM principal'),
        ]);
    }

    /** Ranking das consultas do MySQL (performance_schema). Guardado 60 s no Redis por ordem. */
    public function consultas()
    {
        $this->requireMaster(true);
        session_write_close();

        $ordem = (string) ($_GET['ordem'] ?? 'total');
        $ordem = isset(ConsultasLentasService::ORDENS[$ordem]) ? $ordem : 'total';
        $chave = 'infra:consultas:' . $ordem;
        $cache = \App\Core\RedisCache::get($chave);
        if (is_string($cache) && $cache !== '') {
            header('Content-Type: application/json; charset=utf-8');
            echo $cache;
            exit;
        }
        try {
            $dados = ConsultasLentasService::listar(\App\Core\Database::createMasterPdo(), $ordem);
            $dados['gerado_em'] = time();
        } catch (\Throwable $e) {
            error_log('[MapaInfraestrutura] consultas: ' . $e->getMessage());
            $this->json(['erro' => 'Não foi possível ler o performance_schema: ' . mb_substr($e->getMessage(), 0, 200)], 503);
            return;
        }
        $json = (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        \App\Core\RedisCache::set($chave, $json, 60);
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
        exit;
    }

    /** Quem bate na Cloudflare (IPs, caminhos, erros). Guardado no Redis: 60 s para 1 h, 5 min para períodos longos. */
    public function trafego()
    {
        $this->requireMaster(true);
        session_write_close();

        $periodo = (string) ($_GET['periodo'] ?? '1h');
        $periodo = isset(TrafegoCloudflareService::PERIODOS[$periodo]) ? $periodo : '1h';
        $chave = 'infra:trafego:' . $periodo;
        $cache = \App\Core\RedisCache::get($chave);
        if (is_string($cache) && $cache !== '') {
            header('Content-Type: application/json; charset=utf-8');
            echo $cache;
            exit;
        }
        try {
            $dados = TrafegoCloudflareService::listar($periodo);
            $dados['gerado_em'] = time();
        } catch (\Throwable $e) {
            error_log('[MapaInfraestrutura] trafego: ' . $e->getMessage());
            $this->json(['erro' => 'Não foi possível consultar a Cloudflare agora.'], 503);
            return;
        }
        $json = (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (empty($dados['erro'])) {
            \App\Core\RedisCache::set($chave, $json, $periodo === '1h' ? 60 : 300);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
        exit;
    }

    public function dados()
    {
        $this->requireMaster(true);
        // Libera a trava da sessão: o mapa não pode segurar outras abas do Master.
        session_write_close();

        $this->json(MapaInfraestruturaService::padrao($this->config)->snapshot());
    }

    public function fluxo()
    {
        $this->requireMaster(true);
        session_write_close();

        @set_time_limit(self::DURACAO_FLUXO + 20);
        ignore_user_abort(false);
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, no-transform');
        header('X-Accel-Buffering: no'); // Nginx: não segurar o fluxo em buffer
        header('Connection: keep-alive');

        $mapa = MapaInfraestruturaService::padrao($this->config);
        $fim = time() + self::DURACAO_FLUXO;

        echo "retry: 1500\n\n";
        flush();

        while (time() < $fim) {
            $inicio = microtime(true);
            try {
                $dados = json_encode($mapa->snapshot(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                echo "event: snapshot\ndata: {$dados}\n\n";
            } catch (\Throwable $e) {
                error_log('[MasterInfraestrutura] fluxo: ' . $e->getMessage());
                echo "event: falha\ndata: {\"mensagem\":\"Falha ao montar o mapa.\"}\n\n";
            }
            flush();
            if (connection_aborted()) {
                break;
            }
            $resto = self::INTERVALO_FLUXO - (microtime(true) - $inicio);
            if ($resto > 0) {
                usleep((int) ($resto * 1_000_000));
            }
        }

        echo "event: fim\ndata: {}\n\n";
        flush();
        exit;
    }
}
