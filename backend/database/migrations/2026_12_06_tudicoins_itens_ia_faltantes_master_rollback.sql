-- Rollback master: remove das tabelas de custo os itens criados em 2026_12_06_tudicoins_itens_ia_faltantes_master.sql.
-- Apaga também preço/cobra editados depois no Master para essas chaves.

DELETE FROM `creditos_tabela_custo_item`
WHERE `modulo_key` IN (
    'questao_ler_imagem_professor',
    'redacao_transcrever_imagem',
    'redacao_gerar_repertorio',
    'redacao_gerar_descricao',
    'jornada_explicacao_tudinha',
    'jornada_comparar_resumo',
    'jornada_explicacao_complementar',
    'apostila_ia_chat',
    'apostila_ia_gerar_prova',
    'apostila_ia_preparar_slides',
    'grade_horaria_importar_imagem',
    'aluno_analise_tudinha',
    'ocorrencia_transcrever_audio',
    'ocorrencia_preencher_ia',
    'biblioteca_identificar_livro',
    'prova_voz_para_texto',
    'educa_site_assistente'
);
