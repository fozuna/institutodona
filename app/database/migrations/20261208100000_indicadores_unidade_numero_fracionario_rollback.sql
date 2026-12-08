-- Remove a unidade somente se nenhum indicador a utiliza (preserva integridade).
DELETE FROM unidades_medida
WHERE nome = 'Número fracionário' AND tipo = 'decimal'
  AND NOT EXISTS (SELECT 1 FROM indicadores i WHERE i.unidade_medida_id = unidades_medida.id);
