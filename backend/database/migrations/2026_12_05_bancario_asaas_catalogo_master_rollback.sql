-- Remove só o catálogo Asaas da escola. Não altera o faturamento da plataforma.

DELETE FROM bancario_provedores WHERE codigo = 'asaas';
