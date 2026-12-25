USE easyexpense;

CREATE TABLE families (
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

CREATE TABLE family_members (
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

ALTER TABLE expenses
  ADD COLUMN family_id BIGINT UNSIGNED NULL AFTER user_id,
  ADD KEY expenses_family_date (family_id, spent_on),
  ADD CONSTRAINT expenses_family_fk
    FOREIGN KEY (family_id) REFERENCES families (id)
    ON DELETE CASCADE;
