-- Rollback tenant: remove lotes de cortesia e janelas de módulo grátis.
-- O saldo de cortesia ainda não consumido deixa de existir; as movimentações 'cortesia' do extrato permanecem.

DROP TABLE IF EXISTS `tudicoins_cortesias_modulo`;
DROP TABLE IF EXISTS `carteira_cortesia_lotes`;
