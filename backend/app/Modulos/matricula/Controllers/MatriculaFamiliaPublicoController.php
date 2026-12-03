<?php

namespace App\Modulos\Matricula\Controllers;

use App\Modulos\Matricula\Services\MatriculaEsteiraTelasService;
use App\Modulos\Matricula\Services\MatriculaFichaFamiliaService;

/**
 * Portal da família na Esteira de Matrícula (link /matricula/f/{token}, sem login).
 */
if (!class_exists(__NAMESPACE__ . '\\MatriculaFamiliaPublicoController', false)) {
class MatriculaFamiliaPublicoController extends \App\Core\BaseController
{
    use MatriculaPublicoRenderizacao;

    private MatriculaFichaFamiliaService $ficha;

    public function __construct()
    {
        parent::__construct();
        $this->ficha = new MatriculaFichaFamiliaService();
    }

    public function portal(string $token): void
    {
        $proc = $this->processoDoToken($token);
        if ($proc === null) {
            return;
        }
        $escola = $this->escola();
        $this->renderPublico('familia_portal', (new MatriculaEsteiraTelasService())->portalFamilia($proc, $escola) + [
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function fichaForm(string $token): void
    {
        $proc = $this->processoDoToken($token);
        if ($proc === null) {
            return;
        }
        $flash = $this->getFlashMessage();
        $ok = null;
        $erros = [];
        // Flash de outra tela (ex.: assinatura OTP) não pode aparecer na ficha.
        if (is_array($flash)) {
            $msg = (string) ($flash['message'] ?? '');
            $baixa = mb_strtolower($msg);
            $alheio = str_contains($baixa, 'assinatura')
                || str_contains($baixa, 'assinar')
                || str_contains($baixa, 'código')
                || str_contains($baixa, 'codigo')
                || str_contains($baixa, 'aceite');
            if ($msg !== '' && !$alheio) {
                if (($flash['type'] ?? '') === 'success') {
                    $ok = $msg;
                } elseif (($flash['type'] ?? '') === 'error') {
                    $erros = [$msg];
                }
            }
        }
        $this->renderFicha($proc, [], $erros, $ok);
    }

    /** POST multipart: campos da ficha + `documentos[<codigo>]`; `acao=enviar` manda para análise. */
    public function fichaSalvar(string $token): void
    {
        $proc = $this->processoDoToken($token);
        if ($proc === null) {
            return;
        }
        $base = '/matricula/f/' . $this->tokenLimpo($token);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente de novo.', 'error');
            $this->redirect($base . '/ficha');
            return;
        }
        $enviar = ($_POST['acao'] ?? '') === 'enviar' || !empty($_POST['enviar']);
        try {
            $this->ficha->salvarFicha($proc, $_POST);
            $this->ficha->anexarDocumentosDaFicha($proc, $_FILES);
            if (!$enviar) {
                $this->setFlashMessage('Ficha salva. Você pode continuar depois pelo mesmo link.', 'success');
                $this->redirect($base . '/ficha');
                return;
            }
            if (empty($_POST['declaro_veracidade']) && !isset($_POST['enviar'])) {
                throw new \InvalidArgumentException('Marque a declaração de veracidade para enviar à escola.');
            }
            $this->ficha->enviarParaAnalise($proc);
            $this->redirect($base);
        } catch (\InvalidArgumentException $e) {
            $atual = $this->ficha->obterPorToken($token);
            $this->renderFicha($atual, $_POST, [$e->getMessage()], null);
        } catch (\Throwable $e) {
            error_log('[MatriculaFamiliaPublico] fichaSalvar: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível salvar agora. Tente novamente em instantes.', 'error');
            $this->redirect($base . '/ficha');
        }
    }

    public function documentos(string $token): void
    {
        $this->acaoFamilia($token, function (array $proc): string {
            $n = $this->ficha->anexarDocumentos($proc, $_FILES, $_POST['tipo_documento'] ?? []);
            return $n > 0 ? $n . ' documento(s) enviado(s).' : 'Nenhum arquivo válido foi enviado.';
        });
    }

    public function responderPendencia(string $token, string $pendenciaId): void
    {
        $this->acaoFamilia($token, function (array $proc) use ($pendenciaId): string {
            $this->ficha->responderPendencia($proc, (int) $pendenciaId, (string) ($_POST['resposta_familia'] ?? ''));
            return 'Resposta registrada.';
        });
    }

    public function enviar(string $token): void
    {
        $this->acaoFamilia($token, function (array $proc): string {
            $this->ficha->enviarParaAnalise($proc);
            return 'Ficha concluída. A escola vai preparar o contrato.';
        });
    }

    private function renderFicha(array $proc, array $reenvio, array $erros, ?string $mensagemOk): void
    {
        $this->renderPublico('familia_ficha', (new MatriculaEsteiraTelasService())->fichaFamilia($proc, $reenvio, $erros) + [
            'nomeEscola' => (string) ($this->escola()['nome'] ?? ''),
            'csrf_token' => $this->generateCsrfToken(),
            'mensagem_ok' => $mensagemOk,
        ]);
    }

    /** POST com CSRF; sucesso ou erro vira flash e volta ao portal (PRG). */
    private function acaoFamilia(string $token, callable $acao, string $voltarSufixoErro = ''): void
    {
        $proc = $this->processoDoToken($token);
        if ($proc === null) {
            return;
        }
        $base = '/matricula/f/' . $this->tokenLimpo($token);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente de novo.', 'error');
            $this->redirect($base . $voltarSufixoErro);
            return;
        }
        try {
            $this->setFlashMessage($acao($proc), 'success');
            $this->redirect($base);
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($base . $voltarSufixoErro);
        } catch (\Throwable $e) {
            error_log('[MatriculaFamiliaPublico] ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível salvar agora. Tente novamente em instantes.', 'error');
            $this->redirect($base . $voltarSufixoErro);
        }
    }

    private function processoDoToken(string $token): ?array
    {
        if (!$this->moduloPublicoDisponivel()) {
            $this->renderErroPublico('Matrícula on-line indisponível no momento.', 404);
            return null;
        }
        try {
            return $this->ficha->obterPorToken($token);
        } catch (\InvalidArgumentException $e) {
            $this->renderErroPublico($e->getMessage(), 404);
            return null;
        }
    }

    private function tokenLimpo(string $token): string
    {
        return preg_replace('/[^a-f0-9]/', '', strtolower($token)) ?? '';
    }

    private function escola(): array
    {
        return (new \App\Modulos\Matricula\Services\MatriculaProcessoService())->getEscola();
    }
}
}

if (!class_exists('MatriculaFamiliaPublicoController', false) && class_exists(__NAMESPACE__ . '\\MatriculaFamiliaPublicoController', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaFamiliaPublicoController', 'MatriculaFamiliaPublicoController');
}
