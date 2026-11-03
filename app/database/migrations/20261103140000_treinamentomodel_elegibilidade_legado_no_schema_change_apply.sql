-- Nenhuma alteracao de schema: TreinamentoModel::computeStatusFromAgendas()
-- e refreshStatuses() foram ajustados apenas para nao exigir a apuracao de
-- minutos de presenca (hora_entrada/hora_saida x carga_horaria) em turmas
-- cujas agendas nao tem nenhum registro com data_fim preenchido (turmas
-- criadas antes da migration 20260528130000_treinamentos_agenda_data_fim).
-- A nova coluna agregada "total_agendas_com_tracking" eh calculada via SUM()
-- sobre colunas e tabelas ja existentes, sem adicionar/alterar colunas,
-- indices, tabelas ou constraints.
SELECT 1;
