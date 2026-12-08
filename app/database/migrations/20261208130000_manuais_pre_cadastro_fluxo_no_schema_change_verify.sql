SELECT IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'manuais' AND column_name IN ('status', 'publicado_em')) = 2,
  'OK_COLUMNS_EXIST',
  'ERR_COLUMNS_MISSING'
) AS verify_manuais_pre_cadastro;
