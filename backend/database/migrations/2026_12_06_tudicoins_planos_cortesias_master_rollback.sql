-- Rollback: remove planos B2B e cortesias de TudiCoins do banco master.
-- Os lotes e janelas já gravados nas escolas ficam órfãos; rode também o rollback tenant
-- (2026_12_06_tudicoins_cortesias_tenant_rollback.sql) para limpá-los.

DROP TABLE IF EXISTS `escolas_creditos_cortesias`;
DROP TABLE IF EXISTS `escolas_creditos_plano_historico`;
DROP TABLE IF EXISTS `escolas_creditos_plano_atual`;
DROP TABLE IF EXISTS `creditos_planos_escola`;
