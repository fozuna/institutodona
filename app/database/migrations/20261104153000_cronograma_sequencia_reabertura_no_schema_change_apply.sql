-- Nenhuma alteracao de schema: CronogramaEventoModel/CronogramaController
-- passaram a (1) ordenar as atividades do Cronograma por data, numeracao
-- natural da atividade e id (CronogramaOrdering) e (2) permitir reabrir uma
-- ocorrencia Finalizada (status volta para Pendente) por UPDATE condicional,
-- com registro na auditoria. Ambos usam apenas colunas ja existentes
-- (cronograma_eventos.status/data/atividade). Nenhuma coluna, indice ou
-- tabela nova foi criada. Registrada somente para satisfazer o gate de
-- migrations em alteracoes de *Model.php.
SELECT 1;
