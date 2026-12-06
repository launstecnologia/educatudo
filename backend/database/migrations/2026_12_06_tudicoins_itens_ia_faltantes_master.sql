-- Master: cadastra nas tabelas de custo ativas as ações com IA que ainda não tinham item
-- (redação, jornadas, apostilas IA, secretaria, ditado por voz). Entram com cobra = 1.
-- Idempotente. Rollback: 2026_12_06_tudicoins_itens_ia_faltantes_master_rollback.sql

INSERT INTO `creditos_tabela_custo_item` (`tabela_id`, `modulo_key`, `creditos`, `cobra`, `nome_exibicao`)
SELECT t.id, n.modulo_key, n.creditos, 1, n.nome_exibicao
FROM `creditos_tabela_custo` t
CROSS JOIN (
    SELECT 'questao_ler_imagem_professor' AS modulo_key, 1.0000 AS creditos, 'Questão — ler imagem/arquivo (OCR + IA)' AS nome_exibicao
    UNION ALL SELECT 'redacao_transcrever_imagem', 1.0000, 'Redação — transcrever foto (OCR)'
    UNION ALL SELECT 'redacao_gerar_repertorio', 1.0000, 'Redação — gerar repertório'
    UNION ALL SELECT 'redacao_gerar_descricao', 1.0000, 'Redação — gerar descrição da proposta (jornada)'
    UNION ALL SELECT 'jornada_explicacao_tudinha', 1.0000, 'Jornada — explicação do exercício (Tudinha)'
    UNION ALL SELECT 'jornada_comparar_resumo', 1.0000, 'Jornada — análise do resumo do aluno'
    UNION ALL SELECT 'jornada_explicacao_complementar', 1.0000, 'Jornada — explicação complementar (professor)'
    UNION ALL SELECT 'apostila_ia_chat', 0.2000, 'Apostila IA — mensagem no chat'
    UNION ALL SELECT 'apostila_ia_gerar_prova', 1.0000, 'Apostila IA — gerar prova'
    UNION ALL SELECT 'apostila_ia_preparar_slides', 1.0000, 'Apostila IA — roteiro de slides'
    UNION ALL SELECT 'grade_horaria_importar_imagem', 1.0000, 'Grade horária — importar por imagem'
    UNION ALL SELECT 'aluno_analise_tudinha', 1.0000, 'Aluno — análise de desempenho (Tudinha)'
    UNION ALL SELECT 'ocorrencia_transcrever_audio', 0.2000, 'Ocorrências — transcrever áudio'
    UNION ALL SELECT 'ocorrencia_preencher_ia', 0.2000, 'Ocorrências — preencher com IA'
    UNION ALL SELECT 'biblioteca_identificar_livro', 1.0000, 'Biblioteca — identificar livro pela foto'
    UNION ALL SELECT 'prova_voz_para_texto', 0.2000, 'Prova — ditado por voz (aluno)'
    UNION ALL SELECT 'educa_site_assistente', 1.0000, 'EducaSites — criar ou editar página'
) n
WHERE t.ativo = 1
  AND NOT EXISTS (
    SELECT 1 FROM `creditos_tabela_custo_item` i
    WHERE i.tabela_id = t.id AND i.modulo_key = n.modulo_key
  );
