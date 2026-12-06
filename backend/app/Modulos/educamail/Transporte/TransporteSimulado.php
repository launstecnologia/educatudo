<?php

namespace App\Modulos\EducaMail\Transporte;

/**
 * Transporte de desenvolvimento: grava o MIME em storage/educamail/simulado e devolve "aceito".
 * Só é escolhido pela fábrica com EDUCAMAIL_TRANSPORTE_SIMULADO=1 fora de produção.
 */
final class TransporteSimulado implements TransporteEmail
{
    public function __construct(private string $diretorio)
    {
    }

    public function nome(): string
    {
        return 'simulado';
    }

    public function enviar(MensagemPronta $m): ResultadoTransporte
    {
        try {
            $mime = MontadorMime::gerar($m);
        } catch (\Throwable $e) {
            return ResultadoTransporte::permanente($e->getMessage());
        }
        if (!is_dir($this->diretorio) && !mkdir($this->diretorio, 0750, true) && !is_dir($this->diretorio)) {
            return ResultadoTransporte::transitorio('Diretório do transporte simulado indisponível.');
        }
        $arquivo = $this->diretorio . '/' . preg_replace('/[^A-Za-z0-9._-]/', '_', $m->messageId) . '.eml';
        file_put_contents($arquivo, $mime);
        return ResultadoTransporte::aceito('simulado-' . substr(hash('sha256', $m->messageId), 0, 16));
    }
}
