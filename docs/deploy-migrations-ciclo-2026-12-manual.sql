-- =============================================================================
-- MIGRATIONS DO CICLO 2026-12 — APLICACAO MANUAL NO phpMyAdmin (PRODUCAO)
-- Banco: institutodona   |   Codigo em producao: 718da73   |   Alvo: commit candidato P5.1
--
-- ESTE ARQUIVO NAO FOI EXECUTADO EM LUGAR NENHUM. Executar somente apos:
--   1) backup do banco (Exportar > Personalizado) e do diretorio da aplicacao;
--   2) autorizacao explicita da publicacao.
-- Execute BLOCO A BLOCO (selecione o bloco, clique em "Executar"), conferindo o resultado.
-- Cada bloco e idempotente: pode ser repetido sem efeito colateral.
-- O registro em schema_migrations so ocorre se a condicao de verificacao for verdadeira.
-- O 'version' e o NOME COMPLETO do arquivo _apply.sql; o 'checksum' e o SHA-256 do arquivo
-- como esta no Git (fim de linha LF) — o MigrationRunner compara esse valor no deploy.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- BLOCO 0 — PRE-CHECAGEM (somente leitura). Resultado esperado em cada linha comentado.
-- -----------------------------------------------------------------------------
SELECT COUNT(*) AS migrations_registradas, MAX(version) AS ultima FROM schema_migrations;
-- ultima deve ser anterior a '20261208100000...' (ultima conhecida: 20261104203000_...).

SELECT version FROM schema_migrations WHERE version LIKE '20261208%';
-- esperado: 0 linhas (nenhuma das 8 migrations deste ciclo registrada).

SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE()
  AND table_name IN ('unidades_medida','indicadores','auditorias','auditoria_historico','manuais',
                     'manual_filial_links','pessoas_necessidades_treinamento','cronogramas',
                     'cronograma_eventos','treinamento_colaboradores','treinamento_participantes',
                     'treinamentos_agenda')
ORDER BY table_name;
-- esperado: 12 linhas (dependencias de todas as migrations abaixo).

SELECT COUNT(*) AS auditor_id_ja_existe FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND column_name = 'auditor_id';
-- esperado: 0 (a coluna sera criada no bloco 3).

-- -----------------------------------------------------------------------------
-- BLOCO 1 — 20261208100000_indicadores_unidade_numero_fracionario_apply.sql
-- Dependencia: tabela unidades_medida.  Altera DADOS (catalogo), nao o schema.
-- checksum: dbe1b06720959820ef4fcf9c76785dacfb406ce059d66667141d92b4166c54a0
-- -----------------------------------------------------------------------------
INSERT INTO unidades_medida (nome, simbolo, tipo, fator_conversao_base, ativo)
SELECT 'Número fracionário', '', 'decimal', 1, 1
WHERE NOT EXISTS (
  SELECT 1 FROM unidades_medida WHERE nome = 'Número fracionário' AND tipo = 'decimal'
);

-- Verificacao (esperado: OK_UNIDADE_FRACIONARIO)
SELECT IF(
  (SELECT COUNT(*) FROM unidades_medida WHERE nome = 'Número fracionário' AND tipo = 'decimal' AND ativo = 1) = 1,
  'OK_UNIDADE_FRACIONARIO', 'ERR_UNIDADE_FRACIONARIO_AUSENTE') AS verify_unidade_fracionario;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208100000_indicadores_unidade_numero_fracionario_apply.sql',
       'dbe1b06720959820ef4fcf9c76785dacfb406ce059d66667141d92b4166c54a0'
WHERE (SELECT COUNT(*) FROM unidades_medida WHERE nome = 'Número fracionário' AND tipo = 'decimal' AND ativo = 1) = 1
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208100000_indicadores_unidade_numero_fracionario_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 2 — 20261208101000_manuais_download_compartilhado_filial_no_schema_change_apply.sql
-- Dependencias: tabelas manuais, manual_filial_links.  SEM alteracao de schema (SELECT 1).
-- checksum: b22c7eda173f9aa96bdf97414ff0f18cff0d3f5e0ef3c93265ddbb8c41eb0442
-- -----------------------------------------------------------------------------
-- Verificacao (esperado: OK_TABLES_EXIST)
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('manuais', 'manual_filial_links')) = 2,
  'OK_TABLES_EXIST', 'ERR_TABLES_MISSING') AS verify_manuais_filial_links;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208101000_manuais_download_compartilhado_filial_no_schema_change_apply.sql',
       'b22c7eda173f9aa96bdf97414ff0f18cff0d3f5e0ef3c93265ddbb8c41eb0442'
WHERE (SELECT COUNT(*) FROM information_schema.tables
       WHERE table_schema = DATABASE() AND table_name IN ('manuais', 'manual_filial_links')) = 2
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208101000_manuais_download_compartilhado_filial_no_schema_change_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 3 — 20261208120000_auditorias_auditor_responsavel_apply.sql   *** ALTERA SCHEMA ***
-- Dependencia: tabela auditorias (e auditoria_historico para o historico de trocas).
-- Adiciona auditorias.auditor_id INT NULL + indice idx_auditorias_auditor. Sem FK. Idempotente.
-- (Equivalente ao arquivo original, sem procedures/DELIMITER para funcionar direto no phpMyAdmin.)
-- checksum: 8dcf1f88f02b2373954d2e756b3c043477136434b866c8317085d8d2030228b9
-- -----------------------------------------------------------------------------
SET @s := IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND column_name = 'auditor_id') = 0,
  'ALTER TABLE `auditorias` ADD COLUMN auditor_id INT NULL',
  'SELECT 1');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @s := IF(
  (SELECT COUNT(*) FROM information_schema.statistics
   WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND index_name = 'idx_auditorias_auditor') = 0,
  'ALTER TABLE `auditorias` ADD INDEX idx_auditorias_auditor (auditor_id)',
  'SELECT 1');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Verificacao (esperado: col_auditor_id = 1 e idx_auditorias_auditor = 1)
SELECT 'col_auditor_id' AS item, COUNT(*) AS ok
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND column_name = 'auditor_id';
SELECT 'idx_auditorias_auditor' AS item, COUNT(*) AS ok
FROM information_schema.statistics
WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND index_name = 'idx_auditorias_auditor';

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208120000_auditorias_auditor_responsavel_apply.sql',
       '8dcf1f88f02b2373954d2e756b3c043477136434b866c8317085d8d2030228b9'
WHERE (SELECT COUNT(*) FROM information_schema.columns
       WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND column_name = 'auditor_id') = 1
  AND (SELECT COUNT(*) FROM information_schema.statistics
       WHERE table_schema = DATABASE() AND table_name = 'auditorias' AND index_name = 'idx_auditorias_auditor') >= 1
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208120000_auditorias_auditor_responsavel_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 4 — 20261208130000_manuais_pre_cadastro_fluxo_no_schema_change_apply.sql
-- Dependencia: manuais.status e manuais.publicado_em (migration 20260908150519).  SEM alteracao de schema.
-- checksum: c442a1c6d517ca105e15825144f8124844f5e179a86f3d0633a8acee335af4e5
-- -----------------------------------------------------------------------------
-- Verificacao (esperado: OK_COLUMNS_EXIST)
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.columns
   WHERE table_schema = DATABASE() AND table_name = 'manuais' AND column_name IN ('status', 'publicado_em')) = 2,
  'OK_COLUMNS_EXIST', 'ERR_COLUMNS_MISSING') AS verify_manuais_pre_cadastro;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208130000_manuais_pre_cadastro_fluxo_no_schema_change_apply.sql',
       'c442a1c6d517ca105e15825144f8124844f5e179a86f3d0633a8acee335af4e5'
WHERE (SELECT COUNT(*) FROM information_schema.columns
       WHERE table_schema = DATABASE() AND table_name = 'manuais' AND column_name IN ('status', 'publicado_em')) = 2
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208130000_manuais_pre_cadastro_fluxo_no_schema_change_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 5 — 20261208140000_pessoas_impressao_registros_no_schema_change_apply.sql
-- Dependencia: tabela pessoas_necessidades_treinamento.  SEM alteracao de schema.
-- checksum: b9be98c82790ba7fe97d3d9007e4660aea084ced5b752c579d04bce38d76851f
-- -----------------------------------------------------------------------------
-- Verificacao (esperado: OK_TABLE_EXISTS)
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name = 'pessoas_necessidades_treinamento') = 1,
  'OK_TABLE_EXISTS', 'ERR_TABLE_MISSING') AS verify_pessoas_impressao;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208140000_pessoas_impressao_registros_no_schema_change_apply.sql',
       'b9be98c82790ba7fe97d3d9007e4660aea084ced5b752c579d04bce38d76851f'
WHERE (SELECT COUNT(*) FROM information_schema.tables
       WHERE table_schema = DATABASE() AND table_name = 'pessoas_necessidades_treinamento') = 1
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208140000_pessoas_impressao_registros_no_schema_change_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 6 — 20261208150000_cronograma_relatorio_proximo_mes_no_schema_change_apply.sql
-- Dependencias: tabelas cronogramas, cronograma_eventos.  SEM alteracao de schema.
-- checksum: 05cc4957348fbb1ab92a46eebe9e4ce60d6f108aefd81f32ffe3c086259bd939
-- -----------------------------------------------------------------------------
-- Verificacao (esperado: OK_TABLES_EXIST)
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('cronogramas', 'cronograma_eventos')) = 2,
  'OK_TABLES_EXIST', 'ERR_TABLES_MISSING') AS verify_cronograma_relatorio_mes;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208150000_cronograma_relatorio_proximo_mes_no_schema_change_apply.sql',
       '05cc4957348fbb1ab92a46eebe9e4ce60d6f108aefd81f32ffe3c086259bd939'
WHERE (SELECT COUNT(*) FROM information_schema.tables
       WHERE table_schema = DATABASE() AND table_name IN ('cronogramas', 'cronograma_eventos')) = 2
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208150000_cronograma_relatorio_proximo_mes_no_schema_change_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 7 — 20261208160000_treinamentos_dashboard_listas_no_schema_change_apply.sql
-- Dependencias: tabelas treinamento_colaboradores, treinamento_participantes, treinamentos_agenda.  SEM alteracao de schema.
-- checksum: 082342756c4880cf6e61f8618b26d010558539a3a73a024d452ecea74ff3f44f
-- -----------------------------------------------------------------------------
-- Verificacao (esperado: OK_TABLES_EXIST)
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('treinamento_colaboradores', 'treinamento_participantes', 'treinamentos_agenda')) = 3,
  'OK_TABLES_EXIST', 'ERR_TABLES_MISSING') AS verify_treinamentos_dashboard_listas;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208160000_treinamentos_dashboard_listas_no_schema_change_apply.sql',
       '082342756c4880cf6e61f8618b26d010558539a3a73a024d452ecea74ff3f44f'
WHERE (SELECT COUNT(*) FROM information_schema.tables
       WHERE table_schema = DATABASE() AND table_name IN ('treinamento_colaboradores', 'treinamento_participantes', 'treinamentos_agenda')) = 3
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208160000_treinamentos_dashboard_listas_no_schema_change_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 7B — 20261208170000_catalogo_consultas_em_lote_no_schema_change_apply.sql   (8a do ciclo; criada na P5.1)
-- Dependencias: tabelas departamentos, departamento_clientes, setores, funcoes.  SEM alteracao de schema.
-- checksum: d1b51a2750d58bc5fafb53f597ee1e19e180e3f923cd4bd2bf6477c43c51f548
-- -----------------------------------------------------------------------------
-- Verificacao (esperado: OK_TABLES_EXIST)
SELECT IF(
  (SELECT COUNT(*) FROM information_schema.tables
   WHERE table_schema = DATABASE() AND table_name IN ('departamentos', 'departamento_clientes', 'setores', 'funcoes')) = 4,
  'OK_TABLES_EXIST', 'ERR_TABLES_MISSING') AS verify_catalogo_consultas_em_lote;

INSERT INTO schema_migrations (version, checksum)
SELECT '20261208170000_catalogo_consultas_em_lote_no_schema_change_apply.sql',
       'd1b51a2750d58bc5fafb53f597ee1e19e180e3f923cd4bd2bf6477c43c51f548'
WHERE (SELECT COUNT(*) FROM information_schema.tables
       WHERE table_schema = DATABASE() AND table_name IN ('departamentos', 'departamento_clientes', 'setores', 'funcoes')) = 4
  AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '20261208170000_catalogo_consultas_em_lote_no_schema_change_apply.sql');

-- -----------------------------------------------------------------------------
-- BLOCO 8 — CONFERENCIA FINAL (somente leitura). Esperado: 8 linhas, checksums identicos aos acima.
-- -----------------------------------------------------------------------------
SELECT version, checksum, applied_at FROM schema_migrations WHERE version LIKE '20261208%' ORDER BY version;

-- -----------------------------------------------------------------------------
-- ROLLBACK (somente se necessario; NAO executar sem avaliar): ver arquivos *_rollback.sql
-- em app/database/migrations/ (bloco 1: remove a unidade se nao usada; bloco 3: DROP INDEX/COLUMN).
-- Para desfazer o registro:  DELETE FROM schema_migrations WHERE version = '<nome completo _apply.sql>';
-- -----------------------------------------------------------------------------
