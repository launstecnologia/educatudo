<?php

namespace App\Painel\Master\Services;

/** Consultas de leitura do WSAPIEdu, extraídas do WSDL público. Não inclui gravação. */
final class CatalogoConsultasSponte
{
    /**
     * @return array<string, array<string, list<string>>>
     */
    public static function grupos(): array
    {
        return [
            'Alunos' => [
                'GetAlunos' => ['sParametrosBusca'],
                'GetAlunos2' => ['sParametrosBusca'],
                'GetAlunos3' => ['sParametrosBusca'],
                'GetAlunos4' => ['sParametrosBusca'],
                'GetAlunosAlterados' => ['nQtdDias'],
                'GetOcorrenciasAluno' => ['nAlunoID', 'dDataInicial', 'dDataFinal'],
                'GetOrigensAlunos' => [],
                'GetSituacoesAlunos' => [],
                'GetSituacoesAlunosTurma' => [],
            ],
            'Responsáveis e funcionários' => [
                'GetClientes' => ['sParametrosBusca'],
                'GetCursosFuncionarios' => ['sParametrosBusca'],
                'GetFuncionarios' => ['sParametrosBusca'],
                'GetResponsaveis' => ['sParametrosBusca'],
                'GetResponsaveis2' => ['sParametrosBusca'],
                'GetResponsaveisApp' => ['sParametrosBusca'],
                'GetResponsavelFinanceiro' => ['sParametrosBusca'],
                'GetValoresProfessores' => ['sParametrosBusca'],
            ],
            'Turmas, cursos e matrículas' => [
                'GetCodigoTurma' => ['sParametrosBusca'],
                'GetCursos' => ['sParametrosBusca'],
                'GetDisciplina' => ['nDisciplinaID'],
                'GetDisciplinaDetalhado' => ['nDisciplinaID'],
                'GetIntegrantesTurmas' => ['sParametrosBusca'],
                'GetIntegrantesTurmas2' => ['sParametrosBusca'],
                'GetMatriculas' => ['sParametrosBusca'],
                'GetMatrizCurricular' => ['sParametrosBusca'],
                'GetMatrizCurricular2' => ['sParametrosBusca'],
                'GetMatrizCurricularPai' => ['sParametrosBusca'],
                'GetModalidadeDasTurmas' => ['sParametrosBusca'],
                'GetSalas' => ['nSalaID', 'sSigla', 'sDescricao', 'nAtivo', 'sParametrosBusca'],
                'GetTurmas' => ['sParametrosBusca'],
                'GetTurmas2' => ['sParametrosBusca'],
                'GetTurmas3' => ['sParametrosBusca'],
            ],
            'Notas, frequência e horário' => [
                'GetAgendaAluno' => ['nAlunoID', 'sTurmaID', 'sCursoID', 'dDataInicio', 'dDataTermino'],
                'GetAulasProfessores' => ['dDataInicio', 'dDataTermino', 'sParametrosBusca'],
                'GetAvaliacaoParcial' => ['nTurmaID', 'nDisciplinaID'],
                'GetBoletim' => ['nAlunoID', 'nTurmaID', 'nDisciplinaID', 'nModulo'],
                'GetBoletim2' => ['nAlunoID', 'nTurmaID', 'nDisciplinaID', 'nModulo'],
                'GetBoletim3' => ['nAlunoID', 'nTurmaID', 'nDisciplinaID', 'nModulo'],
                'GetBoletimAulasLivres' => ['nContratoAulaLivreID', 'nDisciplinaID'],
                'GetCalendarioDidatico' => ['sParametrosBusca'],
                'GetDiarioAulas' => ['nTurmaID', 'nDisciplinaID', 'dDataInicio', 'dDataTermino', 'nModulo', 'sSemana'],
                'GetDiarioAulasLivres' => ['nAlunoID', 'nCursoID', 'nDisciplinaID', 'dDataInicio', 'dDataTermino', 'nModulo', 'sParametrosBusca'],
                'GetFrequenciaTurma' => ['nTurmaID', 'sParametrosBusca'],
                'GetHorariosAulas' => ['sParametrosBusca'],
                'GetMediaFinal' => ['nAlunoID', 'nTurmaID', 'nDisciplinaID', 'nModulo'],
                'GetNotaParcial' => ['nCursoID', 'nTurmaID', 'nAlunoID', 'sParametrosBusca'],
                'GetNotasHabilidades' => ['nTurmaID', 'AlunoID', 'Periodo'],
                'GetQuadroHorarios' => ['sParametrosBusca'],
                'GetSistemaAvaliacao' => ['nTurmaID', 'nDisciplinaID', 'sParametrosBusca'],
            ],
            'Financeiro' => [
                'GetBoletos' => ['nContaReceberID', 'nNumeroParcela', 'nCNABID'],
                'GetBolsas' => ['sTipoDesconto'],
                'GetCategorias' => [],
                'GetCategoriasDespesas' => [],
                'GetCentrosCustos' => ['sParametrosBusca'],
                'GetContas' => ['nContaID'],
                'GetDadosFaturaVindi' => ['nFaturaID'],
                'GetFinanceiro' => ['sParametrosBusca'],
                'GetFinanceiro2' => ['sParametrosBusca'],
                'GetFinanceiro3' => ['sParametrosBusca'],
                'GetFinanceiroApp' => ['sParametrosBusca', 'nNumeroPagina'],
                'GetFinanceiroDadosAluno' => ['sParametrosBusca'],
                'GetFinanceiroMaple' => ['sParametrosBusca'],
                'GetFormasCobrancas' => [],
                'GetItens' => [],
                'GetLayouts' => [],
                'GetLinhaDigitavelBoletos' => ['nContaReceberID', 'nNumeroParcela'],
                'GetLinkPagamentoSpontePay' => ['nContaReceberID', 'nNumeroParcela'],
                'GetOperadorasCartao' => ['sParametrosBusca'],
                'GetParcelas' => ['sParametrosBusca'],
                'GetParcelasPagar' => ['sParametrosBusca'],
                'GetPlanosCursos' => ['nCursoID', 'sParametrosBusca'],
                'GetVendas' => ['sParametrosBusca'],
            ],
            'Documentos, app e catraca' => [
                'GetCartoesCatraca' => ['nAlunoID', 'nResponsavelID', 'nVisitanteID', 'nFuncionarioID'],
                'GetCertificadoValido' => ['sNumeroCertificado'],
                'GetComunicadoAPP' => ['nComunicadoID', 'nAlunoID', 'nResponsavelID'],
                'GetComunicadosAPP' => ['sParametrosBusca', 'nNumeroPagina'],
                'GetConfiguracaoApp' => [],
                'GetContratoPDFBase64' => ['nAlunoID', 'nContratoID'],
                'GetImageApp' => ['nAlunoID', 'nResponsavelID'],
                'GetMensagemRespostasAPP' => ['nMensagemID'],
                'GetMensagensAPP' => ['nAlunoID', 'nResponsavelID', 'nNumeroPagina'],
                'GetMovimentacaoAluno' => ['nAlunoID', 'dDataInicio', 'dDataTermino'],
                'GetOpcoesNotificacao' => ['nAlunoID', 'nResponsavelID'],
                'GetTermoResponsabilidadeHTML' => ['nDocumentoID'],
                'GetTimeline' => ['student_id', 'responsible_id', 'pagenumber'],
            ],
            'Comercial' => [
                'GetAtendimentos' => ['nCodigoFuncionario', 'sDataInicial', 'sDataFinal'],
                'GetIndicesGestaoComercial' => ['sDataInicial', 'sDataFinal'],
                'GetMidias' => [],
            ],
        ];
    }

    /** @return list<string>|null */
    public static function parametros(string $operacao): ?array
    {
        foreach (self::grupos() as $operacoes) {
            if (array_key_exists($operacao, $operacoes)) {
                return $operacoes[$operacao];
            }
        }

        return null;
    }
}
