<?php

use App\Modulos\Provas\Services\Assistente\GuiaTudinha;
use PHPUnit\Framework\TestCase;

final class GuiaTudinhaTest extends TestCase
{
    public static function perguntas(): iterable
    {
        $casos = [
            'students' => ['Onde vejo o boletim do aluno transferido?', 'Como cadastrar um aluno?', 'Onde ficam os responsáveis?', 'Como lançar nota de outra escola?', 'Como imprimir o boletim?', 'Como emitir histórico escolar?', 'Onde fica a ficha individual?', 'Como ver a vida escolar?'],
            'eventos-avaliativos' => ['Como lançar notas?', 'Onde digito as notas da turma?', 'Como criar evento avaliativo?', 'Como clonar bimestre?', 'Como convocar para recuperação?', 'Onde vejo o exame final?', 'Como consultar o log das notas?', 'Como faço pra lançar nota de matemática?'],
            'eventos-avaliativos/boletim' => ['Como configurar boletim?', 'Onde clonar o bimestre do boletim?'],
            'fechamento' => ['Onde emitir a ata final?', 'Como fechar a turma?', 'Como reabrir o ano?', 'Como retificar o fechamento?', 'Onde homologar?'],
            'modelos-documentos' => ['Como mudar o layout do boletim?', 'Onde editar o modelo do histórico?'],
            'frequencia' => ['Como lanço faltas?', 'Onde fazer a chamada?', 'Como lançar frequência?'],
            'enrollment' => ['Como matricular o aluno?'],
            'students/remanejamento' => ['Como trocar aluno de turma?'],
            'resultados-finais/layouts' => ['Como exigir frequência?'],
            'ano-letivo' => ['Como abrir o ano letivo?'],
            'matrizes-curriculares' => ['Onde fica a matriz curricular?'],
            'componentes-curriculares' => ['Como cadastrar disciplina?'],
            'teachers' => ['Como cadastrar professor?'],
            'turmas' => ['Onde cadastrar turma?'],
            'cursos-series' => ['Onde crio uma série?'],
            'regras-academicas' => ['Como definir a média mínima?'],
            'finance/charges' => ['Como emitir boleto do aluno?'],
            'finance/report/inadimplencia' => ['Onde ver a inadimplência?'],
            'finance/bills' => ['Como lançar uma despesa?'],
            'conselhos' => ['Como abrir conselho de classe?'],
            'biblioteca' => ['Onde encontro a biblioteca?'],
            'ocorrencias' => ['Como registrar ocorrência de um aluno?'],
            'carteirinha' => ['Como emitir carteirinha?'],
            'diario' => ['Como fazer a chamada pelo diário?', 'Onde fica o diário?'],
            'permissoes-perfis' => ['Onde altero permissões?'],
            'grade-horaria' => ['Como acessar a grade horária?'],
            'enrollment/rematricula-lote' => ['Como fazer rematrícula em lote?'],
        ];
        foreach ($casos as $rota => $perguntas) {
            foreach ($perguntas as $q) {
                yield $q => [$q, $rota];
                yield 'informal ' . $q => ['Tudinha, ' . strtr(mb_strtolower($q), ['á'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']), $rota];
            }
        }
    }

    /** @dataProvider perguntas */
    public function testDestino(string $pergunta, string $caminho): void
    {
        $resposta = GuiaTudinha::responder($pergunta);
        self::assertNotNull($resposta);
        self::assertStringEndsWith('](/admin/' . $caminho . ')', $resposta);
    }

    public function testPreservaConsultasEAcoes(): void
    {
        foreach (['Como terminou o ano desse aluno?', 'Quero saber se o aluno foi aprovado', 'Como ficaram as notas da turma?', 'Como está a turma?', 'Como estão as jornadas do professor?', 'Como foi o aluno?', 'Qual a nota do aluno?', 'Lance a nota 7', 'Registre uma ocorrência', 'Boletim do RA 123', 'Quem tem mais faltas?', 'Como é calculada a frequência?', 'Como é calculada a média do aluno?', 'Como calcular a média do aluno?', 'Como fazer segunda chamada?', 'Confirmar', 'Onde clico?'] as $q) {
            self::assertNull(GuiaTudinha::responder($q), $q);
        }
    }

    public function testContinuacao(): void
    {
        $guia = GuiaTudinha::responder('Onde encontro a matriz curricular?');
        self::assertSame($guia, GuiaTudinha::responder('E onde clico?', [['role'=>'assistant', 'content'=>$guia]]));
    }
}
