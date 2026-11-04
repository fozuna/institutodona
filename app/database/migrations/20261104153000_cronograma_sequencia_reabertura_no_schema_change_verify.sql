-- Sem schema para verificar (ver *_apply.sql). Confirma apenas que as colunas
-- usadas pela ordenacao e pela reabertura continuam presentes.
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'cronograma_eventos'
     AND column_name IN ('status', 'data', 'atividade')) = 3,
  'OK_COLUMNS_EXIST',
  'ERR_COLUMNS_MISSING'
) AS verify_cronograma_eventos_columns;
