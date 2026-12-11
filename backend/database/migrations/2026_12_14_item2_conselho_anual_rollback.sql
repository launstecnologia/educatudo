-- Volta da 2026_12_14_item2_conselho_anual.sql: apaga só os conselhos do ano criados pela cópia
-- (identificados pela pauta) e as deliberações deles. Os conselhos de período não mudam.
-- Depois da volta, o fechamento do ano dessas turmas fica sem decisão de conselho até a escola
-- registrar o conselho do ano.

DELETE FROM conselho_deliberacoes
WHERE sessao_id IN (
    SELECT id FROM conselho_sessoes
    WHERE bimestre = 0
      AND pauta = 'Conselho do ano letivo: decisões copiadas do conselho do último período (Item 2).'
);

DELETE FROM conselho_sessoes
WHERE bimestre = 0
  AND pauta = 'Conselho do ano letivo: decisões copiadas do conselho do último período (Item 2).';
