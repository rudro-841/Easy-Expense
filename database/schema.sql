CREATE DATABASE IF NOT EXISTS easyexpense
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE easyexpense;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  currency_code CHAR(3) NOT NULL DEFAULT 'USD',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS families (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  invite_code CHAR(12) NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY families_invite_code_unique (invite_code),
  CONSTRAINT families_creator_fk
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS family_members (
  family_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner', 'member') NOT NULL DEFAULT 'member',
  joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (family_id, user_id),
  KEY family_members_user (user_id),
  CONSTRAINT family_members_family_fk
    FOREIGN KEY (family_id) REFERENCES families (id)
    ON DELETE CASCADE,
  CONSTRAINT family_members_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recurring_expenses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  family_id BIGINT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(10, 2) UNSIGNED NOT NULL,
  category VARCHAR(40) NOT NULL,
  payment_method VARCHAR(30) NOT NULL DEFAULT 'Other',
  day_of_month TINYINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY recurring_user_scope (user_id, family_id),
  CONSTRAINT recurring_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE,
  CONSTRAINT recurring_family_fk
    FOREIGN KEY (family_id) REFERENCES families (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS budgets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  family_id BIGINT UNSIGNED NULL,
  self_user_id BIGINT UNSIGNED
    GENERATED ALWAYS AS (IF(family_id IS NULL, user_id, NULL)) STORED,
  category VARCHAR(40) NOT NULL,
  budget_month DATE NOT NULL,
  amount DECIMAL(10, 2) UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY budgets_self_unique (self_user_id, category, budget_month),
  UNIQUE KEY budgets_family_unique (family_id, category, budget_month),
  CONSTRAINT budgets_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE,
  CONSTRAINT budgets_family_fk
    FOREIGN KEY (family_id) REFERENCES families (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS custom_categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  family_id BIGINT UNSIGNED NULL,
  self_user_id BIGINT UNSIGNED
    GENERATED ALWAYS AS (IF(family_id IS NULL, user_id, NULL)) STORED,
  name VARCHAR(40) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY custom_categories_self_unique (self_user_id, name),
  UNIQUE KEY custom_categories_family_unique (family_id, name),
  CONSTRAINT custom_categories_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE,
  CONSTRAINT custom_categories_family_fk
    FOREIGN KEY (family_id) REFERENCES families (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  family_id BIGINT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(10, 2) UNSIGNED NOT NULL,
  category VARCHAR(40) NOT NULL,
  payment_method VARCHAR(30) NOT NULL DEFAULT 'Other',
  notes TEXT NULL,
  spent_on DATE NOT NULL,
  recurring_id BIGINT UNSIGNED NULL,
  recurrence_month DATE NULL,
  backup_key CHAR(36) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY expenses_user_date (user_id, spent_on),
  KEY expenses_family_date (family_id, spent_on),
  UNIQUE KEY expenses_recurring_month_unique (recurring_id, recurrence_month),
  UNIQUE KEY expenses_user_backup_unique (user_id, backup_key),
  CONSTRAINT expenses_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE,
  CONSTRAINT expenses_family_fk
    FOREIGN KEY (family_id) REFERENCES families (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS receipts (
  expense_id BIGINT UNSIGNED NOT NULL,
  uploaded_by BIGINT UNSIGNED NOT NULL,
  storage_key CHAR(36) NOT NULL,
  mime_type VARCHAR(30) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (expense_id),
  UNIQUE KEY receipts_storage_key_unique (storage_key),
  CONSTRAINT receipts_expense_fk
    FOREIGN KEY (expense_id) REFERENCES expenses (id)
    ON DELETE CASCADE,
  CONSTRAINT receipts_uploader_fk
    FOREIGN KEY (uploaded_by) REFERENCES users (id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expense_splits (
  expense_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  share_amount DECIMAL(10, 2) UNSIGNED NOT NULL,
  settled_at TIMESTAMP NULL DEFAULT NULL,
  settled_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (expense_id, user_id),
  KEY expense_splits_user_settlement (user_id, settled_at),
  CONSTRAINT expense_splits_expense_fk
    FOREIGN KEY (expense_id) REFERENCES expenses (id)
    ON DELETE CASCADE,
  CONSTRAINT expense_splits_user_fk
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE,
  CONSTRAINT expense_splits_settled_by_fk
    FOREIGN KEY (settled_by) REFERENCES users (id)
    ON DELETE SET NULL
) ENGINE=InnoDB;
