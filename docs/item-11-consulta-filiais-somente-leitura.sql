-- ITEM 11 — Filiais "desconhecidas" (Congonhas / Monlevade)
-- Consulta EXCLUSIVAMENTE de leitura (apenas SELECT) para executar manualmente no phpMyAdmin.
-- Estrutura usada (schema real): clientes(id, nome_empresa, CNPJ, contato, is_matriz, matriz_id, ativo, acesso_restrito).
-- Os filtros do sistema listam clientes.nome_empresa (ClienteModel::allActive: ativo = 1, ORDER BY nome_empresa).
-- Nenhum UPDATE / DELETE / INSERT / DDL neste arquivo.

-- ---------------------------------------------------------------------------
-- 1) Registros de Congonhas e Monlevade (qualquer situação cadastral)
-- ---------------------------------------------------------------------------
SELECT
  c.id                                               AS empresa_id,
  c.nome_empresa                                     AS nome_cadastrado,
  COALESCE(NULLIF(TRIM(c.nome_empresa), ''), '(sem nome)') AS nome_apresentado_nos_filtros,
  c.CNPJ,
  c.is_matriz,
  c.matriz_id,
  m.nome_empresa                                     AS matriz_nome,
  c.ativo                                            AS ativo,
  CASE WHEN c.ativo = 1 THEN 'Ativa (aparece nos filtros)' ELSE 'Inativa (oculta dos filtros)' END AS situacao_cadastral,
  c.acesso_restrito
FROM clientes c
LEFT JOIN clientes m ON m.id = c.matriz_id
WHERE c.nome_empresa LIKE '%Congonhas%'
   OR c.nome_empresa LIKE '%Monlevade%'
   OR m.nome_empresa  LIKE '%Congonhas%'
   OR m.nome_empresa  LIKE '%Monlevade%'
ORDER BY c.is_matriz DESC, c.nome_empresa;

-- ---------------------------------------------------------------------------
-- 2) Filiais com cadastro suspeito de aparecer como "desconhecida" nos filtros
--    (nome vazio/curto, nome contendo "desconhec", matriz inexistente ou matriz inativa)
-- ---------------------------------------------------------------------------
SELECT
  f.id                                               AS empresa_id,
  f.nome_empresa                                     AS nome_cadastrado,
  COALESCE(NULLIF(TRIM(f.nome_empresa), ''), '(sem nome)') AS nome_apresentado_nos_filtros,
  f.matriz_id,
  m.nome_empresa                                     AS matriz_nome,
  f.ativo                                            AS filial_ativa,
  m.ativo                                            AS matriz_ativa,
  CONCAT_WS('; ',
    CASE WHEN f.nome_empresa IS NULL OR TRIM(f.nome_empresa) = '' THEN 'nome vazio' END,
    CASE WHEN f.nome_empresa LIKE '%desconhec%' THEN 'nome contem "desconhec"' END,
    CASE WHEN f.matriz_id IS NOT NULL AND m.id IS NULL THEN 'matriz_id aponta para cadastro inexistente' END,
    CASE WHEN m.id IS NOT NULL AND m.ativo = 0 THEN 'matriz inativa' END,
    CASE WHEN f.matriz_id IS NULL AND f.is_matriz = 0 THEN 'is_matriz=0 sem matriz_id' END
  )                                                  AS motivo_suspeita
FROM clientes f
LEFT JOIN clientes m ON m.id = f.matriz_id
WHERE (f.matriz_id IS NOT NULL OR f.is_matriz = 0)
  AND (
       f.nome_empresa IS NULL OR TRIM(f.nome_empresa) = ''
    OR f.nome_empresa LIKE '%desconhec%'
    OR (f.matriz_id IS NOT NULL AND m.id IS NULL)
    OR (m.id IS NOT NULL AND m.ativo = 0)
    OR (f.matriz_id IS NULL AND f.is_matriz = 0)
  )
ORDER BY f.nome_empresa;

-- ---------------------------------------------------------------------------
-- 3) Todas as filiais por matriz (visão geral para conferência manual)
-- ---------------------------------------------------------------------------
SELECT
  m.id AS matriz_id, m.nome_empresa AS matriz_nome, m.ativo AS matriz_ativa,
  f.id AS filial_id, f.nome_empresa AS filial_nome, f.ativo AS filial_ativa
FROM clientes f
JOIN clientes m ON m.id = f.matriz_id
ORDER BY m.nome_empresa, f.nome_empresa;
