<?php

function ccCurrentOrgId(): int
{
    $orgId = (int) ($_SESSION['org_id'] ?? 1);
    return $orgId > 0 ? $orgId : 1;
}

function ccTableExists($conn, $table): bool
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $res && $res->num_rows > 0;
}

function ccColumnExists($conn, $table, $column): bool
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    $column = preg_replace('/[^a-z0-9_]/', '', (string) $column);
    $res = $conn->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $conn->real_escape_string($column) . "'");
    return $res && $res->num_rows > 0;
}

function ccIndexExists($conn, $table, $index): bool
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    $index = preg_replace('/[^a-z0-9_]/', '', (string) $index);
    $res = $conn->query("SHOW INDEX FROM `" . $table . "` WHERE Key_name = '" . $conn->real_escape_string($index) . "'");
    return $res && $res->num_rows > 0;
}

function ccAddColumnIfMissing($conn, $table, $column, $definition): void
{
    if (!ccTableExists($conn, $table) || ccColumnExists($conn, $table, $column)) {
        return;
    }
    $conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
}

function ccConstraintExists($conn, $table, $constraint): bool
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    $constraint = preg_replace('/[^a-z0-9_]/', '', (string) $constraint);
    $sql = "SELECT CONSTRAINT_NAME
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = '" . $conn->real_escape_string($table) . "'
              AND CONSTRAINT_NAME = '" . $conn->real_escape_string($constraint) . "'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
            LIMIT 1";
    $res = $conn->query($sql);
    return $res && $res->num_rows > 0;
}

function ccEnsureCreditCardTables($conn): bool
{
    if (!($conn instanceof mysqli)) {
        return false;
    }

    $banksSql = "CREATE TABLE IF NOT EXISTS `credit_card_banks` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
        `name` VARCHAR(120) NOT NULL,
        `name_key` VARCHAR(120) NOT NULL,
        `created_by` INT DEFAULT NULL,
        `updated_by` INT DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_cc_bank_org_name` (`org_id`, `name_key`),
        KEY `idx_cc_bank_org` (`org_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $cardsSql = "CREATE TABLE IF NOT EXISTS `credit_cards` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
        `bank_id` INT UNSIGNED NOT NULL,
        `parent_card_id` INT UNSIGNED DEFAULT NULL,
        `card_name` VARCHAR(120) NOT NULL,
        `holder_name` VARCHAR(120) DEFAULT NULL,
        `last4` CHAR(4) NOT NULL,
        `card_type` ENUM('credit','addon') NOT NULL DEFAULT 'credit',
        `credit_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        `available_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        `statement_day` TINYINT UNSIGNED DEFAULT NULL,
        `due_day` TINYINT UNSIGNED DEFAULT NULL,
        `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
        `remarks` VARCHAR(500) DEFAULT NULL,
        `created_by` INT DEFAULT NULL,
        `updated_by` INT DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_credit_cards_bank` (`bank_id`),
        KEY `idx_credit_cards_status` (`status`),
        KEY `idx_credit_cards_name` (`card_name`),
        KEY `idx_cc_cards_org` (`org_id`),
        KEY `idx_cc_cards_parent` (`parent_card_id`),
        CONSTRAINT `fk_credit_cards_bank` FOREIGN KEY (`bank_id`) REFERENCES `credit_card_banks` (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    if (!$conn->query($banksSql) || !$conn->query($cardsSql)) {
        return false;
    }

    ccAddColumnIfMissing($conn, 'credit_card_banks', 'org_id', 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`');
    ccAddColumnIfMissing($conn, 'credit_card_banks', 'updated_by', 'INT DEFAULT NULL AFTER `created_by`');
    if (ccIndexExists($conn, 'credit_card_banks', 'uniq_credit_card_bank_name')) {
        $conn->query('ALTER TABLE `credit_card_banks` DROP INDEX `uniq_credit_card_bank_name`');
    }
    if (!ccIndexExists($conn, 'credit_card_banks', 'uniq_cc_bank_org_name')) {
        $conn->query('ALTER TABLE `credit_card_banks` ADD UNIQUE KEY `uniq_cc_bank_org_name` (`org_id`, `name_key`)');
    }
    if (!ccIndexExists($conn, 'credit_card_banks', 'idx_cc_bank_org')) {
        $conn->query('ALTER TABLE `credit_card_banks` ADD KEY `idx_cc_bank_org` (`org_id`)');
    }

    ccAddColumnIfMissing($conn, 'credit_cards', 'org_id', 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`');
    ccAddColumnIfMissing($conn, 'credit_cards', 'parent_card_id', 'INT UNSIGNED DEFAULT NULL AFTER `bank_id`');
    ccAddColumnIfMissing($conn, 'credit_cards', 'holder_name', 'VARCHAR(120) DEFAULT NULL AFTER `card_name`');
    ccAddColumnIfMissing($conn, 'credit_cards', 'statement_day', 'TINYINT UNSIGNED DEFAULT NULL AFTER `available_limit`');
    ccAddColumnIfMissing($conn, 'credit_cards', 'due_day', 'TINYINT UNSIGNED DEFAULT NULL AFTER `statement_day`');
    ccAddColumnIfMissing($conn, 'credit_cards', 'remarks', 'VARCHAR(500) DEFAULT NULL AFTER `status`');
    ccAddColumnIfMissing($conn, 'credit_cards', 'updated_by', 'INT DEFAULT NULL AFTER `created_by`');
    $conn->query('ALTER TABLE `credit_cards` MODIFY `last4` CHAR(4) NOT NULL, MODIFY `credit_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00, MODIFY `available_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00');
    if (!ccIndexExists($conn, 'credit_cards', 'idx_cc_cards_org')) {
        $conn->query('ALTER TABLE `credit_cards` ADD KEY `idx_cc_cards_org` (`org_id`)');
    }
    if (!ccIndexExists($conn, 'credit_cards', 'idx_cc_cards_parent')) {
        $conn->query('ALTER TABLE `credit_cards` ADD KEY `idx_cc_cards_parent` (`parent_card_id`)');
    }
    if (!ccConstraintExists($conn, 'credit_cards', 'fk_cc_cards_parent')) {
        $conn->query('ALTER TABLE `credit_cards` ADD CONSTRAINT `fk_cc_cards_parent` FOREIGN KEY (`parent_card_id`) REFERENCES `credit_cards` (`id`) ON DELETE SET NULL');
    }

    if (!ccEnsureCreditCardModuleTables($conn)) {
        return false;
    }

    ccAddColumnIfMissing($conn, 'credit_card_bills', 'reward_points', 'INT NOT NULL DEFAULT 0 AFTER `notes`');
    ccAddColumnIfMissing($conn, 'credit_card_bills', 'statement_file', 'VARCHAR(255) DEFAULT NULL AFTER `reward_points`');
    ccAddColumnIfMissing($conn, 'credit_card_bills', 'statement_original_name', 'VARCHAR(180) DEFAULT NULL AFTER `statement_file`');
    ccAddColumnIfMissing($conn, 'credit_card_bills', 'opening_balance', 'DECIMAL(15,2) DEFAULT NULL AFTER `minimum_due`');
    $conn->query(
        "CREATE TABLE IF NOT EXISTS `credit_card_bill_transactions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `bill_id` INT UNSIGNED NOT NULL,
            `card_id` INT UNSIGNED NOT NULL,
            `txn_date` DATE NOT NULL,
            `description` VARCHAR(255) NOT NULL,
            `merchant_category` VARCHAR(120) DEFAULT NULL,
            `txn_type` ENUM('purchase','payment','refund','cashback','emi','charges','other') NOT NULL DEFAULT 'other',
            `direction` ENUM('DR','CR') NOT NULL DEFAULT 'DR',
            `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `reward_points` INT DEFAULT NULL,
            `cashback` DECIMAL(15,2) DEFAULT NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cc_bill_txn_bill` (`bill_id`, `sort_order`),
            KEY `idx_cc_bill_txn_card` (`card_id`, `txn_date`),
            CONSTRAINT `fk_cc_bill_txn_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_cc_bill_txn_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    ccAddColumnIfMissing($conn, 'credit_card_payments', 'paid_from_account', 'VARCHAR(120) DEFAULT NULL AFTER `payment_method`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'receipt_file', 'VARCHAR(255) DEFAULT NULL AFTER `notes`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'receipt_original_name', 'VARCHAR(180) DEFAULT NULL AFTER `receipt_file`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'idempotency_key', 'VARCHAR(64) DEFAULT NULL AFTER `receipt_original_name`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'reversed_at', 'DATETIME DEFAULT NULL AFTER `status`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'reversed_by', 'INT DEFAULT NULL AFTER `reversed_at`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'reversal_reason', 'VARCHAR(500) DEFAULT NULL AFTER `reversed_by`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'corrected_at', 'DATETIME DEFAULT NULL AFTER `reversal_reason`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'corrected_by', 'INT DEFAULT NULL AFTER `corrected_at`');
    ccAddColumnIfMissing($conn, 'credit_card_payments', 'correction_reason', 'VARCHAR(500) DEFAULT NULL AFTER `corrected_by`');
    if (ccTableExists($conn, 'credit_card_payments') && !ccIndexExists($conn, 'credit_card_payments', 'uniq_cc_payment_idempotency')) {
        $conn->query('ALTER TABLE `credit_card_payments` ADD UNIQUE KEY `uniq_cc_payment_idempotency` (`org_id`, `idempotency_key`)');
    }

    ccAddColumnIfMissing($conn, 'credit_card_rewards', 'expiry_date', 'DATE DEFAULT NULL AFTER `entry_date`');
    ccAddColumnIfMissing($conn, 'credit_card_rewards', 'reference_no', 'VARCHAR(80) DEFAULT NULL AFTER `expiry_date`');
    ccAddColumnIfMissing($conn, 'credit_card_rewards', 'source', 'VARCHAR(20) NOT NULL DEFAULT \'manual\' AFTER `reference_no`');
    ccAddColumnIfMissing($conn, 'credit_card_rewards', 'correction_reason', 'VARCHAR(500) DEFAULT NULL AFTER `notes`');
    ccAddColumnIfMissing($conn, 'credit_card_rewards', 'corrected_at', 'DATETIME DEFAULT NULL AFTER `correction_reason`');
    ccAddColumnIfMissing($conn, 'credit_card_rewards', 'corrected_by', 'INT DEFAULT NULL AFTER `corrected_at`');
    if (ccTableExists($conn, 'credit_card_rewards')) {
        $conn->query("ALTER TABLE `credit_card_rewards` MODIFY `entry_type` ENUM('earn','redeem','expire','adjust','opening','earned','redeemed','expired','adjustment','cashback') NOT NULL DEFAULT 'earned'");
        $conn->query("UPDATE `credit_card_rewards` SET `entry_type` = 'earned' WHERE `entry_type` = 'earn'");
        $conn->query("UPDATE `credit_card_rewards` SET `entry_type` = 'redeemed' WHERE `entry_type` = 'redeem'");
        $conn->query("UPDATE `credit_card_rewards` SET `entry_type` = 'expired' WHERE `entry_type` = 'expire'");
        $conn->query("UPDATE `credit_card_rewards` SET `entry_type` = 'adjustment' WHERE `entry_type` = 'adjust'");
        $conn->query("UPDATE `credit_card_rewards` SET `source` = 'bill' WHERE `bill_id` IS NOT NULL AND (`source` = '' OR `source` = 'manual')");
        if (!ccIndexExists($conn, 'credit_card_rewards', 'uniq_cc_rewards_bill')) {
            $conn->query('ALTER TABLE `credit_card_rewards` ADD UNIQUE KEY `uniq_cc_rewards_bill` (`org_id`, `bill_id`)');
        }
    }

    ccAddColumnIfMissing($conn, 'credit_card_reminders', 'reminder_offset', 'SMALLINT NOT NULL DEFAULT 0 AFTER `reminder_type`');
    ccAddColumnIfMissing($conn, 'credit_card_reminders', 'outstanding_amount', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `message`');
    ccAddColumnIfMissing($conn, 'credit_card_reminders', 'is_read', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `outstanding_amount`');
    ccAddColumnIfMissing($conn, 'credit_card_reminders', 'read_at', 'DATETIME DEFAULT NULL AFTER `is_read`');
    ccAddColumnIfMissing($conn, 'credit_card_reminders', 'read_by', 'INT DEFAULT NULL AFTER `read_at`');
    if (ccTableExists($conn, 'credit_card_reminders') && !ccIndexExists($conn, 'credit_card_reminders', 'uniq_cc_reminders_bill_offset')) {
        $conn->query('ALTER TABLE `credit_card_reminders` ADD UNIQUE KEY `uniq_cc_reminders_bill_offset` (`org_id`, `bill_id`, `reminder_offset`)');
    }
    $conn->query(
        "CREATE TABLE IF NOT EXISTS `credit_card_reminder_reads` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `reminder_id` INT UNSIGNED NOT NULL,
            `user_id` INT NOT NULL,
            `read_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_cc_reminder_reads_user` (`reminder_id`, `user_id`),
            KEY `idx_cc_reminder_reads_org` (`org_id`, `user_id`),
            CONSTRAINT `fk_cc_reminder_reads_reminder` FOREIGN KEY (`reminder_id`) REFERENCES `credit_card_reminders` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    ccSeedDefaultBanks($conn);
    ccSeedDefaultSettings($conn);
    return true;
}

function ccEnsureCreditCardModuleTables($conn): bool
{
    $statements = [
        "CREATE TABLE IF NOT EXISTS `credit_card_bills` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `card_id` INT UNSIGNED NOT NULL,
            `cycle_year` SMALLINT UNSIGNED NOT NULL,
            `cycle_month` TINYINT UNSIGNED NOT NULL,
            `bill_date` DATE NOT NULL,
            `due_date` DATE NOT NULL,
            `statement_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `minimum_due` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `pending_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `status` ENUM('unpaid','partial','paid','overdue') NOT NULL DEFAULT 'unpaid',
            `notes` VARCHAR(500) DEFAULT NULL,
            `reward_points` INT NOT NULL DEFAULT 0,
            `statement_file` VARCHAR(255) DEFAULT NULL,
            `statement_original_name` VARCHAR(180) DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_cc_bill_cycle` (`org_id`, `card_id`, `cycle_year`, `cycle_month`),
            KEY `idx_cc_bills_card` (`card_id`),
            KEY `idx_cc_bills_due` (`org_id`, `due_date`),
            KEY `idx_cc_bills_status` (`org_id`, `status`),
            CONSTRAINT `fk_cc_bills_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_payments` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `card_id` INT UNSIGNED NOT NULL,
            `payment_date` DATE NOT NULL,
            `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `payment_method` VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
            `paid_from_account` VARCHAR(120) DEFAULT NULL,
            `reference_no` VARCHAR(80) DEFAULT NULL,
            `notes` VARCHAR(500) DEFAULT NULL,
            `receipt_file` VARCHAR(255) DEFAULT NULL,
            `receipt_original_name` VARCHAR(180) DEFAULT NULL,
            `idempotency_key` VARCHAR(64) DEFAULT NULL,
            `status` ENUM('posted','void') NOT NULL DEFAULT 'posted',
            `reversed_at` DATETIME DEFAULT NULL,
            `reversed_by` INT DEFAULT NULL,
            `reversal_reason` VARCHAR(500) DEFAULT NULL,
            `corrected_at` DATETIME DEFAULT NULL,
            `corrected_by` INT DEFAULT NULL,
            `correction_reason` VARCHAR(500) DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cc_payments_card` (`card_id`),
            KEY `idx_cc_payments_org_date` (`org_id`, `payment_date`),
            UNIQUE KEY `uniq_cc_payment_idempotency` (`org_id`, `idempotency_key`),
            CONSTRAINT `fk_cc_payments_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_payment_allocations` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `payment_id` INT UNSIGNED NOT NULL,
            `bill_id` INT UNSIGNED NOT NULL,
            `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_cc_payment_bill` (`payment_id`, `bill_id`),
            KEY `idx_cc_alloc_bill` (`bill_id`),
            KEY `idx_cc_alloc_org` (`org_id`),
            CONSTRAINT `fk_cc_alloc_payment` FOREIGN KEY (`payment_id`) REFERENCES `credit_card_payments` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_cc_alloc_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_adjustments` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `card_id` INT UNSIGNED NOT NULL,
            `bill_id` INT UNSIGNED DEFAULT NULL,
            `adjustment_type` ENUM('fee','interest','refund','credit','waiver','other') NOT NULL DEFAULT 'other',
            `effect` ENUM('increase','decrease') NOT NULL DEFAULT 'increase',
            `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `adjustment_date` DATE NOT NULL,
            `notes` VARCHAR(500) DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cc_adj_card` (`card_id`),
            KEY `idx_cc_adj_bill` (`bill_id`),
            KEY `idx_cc_adj_org` (`org_id`),
            CONSTRAINT `fk_cc_adj_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`),
            CONSTRAINT `fk_cc_adj_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_rewards` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `card_id` INT UNSIGNED NOT NULL,
            `bill_id` INT UNSIGNED DEFAULT NULL,
            `entry_type` ENUM('earn','redeem','expire','adjust','opening','earned','redeemed','expired','adjustment','cashback') NOT NULL DEFAULT 'earned',
            `points` INT NOT NULL DEFAULT 0,
            `cash_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `entry_date` DATE NOT NULL,
            `expiry_date` DATE DEFAULT NULL,
            `reference_no` VARCHAR(80) DEFAULT NULL,
            `source` VARCHAR(20) NOT NULL DEFAULT 'manual',
            `notes` VARCHAR(500) DEFAULT NULL,
            `correction_reason` VARCHAR(500) DEFAULT NULL,
            `corrected_at` DATETIME DEFAULT NULL,
            `corrected_by` INT DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_cc_rewards_bill` (`org_id`, `bill_id`),
            KEY `idx_cc_rewards_card` (`card_id`),
            KEY `idx_cc_rewards_bill` (`bill_id`),
            KEY `idx_cc_rewards_org` (`org_id`),
            CONSTRAINT `fk_cc_rewards_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`),
            CONSTRAINT `fk_cc_rewards_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_reminders` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `card_id` INT UNSIGNED NOT NULL,
            `bill_id` INT UNSIGNED DEFAULT NULL,
            `reminder_type` ENUM('due','overdue','statement','custom') NOT NULL DEFAULT 'due',
            `remind_on` DATE NOT NULL,
            `channel` ENUM('in_app','email') NOT NULL DEFAULT 'in_app',
            `status` ENUM('pending','sent','dismissed','cancelled') NOT NULL DEFAULT 'pending',
            `message` VARCHAR(500) DEFAULT NULL,
            `sent_at` DATETIME DEFAULT NULL,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cc_reminders_due` (`org_id`, `remind_on`, `status`),
            KEY `idx_cc_reminders_card` (`card_id`),
            KEY `idx_cc_reminders_bill` (`bill_id`),
            CONSTRAINT `fk_cc_reminders_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`),
            CONSTRAINT `fk_cc_reminders_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_settings` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `setting_key` VARCHAR(80) NOT NULL,
            `setting_value` TEXT,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_cc_settings_org_key` (`org_id`, `setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `credit_card_audit_logs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
            `entity_type` VARCHAR(40) NOT NULL,
            `entity_id` INT UNSIGNED NOT NULL DEFAULT 0,
            `action` VARCHAR(40) NOT NULL,
            `before_json` LONGTEXT,
            `after_json` LONGTEXT,
            `created_by` INT DEFAULT NULL,
            `updated_by` INT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cc_audit_entity` (`org_id`, `entity_type`, `entity_id`),
            KEY `idx_cc_audit_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($statements as $sql) {
        if (!$conn->query($sql)) {
            return false;
        }
    }
    return true;
}

function ccSeedDefaultBanks($conn): void
{
    $countRes = $conn->query('SELECT COUNT(*) AS total FROM credit_card_banks');
    $countRow = $countRes ? $countRes->fetch_assoc() : null;
    if ($countRow && (int) $countRow['total'] > 0) {
        return;
    }

    $defaults = [
        'HDFC Bank',
        'SBI Bank',
        'ICICI Bank',
        'Axis Bank',
        'IndusInd Bank',
        'American Express',
        'Yes Bank',
        'Kotak Mahindra',
        'IDFC First',
        'Standard Chartered',
    ];
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('INSERT INTO credit_card_banks (org_id, name, name_key) VALUES (?, ?, ?)');
    if (!$stmt) {
        return;
    }
    foreach ($defaults as $name) {
        $key = ccBankNameKey($name);
        $stmt->bind_param('iss', $orgId, $name, $key);
        $stmt->execute();
    }
    $stmt->close();
}

function ccSeedDefaultSettings($conn): void
{
    if (!ccTableExists($conn, 'credit_card_settings')) {
        return;
    }
    $orgId = ccCurrentOrgId();
    $defaults = [
        'currency' => 'INR',
        'reminder_days_before' => '3',
        'reminder_7_days' => '1',
        'reminder_3_days' => '1',
        'reminder_1_day' => '1',
        'reminder_due_date' => '1',
        'reminder_after_due' => '1',
        'organization_name' => 'Multizone Travels',
    ];
    $stmt = $conn->prepare('INSERT INTO credit_card_settings (org_id, setting_key, setting_value) SELECT ?, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM credit_card_settings WHERE org_id = ? AND setting_key = ?)');
    if (!$stmt) {
        return;
    }
    foreach ($defaults as $key => $value) {
        $stmt->bind_param('issis', $orgId, $key, $value, $orgId, $key);
        $stmt->execute();
    }
    $stmt->close();
}

function ccBankNameKey($name): string
{
    $name = trim(preg_replace('/\s+/', ' ', (string) $name));
    return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
}

function ccNormalizeBankName($name): string
{
    return trim(preg_replace('/\s+/', ' ', (string) $name));
}

function ccCsrfToken(): string
{
    if (empty($_SESSION['cc_csrf']) || !is_string($_SESSION['cc_csrf'])) {
        $_SESSION['cc_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['cc_csrf'];
}

function ccCsrfValid($token): bool
{
    $session = isset($_SESSION['cc_csrf']) ? (string) $_SESSION['cc_csrf'] : '';
    $token = (string) $token;
    return $session !== '' && $token !== '' && hash_equals($session, $token);
}

function ccCurrentUserId(): int
{
    return (int) ($_SESSION['id'] ?? 0);
}

function ccParseMoney($value)
{
    $raw = trim((string) $value);
    $raw = str_replace(['₹', ',', ' '], '', $raw);
    if ($raw === '' || !preg_match('/^-?\d+(\.\d{1,2})?$/', $raw)) {
        return null;
    }
    return round((float) $raw, 2);
}

function ccFormatInr($amount): string
{
    $amount = (float) $amount;
    $negative = $amount < 0;
    $amount = abs($amount);
    $fixed = number_format($amount, 2, '.', '');
    $parts = explode('.', $fixed);
    $int = $parts[0];
    $dec = $parts[1] ?? '00';
    $last3 = substr($int, -3);
    $rest = substr($int, 0, -3);
    if ($rest !== '') {
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int = $rest . ',' . $last3;
    }
    $label = '₹' . $int;
    if ($dec !== '00') {
        $label .= '.' . $dec;
    }
    return ($negative ? '-' : '') . $label;
}

function ccBankTone($name): string
{
    $map = [
        'hdfc bank' => 'hdfc',
        'sbi bank' => 'sbi',
        'icici bank' => 'icici',
        'axis bank' => 'axis',
        'indusind bank' => 'indus',
        'american express' => 'amex',
        'yes bank' => 'yes',
        'kotak mahindra' => 'kotak',
        'idfc first' => 'idfc',
        'standard chartered' => 'sc',
    ];
    $key = ccBankNameKey($name);
    return $map[$key] ?? 'default';
}

function ccBankMark($name): string
{
    $name = ccNormalizeBankName($name);
    if ($name === '') {
        return 'B';
    }
    $parts = preg_split('/\s+/', $name) ?: [];
    if (count($parts) === 1) {
        $mark = function_exists('mb_substr') ? mb_substr($parts[0], 0, 2, 'UTF-8') : substr($parts[0], 0, 2);
        return strtoupper($mark);
    }
    $first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1, 'UTF-8') : substr($parts[0], 0, 1);
    $second = function_exists('mb_substr') ? mb_substr($parts[1], 0, 1, 'UTF-8') : substr($parts[1], 0, 1);
    return strtoupper($first . $second);
}

function ccCardTone($bankName): string
{
    $tone = ccBankTone($bankName);
    $map = [
        'hdfc' => 'regalia',
        'sbi' => 'sbi',
        'icici' => 'amazon',
        'axis' => 'axis',
        'indus' => 'indus',
        'amex' => 'amex',
        'yes' => 'yes',
        'kotak' => 'kotak',
        'idfc' => 'idfc',
        'sc' => 'sc',
    ];
    return $map[$tone] ?? 'default';
}

function ccFetchBanks($conn): array
{
    $rows = [];
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('SELECT id, name FROM credit_card_banks WHERE org_id = ? ORDER BY name ASC');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ];
        }
    }
    $stmt->close();
    return $rows;
}

function ccFindBankById($conn, $id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('SELECT id, name FROM credit_card_banks WHERE id = ? AND org_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $id, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function ccFindBankByName($conn, $name)
{
    $key = ccBankNameKey($name);
    if ($key === '') {
        return null;
    }
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('SELECT id, name FROM credit_card_banks WHERE name_key = ? AND org_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('si', $key, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function ccCardPayload(array $row): array
{
    $bankName = (string) ($row['bank_name'] ?? '');
    return [
        'id' => (int) ($row['id'] ?? 0),
        'org_id' => (int) ($row['org_id'] ?? ccCurrentOrgId()),
        'bank_id' => (int) ($row['bank_id'] ?? 0),
        'parent_card_id' => isset($row['parent_card_id']) && $row['parent_card_id'] !== null ? (int) $row['parent_card_id'] : null,
        'parent_card_name' => (string) ($row['parent_card_name'] ?? ''),
        'card_name' => (string) ($row['card_name'] ?? ''),
        'holder_name' => (string) ($row['holder_name'] ?? ''),
        'bank_name' => $bankName,
        'last4' => str_pad(substr((string) ($row['last4'] ?? ''), -4), 4, '0', STR_PAD_LEFT),
        'card_type' => (string) ($row['card_type'] ?? 'credit'),
        'card_type_label' => (($row['card_type'] ?? '') === 'addon') ? 'Add-on Card' : 'Credit Card',
        'credit_limit' => (float) ($row['credit_limit'] ?? 0),
        'available_limit' => (float) ($row['available_limit'] ?? 0),
        'statement_day' => isset($row['statement_day']) && $row['statement_day'] !== null && $row['statement_day'] !== '' ? (int) $row['statement_day'] : null,
        'due_day' => isset($row['due_day']) && $row['due_day'] !== null && $row['due_day'] !== '' ? (int) $row['due_day'] : null,
        'remarks' => (string) ($row['remarks'] ?? ''),
        'status' => (string) ($row['status'] ?? 'active'),
        'has_ledger' => !empty($row['has_ledger']),
        'has_addons' => !empty($row['has_addons']),
        'credit_limit_label' => ccFormatInr($row['credit_limit'] ?? 0),
        'available_limit_label' => ccFormatInr($row['available_limit'] ?? 0),
        'card_tone' => ccCardTone($bankName),
        'bank_tone' => ccBankTone($bankName),
        'bank_mark' => ccBankMark($bankName),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'updated_at' => (string) ($row['updated_at'] ?? ''),
    ];
}

function ccFetchCards($conn): array
{
    $rows = [];
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(
        'SELECT c.id, c.org_id, c.bank_id, c.parent_card_id, c.card_name, c.holder_name, c.last4, c.card_type,
                c.credit_limit, c.available_limit, c.statement_day, c.due_day, c.status, c.remarks,
                c.created_at, c.updated_at, b.name AS bank_name, p.card_name AS parent_card_name,
                EXISTS(SELECT 1 FROM credit_card_bills x WHERE x.card_id = c.id) 
                  OR EXISTS(SELECT 1 FROM credit_card_payments x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_adjustments x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_rewards x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_reminders x WHERE x.card_id = c.id) AS has_ledger,
                EXISTS(SELECT 1 FROM credit_cards child WHERE child.parent_card_id = c.id) AS has_addons
         FROM credit_cards c
         INNER JOIN credit_card_banks b ON b.id = c.bank_id
         LEFT JOIN credit_cards p ON p.id = c.parent_card_id
         WHERE c.org_id = ?
         ORDER BY c.id DESC'
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ccCardPayload($row);
        }
    }
    $stmt->close();
    return $rows;
}

function ccFindCard($conn, $id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(
        'SELECT c.id, c.org_id, c.bank_id, c.parent_card_id, c.card_name, c.holder_name, c.last4, c.card_type,
                c.credit_limit, c.available_limit, c.statement_day, c.due_day, c.status, c.remarks,
                c.created_at, c.updated_at, b.name AS bank_name, p.card_name AS parent_card_name,
                EXISTS(SELECT 1 FROM credit_card_bills x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_payments x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_adjustments x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_rewards x WHERE x.card_id = c.id)
                  OR EXISTS(SELECT 1 FROM credit_card_reminders x WHERE x.card_id = c.id) AS has_ledger,
                EXISTS(SELECT 1 FROM credit_cards child WHERE child.parent_card_id = c.id) AS has_addons
         FROM credit_cards c
         INNER JOIN credit_card_banks b ON b.id = c.bank_id
         LEFT JOIN credit_cards p ON p.id = c.parent_card_id
         WHERE c.id = ? AND c.org_id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $id, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? ccCardPayload($row) : null;
}

function ccParseBillingDay($value)
{
    $raw = trim((string) $value);
    if ($raw === '' || !preg_match('/^\d{1,2}$/', $raw)) {
        return null;
    }
    $day = (int) $raw;
    return ($day >= 1 && $day <= 31) ? $day : null;
}

function ccFetchPrimaryCards($conn, $excludeId = 0): array
{
    $rows = [];
    $orgId = ccCurrentOrgId();
    $excludeId = (int) $excludeId;
    $stmt = $conn->prepare(
        'SELECT c.id, c.card_name, c.last4, c.credit_limit, c.available_limit, c.statement_day, c.due_day, c.status, b.name AS bank_name
         FROM credit_cards c
         INNER JOIN credit_card_banks b ON b.id = c.bank_id
         WHERE c.org_id = ? AND c.card_type = \'credit\' AND c.id <> ?
         ORDER BY c.card_name ASC, c.id ASC'
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('ii', $orgId, $excludeId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'card_name' => (string) $row['card_name'],
                'last4' => str_pad(substr((string) $row['last4'], -4), 4, '0', STR_PAD_LEFT),
                'bank_name' => (string) $row['bank_name'],
                'credit_limit' => (float) $row['credit_limit'],
                'available_limit' => (float) $row['available_limit'],
                'statement_day' => $row['statement_day'] !== null ? (int) $row['statement_day'] : null,
                'due_day' => $row['due_day'] !== null ? (int) $row['due_day'] : null,
                'status' => (string) $row['status'],
                'label' => trim($row['card_name'] . ' •••• ' . $row['last4'] . ' · ' . $row['bank_name']),
            ];
        }
    }
    $stmt->close();
    return $rows;
}

function ccSharedCreditLimitTotal($conn): float
{
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(
        'SELECT COALESCE(SUM(credit_limit), 0) AS total
         FROM credit_cards
         WHERE org_id = ?
           AND status = \'active\'
           AND (
                card_type = \'credit\'
                OR (card_type = \'addon\' AND (parent_card_id IS NULL OR parent_card_id = 0))
           )'
    );
    if (!$stmt) {
        return 0.00;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return ccMoney($row['total'] ?? 0);
}

function ccSyncAddonSharedLimits($conn, $parentCardId, $creditLimit, $availableLimit): void
{
    $orgId = ccCurrentOrgId();
    $parentCardId = (int) $parentCardId;
    $creditLimit = ccMoney($creditLimit);
    $availableLimit = ccMoney($availableLimit);
    $updatedBy = ccCurrentUserId();
    $stmt = $conn->prepare(
        'UPDATE credit_cards
         SET credit_limit = ?,
             available_limit = LEAST(available_limit, ?),
             updated_by = ?
         WHERE org_id = ? AND parent_card_id = ? AND card_type = \'addon\''
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ddiii', $creditLimit, $availableLimit, $updatedBy, $orgId, $parentCardId);
    $stmt->execute();
    $stmt->close();
}

function ccValidateCardInput(array $input, $conn, $cardId = 0): array
{
    $cardId = (int) $cardId;
    $cardName = trim((string) ($input['card_name'] ?? ''));
    $holderName = trim((string) ($input['holder_name'] ?? ''));
    $bankId = (int) ($input['bank_id'] ?? 0);
    $last4 = trim((string) ($input['last4'] ?? ''));
    $cardType = trim((string) ($input['card_type'] ?? ''));
    $status = trim((string) ($input['status'] ?? ''));
    $remarks = trim((string) ($input['remarks'] ?? ''));
    $parentCardId = (int) ($input['parent_card_id'] ?? 0);
    $statementDay = ccParseBillingDay($input['statement_day'] ?? '');
    $dueDay = ccParseBillingDay($input['due_day'] ?? '');
    $creditLimit = ccParseMoney($input['credit_limit'] ?? '');
    $availableLimit = ccParseMoney($input['available_limit'] ?? '');

    if ($cardName === '') {
        return ['ok' => false, 'message' => 'Card name is required.'];
    }
    if (strlen($cardName) > 120) {
        return ['ok' => false, 'message' => 'Card name must be 120 characters or fewer.'];
    }
    if ($holderName === '') {
        return ['ok' => false, 'message' => 'Card holder name is required.'];
    }
    if (strlen($holderName) > 120) {
        return ['ok' => false, 'message' => 'Card holder name must be 120 characters or fewer.'];
    }
    if ($bankId <= 0 || !ccFindBankById($conn, $bankId)) {
        return ['ok' => false, 'message' => 'Please select a valid bank.'];
    }
    if (!preg_match('/^\d{4}$/', $last4)) {
        return ['ok' => false, 'message' => 'Enter exactly four digits for the card number.'];
    }
    if (!in_array($cardType, ['credit', 'addon'], true)) {
        return ['ok' => false, 'message' => 'Please select a valid card type.'];
    }
    if ($statementDay === null) {
        return ['ok' => false, 'message' => 'Enter a valid statement generation day between 1 and 31.'];
    }
    if ($dueDay === null) {
        return ['ok' => false, 'message' => 'Enter a valid payment due day between 1 and 31.'];
    }
    if (strlen($remarks) > 500) {
        return ['ok' => false, 'message' => 'Remarks must be 500 characters or fewer.'];
    }

    $parent = null;
    if ($cardType === 'addon') {
        if ($parentCardId <= 0) {
            return ['ok' => false, 'message' => 'Select the primary credit card for this add-on card.'];
        }
        if ($cardId > 0 && $parentCardId === $cardId) {
            return ['ok' => false, 'message' => 'An add-on card cannot be linked to itself.'];
        }
        $parent = ccFindCard($conn, $parentCardId);
        if (!$parent || ($parent['card_type'] ?? '') !== 'credit') {
            return ['ok' => false, 'message' => 'Select a valid primary credit card.'];
        }
        $creditLimit = ccMoney($parent['credit_limit']);
        if ($availableLimit === null) {
            $availableLimit = ccMoney($parent['available_limit']);
        }
        if ($availableLimit > ccMoney($parent['available_limit'])) {
            return ['ok' => false, 'message' => 'Add-on available limit cannot exceed the primary card available limit.'];
        }
    } else {
        $parentCardId = 0;
        if ($creditLimit === null) {
            return ['ok' => false, 'message' => 'Enter a valid credit limit.'];
        }
        if ($creditLimit < 0) {
            return ['ok' => false, 'message' => 'Credit limit cannot be negative.'];
        }
        if ($creditLimit <= 0) {
            return ['ok' => false, 'message' => 'Credit limit must be greater than zero.'];
        }
        if ($availableLimit === null) {
            return ['ok' => false, 'message' => 'Enter a valid available limit.'];
        }
        if ($availableLimit < 0) {
            return ['ok' => false, 'message' => 'Available limit cannot be negative.'];
        }
        if ($availableLimit > $creditLimit) {
            return ['ok' => false, 'message' => 'Available limit cannot be greater than the credit limit.'];
        }
    }

    if ($availableLimit === null) {
        return ['ok' => false, 'message' => 'Enter a valid available limit.'];
    }
    if ($availableLimit < 0) {
        return ['ok' => false, 'message' => 'Available limit cannot be negative.'];
    }
    if ($availableLimit > $creditLimit) {
        return ['ok' => false, 'message' => 'Available limit cannot be greater than the credit limit.'];
    }
    if (!in_array($status, ['active', 'inactive'], true)) {
        return ['ok' => false, 'message' => 'Please select a valid status.'];
    }

    return [
        'ok' => true,
        'data' => [
            'card_name' => $cardName,
            'holder_name' => $holderName,
            'bank_id' => $bankId,
            'last4' => $last4,
            'card_type' => $cardType,
            'parent_card_id' => $parentCardId > 0 ? $parentCardId : null,
            'credit_limit' => $creditLimit,
            'available_limit' => $availableLimit,
            'statement_day' => $statementDay,
            'due_day' => $dueDay,
            'remarks' => $remarks !== '' ? $remarks : null,
            'status' => $status,
        ],
    ];
}

function ccMoney($amount): float
{
    return round((float) $amount, 2);
}

function ccPendingAmount($statementAmount, $paidAmount, $adjustmentNet = 0): float
{
    $pending = ccMoney($statementAmount) + ccMoney($adjustmentNet) - ccMoney($paidAmount);
    return $pending > 0 ? ccMoney($pending) : 0.00;
}

function ccBillStatus($statementAmount, $paidAmount, $dueDate = '', $adjustmentNet = 0, $today = null): string
{
    $pending = ccPendingAmount($statementAmount, $paidAmount, $adjustmentNet);
    if ($pending <= 0) {
        return 'paid';
    }
    return ccMoney($paidAmount) > 0 ? 'partial' : 'unpaid';
}

function ccBillDueStatus($pendingAmount, $dueDate, $today = null): string
{
    if (ccMoney($pendingAmount) <= 0) {
        return 'settled';
    }
    $today = $today ?: date('Y-m-d');
    $dueDate = trim((string) $dueDate);
    if ($dueDate !== '' && $dueDate < $today) {
        return 'overdue';
    }
    return 'current';
}

function ccUtilizationPercent($creditLimit, $availableLimit): float
{
    $limit = ccMoney($creditLimit);
    if ($limit <= 0) {
        return 0.00;
    }
    $used = max(0, $limit - ccMoney($availableLimit));
    return round(($used / $limit) * 100, 2);
}

function ccAvailableFromOutstanding($creditLimit, $outstanding): float
{
    return max(0, ccMoney($creditLimit) - ccMoney($outstanding));
}

function ccAdjustmentSignedAmount($effect, $amount): float
{
    $amount = abs(ccMoney($amount));
    return $effect === 'decrease' ? -$amount : $amount;
}

function ccBillCycleExists($conn, $cardId, $cycleYear, $cycleMonth, $excludeBillId = 0): bool
{
    $orgId = ccCurrentOrgId();
    $cardId = (int) $cardId;
    $cycleYear = (int) $cycleYear;
    $cycleMonth = (int) $cycleMonth;
    $excludeBillId = (int) $excludeBillId;
    $sql = 'SELECT id FROM credit_card_bills WHERE org_id = ? AND card_id = ? AND cycle_year = ? AND cycle_month = ?';
    if ($excludeBillId > 0) {
        $sql .= ' AND id <> ?';
    }
    $sql .= ' LIMIT 1';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    if ($excludeBillId > 0) {
        $stmt->bind_param('iiiii', $orgId, $cardId, $cycleYear, $cycleMonth, $excludeBillId);
    } else {
        $stmt->bind_param('iiii', $orgId, $cardId, $cycleYear, $cycleMonth);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res && $res->num_rows > 0;
    $stmt->close();
    return $exists;
}

function ccAllocatedPaidAmount($conn, $billId): float
{
    $orgId = ccCurrentOrgId();
    $billId = (int) $billId;
    $stmt = $conn->prepare(
        'SELECT COALESCE(SUM(a.amount), 0) AS paid
         FROM credit_card_payment_allocations a
         INNER JOIN credit_card_payments p ON p.id = a.payment_id
         WHERE a.org_id = ? AND a.bill_id = ? AND p.status = \'posted\' AND p.org_id = ?'
    );
    if (!$stmt) {
        return 0.00;
    }
    $stmt->bind_param('iii', $orgId, $billId, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return ccMoney($row['paid'] ?? 0);
}

function ccBillAdjustmentNet($conn, $billId): float
{
    $orgId = ccCurrentOrgId();
    $billId = (int) $billId;
    $stmt = $conn->prepare(
        'SELECT effect, amount FROM credit_card_adjustments WHERE org_id = ? AND bill_id = ?'
    );
    if (!$stmt) {
        return 0.00;
    }
    $stmt->bind_param('ii', $orgId, $billId);
    $stmt->execute();
    $res = $stmt->get_result();
    $net = 0.00;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $net += ccAdjustmentSignedAmount($row['effect'] ?? 'increase', $row['amount'] ?? 0);
        }
    }
    $stmt->close();
    return ccMoney($net);
}

function ccRefreshBillTotals($conn, $billId): bool
{
    $orgId = ccCurrentOrgId();
    $billId = (int) $billId;
    $stmt = $conn->prepare(
        'SELECT statement_amount, due_date FROM credit_card_bills WHERE id = ? AND org_id = ? LIMIT 1'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $billId, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $bill = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$bill) {
        return false;
    }

    $paid = ccAllocatedPaidAmount($conn, $billId);
    $adjustmentNet = ccBillAdjustmentNet($conn, $billId);
    $pending = ccPendingAmount($bill['statement_amount'], $paid, $adjustmentNet);
    $status = ccBillStatus($bill['statement_amount'], $paid, (string) $bill['due_date'], $adjustmentNet);
    $updatedBy = ccCurrentUserId();

    $update = $conn->prepare(
        'UPDATE credit_card_bills
         SET paid_amount = ?, pending_amount = ?, status = ?, updated_by = ?
         WHERE id = ? AND org_id = ?
         LIMIT 1'
    );
    if (!$update) {
        return false;
    }
    $update->bind_param('ddsiii', $paid, $pending, $status, $updatedBy, $billId, $orgId);
    $ok = $update->execute();
    $update->close();
    return $ok;
}

function ccCardOutstanding($conn, $cardId): float
{
    $orgId = ccCurrentOrgId();
    $cardId = (int) $cardId;
    $stmt = $conn->prepare(
        'SELECT COALESCE(SUM(pending_amount), 0) AS outstanding
         FROM credit_card_bills
         WHERE org_id = ? AND card_id = ?'
    );
    if (!$stmt) {
        return 0.00;
    }
    $stmt->bind_param('ii', $orgId, $cardId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return ccMoney($row['outstanding'] ?? 0);
}

function ccRewardNormalizeType($type): string
{
    $map = [
        'earn' => 'earned',
        'earned' => 'earned',
        'redeem' => 'redeemed',
        'redeemed' => 'redeemed',
        'expire' => 'expired',
        'expired' => 'expired',
        'adjust' => 'adjustment',
        'adjustment' => 'adjustment',
        'opening' => 'opening',
        'cashback' => 'cashback',
    ];
    $type = strtolower(trim((string) $type));
    return $map[$type] ?? 'earned';
}

function ccRewardPointsDelta($type, $points): int
{
    $bucket = ccRewardNormalizeType($type);
    $points = (int) $points;
    if ($bucket === 'opening' || $bucket === 'earned') {
        return abs($points);
    }
    if ($bucket === 'redeemed' || $bucket === 'expired') {
        return -abs($points);
    }
    if ($bucket === 'adjustment') {
        return $points;
    }
    return 0;
}

function ccRewardPointsBalance($conn, $cardId): int
{
    $orgId = ccCurrentOrgId();
    $cardId = (int) $cardId;
    $stmt = $conn->prepare(
        'SELECT entry_type, points FROM credit_card_rewards WHERE org_id = ? AND card_id = ?'
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('ii', $orgId, $cardId);
    $stmt->execute();
    $res = $stmt->get_result();
    $balance = 0;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $balance += ccRewardPointsDelta($row['entry_type'] ?? 'earned', $row['points'] ?? 0);
        }
    }
    $stmt->close();
    return $balance;
}

function ccFetchAddonCards($conn, $parentCardId): array
{
    $rows = [];
    $orgId = ccCurrentOrgId();
    $parentCardId = (int) $parentCardId;
    if ($parentCardId <= 0) {
        return $rows;
    }
    $stmt = $conn->prepare(
        'SELECT c.id, c.org_id, c.bank_id, c.parent_card_id, c.card_name, c.holder_name, c.last4, c.card_type,
                c.credit_limit, c.available_limit, c.statement_day, c.due_day, c.status, c.remarks,
                c.created_at, c.updated_at, b.name AS bank_name
         FROM credit_cards c
         INNER JOIN credit_card_banks b ON b.id = c.bank_id
         WHERE c.org_id = ? AND c.parent_card_id = ?
         ORDER BY c.id ASC'
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('ii', $orgId, $parentCardId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ccCardPayload($row);
        }
    }
    $stmt->close();
    return $rows;
}

function ccCardHasLedgerRows($conn, $cardId): bool
{
    $orgId = ccCurrentOrgId();
    $cardId = (int) $cardId;
    $tables = [
        'credit_card_bills',
        'credit_card_payments',
        'credit_card_adjustments',
        'credit_card_rewards',
        'credit_card_reminders',
    ];
    foreach ($tables as $table) {
        if (!ccTableExists($conn, $table)) {
            continue;
        }
        $stmt = $conn->prepare('SELECT id FROM `' . $table . '` WHERE org_id = ? AND card_id = ? LIMIT 1');
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param('ii', $orgId, $cardId);
        $stmt->execute();
        $res = $stmt->get_result();
        $found = $res && $res->num_rows > 0;
        $stmt->close();
        if ($found) {
            return true;
        }
    }
    return false;
}

function ccGetSetting($conn, $key, $default = '')
{
    if (!ccTableExists($conn, 'credit_card_settings')) {
        return $default;
    }
    $orgId = ccCurrentOrgId();
    $key = trim((string) $key);
    $stmt = $conn->prepare('SELECT setting_value FROM credit_card_settings WHERE org_id = ? AND setting_key = ? LIMIT 1');
    if (!$stmt) {
        return $default;
    }
    $stmt->bind_param('is', $orgId, $key);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? (string) $row['setting_value'] : $default;
}

function ccSetSetting($conn, $key, $value): bool
{
    if (!ccTableExists($conn, 'credit_card_settings')) {
        return false;
    }
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $key = trim((string) $key);
    $value = (string) $value;
    $stmt = $conn->prepare(
        'INSERT INTO credit_card_settings (org_id, setting_key, setting_value, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('issii', $orgId, $key, $value, $userId, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    return (bool) $ok;
}

function ccWriteAuditLog($conn, $entityType, $entityId, $action, $before = null, $after = null): void
{
    if (!ccTableExists($conn, 'credit_card_audit_logs')) {
        return;
    }
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $entityType = substr(trim((string) $entityType), 0, 40);
    $action = substr(trim((string) $action), 0, 40);
    $entityId = (int) $entityId;
    $beforeJson = $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE);
    $afterJson = $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare(
        'INSERT INTO credit_card_audit_logs
            (org_id, entity_type, entity_id, action, before_json, after_json, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('isisssii', $orgId, $entityType, $entityId, $action, $beforeJson, $afterJson, $userId, $userId);
    $stmt->execute();
    $stmt->close();
}
