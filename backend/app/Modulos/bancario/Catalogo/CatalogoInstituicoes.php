<?php

namespace App\Modulos\Bancario\Catalogo;

use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\Asaas\DescritorAsaas;
use App\Modulos\Bancario\Providers\BancoDoBrasil\DescritorBancoDoBrasil;
use App\Modulos\Bancario\Providers\Simulado\ProvedorSimulado;
use App\Modulos\Bancario\Servicos\RegistroProvedores;

/**
 * Instituições que a escola pode escolher. O simulado não aparece na tela.
 * "suportada" = tem adaptador para a escola cadastrar (API ou CNAB). As demais aparecem na Central, desabilitadas, até o adaptador existir.
 */
final class CatalogoInstituicoes
{
    /** @return list<array{codigo:string,nome:string,na_tela:bool,codigo_compe:string,suportada:bool,logo:string}> */
    public static function paraEscola(): array
    {
        return [
            ['codigo' => 'banco_do_brasil', 'nome' => 'Banco do Brasil', 'na_tela' => true, 'codigo_compe' => '001', 'suportada' => true, 'logo' => '/static/images/bancos/banco-do-brasil.png'],
            ['codigo' => 'asaas', 'nome' => 'Asaas', 'na_tela' => true, 'codigo_compe' => '461', 'suportada' => true, 'logo' => '/static/images/bancos/asaas.png'],
            ['codigo' => 'itau', 'nome' => 'Itaú', 'na_tela' => true, 'codigo_compe' => '341', 'suportada' => true, 'logo' => '/static/images/bancos/itau.png'],
            ['codigo' => 'sicredi', 'nome' => 'Sicredi', 'na_tela' => true, 'codigo_compe' => '748', 'suportada' => false, 'logo' => '/static/images/bancos/sicredi.png'],
            ['codigo' => 'sicoob', 'nome' => 'Sicoob', 'na_tela' => true, 'codigo_compe' => '756', 'suportada' => false, 'logo' => '/static/images/bancos/sicoob.png'],
            ['codigo' => 'bradesco', 'nome' => 'Bradesco', 'na_tela' => true, 'codigo_compe' => '237', 'suportada' => false, 'logo' => '/static/images/bancos/bradesco.png'],
            ['codigo' => 'santander', 'nome' => 'Santander', 'na_tela' => true, 'codigo_compe' => '033', 'suportada' => false, 'logo' => '/static/images/bancos/santander.png'],
            ['codigo' => 'ksi_pay', 'nome' => 'KSI Pay', 'na_tela' => true, 'codigo_compe' => '', 'suportada' => false, 'logo' => '/static/images/bancos/ksi-pay.png'],
            ['codigo' => 'lineacash', 'nome' => 'LineaCash', 'na_tela' => true, 'codigo_compe' => '', 'suportada' => false, 'logo' => '/static/images/bancos/lineacash.png'],
        ];
    }

    public static function suportada(string $codigo): bool
    {
        foreach (self::paraEscola() as $item) {
            if ($item['codigo'] === $codigo) {
                return $item['suportada'];
            }
        }
        return false;
    }

    public static function registro(): RegistroProvedores
    {
        $registro = new RegistroProvedores();
        $registro->registrar(new DescritorBancoDoBrasil());
        $registro->registrar(new DescritorAsaas());
        $registro->registrar(new \App\Modulos\Bancario\Providers\Itau\DescritorItau());
        $registro->registrar(new ProvedorSimulado());
        return $registro;
    }

    public static function obter(string $codigo, AmbienteBancario $ambiente): ProvedorBancarioInterface
    {
        return self::registro()->obter($codigo, $ambiente);
    }

    public static function nome(string $codigo): string
    {
        foreach (self::paraEscola() as $item) {
            if ($item['codigo'] === $codigo) {
                return $item['nome'];
            }
        }
        if ($codigo === 'simulado') {
            return 'Provedor simulado';
        }
        throw new BancarioException('provedor_ausente', 'Instituição não disponível para a escola.');
    }
}
