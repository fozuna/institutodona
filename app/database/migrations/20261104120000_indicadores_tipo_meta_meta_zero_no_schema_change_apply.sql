-- Nenhuma alteracao de schema: IndicadorModel/IndicadorEventoModel foram
-- ajustados apenas para (1) auto-reparar a coluna indicadores.tipo_meta caso
-- a migration 20260623220000_indicadores_tipo_meta nao tenha rodado num
-- ambiente (mesma logica de self-heal ja usada em ClienteModel, nenhuma DDL
-- nova - a coluna/estrutura ja esta definida naquela migration) e (2) aceitar
-- meta = 0 como valor legitimo na validacao e no calculo de percentual de
-- cumprimento (antes tratado como valor invalido/sempre "nao atingida").
-- Nenhuma coluna, indice ou tabela nova foi criada por esta mudanca.
SELECT 1;
