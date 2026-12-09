<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Infra\TransporteHttpFiscal;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalMemoria;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\EmissorServicoFiscal;
use App\Modulos\EducaFiscal\Servicos\LimiteWebhookMemoria;
use App\Modulos\EducaFiscal\Servicos\ReconciliadorDocumentosFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Validação ponta a ponta da NFS-e com a Focus simulada (sem rede).
 */
final class EducaFiscalValidacaoClaudeTest extends TestCase
{
    private const AGORA = '2026-12-09 10:00:00';

    public function testCaminhoFelizEmiteConsultaECancela(): void
    {
        [$cofre, $repo, $outbox, $transporte] = $this->cenario();
        $emissor = new EmissorServicoFiscal($repo, $outbox, new ClienteFocus($transporte), $cofre, 'escola-a');
        $transporte->respostas[] = ['status' => 202, 'bruto' => '{"status":"processando_autorizacao","ref":"MENSAL1"}'];

        $this->assertSame(1, $emissor->emitirUma('t', new \DateTimeImmutable(self::AGORA)));
        $this->assertSame('processando', $repo->documentos[7]['situacao']);
        $this->assertSame('POST', $transporte->enviados[0]['metodo']);
        $this->assertSame('https://homologacao.focusnfe.com.br/v2/nfse?ref=MENSAL1', $transporte->enviados[0]['url']);
        $this->assertSame('token-master', $transporte->enviados[0]['token']);

        // Consulta manual devolve autorizado
        $outbox->enfileirarConsulta(1, 7, 'MENSAL1', 'nfse', self::AGORA);
        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"autorizado","ref":"MENSAL1","numero":"10"}'];
        $rec = new ReconciliadorDocumentosFiscal($repo, $outbox, new ClienteFocus($transporte), $cofre, 'escola-a');
        $rec->consultarPendentes('t', new \DateTimeImmutable('2026-12-09 10:02:00'));
        $this->assertSame('autorizado', $repo->documentos[7]['situacao']);

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"cancelado"}'];
        $emissor->cancelar(7, 'Cancelamento por erro de valor', new \DateTimeImmutable(self::AGORA));
        $this->assertSame('cancelado', $repo->documentos[7]['situacao']);
        $this->assertSame('DELETE', end($transporte->enviados)['metodo']);
    }

    public function testRejeicao422VaiParaRejeitado(): void
    {
        [$cofre, $repo, $outbox, $transporte] = $this->cenario();
        $emissor = new EmissorServicoFiscal($repo, $outbox, new ClienteFocus($transporte), $cofre, 'escola-a');
        $transporte->respostas[] = ['status' => 422, 'bruto' => '{"codigo":"requisicao_invalida","mensagem":"Campo inválido"}'];
        $emissor->emitirUma('t', new \DateTimeImmutable(self::AGORA));
        $this->assertSame('rejeitado', $repo->documentos[7]['situacao']);
    }

    /** Correção 1: depois do 202 fica agendada uma consulta; se a Focus ainda processa, ela se reagenda. */
    public function testAposEmissaoAConsultaAcompanhaAteAutorizar(): void
    {
        [$cofre, $repo, $outbox, $transporte] = $this->cenario();
        $emissor = new EmissorServicoFiscal($repo, $outbox, new ClienteFocus($transporte), $cofre, 'escola-a');
        $transporte->respostas[] = ['status' => 202, 'bruto' => '{"status":"processando_autorizacao"}'];
        $emissor->emitirUma('t', new \DateTimeImmutable(self::AGORA));

        $consultas = $this->consultas($outbox);
        $this->assertCount(1, $consultas);
        $this->assertSame('pendente', $consultas[0]['status']);
        $this->assertSame('2026-12-09 10:02:00', $consultas[0]['proxima_tentativa_em']);

        $rec = new ReconciliadorDocumentosFiscal($repo, $outbox, new ClienteFocus($transporte), $cofre, 'escola-a');
        // Antes da hora não consulta.
        $this->assertSame(0, $rec->consultarPendentes('t', new \DateTimeImmutable('2026-12-09 10:01:00')));

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"processando_autorizacao"}'];
        $rec->consultarPendentes('t', new \DateTimeImmutable('2026-12-09 10:02:00'));
        $this->assertSame('processando', $repo->documentos[7]['situacao']);
        $this->assertSame('pendente', $this->consultas($outbox)[0]['status'], 'Ainda processando: reagenda, não larga.');

        $transporte->respostas[] = ['status' => 200, 'bruto' => '{"status":"autorizado","numero":"10"}'];
        $rec->consultarPendentes('t', new \DateTimeImmutable('2026-12-09 11:00:00'));
        $this->assertSame('autorizado', $repo->documentos[7]['situacao']);
        $this->assertSame('concluido', $this->consultas($outbox)[0]['status']);
    }

    /** Correção 2: timeout e a Focus responde 404 duas vezes → volta para a fila e reenvia a MESMA referência. */
    public function testTimeoutSemNotaNaFocusReenviaComAMesmaReferencia(): void
    {
        [$cofre, $repo, $outbox] = $this->cenario();
        $falha = new class implements TransporteHttpFiscal {
            public function enviar(array $pedido): array
            {
                throw new FiscalException('falha_rede', 'timeout');
            }
        };
        (new EmissorServicoFiscal($repo, $outbox, new ClienteFocus($falha), $cofre, 'escola-a'))
            ->emitirUma('t', new \DateTimeImmutable(self::AGORA));
        $this->assertSame('desconhecido', $repo->documentos[7]['situacao']);

        $focus = new TransporteFocusMemoria();
        $cliente = new ClienteFocus($focus);
        $rec = new ReconciliadorDocumentosFiscal($repo, $outbox, $cliente, $cofre, 'escola-a');
        $focus->respostas[] = ['status' => 404, 'bruto' => '{"codigo":"nao_encontrado"}'];
        $rec->consultarPendentes('t', new \DateTimeImmutable(self::AGORA));
        $this->assertSame('desconhecido', $repo->documentos[7]['situacao'], 'Um 404 só não basta.');

        $focus->respostas[] = ['status' => 404, 'bruto' => '{"codigo":"nao_encontrado"}'];
        $rec->consultarPendentes('t', new \DateTimeImmutable('2026-12-09 10:05:00'));
        $this->assertSame('na_fila', $repo->documentos[7]['situacao']);

        $focus->respostas[] = ['status' => 202, 'bruto' => '{"status":"processando_autorizacao"}'];
        $emissor = new EmissorServicoFiscal($repo, $outbox, $cliente, $cofre, 'escola-a');
        $this->assertSame(1, $emissor->emitirUma('t', new \DateTimeImmutable('2026-12-09 10:05:00')));
        $this->assertSame('processando', $repo->documentos[7]['situacao']);
        $post = end($focus->enviados);
        $this->assertSame('POST', $post['metodo']);
        $this->assertStringEndsWith('/v2/nfse?ref=MENSAL1', $post['url']);
    }

    /** 404 em nota que já estava "processando" (não foi timeout) não reenvia. */
    public function testNaoReenviaQuandoNaoEraDesconhecido(): void
    {
        [$cofre, $repo, $outbox] = $this->cenario();
        $repo->documentos[7]['situacao'] = 'processando';
        $outbox->outbox = [];
        $outbox->enfileirarConsulta(1, 7, 'MENSAL1', 'nfse', self::AGORA);
        $focus = new TransporteFocusMemoria();
        $rec = new ReconciliadorDocumentosFiscal($repo, $outbox, new ClienteFocus($focus), $cofre, 'escola-a');
        $t = new \DateTimeImmutable(self::AGORA);
        for ($i = 0; $i < 3; $i++) {
            $focus->respostas[] = ['status' => 404, 'bruto' => '{}'];
            $rec->consultarPendentes('t', $t);
            $t = $t->modify('+2 hours');
        }
        $this->assertSame('processando', $repo->documentos[7]['situacao']);
        $emissoes = array_filter($outbox->outbox, static fn ($j) => $j['tipo_evento'] === 'intencao_registrada');
        $this->assertCount(0, $emissoes);
    }

    /** @return list<array<string,mixed>> */
    private function consultas(ArmazenamentoIntencaoMemoria $outbox): array
    {
        return array_values(array_filter($outbox->outbox, static fn ($j) => $j['tipo_evento'] === 'consulta'));
    }

    /** ACHADO 3: limitador "compartilhado" é estático em memória — some a cada requisição do PHP-FPM. */
    public function testLimiteWebhookSoValeDentroDoProcesso(): void
    {
        $l = LimiteWebhookMemoria::compartilhado();
        for ($i = 0; $i < 60; $i++) {
            $this->assertTrue($l->permitir('ip', 1000));
        }
        $this->assertFalse($l->permitir('ip', 1000));
        // Num processo novo (nova requisição FPM) o estático começa vazio: o limite nunca acumula.
        $r = new \ReflectionProperty(LimiteWebhookMemoria::class, 'compartilhado');
        $r->setValue(null, []);
        $this->assertTrue(LimiteWebhookMemoria::compartilhado()->permitir('ip', 1000));
    }

    /** @return array{0:CofreFiscal,1:WebhookFiscalMemoria,2:ArmazenamentoIntencaoMemoria,3:TransporteFocusMemoria} */
    private function cenario(): array
    {
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $repo = new WebhookFiscalMemoria();
        $repo->documentos[7] = [
            'id' => 7, 'empresa_id' => 1, 'integracao_id' => 1, 'ambiente' => 'homologacao',
            'tipo' => 'nfse', 'referencia' => 'MENSAL1', 'situacao' => 'na_fila',
            'status_provedor' => null, 'protocolo' => null, 'chave_acesso' => null,
            'snapshot' => [
                'data_emissao' => '2026-12-09T10:00:00-03:00',
                'natureza_operacao' => '1',
                'optante_simples_nacional' => false,
                'prestador' => ['cnpj' => '12345678000199', 'inscricao_municipal' => '12345'],
                'tomador' => ['cnpj' => '12345678000199', 'razao_social' => 'Responsavel'],
                'servico' => [
                    'valor_servicos' => '100.00', 'iss_retido' => false, 'item_lista_servico' => '0107',
                    'discriminacao' => 'Mensalidade', 'codigo_municipio' => '3550308',
                ],
            ],
        ];
        $repo->credenciais[] = [
            'integracao_id' => 1, 'proposito' => 'token',
            'pacote' => $cofre->cifrar('token-master', CofreFiscal::aad('escola-a', 1, 'homologacao', 'token')),
        ];
        $repo->contextos[1] = ['cenario' => 'A', 'regime' => null, 'habilita_nfse' => true, 'habilita_nfsen_producao' => false];
        $outbox = new ArmazenamentoIntencaoMemoria();
        $outbox->enfileirarConsulta(1, 7, 'MENSAL1', 'nfse', '2026-12-09 09:00:00');
        $id = array_key_last($outbox->outbox);
        $outbox->outbox[$id]['tipo_evento'] = 'intencao_registrada';
        return [$cofre, $repo, $outbox, new TransporteFocusMemoria()];
    }
}
