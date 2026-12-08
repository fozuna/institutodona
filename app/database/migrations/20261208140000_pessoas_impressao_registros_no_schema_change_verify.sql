SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name = 'pessoas_necessidades_treinamento') = 1,
  'OK_TABLE_EXISTS',
  'ERR_TABLE_MISSING'
) AS verify_pessoas_impressao;
