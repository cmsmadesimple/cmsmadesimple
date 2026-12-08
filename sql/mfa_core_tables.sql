-- Reference DDL for core MFA tables (also soft-created by CMSMS\Mfa\Schema::ensure()).
-- Do not commit secrets. Run manually only if soft-create is unavailable.

CREATE TABLE IF NOT EXISTS cms_mfa_factors (
  id INT NOT NULL AUTO_INCREMENT,
  realm VARCHAR(16) NOT NULL,
  user_id INT NOT NULL,
  factor_type VARCHAR(32) NOT NULL,
  label VARCHAR(128) NULL,
  secret_enc MEDIUMTEXT NULL,
  credential_id VARCHAR(255) NULL,
  public_key MEDIUMTEXT NULL,
  meta_json MEDIUMTEXT NULL,
  sign_count INT NULL DEFAULT 0,
  phone_e164_enc MEDIUMTEXT NULL,
  enabled TINYINT(1) NULL DEFAULT 1,
  create_date DATETIME NULL,
  modified_date DATETIME NULL,
  last_used DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_mfa_factors_user (realm, user_id, factor_type),
  KEY idx_mfa_factors_cred (credential_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cms_mfa_recovery (
  id INT NOT NULL AUTO_INCREMENT,
  realm VARCHAR(16) NOT NULL,
  user_id INT NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  used_at DATETIME NULL,
  create_date DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_mfa_recovery_user (realm, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
