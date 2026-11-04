-- Sem schema para verificar (ver *_apply.sql). Confirma apenas que as colunas
-- usadas pelos filtros de Auditorias continuam presentes.
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'auditorias'
     AND column_name IN ('cliente_id', 'setor_id', 'status', 'semaforo')) = 4,
  'OK_COLUMNS_EXIST',
  'ERR_COLUMNS_MISSING'
) AS verify_auditorias_filter_columns;
