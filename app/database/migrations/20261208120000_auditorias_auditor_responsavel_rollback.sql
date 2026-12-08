-- Remove a coluna e o indice do auditor responsavel (os historicos em
-- auditoria_historico permanecem). Executar somente se nenhuma auditoria depender dela.
ALTER TABLE auditorias DROP INDEX idx_auditorias_auditor;
ALTER TABLE auditorias DROP COLUMN auditor_id;
