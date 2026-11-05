-- Nenhuma alteracao de schema: (1) menu lateral de Pessoas ganha links para
-- GAPs, Feedbacks e Acoes de Melhoria (somente view/RBAC existente) e (2) a
-- Carteira Atual do Dashboard ganha o Desempenho Medio, calculado em
-- DashboardController::desempenhoMedio a partir de dados ja consultados.
-- Nenhuma coluna, indice ou tabela nova. Registrada somente para satisfazer o
-- gate de migrations em alteracoes de Controller/Model. Sem SQL manual.
SELECT 1;
