-- 008: Cash register closing columns and audit log safeguards.
-- Idempotent: only adds what is missing.
-- In DBeaver use "Execute SQL Script" (Alt+X).

DELIMITER $$

DROP PROCEDURE IF EXISTS _add_column_if_missing$$
CREATE PROCEDURE _add_column_if_missing(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_definition VARCHAR(255))
BEGIN
    DECLARE v_exists INT DEFAULT 0;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table
      AND COLUMN_NAME = p_column;

    IF v_exists = 0 THEN
        SET @sqlstmt = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
        PREPARE stmt FROM @sqlstmt;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

-- Cash register closing (fechar_caixa.php)
CALL _add_column_if_missing('controle_caixas', 'valor_fechamento_esperado', 'DECIMAL(10,2) NULL');
CALL _add_column_if_missing('controle_caixas', 'valor_fechamento_contado', 'DECIMAL(10,2) NULL');
CALL _add_column_if_missing('controle_caixas', 'data_fechamento', 'DATETIME NULL');

-- Audit log (include/auditoria.php)
CREATE TABLE IF NOT EXISTS log_auditoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NULL,
    usuario_nome VARCHAR(150) NULL,
    acao VARCHAR(60) NOT NULL,
    entidade VARCHAR(60) NULL,
    entidade_id INT NULL,
    detalhes VARCHAR(500) NULL,
    ip VARCHAR(45) NULL,
    data_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_log_usuario (usuario_id),
    KEY idx_log_acao (acao),
    KEY idx_log_data (data_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CALL _add_column_if_missing('log_auditoria', 'empresa_id', 'INT NOT NULL DEFAULT 1');

DROP PROCEDURE IF EXISTS _add_column_if_missing;
