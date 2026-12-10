<?php

namespace Tests;

use App\Modulos\ModelosDocumentos\Services\DocumentoOficialService;
use PHPUnit\Framework\TestCase;

/**
 * Parecer do Item 1, ponto 9b: a justificativa do conselho é registro interno. A ficha
 * (documento oficial) só imprime o texto que a escola escreveu para o documento.
 */
class FichaTextoDoConselhoTest extends TestCase
{
    /** (a) Kamila 2019, conselho #647: a justificativa interna não sai na ficha. */
    public function testJustificativaInternaNaoSaiNaFicha(): void
    {
        $this->assertNull(DocumentoOficialService::textoDoConselhoParaDocumento([
            'resultado_decisao' => 'aprovado_conselho',
            'justificativa' => 'Teste do Item 1, passo 3 de 3: aprovado pelo conselho.',
        ]));
        $this->assertNull(DocumentoOficialService::textoDoConselhoParaDocumento([
            'justificativa' => 'Interna', 'texto_documento' => '   ',
        ]));
        $this->assertNull(DocumentoOficialService::textoDoConselhoParaDocumento(null));
    }

    /** (b) A escola escreveu o texto do documento: só ele sai. */
    public function testTextoProprioDoDocumentoSai(): void
    {
        $this->assertSame(
            'Conselho de Classe: promovido por deliberação do conselho.',
            DocumentoOficialService::textoDoConselhoParaDocumento([
                'justificativa' => 'Discussão interna sobre a aluna.',
                'texto_documento' => 'promovido por deliberação do conselho.',
            ])
        );
    }
}
