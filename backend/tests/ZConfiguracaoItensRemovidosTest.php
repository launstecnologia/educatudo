<?php

use PHPUnit\Framework\TestCase;

/**
 * Z-Configuração: itens que o Lucas pediu para tirar não aparecem nem no menu
 * lateral nem nos cards da tela. As telas continuam existindo pelas outras
 * entradas (Layouts: Resultados finais e fechamento).
 */
class ZConfiguracaoItensRemovidosTest extends TestCase
{
    private const MENU = __DIR__ . '/../app/Views/layouts/components/admin_sidebar_menu_principal.php';
    private const HUB = __DIR__ . '/../app/Painel/Admin/Views/z-configuracao/index.php';

    /** @return array<string, array{string, string}> */
    public function removidos(): array
    {
        return [
            'TudiCoins' => ['TudiCoins', '/admin/creditos'],
            'Dev Settings' => ['Dev Settings', '/admin/dev-settings'],
            'Modo Manutenção' => ['Modo Manutenção', '/manutencao'],
            'UI Modelos' => ['UI Modelos', '/ui-modelos'],
            'Layouts' => ['>Layouts<', '/admin/resultados-finais/layouts'],
            'Zerar e popular' => ['Zerar e popular', '/admin/z-configuracao/zerar-popular'],
            'Reiniciar homologações' => ['Reiniciar homologações', '/admin/z-configuracao/reiniciar-homologacoes'],
        ];
    }

    /** @dataProvider removidos */
    public function testItemNaoApareceNoMenuNemNoHub(string $rotulo, string $rota): void
    {
        $menu = (string) file_get_contents(self::MENU);
        $hub = (string) file_get_contents(self::HUB);

        $this->assertStringNotContainsString($rota, $menu, "menu lateral ainda leva a $rota");
        $this->assertStringNotContainsString($rota, $hub, "hub ainda leva a $rota");
        $this->assertStringNotContainsString($rotulo, $menu, "menu lateral ainda mostra $rotulo");
        $this->assertStringNotContainsString("'title' => '" . trim($rotulo, '><'), $hub, "hub ainda mostra $rotulo");
    }

    public function testLayoutsContinuaAcessivelPorResultadosFinais(): void
    {
        $tela = (string) file_get_contents(__DIR__ . '/../app/Modulos/modelos-documentos/Views/admin/resultados-finais/index.php');
        $this->assertStringContainsString('/admin/resultados-finais/layouts', $tela);
    }
}
