-- Sem schema para verificar (ver *_apply.sql). Confirma apenas que a coluna
-- usada pela logica de auto-reparo/calculo continua presente.
SELECT IF(
  EXISTS(
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'indicadores' AND column_name = 'tipo_meta'
  ),
  'OK_COLUMN_EXISTS',
  'ERR_COLUMN_MISSING'
) AS verify_indicadores_tipo_meta_column;
