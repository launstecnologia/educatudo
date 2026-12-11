-- Item 2 (conselho anual), opção A aprovada pelo Lucas em 11/12/2026.
--
-- Antes do Item 2, o fechamento do ano aplicava a decisão do último conselho de período
-- (o de maior número), porque não existia conselho do ano. Agora só o conselho do ano
-- (bimestre = 0) decide o resultado do ano.
--
-- Para nenhum resultado mudar nas turmas abertas, esta migração COPIA as decisões do último
-- conselho de período para um conselho do ano novo:
--   - só em turma sem resultado do ano homologado (a homologada lê o resultado gravado e só
--     muda por retificação);
--   - só onde ainda não há conselho do ano;
--   - a sequência inteira das deliberações, na mesma ordem (a última vale).
-- O conselho de período fica intacto. Rodar de novo não duplica.
--
-- Depende de 2026_12_11_conselho_texto_documento.sql (coluna texto_documento).
-- Volta: 2026_12_14_item2_conselho_anual_rollback.sql (apaga só as cópias, pela pauta).

INSERT INTO conselho_sessoes
    (turma_id, ano_letivo, bimestre, status, data_reuniao, pauta, criado_por,
     aberto_por, aberto_em, finalizado_por, finalizado_em, reaberto_por, reaberto_em)
SELECT o.turma_id, o.ano_letivo, 0, o.status, o.data_reuniao,
       'Conselho do ano letivo: decisões copiadas do conselho do último período (Item 2).',
       o.criado_por, o.aberto_por, o.aberto_em, o.finalizado_por, o.finalizado_em, o.reaberto_por, o.reaberto_em
FROM conselho_sessoes o
WHERE o.bimestre > 0
  AND o.bimestre = (
        SELECT MAX(u.bimestre) FROM conselho_sessoes u
        WHERE u.turma_id = o.turma_id AND u.ano_letivo = o.ano_letivo AND u.bimestre > 0
  )
  AND EXISTS (
        SELECT 1 FROM conselho_deliberacoes d
        WHERE d.sessao_id = o.id AND d.materia_id IS NULL
  )
  AND NOT EXISTS (
        SELECT 1 FROM conselho_sessoes a
        WHERE a.turma_id = o.turma_id AND a.ano_letivo = o.ano_letivo AND a.bimestre = 0
  )
  AND NOT EXISTS (
        SELECT 1 FROM resultado_academico r
        WHERE r.turma_id = o.turma_id AND r.periodo_tipo = 'ano' AND r.status = 'homologado'
  );

INSERT INTO conselho_deliberacoes
    (sessao_id, aluno_id, materia_id, resultado_anterior, resultado_decisao, justificativa,
     texto_documento, registrado_por, created_at)
SELECT a.id, d.aluno_id, d.materia_id, d.resultado_anterior, d.resultado_decisao, d.justificativa,
       d.texto_documento, d.registrado_por, d.created_at
FROM conselho_sessoes a
INNER JOIN conselho_sessoes o
        ON o.turma_id = a.turma_id
       AND o.ano_letivo = a.ano_letivo
       AND o.bimestre = (
            SELECT MAX(u.bimestre) FROM conselho_sessoes u
            WHERE u.turma_id = a.turma_id AND u.ano_letivo = a.ano_letivo AND u.bimestre > 0
       )
INNER JOIN conselho_deliberacoes d ON d.sessao_id = o.id
WHERE a.bimestre = 0
  AND a.pauta = 'Conselho do ano letivo: decisões copiadas do conselho do último período (Item 2).'
  AND NOT EXISTS (SELECT 1 FROM conselho_deliberacoes x WHERE x.sessao_id = a.id)
ORDER BY a.id, d.id;
