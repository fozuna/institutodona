SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('cronogramas', 'cronograma_eventos')) = 2,
  'OK_TABLES_EXIST',
  'ERR_TABLES_MISSING'
) AS verify_cronograma_relatorio_mes;
