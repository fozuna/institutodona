-- Item 03 (LISTA DE CORREÇÕES - 05/11/26): unidade de medida específica para
-- números fracionários (ex.: 97,5). Apenas dado de catálogo (sem alteração de
-- schema). Idempotente. A unidade "Unidade inteira" (tipo 'inteiro') continua
-- rejeitando decimais; o tipo 'decimal' aceita até 4 casas (DECIMAL(15,4)).
INSERT INTO unidades_medida (nome, simbolo, tipo, fator_conversao_base, ativo)
SELECT 'Número fracionário', '', 'decimal', 1, 1
WHERE NOT EXISTS (
  SELECT 1 FROM unidades_medida WHERE nome = 'Número fracionário' AND tipo = 'decimal'
);
