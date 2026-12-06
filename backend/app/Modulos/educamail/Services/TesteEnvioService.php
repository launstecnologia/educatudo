<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Catalogo;

/** Envio de teste da configuração: passa pela fila normal e é processado na hora. */
final class TesteEnvioService
{
    public function __construct(private Contexto $ctx)
    {
    }

    public function executar(string $destino, ?int $usuarioId): array
    {
        $cfg = new ConfiguracaoEscolaService($this->ctx);
        $config = $cfg->config();
        if (!in_array($config['estado'], ['pronto_teste', 'ativo'], true)) {
            throw new \InvalidArgumentException('Conclua a configuração antes do teste (estado atual: ' . (Catalogo::ESTADOS_CONFIG[$config['estado']] ?? $config['estado']) . ').');
        }
        $nomeEscola = (new ControleEscolaService($this->ctx->master()))->nomeEscola($this->ctx->escolaId);
        $envio = new EducaMailService($this->ctx);
        $envio->exigirLimiteTestes();
        $r = $envio->enfileirar([
            'modulo' => 'educamail', 'evento' => 'teste_configuracao', 'categoria' => 'critica', 'departamento' => 'geral',
            'para' => $destino, 'modelo' => 'educamail.teste',
            'variaveis' => ['nome_escola' => $nomeEscola, 'modalidade' => Catalogo::MODALIDADES[$config['modalidade']] ?? '', 'data_hora' => date('d/m/Y H:i')],
            'chave_idempotencia' => 'teste-' . bin2hex(random_bytes(8)), 'criado_por' => $usuarioId,
        ]);
        $id = $r[0]['id'];
        if ($r[0]['estado'] !== 'queued') {
            $cfg->registrarTeste(false, 'Destinatário suprimido.', $usuarioId);
            return ['ok' => false, 'mensagem' => 'Este destinatário está na lista de supressão.', 'id' => $id];
        }
        $estado = (new FilaService($this->ctx))->processarAgora($id);
        $detalhe = (new HistoricoService($this->ctx->tenant))->detalhe($id);
        $ok = $estado === 'accepted';
        $mensagem = $ok ? 'Aceito pelo provedor (' . ($detalhe['provedor'] ?? '') . '). Confira a caixa de entrada e o spam.'
            : (Catalogo::ESTADOS_MENSAGEM[$estado] ?? $estado) . ': ' . ($detalhe['erro_sanitizado'] ?? 'sem detalhe');
        if ($estado === 'deferred') {
            (new FilaService($this->ctx))->cancelar($id, $usuarioId);
        }
        $cfg->registrarTeste($ok, $mensagem, $usuarioId);
        return ['ok' => $ok, 'mensagem' => $mensagem, 'id' => $id];
    }
}
