<?php

use App\Core\Database;
use App\Modulos\Biblioteca\Models\BibliotecaModel;
use App\Modulos\Biblioteca\Services\BibliotecaCirculacaoService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Modulos/biblioteca/Models/BibliotecaModel.php';
require_once __DIR__ . '/../app/Modulos/biblioteca/Services/BibliotecaRegras.php';
require_once __DIR__ . '/../app/Modulos/biblioteca/Services/BibliotecaOperacaoException.php';
require_once __DIR__ . '/../app/Modulos/biblioteca/Services/BibliotecaCirculacaoService.php';

final class BibliotecaPortalTest extends TestCase
{
    public function testReservaDoAlunoSeparaExemplarDisponivel(): void
    {
        $db = $this->createMock(Database::class);
        $db->method('fetch')->willReturn(['id' => 3, 'ativo' => 1]);
        $db->method('inTransaction')->willReturn(true);
        $db->expects(self::once())->method('commit');
        $modelo = $this->createMock(BibliotecaModel::class);
        $modelo->method('db')->willReturn($db);
        $modelo->method('obterLeitor')->willReturn(['ativo' => 1, 'tipo_referencia' => 'aluno']);
        $modelo->method('config')->willReturn(['reserva_aluno' => 1]);
        $modelo->method('exemplarDisponivelDaObra')->willReturn(['id' => 9]);
        $modelo->expects(self::once())->method('atualizarStatusExemplar')->with(9, 'reservado');
        $modelo->expects(self::once())->method('inserirReserva')->willReturn(5);
        $resultado = (new BibliotecaCirculacaoService($modelo))->reservar(3, 2, 1, true);
        self::assertTrue($resultado['ok']);
        self::assertSame('disponibilizada', $resultado['status']);
        self::assertNotEmpty($resultado['expira_em']);
    }

    public function testCatalogoDistingueRetiradaFilaEReserva(): void
    {
        $leitor = ['ativo' => 1, 'tipo_referencia' => 'aluno'];
        $config = ['reserva_aluno' => 1];
        $csrf_token = 'teste';
        $ativas = [
            1 => ['status' => 'disponibilizada', 'expira_em' => '2026-12-06 23:59:59'],
            2 => ['status' => 'aguardando', 'posicao' => 3],
        ];
        $obras = [];
        foreach ([1, 2, 3, 4] as $id) {
            $obras[] = ['id' => $id, 'titulo' => "Livro $id", 'autores' => 'Autor',
                'disponiveis' => $id === 3 ? 1 : 0, 'exemplares' => 1];
        }
        ob_start();
        include __DIR__ . '/../app/Modulos/biblioteca/Views/aluno/biblioteca/portal.php';
        $html = ob_get_clean();
        self::assertStringContainsString('Retire até 06/12/2026 23:59', $html);
        self::assertStringContainsString('Sua posição na fila: 3ª', $html);
        self::assertSame(2, substr_count($html, 'action="/biblioteca/reservas"'));
        self::assertStringContainsString('Reservar livro', $html);
        self::assertStringContainsString('Entrar na fila', $html);
    }
}
