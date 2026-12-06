<?php

namespace App\Modulos\EducaMail\Transporte;

use App\Modulos\EducaMail\Oci\ClienteOciEnvio;
use App\Modulos\EducaMail\Oci\ErroOci;
use App\Modulos\EducaMail\Oci\ErroTransporteHttp;

final class TransporteOciHttps implements TransporteEmail
{
    public function __construct(private ClienteOciEnvio $cliente)
    {
    }

    public function nome(): string
    {
        return 'oci_https';
    }

    public function enviar(MensagemPronta $m): ResultadoTransporte
    {
        try {
            // headerFields recusa cabeçalhos reservados sem lista pública completa; MIME bruto evita depender dela.
            if ($m->anexos !== [] || $m->cabecalhos !== []) {
                $r = $this->cliente->submeterBruto(MontadorMime::gerar($m), $m->de, $m->enderecos());
            } else {
                $r = $this->cliente->submeter([
                    'messageId' => $m->messageId,
                    'de' => $m->de,
                    'deNome' => $m->deNome,
                    'para' => $m->para,
                    'assunto' => $m->assunto,
                    'html' => $m->html,
                    'texto' => $m->texto,
                    'replyTo' => $m->replyTo,
                ]);
            }
        } catch (ErroTransporteHttp $e) {
            return $e->corpoEnviado ? ResultadoTransporte::incerto($e->getMessage()) : ResultadoTransporte::transitorio($e->getMessage());
        } catch (ErroOci $e) {
            if ($e->transitorio()) {
                return ResultadoTransporte::transitorio($e->resumo(), $e->status === 429 ? 60 : 0);
            }
            // 401/403: credencial ou política; a fila repete depois para não perder a mensagem enquanto o Master corrige.
            if (in_array($e->status, [401, 403], true)) {
                return ResultadoTransporte::transitorio($e->resumo(), 900);
            }
            return ResultadoTransporte::permanente($e->resumo());
        } catch (\InvalidArgumentException $e) {
            return ResultadoTransporte::permanente($e->getMessage());
        }
        $suprimidos = [];
        foreach ($r['suppressedRecipients'] ?? [] as $s) {
            $suprimidos[] = is_array($s) ? (string) ($s['email'] ?? '') : (string) $s;
        }
        return ResultadoTransporte::aceito((string) ($r['envelopeId'] ?? $r['messageId'] ?? ''), array_filter($suprimidos));
    }
}
