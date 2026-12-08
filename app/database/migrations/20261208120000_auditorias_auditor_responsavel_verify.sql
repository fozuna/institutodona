SELECT 'col_auditor_id' AS item, COUNT(*) AS ok
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND column_name = 'auditor_id';

SELECT 'idx_auditorias_auditor' AS item, COUNT(*) AS ok
FROM information_schema.statistics
WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND index_name = 'idx_auditorias_auditor';
