SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('departamentos', 'departamento_clientes', 'setores', 'funcoes')) = 4,
  'OK_TABLES_EXIST',
  'ERR_TABLES_MISSING'
) AS verify_catalogo_consultas_em_lote;
