<?php

namespace App\Publico\Controllers;

use App\Core\BaseController;

/**
 * Prévia estática do menu do aluno. Não lê sessão, banco nem módulos.
 */
if (!class_exists(__NAMESPACE__ . '\\PreviaMenuAlunoController', false)) {
class PreviaMenuAlunoController extends BaseController
{
    public function mostrar(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        ob_start();
        require __DIR__ . '/../../Views/public/previa_menu_aluno.php';
        echo \App\Core\CspPolitica::prepararHtmlCsp((string) ob_get_clean());
    }
}
}

if (!class_exists('PreviaMenuAlunoController', false) && class_exists(__NAMESPACE__ . '\\PreviaMenuAlunoController', false)) {
    class_alias(__NAMESPACE__ . '\\PreviaMenuAlunoController', 'PreviaMenuAlunoController');
}
