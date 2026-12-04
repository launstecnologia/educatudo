<?php

namespace App\Modulos\Provas\Services\Assistente;

final class RelatorioTudinha
{
    public static function montar(array $painel): array
    {
        $titulo = ($painel['turma']['nome'] ?? 'Escola').' · '.$painel['ano_letivo']['ano'];
        $linhas = [['Recorte', $titulo], ['Fonte', $painel['fonte']]];
        if (isset($painel['filtro_lista'])) {
            $linhas[] = ['Filtro da lista', $painel['filtro_lista']];
        } elseif (($painel['visao'] ?? '') === 'resultados') {
            $linhas[] = ['Lista', 'Consulta anterior · filtro não registrado'];
        }
        foreach ($painel['indicadores'] as $nome => $valor) {
            $linhas[] = [$nome, (string) $valor];
        }
        if (!empty($painel['aviso'])) {
            $linhas[] = ['Observação', $painel['aviso']];
        }
        $abas = [
            ['nome'=>'Resumo', 'colunas'=>['Indicador','Valor'], 'linhas'=>$linhas, 'aviso'=>''],
            ['nome'=>'Detalhes', 'colunas'=>$painel['colunas'], 'linhas'=>$painel['linhas'], 'aviso'=>''],
        ];
        if (!empty($painel['medias'])) {
            $abas[] = ['nome'=>'Médias', 'colunas'=>['Disciplina','Média final','Notas'],
                'linhas'=>array_map(static fn(array $m) => [$m['materia_nome'], number_format((float)$m['media'], 2, '.', ''), $m['total']], $painel['medias']), 'aviso'=>''];
        }
        return ['titulo'=>'Tudinha · '.$titulo, 'escola'=>'Consulta gerencial', 'gerado_em'=>date('d/m/Y H:i'), 'abas'=>$abas];
    }
}
