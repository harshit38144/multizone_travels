-- Credit Card Management — Phase 3 monthly bills
-- Non-destructive. Safe to run more than once.

DELIMITER $$

DROP PROCEDURE IF EXISTS cc_add_column_if_missing $$
CREATE PROCEDURE cc_add_column_if_missing(
  IN p_table VARCHAR(64),
  IN p_column VARCHAR(64),
  IN p_definition TEXT
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table
      AND COLUMN_NAME = p_column
  ) THEN
    SET @cc_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
    PREPARE cc_stmt FROM @cc_sql;
    EXECUTE cc_stmt;
    DEALLOCATE PREPARE cc_stmt;
  END IF;
END $$

DELIMITER ;

CALL cc_add_column_if_missing('credit_card_bills', 'reward_points', 'INT NOT NULL DEFAULT 0 AFTER `notes`');
CALL cc_add_column_if_missing('credit_card_bills', 'statement_file', 'VARCHAR(255) DEFAULT NULL AFTER `reward_points`');
CALL cc_add_column_if_missing('credit_card_bills', 'statement_original_name', 'VARCHAR(180) DEFAULT NULL AFTER `statement_file`');

DROP PROCEDURE IF EXISTS cc_add_column_if_missing;
