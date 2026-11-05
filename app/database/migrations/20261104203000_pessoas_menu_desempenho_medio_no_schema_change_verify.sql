-- Sem schema para verificar (ver *_apply.sql). Confirma apenas que as tabelas
-- usadas pelo menu de Pessoas e pelo Dashboard continuam presentes.
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE()
     AND table_name IN ('pessoas_feedbacks', 'pessoas_gaps', 'pessoas_acoes_melhoria', 'cronograma_eventos', 'auditorias', 'indicador_eventos')) >= 5,
  'OK_TABLES_EXIST',
  'ERR_TABLES_MISSING'
) AS verify_pessoas_dashboard_tables;
