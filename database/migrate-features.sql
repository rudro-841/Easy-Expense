USE easyexpense;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS currency_code CHAR(3) NOT NULL DEFAULT 'USD' AFTER password_hash;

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

ALTER TABLE recurring_expenses
  ADD COLUMN IF NOT EXISTS payment_method VARCHAR(30) NOT NULL DEFAULT 'Other';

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

ALTER TABLE expenses
  ADD COLUMN IF NOT EXISTS payment_method VARCHAR(30) NOT NULL DEFAULT 'Other',
  ADD COLUMN IF NOT EXISTS recurring_id BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS recurrence_month DATE NULL,
  ADD COLUMN IF NOT EXISTS backup_key CHAR(36) NULL,
  ADD UNIQUE KEY IF NOT EXISTS expenses_recurring_month_unique (recurring_id, recurrence_month),
  ADD UNIQUE KEY IF NOT EXISTS expenses_user_backup_unique (user_id, backup_key);
