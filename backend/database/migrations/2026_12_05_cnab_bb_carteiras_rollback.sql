-- Rollback tenant: carteiras e sequências CNAB 240 BB (F1).

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS cnab_sequencias;
DROP TABLE IF EXISTS cnab_carteiras;
SET FOREIGN_KEY_CHECKS = 1;
