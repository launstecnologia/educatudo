<?php

namespace App\Modulos\EducaMail\Controllers;

use App\Modulos\EducaMail\Services\ConfiguracaoEscolaService;
use App\Modulos\EducaMail\Services\RoteadorLegado;
use App\Modulos\EducaMail\Services\TesteEnvioService;

/** Configurações > Integrações > E-mail: modalidade, DNS, remetentes por departamento, teste e ativação. */
final class ConfiguracaoController extends EducaMailBaseController
{
    private const VOLTAR = '/admin/educamail';

    public function index(): void
    {
        if (!$this->permitido('educamail_configurar')) {
            return;
        }
        $this->render('configuracao', 'E-mail da escola', 'configuracao', [
            'painel' => (new ConfiguracaoEscolaService($this->ctx()))->painel(),
            'pode_alterar' => $this->pode('educamail_configurar', 'alterar'),
            'email_usuario' => (string) (($this->auth->getUser() ?? [])['email'] ?? ''),
        ]);
    }

    public function compartilhado(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(fn() => $this->servico()->configurarCompartilhado((string) ($_POST['slug'] ?? ''), $this->usuarioId()), 'Endereço reservado.', self::VOLTAR);
    }

    public function dominio(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(fn() => $this->servico()->configurarDominioProprio((string) ($_POST['dominio'] ?? ''), $this->usuarioId()), 'Domínio registrado. Publique os registros DNS abaixo.', self::VOLTAR);
    }

    public function verificarDominio(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(function () {
            $r = $this->servico()->verificarDominio($this->usuarioId());
            return ['ok' => $r['pronto'], 'mensagem' => $r['pronto']
                ? 'DNS e OCI verificados. Faça o envio de teste.'
                : 'Ainda pendente: ' . implode(', ', array_keys(array_filter(['SPF' => !$r['spf']['ok'], 'DKIM' => !$r['dkim'], 'OCI' => !$r['oci']]))) . '. A propagação de DNS pode levar algumas horas.'];
        }, '', self::VOLTAR);
    }

    public function smtp(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $dados = array_intersect_key($_POST, array_flip(['smtp_host', 'smtp_porta', 'smtp_seguranca', 'smtp_usuario', 'smtp_senha']));
        $this->executar(fn() => $this->servico()->configurarSmtp($dados, $this->usuarioId()), '', self::VOLTAR);
    }

    public function remetentes(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(fn() => $this->servico()->salvarRemetentes((array) ($_POST['remetentes'] ?? []), $this->usuarioId()), 'Remetentes salvos.', self::VOLTAR);
    }

    public function teste(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(fn() => (new TesteEnvioService($this->ctx()))->executar((string) ($_POST['destino'] ?? ''), $this->usuarioId()), '', self::VOLTAR);
    }

    public function ativar(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(function () {
            $this->servico()->ativar($this->usuarioId());
            RoteadorLegado::limparCache();
        }, 'EducaMail ativado. Os e-mails da escola passam a sair por esta configuração.', self::VOLTAR);
    }

    public function desativar(): void
    {
        if (!$this->postPermitido('educamail_configurar')) {
            return;
        }
        $this->executar(function () {
            $this->servico()->desativar($this->usuarioId());
            RoteadorLegado::limparCache();
        }, 'EducaMail desativado. Novos e-mails voltam ao envio anterior; os já enfileirados seguem na fila.', self::VOLTAR);
    }

    private function servico(): ConfiguracaoEscolaService
    {
        return new ConfiguracaoEscolaService($this->ctx());
    }
}
