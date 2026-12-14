-- 009: Adds the 'entregador' (courier) role.
-- usuarios.nivel was created outside the migrations: when it is an ENUM, 'entregador'
-- is appended to the allowed values; when it is VARCHAR nothing changes.
-- Idempotent. In DBeaver use "Execute SQL Script" (Alt+X).

DELIMITER $$

DROP PROCEDURE IF EXISTS _add_courier_role$$
CREATE PROCEDURE _add_courier_role()
BEGIN
    DECLARE v_type TEXT;
    DECLARE v_nullable VARCHAR(3);
    DECLARE v_default TEXT;

    SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT INTO v_type, v_nullable, v_default
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'nivel';

    IF v_type LIKE 'enum(%' AND v_type NOT LIKE '%''entregador''%' THEN
        SET @sqlstmt = CONCAT(
            'ALTER TABLE usuarios MODIFY nivel ',
            LEFT(v_type, CHAR_LENGTH(v_type) - 1), ',''entregador'')',
            IF(v_nullable = 'NO', ' NOT NULL', ' NULL'),
            IF(v_default IS NULL, '', CONCAT(' DEFAULT ', QUOTE(TRIM(BOTH '''' FROM v_default))))
        );
        PREPARE stmt FROM @sqlstmt;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

CALL _add_courier_role();
DROP PROCEDURE IF EXISTS _add_courier_role;

-- Check: the column type must accept 'entregador'.
SELECT COLUMN_TYPE FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'nivel';
