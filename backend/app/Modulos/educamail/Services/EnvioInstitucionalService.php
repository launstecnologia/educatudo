<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use App\Modulos\EducaMail\Transporte\FabricaTransporte;
use App\Modulos\EducaMail\Transporte\MensagemPronta;
use App\Modulos\EducaMail\Transporte\ResultadoTransporte;
use PDO;

/**
 * Remetente institucional da plataforma (código de acesso do Master, App Educa).
 * Envio síncrono curto porque o código expira em minutos; o código nunca é gravado.
 * Retorno: true = aceito ou incerto (não reenviar, evita código duplicado); false = destinatário suprimido;
 * null = não habilitado, falha definitiva ou erro antes do envio: o chamador segue no caminho atual (MAIL_*).
 */
final class EnvioInstitucionalService
{
    public function __construct(private PDO $master)
    {
    }

    public function habilitado(): bool
    {
        try {
            $p = (new ConfiguracaoMasterService($this->master))->provedor();
        } catch (\PDOException) {
            return false;
        }
        return ($p['estado'] ?? '') === 'ativo' && (int) ($p['institucional_para_master'] ?? 0) === 1 && !empty($p['remetente_institucional']);
    }

    public function enviar(string $finalidade, string $para, string $assunto, string $html, string $texto): ?bool
    {
        if (!$this->habilitado()) {
            return null;
        }
        try {
            $estado = $this->despachar($finalidade, $para, $assunto, $html, $texto);
        } catch (\Throwable $e) {
            error_log('[EducaMail] envio institucional indisponível: ' . get_class($e));
            return null;
        }
        return match ($estado) {
            'accepted', 'unknown' => true,
            'suppressed' => false,
            default => null,
        };
    }

    /** Teste do Master: exige provedor ativo e remetente institucional, mesmo sem o uso nos códigos de acesso. */
    public function testar(string $para, string $ator): array
    {
        $cfg = new ConfiguracaoMasterService($this->master);
        $p = $cfg->provedor();
        if (($p['estado'] ?? '') !== 'ativo' || empty($p['remetente_institucional'])) {
            throw new \InvalidArgumentException('Teste a API e cadastre o remetente institucional antes do envio de teste.');
        }
        if (!ValidadorEmail::endereco(ValidadorEmail::normalizar($para))) {
            throw new \InvalidArgumentException('E-mail de teste inválido.');
        }
        $estado = $this->despachar('teste_master', $para, 'Teste EducaMail — plataforma',
            '<p>Envio de teste do remetente institucional do EducaMail.</p><p>' . htmlspecialchars(date('d/m/Y H:i'), ENT_QUOTES) . '</p>',
            "Envio de teste do remetente institucional do EducaMail.\n" . date('d/m/Y H:i'));
        $st = $this->master->query("SELECT erro_sanitizado FROM educamail_envios_institucionais WHERE finalidade = 'teste_master' ORDER BY id DESC LIMIT 1");
        $erro = (string) ($st->fetchColumn() ?: '');
        $ok = $estado === 'accepted';
        $mensagem = match ($estado) {
            'accepted' => 'Aceito pelo provedor. Confira a caixa de entrada e os cabeçalhos SPF/DKIM.',
            'unknown' => 'Resultado incerto (timeout após o envio): confira a caixa de entrada antes de repetir.',
            'suppressed' => 'Destinatário suprimido na OCI.',
            default => 'Falhou: ' . ($erro ?: 'sem detalhe'),
        };
        $cfg->registrarTesteEnvio($ok, $mensagem);
        AuditoriaService::master($this->master, $ator, 'teste_envio_institucional', null, $mensagem);
        return ['ok' => $ok, 'mensagem' => $mensagem];
    }

    private function despachar(string $finalidade, string $para, string $assunto, string $html, string $texto): string
    {
        $cfg = new ConfiguracaoMasterService($this->master);
        $p = $cfg->provedor();
        $para = ValidadorEmail::normalizar($para);
        $this->master->prepare("INSERT INTO educamail_envios_institucionais (finalidade, destinatario_hash, estado) VALUES (:f, :h, 'processing')")
            ->execute([':f' => mb_substr($finalidade, 0, 40), ':h' => Sanitizador::hashEmail($para)]);
        $logId = (int) $this->master->lastInsertId();
        $dominio = substr((string) $p['remetente_institucional'], strrpos((string) $p['remetente_institucional'], '@') + 1);
        $messageId = FilaService::messageId(0, $logId, $dominio);
        try {
            $resultado = FabricaTransporte::oci($cfg, 10)->enviar(new MensagemPronta(
                $messageId, (string) $p['remetente_institucional'], (string) ($p['remetente_institucional_nome'] ?: 'EducaTudo'),
                [['email' => $para]], $assunto, $html, $texto
            ));
        } catch (\Throwable $e) {
            $resultado = ResultadoTransporte::transitorio($e->getMessage());
        }
        $estado = match ($resultado->tipo) {
            ResultadoTransporte::ACEITO => $resultado->suprimidos ? 'suppressed' : 'accepted',
            ResultadoTransporte::INCERTO => 'unknown',
            default => 'failed',
        };
        $this->master->prepare('UPDATE educamail_envios_institucionais SET estado = :s, id_provedor = :i, message_id = :m, erro_sanitizado = :e WHERE id = :id')
            ->execute([':s' => $estado, ':i' => $resultado->idProvedor, ':m' => $messageId, ':e' => $resultado->mensagem ? Sanitizador::erro($resultado->mensagem) : null, ':id' => $logId]);
        return $estado;
    }
}
