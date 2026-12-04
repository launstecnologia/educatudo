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
        self::assertStringContainsString('?obra=3', $html);
        self::assertStringNotContainsString('action="/biblioteca/reservas"', $html);
        $detalhe = true;
        $obras[2]['descricao'] = 'Sinopse <teste>';
        ob_start();
        include __DIR__ . '/../app/Modulos/biblioteca/Views/aluno/biblioteca/portal.php';
        $html = ob_get_clean();
        self::assertStringContainsString('Sinopse &lt;teste&gt;', $html);
        self::assertSame(2, substr_count($html, 'action="/biblioteca/reservas"'));
        self::assertStringContainsString('Reservar livro', $html);
        self::assertStringContainsString('Entrar na fila', $html);
    }

    public function testRetiradaConfereEtiquetaPrazoELeitor(): void
    {
        $db = $this->createMock(Database::class);
        $db->method('inTransaction')->willReturn(true);
        $db->expects(self::once())->method('commit');
        $db->expects(self::once())->method('rollback');
        $m = $this->createMock(BibliotecaModel::class);
        $m->method('db')->willReturn($db);
        $m->method('config')->willReturn(['limite_aluno' => 3]);
        $r = ['id'=>8, 'status'=>'disponibilizada', 'exemplar_id'=>7, 'leitor_id'=>4,
            'expira_em'=>'2099-12-31 23:59:59', 'disponibilizado_em'=>'2026-01-01'];
        $m->method('obterReserva')->willReturn($r);
        $m->method('exemplarUnicoPorCodigo')->willReturnCallback(fn($codigo) => $codigo === 'ABC' ? 7 : 9);
        $m->method('obterExemplar')->willReturn(['ativo'=>1, 'obra_ativa'=>1, 'obra_id'=>1,
            'obra_titulo'=>'Livro', 'tombo'=>'T1', 'codigo_barras'=>'ABC', 'status'=>'reservado']);
        $m->method('obterLeitor')->willReturn(['id'=>4, 'tipo_referencia'=>'aluno', 'ativo'=>1]);
        $m->method('filaObra')->willReturnOnConsecutiveCalls([['expira_em'=>'2000-01-01'] + $r], [$r]);
        $m->expects(self::once())->method('inserirEmprestimo')->with(self::callback(
            fn($dados) => $dados['leitor_id'] === 4 && $dados['exemplar_id'] === 7
        ))->willReturn(10);
        $m->expects(self::once())->method('atualizarReserva')->with(8, self::callback(fn($dados) => $dados['status'] === 'atendida'));
        $servico = new BibliotecaCirculacaoService($m);
        self::assertFalse($servico->liberarRetirada(8, 'OUTRO', 1)['ok']);
        self::assertFalse($servico->liberarRetirada(8, 'ABC', 1)['ok']);
        self::assertTrue($servico->liberarRetirada(8, 'ABC', 1)['ok']);
    }

    public function testConsultaSoCompletaEdicaoDoIsbnCorrespondente(): void
    {
        require_once __DIR__ . '/../app/Modulos/biblioteca/Services/IdentificacaoLivro.php';
        $volume = ['title'=>'Livro', 'industryIdentifiers'=>[['identifier'=>'9781234567897']], 'pageCount'=>200];
        $itens = [['volumeInfo'=>['title'=>'Outra edição']], ['volumeInfo'=>$volume]];
        $resultado = \App\Modulos\Biblioteca\Services\IdentificacaoLivro::combinar(['isbn'=>'9781234567897'], $itens);
        self::assertSame('Livro', $resultado['dados']['titulo']);
        self::assertSame(200, $resultado['dados']['paginas']);
    }
}
