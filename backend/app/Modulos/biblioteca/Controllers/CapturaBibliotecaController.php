<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\CapturaBiblioteca;

class CapturaBibliotecaController extends \App\Core\BaseController
{
    public function abrir(string $token): void
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $acesso = CapturaBiblioteca::acesso($token);
        $modo = $acesso['modo'] ?? '';
        $rotulo = CapturaBiblioteca::MODOS[$modo][0] ?? 'Conexão expirada';
        require dirname(__DIR__) . '/Views/admin/biblioteca/celular.php';
    }

    public function enviar(string $token): void
    {
        header('Cache-Control: no-store');
        $acesso = CapturaBiblioteca::acesso($token);
        if (!$acesso) {
            $this->json(['erro' => 'QR expirado. Gere outro no computador.'], 410);
            return;
        }
        if ((string) ($_POST['acao'] ?? '') === 'encerrar') {
            CapturaBiblioteca::encerrar((int) $acesso['usuario'], (string) $acesso['canal']);
            $this->json(['ok' => true]);
            return;
        }
        $tipo = (string) ($_POST['tipo'] ?? '') === 'ficha' ? 'ficha' : '';
        $ok = CapturaBiblioteca::enviar($acesso['usuario'], $acesso['canal'], $acesso['modo'],
            trim((string) ($_POST['codigo'] ?? '')), $_FILES['foto'] ?? null, $tipo);
        $this->json($ok
            ? ['ok' => true, 'continuo' => CapturaBiblioteca::continuo((string) $acesso['modo'])]
            : ['erro' => 'Confira a leitura. Cada código e cada capa podem ser enviados uma vez.'], $ok ? 200 : 422);
    }
}
