-- Nenhuma alteracao de schema: o Item 11 (selecao multipla nos filtros do
-- cabecalho de Auditorias: Empresa, Departamento, Setor, Status e Farol) e'
-- resolvido em AuditoriasController/AuditoriaModel (IN parametrizado) e na
-- view. Usa apenas colunas e indices ja existentes (auditorias.cliente_id,
-- setor_id, status, semaforo; setores.departamento_id). Nenhuma coluna,
-- indice ou tabela nova. Registrada somente para satisfazer o gate de
-- migrations em alteracoes de *Model.php. Nao exige SQL manual em producao.
SELECT 1;
