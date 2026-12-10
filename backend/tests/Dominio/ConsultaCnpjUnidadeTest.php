<?php

use App\Dominio\Escola\Services\ConsultaCnpjUnidade;
use PHPUnit\Framework\TestCase;

final class ConsultaCnpjUnidadeTest extends TestCase
{
    public function testMatrizPrivadaPreencheIdentificacaoEnderecoEContato(): void
    {
        $dados = ConsultaCnpjUnidade::mapear([
            'razao_social' => 'COLEGIO EDUCA LTDA',
            'nome_fantasia' => 'COLEGIO EDUCA',
            'descricao_identificador_matriz_filial' => 'MATRIZ',
            'identificador_matriz_filial' => 1,
            'natureza_juridica' => 'Sociedade Empresária Limitada',
            'codigo_natureza_juridica' => 2062,
            'descricao_tipo_de_logradouro' => 'RUA',
            'logradouro' => 'DAS PALMEIRAS',
            'numero' => '100',
            'complemento' => 'BLOCO A',
            'bairro' => 'CENTRO',
            'municipio' => 'SAO PAULO',
            'uf' => 'SP',
            'cep' => '01310100',
            'ddd_telefone_1' => '11987654321',
            'email' => 'Secretaria@Educa.COM.BR',
            'descricao_situacao_cadastral' => 'ATIVA',
            'qsa' => [['nome_socio' => 'NAO DEVE IR PARA A TELA', 'cnpj_cpf_do_socio' => '12345678901']],
            'cnpj_cpf_do_socio' => '12345678901',
            'cpf_representante_legal' => '10987654321',
        ], '11222333000181');

        $this->assertSame('11.222.333/0001-81', $dados['cnpj']);
        $this->assertSame('Colegio Educa Ltda', $dados['razao_social']);
        $this->assertSame('Colegio Educa', $dados['nome']);
        $this->assertSame('Colegio Educa', $dados['nome_fantasia']);
        $this->assertSame('matriz', $dados['tipo']);
        $this->assertSame('privada', $dados['dependencia_administrativa']);
        $this->assertSame('Rua das Palmeiras', $dados['endereco']);
        $this->assertSame('100', $dados['numero']);
        $this->assertSame('Bloco A', $dados['complemento']);
        $this->assertSame('Centro', $dados['bairro']);
        $this->assertSame('Sao Paulo', $dados['cidade']);
        $this->assertSame('SP', $dados['uf']);
        $this->assertSame('01310-100', $dados['cep']);
        $this->assertSame('(11) 98765-4321', $dados['telefone']);
        $this->assertSame('secretaria@educa.com.br', $dados['email']);
        $this->assertSame('', $dados['aviso']);
        $this->assertSame(
            ['cnpj', 'razao_social', 'nome', 'nome_fantasia', 'tipo', 'dependencia_administrativa', 'endereco', 'numero', 'complemento', 'bairro', 'cidade', 'uf', 'cep', 'telefone', 'email', 'aviso'],
            array_keys($dados)
        );
    }

    public function testFilialMunicipalSemFantasiaNaoInventaContatoEAvisaSituacao(): void
    {
        $dados = ConsultaCnpjUnidade::mapear([
            'razao_social' => 'MUNICIPIO DE CAMPINAS',
            'nome_fantasia' => '',
            'descricao_identificador_matriz_filial' => 'FILIAL',
            'identificador_matriz_filial' => 2,
            'natureza_juridica' => 'Órgão Público do Poder Executivo Municipal',
            'codigo_natureza_juridica' => 1031,
            'descricao_tipo_de_logradouro' => 'AVENIDA',
            'logradouro' => 'AVENIDA ANCHIETA',
            'numero' => 'SN',
            'complemento' => '',
            'bairro' => 'CENTRO',
            'municipio' => 'CAMPINAS',
            'uf' => 'sp',
            'cep' => '13015-904',
            'ddd_telefone_1' => '',
            'email' => 'nao-e-email',
            'descricao_situacao_cadastral' => 'BAIXADA',
        ], '12345678000195');

        $this->assertSame('12.345.678/0001-95', $dados['cnpj']);
        $this->assertSame('Municipio de Campinas', $dados['razao_social']);
        $this->assertSame('Municipio de Campinas', $dados['nome']);
        $this->assertSame('', $dados['nome_fantasia']);
        $this->assertSame('filial', $dados['tipo']);
        $this->assertSame('municipal', $dados['dependencia_administrativa']);
        $this->assertSame('Avenida Anchieta', $dados['endereco']);
        $this->assertSame('S/N', $dados['numero']);
        $this->assertSame('', $dados['complemento']);
        $this->assertSame('', $dados['telefone']);
        $this->assertSame('', $dados['email']);
        $this->assertSame('SP', $dados['uf']);
        $this->assertSame('13015-904', $dados['cep']);
        $this->assertSame('Situação cadastral na Receita: Baixada.', $dados['aviso']);
    }

    public function testCnpjInvalidoNaoConsultaAFonte(): void
    {
        $chamadas = 0;
        $servico = new ConsultaCnpjUnidade(function (string $cnpj) use (&$chamadas): array {
            $chamadas++;

            return ['razao_social' => $cnpj];
        });

        foreach (['', '11.222.333/0001-80', '00000000000000', '123'] as $cnpj) {
            try {
                $servico->consultar($cnpj);
                $this->fail('Deveria recusar o CNPJ ' . $cnpj);
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('Informe um CNPJ válido com 14 dígitos.', $e->getMessage());
            }
        }
        $this->assertSame(0, $chamadas);
    }

    public function testConsultaUsaAFonteEMapeiaOutroCnpj(): void
    {
        $servico = new ConsultaCnpjUnidade(function (string $cnpj): array {
            $this->assertSame('12345678000195', $cnpj);

            return [
                'razao_social' => 'ESCOLA ESTADUAL EXEMPLO',
                'nome_fantasia' => '',
                'descricao_identificador_matriz_filial' => 'MATRIZ',
                'natureza_juridica' => 'Órgão Público do Poder Executivo Estadual',
                'codigo_natureza_juridica' => 1023,
                'descricao_tipo_de_logradouro' => 'RUA',
                'logradouro' => 'DO COMERCIO',
                'numero' => '50',
                'bairro' => 'CENTRO',
                'municipio' => 'BELO HORIZONTE',
                'uf' => 'MG',
                'cep' => '30110000',
                'ddd_telefone_1' => '3133334444',
                'email' => 'escola@exemplo.mg.gov.br',
                'descricao_situacao_cadastral' => 'ATIVA',
            ];
        });

        $dados = $servico->consultar('12.345.678/0001-95');

        $this->assertSame('Escola Estadual Exemplo', $dados['razao_social']);
        $this->assertSame('estadual', $dados['dependencia_administrativa']);
        $this->assertSame('Rua do Comercio', $dados['endereco']);
        $this->assertSame('Belo Horizonte', $dados['cidade']);
        $this->assertSame('(31) 3333-4444', $dados['telefone']);
        $this->assertSame('matriz', $dados['tipo']);
    }

    public function testUrlFicaNosDoisCadastrosPublicos(): void
    {
        $this->assertTrue(ConsultaCnpjUnidade::urlPermitida('https://brasilapi.com.br/api/cnpj/v1/11222333000181'));
        $this->assertTrue(ConsultaCnpjUnidade::urlPermitida('https://minhareceita.org/11222333000181'));
        $this->assertFalse(ConsultaCnpjUnidade::urlPermitida('http://brasilapi.com.br/api/cnpj/v1/11222333000181'));
        $this->assertFalse(ConsultaCnpjUnidade::urlPermitida('https://brasilapi.com.br/api/cnpj/v1/11222333000181/extra'));
        $this->assertFalse(ConsultaCnpjUnidade::urlPermitida('https://evil.example/11222333000181'));
    }
}
