<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\LimiteWebhookFiscal;
use App\Modulos\EducaFiscal\Servicos\ProcessadorWebhookFiscal;
use App\Modulos\EducaFiscal\Servicos\RecebedorWebhookFocus;
use App\Modulos\EducaFiscal\Servicos\ReconciliadorDocumentosFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 3 sem rede. O transporte de memória não chama a Focus.
 */
final class EducaFiscalFase03Test extends TestCase
{
    public function testWebhookDuplicadoNaoRegrideETimeoutConsultaAMesmaReferencia(): void
    {
        [$cofre, $repo] = $this->cenario();
        $recebedor = new RecebedorWebhookFocus($repo, $cofre, new LimiteFolgado(), 'escola-a');
        $cabecalho = ['x-focus-token' => 'segredo-webhook'];
        $corpo = json_encode([
            'cnpj_prestador' => '12345678000199',
            'ref' => 'MENSAL1',
            'status' => 'autorizado',
            'cpf' => '12345678901',
            'caminho_xml_nota_fiscal' => '/arquivos/nota.xml',
            'erros' => [[
                'codigo' => 'L99',
                'mensagem' => 'CPF 12345678901 em https://evil.example/nota.xml',
            ]],
        ], JSON_UNESCAPED_UNICODE);

        $primeiro = $recebedor->receber((string) $corpo, $cabecalho, '2026-12-04 15:00:00', 'ip', 1);
        $repetido = $recebedor->receber((string) $corpo, $cabecalho, '2026-12-04 15:00:01', 'ip', 2);
        $this->assertSame(200, $primeiro['http']);
        $this->assertFalse($primeiro['duplicado']);
        $this->assertTrue($repetido['duplicado']);
        $this->assertCount(1, $repo->eventos);
        $gravado = json_encode($repo->eventos, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('12345678901', (string) $gravado);
        $this->assertStringNotContainsString('caminho_xml_nota_fiscal', (string) $gravado);
        $this->assertStringNotContainsString('evil.example', (string) $gravado);

        $processador = new ProcessadorWebhookFiscal($repo);
        $this->assertSame(1, $processador->processar('2026-12-04 15:01:00'));
        $this->assertSame('autorizado', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);

        $atrasado = json_encode([
            'cnpj_prestador' => '12345678000199',
            'ref' => 'MENSAL1',
            'status' => 'processando_autorizacao',
        ]);
        $this->assertSame(200, $recebedor->receber((string) $atrasado, $cabecalho, '2026-12-04 15:02:00', 'ip', 3)['http']);
        $processador->processar('2026-12-04 15:02:01');
        $this->assertSame('autorizado', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);

        $this->assertSame(401, $recebedor->receber((string) $corpo, ['x-focus-token' => 'outro'], '2026-12-04 15:03:00', 'ip', 4)['http']);
        $this->assertSame(401, $recebedor->receber(
            (string) json_encode(['cnpj_prestador' => '99999999000199', 'ref' => 'MENSAL1', 'status' => 'autorizado']),
            $cabecalho,
            '2026-12-04 15:03:01',
            'ip',
            5
        )['http']);
        $this->assertCount(2, $repo->eventos);

        $curto = new LimiteCurto();
        $limitado = new RecebedorWebhookFocus($repo, $cofre, $curto, 'escola-a');
        $this->assertSame(200, $limitado->receber((string) $corpo, $cabecalho, '2026-12-04 15:04:00', 'ip', 6)['http']);
        $this->assertSame(200, $limitado->receber((string) $corpo, $cabecalho, '2026-12-04 15:04:01', 'ip', 7)['http']);
        $this->assertSame(429, $limitado->receber((string) $corpo, $cabecalho, '2026-12-04 15:04:02', 'ip', 8)['http']);

        $repo->documentos[7]['situacao'] = 'transmitindo';
        $outbox = new ArmazenamentoIntencaoMemoria();
        $outbox->enfileirarConsulta(1, 7, 'OUTRAREF', 'nfse', '2026-12-04 14:00:00');
        $outbox->outbox[1]['tipo_evento'] = 'intencao_registrada';
        $outbox->outbox[1]['payload']['referencia'] = 'MENSAL1';
        $transporte = new TransporteFocusMemoria();
        $reconciliador = new ReconciliadorDocumentosFiscal(
            $repo,
            $outbox,
            new ClienteFocus($transporte),
            $cofre,
            'escola-a'
        );
        $primeiroTimeout = $reconciliador->registrarTimeout(7, '2026-12-04 15:05:00');
        $segundoTimeout = $reconciliador->registrarTimeout(7, '2026-12-04 15:06:00');
        $this->assertSame('desconhecido', $primeiroTimeout['situacao']);
        $this->assertSame('MENSAL1', $primeiroTimeout['referencia']);
        $this->assertSame('MENSAL1', $segundoTimeout['referencia']);
        $consultas = array_values(array_filter($outbox->outbox, static fn (array $job): bool => $job['tipo_evento'] === 'consulta'));
        $this->assertCount(1, $consultas);
        $this->assertSame('MENSAL1', $consultas[0]['payload']['referencia']);

        $transporte->respostas[] = ['status' => 500, 'bruto' => '{"mensagem":"falha"}'];
        $this->assertSame(1, $reconciliador->consultarPendentes('worker', new \DateTimeImmutable('2026-12-04 15:07:00')));
        $this->assertSame('desconhecido', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);
        $this->assertSame('pendente', $consultas[0]['status'] === 'pendente' ? $outbox->outbox[$consultas[0]['id']]['status'] : '');

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"autorizado","ref":"MENSAL1"}'];
        $this->assertSame(1, $reconciliador->consultarPendentes('worker', new \DateTimeImmutable('2026-12-04 16:00:00')));
        $this->assertSame('autorizado', $repo->documentos[7]['situacao']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);
        $this->assertSame('GET', $transporte->enviados[1]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfse/MENSAL1', $transporte->enviados[1]['url']);
        $this->assertSame('intencao_registrada', $outbox->outbox[1]['tipo_evento']);
        $this->assertSame('pendente', $outbox->outbox[1]['status']);

        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfse/MENSAL1', 'POST'));
        $this->assertTrue(TransporteCurlFocus::urlPermitida('https://homologacao.focusnfe.com.br/v2/nfse/MENSAL1', 'GET'));
        $this->assertFalse(TransporteCurlFocus::urlPermitida('https://api.focusnfe.com.br/v2/nfe', 'POST'));
    }

    public function testRetornoAtrasadoNaoCobreNotaAutorizada(): void
    {
        $repo = new RepoCorridaFiscal();
        $repo->documentos[7] = [
            'id' => 7,
            'empresa_id' => 1,
            'integracao_id' => 1,
            'ambiente' => 'homologacao',
            'tipo' => 'nfse',
            'referencia' => 'MENSAL1',
            'situacao' => 'processando',
            'status_provedor' => null,
            'protocolo' => 'PROTOCOLO1',
            'chave_acesso' => null,
        ];
        $repo->eventos[1] = [
            'id' => 1,
            'integracao_id' => 1,
            'chave_dedup' => 'MENSAL1:erro_autorizacao',
            'payload' => ['ref' => 'MENSAL1', 'status' => 'erro_autorizacao'],
            'recebido_em' => '2026-12-04 15:00:00',
            'processado_em' => null,
        ];
        (new ProcessadorWebhookFiscal($repo))->processar('2026-12-04 15:01:00');
        $this->assertSame('autorizado', $repo->documentos[7]['situacao']);
        $this->assertNull($repo->documentos[7]['status_provedor']);
        $this->assertSame('PROTOCOLO1', $repo->documentos[7]['protocolo']);
        $this->assertSame('MENSAL1', $repo->documentos[7]['referencia']);
    }

    /** @return array{0:CofreFiscal,1:WebhookFiscalMemoria} */
    private function cenario(): array
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $repo = new WebhookFiscalMemoria();
        $repo->empresas[1] = ['id' => 1, 'cnpj' => '12345678000199', 'ativo' => 1];
        $repo->integracoes[1] = ['id' => 1, 'empresa_id' => 1, 'provedor' => 'focus_nfe', 'ambiente' => 'homologacao'];
        $repo->credenciais[] = [
            'integracao_id' => 1,
            'proposito' => 'webhook',
            'pacote' => $cofre->cifrar('segredo-webhook', CofreFiscal::aad('escola-a', 1, 'homologacao', 'webhook')),
        ];
        $repo->credenciais[] = [
            'integracao_id' => 1,
            'proposito' => 'token',
            'pacote' => $cofre->cifrar('token-master', CofreFiscal::aad('escola-a', 1, 'homologacao', 'token')),
        ];
        $repo->cabecalhos[] = ['empresa_id' => 1, 'ambiente' => 'homologacao', 'header' => 'X-Focus-Token'];
        $repo->documentos[7] = [
            'id' => 7,
            'empresa_id' => 1,
            'integracao_id' => 1,
            'ambiente' => 'homologacao',
            'tipo' => 'nfse',
            'referencia' => 'MENSAL1',
            'situacao' => 'processando',
            'status_provedor' => null,
            'protocolo' => null,
            'chave_acesso' => null,
        ];
        return [$cofre, $repo];
    }
}

final class LimiteFolgado implements LimiteWebhookFiscal
{
    public function permitir(string $chave, int $agora, int $limite = 60, int $janelaSegundos = 60): bool
    {
        return true;
    }
}

final class RepoCorridaFiscal extends WebhookFiscalMemoria
{
    public int $vezes = 0;

    public function decidirDocumento(int $id, callable $decidir): bool
    {
        $this->vezes++;
        if ($this->vezes === 1) {
            $this->documentos[$id]['situacao'] = 'autorizado';
            return false;
        }
        return parent::decidirDocumento($id, $decidir);
    }
}

final class LimiteCurto implements LimiteWebhookFiscal
{
    private int $n = 0;

    public function permitir(string $chave, int $agora, int $limite = 60, int $janelaSegundos = 60): bool
    {
        $this->n++;
        return $this->n <= 2;
    }
}
