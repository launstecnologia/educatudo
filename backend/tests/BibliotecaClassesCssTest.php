<?php

use PHPUnit\Framework\TestCase;

/**
 * O Tailwind do painel é compilado (public/static/css/tailwind.css) e não é recompilado no deploy.
 * Classe usada numa tela da Biblioteca que não está nesse arquivo simplesmente não funciona em
 * produção (foi o que quebrou o topo da ficha da obra com md:w-52).
 * Regra: toda classe das views do módulo existe no CSS compilado ou é declarada num <style>
 * do próprio módulo (ou em CSS de public/assets/biblioteca).
 */
final class BibliotecaClassesCssTest extends TestCase
{
    /** Ganchos de JavaScript e prefixos de bibliotecas externas, sem estilo próprio. */
    private const GANCHOS = ['et'];
    private const PREFIXOS_EXTERNOS = ['fa-', 'btn-'];

    public function testClassesDasTelasExistemNoCssDeProducao(): void
    {
        $raiz = dirname(__DIR__);
        $css = (string) file_get_contents($raiz . '/public/static/css/tailwind.css');
        $views = glob($raiz . '/app/Modulos/biblioteca/Views/{,*/,*/*/}*.php', GLOB_BRACE) ?: [];
        $this->assertNotEmpty($views);

        $proprias = [];
        $fontes = array_merge($views, glob($raiz . '/public/assets/biblioteca/*.css') ?: []);
        foreach ($fontes as $arquivo) {
            $texto = (string) file_get_contents($arquivo);
            $blocos = str_ends_with($arquivo, '.css') ? [$texto] : [];
            if (preg_match_all('#<style[^>]*>(.*?)</style>#s', $texto, $m)) {
                $blocos = array_merge($blocos, $m[1]);
            }
            foreach ($blocos as $bloco) {
                preg_match_all('/\.([A-Za-z_][\w-]*)/', $bloco, $nomes);
                $proprias += array_fill_keys($nomes[1], true);
            }
        }

        $faltando = [];
        foreach ($views as $arquivo) {
            $texto = (string) file_get_contents($arquivo);
            preg_match_all('/\bclass="([^"]*)"/', $texto, $m);
            foreach ($m[1] as $lista) {
                $lista = (string) preg_replace('/<\?.*?\?>/s', ' ', $lista);
                foreach (preg_split('/\s+/', trim($lista)) ?: [] as $classe) {
                    // Só nomes de classe (ignora pedaços de concatenação PHP, como ".").
                    if (!preg_match('/^-?[A-Za-z\[][\w:\[\]\/.%#&()-]*$/', $classe)
                        || isset($proprias[$classe]) || in_array($classe, self::GANCHOS, true)) {
                        continue;
                    }
                    foreach (self::PREFIXOS_EXTERNOS as $prefixo) {
                        if (str_starts_with($classe, $prefixo)) {
                            continue 2;
                        }
                    }
                    $seletor = '.' . addcslashes($classe, ':[]/.%#&()');
                    if (!preg_match('/' . preg_quote($seletor, '/') . '(?=[\s{,:>\[.)~+])/', $css)) {
                        $faltando[] = $classe . ' (' . basename($arquivo) . ')';
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($faltando)),
            'Classes que não existem no CSS compilado. Use uma classe existente, um style ou declare no <style> da tela.');
    }
}
