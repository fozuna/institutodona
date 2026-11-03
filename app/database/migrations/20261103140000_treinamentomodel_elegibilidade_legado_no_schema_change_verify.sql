-- Sem schema para verificar (ver *_apply.sql). Confirma apenas que a tabela
-- base usada pela nova logica de elegibilidade continua presente.
SELECT IF(
  EXISTS(
    SELECT 1 FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name = 'treinamentos_agenda'
  ),
  'OK_TABLE_EXISTS',
  'ERR_TABLE_MISSING'
) AS verify_treinamentos_agenda_table;
