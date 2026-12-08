SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('manuais', 'manual_filial_links')) = 2,
  'OK_TABLES_EXIST',
  'ERR_TABLES_MISSING'
) AS verify_manuais_filial_links;
