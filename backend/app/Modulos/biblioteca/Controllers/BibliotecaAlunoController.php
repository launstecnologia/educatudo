<?php

namespace App\Modulos\Biblioteca\Controllers;

require_once __DIR__ . '/BibliotecaPortalController.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaAlunoController', false)) {
class BibliotecaAlunoController extends BibliotecaPortalController
{
    protected function tipo(): string
    {
        return 'aluno';
    }

    protected function layout(): string
    {
        return 'student';
    }

    protected function baseUrl(): string
    {
        return '/biblioteca';
    }

    protected function home(): string
    {
        return '/dashboard';
    }
}
}
