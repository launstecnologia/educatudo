<?php

namespace App\Modulos\Presenca\Controllers;

use App\Modulos\Presenca\Models\PresencaIntegracao;
use App\Modulos\Presenca\Services\PresencaCadastroCatracaService;
use App\Modulos\Presenca\Services\PresencaConectorGenerico;
use App\Modulos\Presenca\Services\PresencaEventoService;
use App\Modulos\Presenca\Services\PresencaLoteService;

if (!class_exists(__NAMESPACE__ . '\\PresencaWebhookController', false)) {
class PresencaWebhookController extends \App\Core\BaseController
{
    public function receber($provedor = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['success' => false, 'error' => 'Método não permitido'], 405);
            return;
        }
        $integracao = $this->integracaoAutenticada($provedor);
        if ($integracao === null) {
            return;
        }
        $payload = $this->lerJson();
        if ($payload === null) {
            return;
        }

        $conector = new PresencaConectorGenerico();
        $provedorRota = $this->provedorRota($provedor);
        $lote = $conector->payloadEhLote($payload)
            || $provedorRota === 'infokings'
            || (string) ($integracao['provedor'] ?? '') === 'infokings';
        if (!$lote) {
            $this->receberUm($integracao, $payload);
            return;
        }

        $eventos = $conector->eventosDoPayload($payload);
        if (count($eventos) > PresencaLoteService::LIMITE) {
            $this->json([
                'success' => false,
                'error' => 'Lote acima de ' . PresencaLoteService::LIMITE . ' eventos. Divida o envio.',
            ], 400);
            return;
        }
        if ($eventos === []) {
            $this->json(['success' => false, 'error' => 'Nenhum evento no corpo.'], 400);
            return;
        }

        try {
            $resumo = (new PresencaLoteService($conector))->processar($eventos, $integracao);
        } catch (\Throwable $e) {
            (new PresencaIntegracao())->registrarErro((int) $integracao['id'], $e->getMessage());
            $this->json(['success' => false, 'error' => 'Falha ao processar evento'], 500);
            return;
        }

        $processados = $resumo['aceitos'] + $resumo['duplicados'] + $resumo['sem_aluno'];
        $this->json([
            'success' => $processados > 0,
            'aceitos' => $resumo['aceitos'],
            'duplicados' => $resumo['duplicados'],
            'sem_aluno' => $resumo['sem_aluno'],
            'recusados' => $resumo['recusados'],
            'resultados' => $resumo['resultados'],
        ], $processados > 0 ? 200 : 400);
    }

    public function alunos($provedor = null): void
    {
        $this->responderCadastro($provedor, 'alunos');
    }

    public function turmas($provedor = null): void
    {
        $this->responderCadastro($provedor, 'turmas');
    }

    public function responsaveis($provedor = null): void
    {
        $this->responderCadastro($provedor, 'responsaveis');
    }

    /**
     * @param array<string,mixed> $integracao
     * @param array<string,mixed> $payload
     */
    private function receberUm(array $integracao, array $payload): void
    {
        try {
            $normalizado = (new PresencaConectorGenerico())->normalizar($payload);
            $resultado = (new PresencaEventoService())->registrar([
                'aluno_id' => $normalizado['aluno_id'],
                'tipo' => $normalizado['tipo'],
                'ocorrido_em' => $normalizado['ocorrido_em'],
                'origem' => 'integracao',
                'id_externo' => 'wh:' . (int) $integracao['id'] . ':' . $normalizado['id_externo'],
                'integracao_id' => (int) $integracao['id'],
                'identificador_bruto' => $normalizado['identificador'] !== '' ? $normalizado['identificador'] : null,
                'mapeamento' => (string) ($integracao['mapeamento_identificador'] ?? 'ra'),
            ]);
            $this->json([
                'success' => true,
                'duplicado' => !empty($resultado['duplicado']),
                'evento_id' => $resultado['evento_id'],
                'aluno_id' => $resultado['aluno_id'],
                'aplicacao' => $resultado['aplicacao'],
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            (new PresencaIntegracao())->registrarErro((int) $integracao['id'], $e->getMessage());
            $this->json(['success' => false, 'error' => 'Falha ao processar evento'], 500);
        }
    }

    private function responderCadastro($provedor, string $recurso): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            $this->json(['success' => false, 'error' => 'Método não permitido'], 405);
            return;
        }
        $integracao = $this->integracaoAutenticada($provedor);
        if ($integracao === null) {
            return;
        }
        try {
            $servico = new PresencaCadastroCatracaService();
            $desde = $servico->interpretarData(isset($_GET['alterados_desde']) ? (string) $_GET['alterados_desde'] : null);
            $pagina = (int) ($_GET['pagina'] ?? 1);
            $porPagina = (int) ($_GET['por_pagina'] ?? 100);
            if ($recurso === 'turmas') {
                $dados = $servico->turmas($pagina, $porPagina, $desde);
            } elseif ($recurso === 'responsaveis') {
                $dados = $servico->responsaveis($integracao, $pagina, $porPagina, $desde);
            } else {
                $dados = $servico->alunos($integracao, $pagina, $porPagina, $desde);
            }
            $this->json($dados);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            (new PresencaIntegracao())->registrarErro((int) $integracao['id'], $e->getMessage());
            $this->json(['success' => false, 'error' => 'Falha ao listar cadastro'], 500);
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function integracaoAutenticada($provedor): ?array
    {
        if (!class_exists('LayoutHelper', false) || !\App\Core\LayoutHelper::isModuleEnabled('presenca')) {
            $this->json(['success' => false, 'error' => 'Módulo desabilitado'], 403);
            return null;
        }
        $integracao = $this->autenticar();
        if (!$integracao) {
            $this->json(['success' => false, 'error' => 'Não autorizado'], 401);
            return null;
        }
        $rota = $this->provedorRota($provedor);
        if ($rota !== '' && $rota !== (string) $integracao['provedor'] && $rota !== 'generico') {
            $this->json(['success' => false, 'error' => 'Provedor não confere com a integração'], 400);
            return null;
        }
        return $integracao;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function lerJson(): ?array
    {
        $raw = (string) file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            $this->json(['success' => false, 'error' => 'JSON inválido'], 400);
            return null;
        }
        return $payload;
    }

    private function provedorRota($provedor): string
    {
        return is_string($provedor) ? strtolower(trim($provedor)) : '';
    }

    /**
     * @return array<string,mixed>|null
     */
    private function autenticar(): ?array
    {
        $header = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        $token = trim((string) ($_SERVER['HTTP_X_PRESENCA_TOKEN'] ?? ''));
        if ($token === '') {
            $token = trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
            $token = $m[1];
        }
        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }
        return (new PresencaIntegracao())->findByTokenHash(hash('sha256', strtolower($token)));
    }
}
}

if (!class_exists('PresencaWebhookController', false) && class_exists(__NAMESPACE__ . '\\PresencaWebhookController', false)) {
    class_alias(__NAMESPACE__ . '\\PresencaWebhookController', 'PresencaWebhookController');
}
