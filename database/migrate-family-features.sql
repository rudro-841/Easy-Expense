-- Additive migration for bill splits, receipts/notes, and custom categories.
-- Safe to run more than once on MariaDB versions used by XAMPP.

ALTER TABLE expenses
  ADD COLUMN IF NOT EXISTS notes TEXT NULL;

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
