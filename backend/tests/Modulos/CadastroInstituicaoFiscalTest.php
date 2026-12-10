<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Servicos\CadastroInstituicaoFiscal;
use PHPUnit\Framework\TestCase;

final class CadastroInstituicaoFiscalTest extends TestCase
{
    public function testMatrizPreencheOFormularioEFilialNaoSubstitui(): void
    {
        $escolhida = CadastroInstituicaoFiscal::escolher([
            [
                'tipo' => 'filial',
                'ativo' => 1,
                'nome' => 'Unidade Centro',
                'razao_social' => 'Filial Centro LTDA',
                'cnpj' => '11.111.111/0001-11',
            ],
            [
                'tipo' => 'matriz',
                'ativo' => 1,
                'nome' => 'Colégio Educa',
                'razao_social' => 'Centro Educacional Educa LTDA',
                'cnpj' => '22.222.222/0001-22',
                'endereco' => 'Rua das Flores',
                'numero' => '100',
                'complemento' => 'Sala 2',
                'bairro' => 'Centro',
                'cidade' => 'Campinas',
                'uf' => 'sp',
                'cep' => '13010-000',
                'email' => 'secretaria@educa.test',
                'telefone' => '(19) 3333-0000',
            ],
        ]);

        $formulario = CadastroInstituicaoFiscal::paraFormulario($escolhida ?? []);

        $this->assertSame('22.222.222/0001-22', $formulario['cnpj']);
        $this->assertSame('Centro Educacional Educa LTDA', $formulario['nome']);
        $this->assertSame('Colégio Educa', $formulario['nome_fantasia']);
        $this->assertSame('Rua das Flores', $formulario['logradouro']);
        $this->assertSame('Campinas', $formulario['municipio']);
        $this->assertSame('SP', $formulario['uf']);
        $this->assertSame('secretaria@educa.test', $formulario['email']);
    }

    public function testCentralListaCadaUnidadeAtivaENaoEscolheSoAPrimeiraMatriz(): void
    {
        $linhas = CadastroInstituicaoFiscal::listar([
            ['id' => 1, 'ativo' => 1, 'tipo' => 'matriz', 'nome' => 'Colégio Educa', 'cnpj' => '11.222.333/0001-81', 'cidade' => 'São Paulo', 'uf' => 'SP'],
            ['id' => 9, 'ativo' => 0, 'tipo' => 'matriz', 'nome' => 'Antiga', 'cnpj' => '00.000.000/0001-00', 'cidade' => 'Campinas', 'uf' => 'SP'],
            ['id' => 2, 'ativo' => 1, 'tipo' => 'matriz', 'nome' => 'Grafica Educa', 'cnpj' => '19.945.360/0002-94', 'cidade' => 'Cravinhos', 'uf' => 'SP'],
            ['id' => 3, 'ativo' => 1, 'tipo' => 'filial', 'nome' => 'Sem documento', 'cnpj' => '', 'cidade' => 'Santos', 'uf' => 'SP'],
        ], [
            ['id' => 40, 'cnpj' => '19945360000294'],
        ]);

        $this->assertSame(['Colégio Educa', 'Grafica Educa', 'Sem documento'], array_column($linhas, 'nome'));
        $this->assertSame(0, $linhas[0]['empresa_id']);
        $this->assertTrue($linhas[0]['pode_confirmar']);
        $this->assertSame(40, $linhas[1]['empresa_id']);
        $this->assertSame('Cravinhos', $linhas[1]['cidade']);
        $this->assertFalse($linhas[2]['pode_confirmar']);
        $unidades = [
            ['id' => 1, 'ativo' => 1, 'nome' => 'Colégio Educa'],
            ['id' => 8, 'ativo' => 0, 'nome' => 'Inativa'],
            ['id' => 2, 'ativo' => 1, 'nome' => 'Grafica Educa'],
        ];
        $this->assertSame('Grafica Educa', CadastroInstituicaoFiscal::porId($unidades, 2)['nome'] ?? '');
        $this->assertNull(CadastroInstituicaoFiscal::porId($unidades, 8));
    }

    public function testSemMatrizUsaAUnidadeAtivaENaoApagaOQueJaFoiDigitado(): void
    {
        $escolhida = CadastroInstituicaoFiscal::escolher([
            ['tipo' => 'matriz', 'ativo' => 0, 'nome' => 'Antiga', 'cnpj' => '00.000.000/0001-00', 'razao_social' => 'Antiga LTDA'],
            ['tipo' => 'filial', 'ativo' => 1, 'nome' => 'Polo Norte', 'cnpj' => '33.333.333/0001-33', 'razao_social' => '', 'cidade' => 'Santos'],
        ]);

        $formulario = CadastroInstituicaoFiscal::paraFormulario($escolhida ?? []);
        $this->assertSame('Polo Norte', $formulario['nome']);
        $this->assertSame('33.333.333/0001-33', $formulario['cnpj']);
        $this->assertSame('Santos', $formulario['municipio']);

        $completo = CadastroInstituicaoFiscal::completar(
            ['cnpj' => '99.999.999/0001-99', 'nome' => ''],
            $formulario
        );
        $this->assertSame('99.999.999/0001-99', $completo['cnpj']);
        $this->assertSame('Polo Norte', $completo['nome']);
    }
}
