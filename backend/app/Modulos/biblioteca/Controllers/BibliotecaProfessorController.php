<?php

namespace App\Modulos\Biblioteca\Controllers;

require_once __DIR__ . '/BibliotecaPortalController.php';

if (!class_exists(__NAMESPACE__ . '\\BibliotecaProfessorController', false)) {
class BibliotecaProfessorController extends BibliotecaPortalController
{
    protected function tipo(): string
    {
        return 'professor';
    }

    protected function layout(): string
    {
        return 'professor';
    }

    protected function baseUrl(): string
    {
        return '/professor/biblioteca';
    }

    protected function home(): string
    {
        return '/professor/dashboard';
    }
}
}
