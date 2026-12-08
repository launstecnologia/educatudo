<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Painel\Master\Services\CatalogoConsultasSponte;
use App\Painel\Master\Services\ConsultaAlunosSponteService;

class PreviaSponteController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
        if (empty($_SESSION['master_user_id'])) {
            header('Location: ' . URL . '/master');
            exit;
        }
        header('Cache-Control: private, no-store');
    }

    public function index(): void
    {
        $this->exibir();
    }

    public function consultar(): void
    {
        if (!is_string($_POST['_token'] ?? null) || !$this->verifyCsrfToken($_POST['_token'])) {
            http_response_code(403);
            $this->exibir(['erro' => 'Sessão expirada. Reenvie a consulta.']);
            return;
        }
        if (($_POST['consulta'] ?? '') === 'alunos') {
            $this->consultarAlunos();
            return;
        }
        $this->consultarBi();
    }

    private function consultarAlunos(): void
    {
        $servico = new ConsultaAlunosSponteService();
        $codigo = filter_input(INPUT_POST, 'codigo', FILTER_VALIDATE_INT);
        $token = $_POST['token'] ?? '';
        $operacao = is_string($_POST['operacao'] ?? null) ? $_POST['operacao'] : '';
        $parametros = [];
        foreach (is_array($_POST['param'] ?? null) ? $_POST['param'] : [] as $nome => $valor) {
            if (is_string($nome) && is_string($valor)) {
                $parametros[$nome] = trim($valor);
            }
        }
        $quantidade = filter_input(INPUT_POST, 'quantidade', FILTER_VALIDATE_INT);
        $quantidade = is_int($quantidade) ? $quantidade : 5;
        $resultado = $servico->consultar(is_int($codigo) ? $codigo : 0, is_string($token) ? $token : '', $operacao, $parametros, $quantidade);
        $this->exibir([
            'erro_alunos' => $resultado['ok'] ? '' : $resultado['mensagem'],
            'alunos' => $resultado['alunos'],
            'resumo_alunos' => $resultado['ok'] ? $resultado['mensagem'] : '',
            'codigo' => is_int($codigo) ? $codigo : 0,
            'operacao' => $operacao !== '' ? $operacao : 'GetAlunos2',
            'parametros_enviados' => $parametros,
            'colunas' => $resultado['colunas'],
            'quantidade' => max(1, min(50, $quantidade)),
        ]);
    }

    private function consultarBi(): void
    {
        $chave = $_POST['chave'] ?? '';
        $unidade = filter_input(INPUT_POST, 'unidade', FILTER_VALIDATE_INT);
        $pagina = filter_input(INPUT_POST, 'pagina', FILTER_VALIDATE_INT);
        $recurso = $_POST['recurso'] ?? '';
        $data = $_POST['data'] ?? '';
        $dia = is_string($data) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $data) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $data) : false;
        if (!is_string($chave) || !preg_match('/^[!-~]{1,1024}$/D', $chave)
            || $unidade < 1 || $pagina < 1 || !$dia || $dia->format('Y-m-d') !== $data
            || !in_array($recurso, $this->recursos(), true)) {
            $this->exibir(['erro' => 'Confira a chave, a unidade, o recurso, a data e a página.']);
            return;
        }
        $consulta = http_build_query(['CodCliSponte' => $unidade, 'PageNumber' => $pagina,
            'PageSize' => 25, 'DataExtracao' => $data]);
        $http = curl_init('https://sponte-bi.sponteweb.com.br/api/v1/extracoes/' . $recurso . '?' . $consulta);
        curl_setopt_array($http, [CURLOPT_HTTPHEADER => ['Accept: application/json', 'x-api-key: ' . $chave],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25]);
        $corpo = curl_exec($http);
        $status = curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        $resultado = is_string($corpo) ? json_decode($corpo, true) : null;
        if ($status !== 200 || !is_array($resultado['items'] ?? null)) {
            $this->exibir(['erro' => match ($status) {
                401, 403 => 'A Sponte recusou o acesso. Confira a chave BI e a autorização da unidade.',
                429 => 'Limite de consultas atingido. Aguarde antes de tentar novamente.',
                400 => 'A Sponte recusou os filtros da consulta.',
                default => 'Não foi possível obter uma página válida da Sponte.'
            }]);
            return;
        }
        $campos = array_flip([
            'dataExtracao', 'codCliSponte', 'alunoID', 'notaDetalheID', 'curso', 'estagio',
            'turma', 'semestre', 'ano', 'data', 'sistemaAvaliacao', 'contratoID', 'aulasRepostas',
            'prova', 'conceito', 'avaliacao', 'nota', 'media', 'conceitoMedia', 'situacaoDidatica',
            'excluido', 'nome', 'nomeAluno', 'nomeFuncionario', 'funcionarioID', 'responsavelID',
            'situacaoAluno', 'situacaoContrato', 'situacaoTurma', 'numeroMatricula', 'empresaID',
            'cursoID', 'turmaID', 'estagioID', 'presenca', 'totalFaltas', 'quantidade', 'situacao',
            'valor', 'valorTotal', 'valorTotalPago', 'vencimento', 'dataContrato', 'item', 'itemID',
        ]);
        foreach ($resultado['items'] as $indice => $linha) {
            if (!is_array($linha) || (string) ($linha['codCliSponte'] ?? '') !== (string) $unidade) {
                $this->exibir(['erro' => 'A resposta não confirmou a unidade solicitada.']);
                return;
            }
            $resultado['items'][$indice] = array_intersect_key($linha, $campos);
        }
        $this->exibir(['resultado' => $resultado]);
    }

    private function recursos(): array
    {
        $contrato = json_decode(file_get_contents(dirname(__DIR__, 4) . '/doc_sistema/sponte/educatudo-sponte-bi.json'), true);
        return array_map('basename', array_keys($contrato['paths']));
    }

    private function exibir(array $dados = []): void
    {
        $servico = new ConsultaAlunosSponteService();
        $this->viewWithLayout('master', 'master/migracao/previa', array_merge([
            'title' => 'Migração de dados',
            'page_title' => 'Migração de dados',
            'current_page' => 'migracao-dados',
            'csrf_token' => $this->generateCsrfToken(),
            'recursos' => $this->recursos(),
            'erro' => '',
            'resultado' => null,
            'erro_alunos' => '',
            'alunos' => null,
            'resumo_alunos' => '',
            'parametros' => 'Nome=Maria',
            'codigo' => 0,
            'operacao' => 'GetAlunos2',
            'parametros_enviados' => [],
            'grupos_sponte' => CatalogoConsultasSponte::grupos(),
            'unidades' => $servico->unidades(),
            'colunas' => [],
            'quantidade' => 5,
        ], $dados));
    }
}
