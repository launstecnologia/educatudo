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
 */
final class CatalogoInstituicoes
{
    /** @return list<array{codigo:string,nome:string,na_tela:bool,codigo_compe:string}> */
    public static function paraEscola(): array
    {
        return [
            ['codigo' => 'banco_do_brasil', 'nome' => 'Banco do Brasil', 'na_tela' => true, 'codigo_compe' => '001'],
            ['codigo' => 'asaas', 'nome' => 'Asaas', 'na_tela' => true, 'codigo_compe' => '461'],
        ];
    }

    public static function registro(): RegistroProvedores
    {
        $registro = new RegistroProvedores();
        $registro->registrar(new DescritorBancoDoBrasil());
        $registro->registrar(new DescritorAsaas());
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
