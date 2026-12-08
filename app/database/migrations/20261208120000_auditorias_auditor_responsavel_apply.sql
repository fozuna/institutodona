-- Item 05 (LISTA DE CORREÇÕES - 05/11/26): alteração do auditor responsável.
-- Coluna opcional auditorias.auditor_id (usuarios.id). NULL = comportamento
-- legado (auditor exibido = último usuário que atualizou/criou). O histórico das
-- trocas reutiliza a tabela auditoria_historico (evento 'troca_auditor').
-- Idempotente; sem FK (usuarios pode ser removido sem apagar a auditoria).
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_add_column_if_missing $$
CREATE PROCEDURE sp_add_column_if_missing(IN p_table VARCHAR(128), IN p_column VARCHAR(128), IN p_ddl TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = p_table AND column_name = p_column) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN ', p_ddl);
        PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END $$

DROP PROCEDURE IF EXISTS sp_add_index_if_missing $$
CREATE PROCEDURE sp_add_index_if_missing(IN p_table VARCHAR(128), IN p_index VARCHAR(128), IN p_definition TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = p_table AND index_name = p_index) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD ', p_definition);
        PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END $$

DELIMITER ;

CALL sp_add_column_if_missing('auditorias', 'auditor_id', 'auditor_id INT NULL');
CALL sp_add_index_if_missing('auditorias', 'idx_auditorias_auditor', 'INDEX idx_auditorias_auditor (auditor_id)');

DROP PROCEDURE IF EXISTS sp_add_column_if_missing;
DROP PROCEDURE IF EXISTS sp_add_index_if_missing;
