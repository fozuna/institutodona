SELECT IF(
  (SELECT COUNT(*) FROM unidades_medida WHERE nome = 'Número fracionário' AND tipo = 'decimal' AND ativo = 1) = 1,
  'OK_UNIDADE_FRACIONARIO',
  'ERR_UNIDADE_FRACIONARIO_AUSENTE'
) AS verify_unidade_fracionario;
