SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('treinamento_colaboradores', 'treinamento_participantes', 'treinamentos_agenda')) = 3,
  'OK_TABLES_EXIST',
  'ERR_TABLES_MISSING'
) AS verify_treinamentos_dashboard_listas;
