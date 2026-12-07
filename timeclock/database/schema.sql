CREATE TABLE IF NOT EXISTS super_admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS platform_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(150) NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS tenants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL UNIQUE,
    status ENUM('active', 'suspended', 'archived') NOT NULL DEFAULT 'active',
    timezone VARCHAR(100) NOT NULL DEFAULT 'America/Chicago',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS tenant_domains (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    domain VARCHAR(255) NOT NULL UNIQUE,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    is_custom_domain TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_tenant_domains_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tenant_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    setting_key VARCHAR(150) NOT NULL,
    setting_value TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_tenant_setting (tenant_id, setting_key),
    CONSTRAINT fk_tenant_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tenant_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    username VARCHAR(100) NOT NULL,
    email VARCHAR(190) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'manager', 'user', 'self_managed') NOT NULL DEFAULT 'user',
    can_self_punch TINYINT(1) NOT NULL DEFAULT 0,
    can_bypass_ip_restriction TINYINT(1) NOT NULL DEFAULT 0,
    paid_time_off_hours_per_day DECIMAL(5,2) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_tenant_username (tenant_id, username),
    UNIQUE KEY uniq_tenant_email (tenant_id, email),
    CONSTRAINT fk_tenant_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tenant_teams (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    hours_rounding ENUM('none', 'tenth', 'quarter', 'half') NOT NULL DEFAULT 'none',
    overtime_mode ENUM('weekly', 'daily') NOT NULL DEFAULT 'weekly',
    overtime_threshold_hours DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    meal_break_deduct_hours DECIMAL(5,2) NOT NULL DEFAULT 0.50,
    meal_break_trigger_hours DECIMAL(5,2) NOT NULL DEFAULT 5.00,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_tenant_team_name (tenant_id, name),
    CONSTRAINT fk_tenant_teams_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tenant_team_users (
    tenant_team_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_team_id, tenant_user_id),
    CONSTRAINT fk_tenant_team_users_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_tenant_team_users_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tenant_team_managers (
    tenant_team_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_team_id, tenant_user_id),
    CONSTRAINT fk_tenant_team_managers_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_tenant_team_managers_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS punches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    tenant_team_id INT UNSIGNED NULL,
    type ENUM('in', 'out') NOT NULL,
    punched_at DATETIME NOT NULL,
    note TEXT NULL,
    audit_note TEXT NULL,
    source_ip VARCHAR(45) NULL,
    meal_break_waived TINYINT(1) NOT NULL DEFAULT 0,
    created_by_user_id INT UNSIGNED NOT NULL,
    updated_by_user_id INT UNSIGNED NOT NULL,
    deleted_by_user_id INT UNSIGNED NULL,
    is_manual TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_punches_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_punches_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_punches_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id),
    CONSTRAINT fk_punches_created_by FOREIGN KEY (created_by_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_punches_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_punches_deleted_by FOREIGN KEY (deleted_by_user_id) REFERENCES tenant_users(id)
);

CREATE TABLE IF NOT EXISTS missed_punch_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    tenant_team_id INT UNSIGNED NULL,
    requested_type ENUM('in', 'out') NOT NULL,
    requested_at DATETIME NOT NULL,
    approved_punch_id INT UNSIGNED NULL,
    reason TEXT NOT NULL,
    status ENUM('pending', 'approved', 'denied') NOT NULL DEFAULT 'pending',
    review_note TEXT NULL,
    reviewed_by_user_id INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_missed_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_missed_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_missed_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id),
    CONSTRAINT fk_missed_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES tenant_users(id)
);

CREATE TABLE IF NOT EXISTS paid_time_off_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    tenant_team_id INT UNSIGNED NULL,
    category_key VARCHAR(50) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    hours_per_day DECIMAL(5,2) NOT NULL DEFAULT 8.00,
    reason TEXT NULL,
    status ENUM('pending', 'approved', 'denied', 'cancelled') NOT NULL DEFAULT 'pending',
    review_note TEXT NULL,
    reviewed_by_user_id INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_pto_requests_tenant_status (tenant_id, status, start_date),
    CONSTRAINT fk_pto_requests_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_pto_requests_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_pto_requests_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id),
    CONSTRAINT fk_pto_requests_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES tenant_users(id)
);

CREATE TABLE IF NOT EXISTS paid_time_off_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    tenant_team_id INT UNSIGNED NULL,
    category_key VARCHAR(50) NOT NULL,
    pto_date DATE NOT NULL,
    hours DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    note TEXT NULL,
    audit_note TEXT NULL,
    source_type ENUM('request', 'manual') NOT NULL DEFAULT 'manual',
    request_id INT UNSIGNED NULL,
    created_by_user_id INT UNSIGNED NOT NULL,
    updated_by_user_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_pto_entries_tenant_date (tenant_id, pto_date),
    KEY idx_pto_entries_tenant_user (tenant_id, tenant_user_id, pto_date),
    CONSTRAINT fk_pto_entries_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_pto_entries_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_pto_entries_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id),
    CONSTRAINT fk_pto_entries_request FOREIGN KEY (request_id) REFERENCES paid_time_off_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_pto_entries_created_by FOREIGN KEY (created_by_user_id) REFERENCES tenant_users(id),
    CONSTRAINT fk_pto_entries_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES tenant_users(id)
);

CREATE TABLE IF NOT EXISTS tenant_user_paid_time_off (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    calendar_year SMALLINT UNSIGNED NOT NULL,
    category_key VARCHAR(50) NOT NULL,
    yearly_hours DECIMAL(7,2) NOT NULL DEFAULT 0.00,
    used_adjustment_hours DECIMAL(7,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_tenant_user_pto_year (tenant_id, tenant_user_id, calendar_year, category_key),
    CONSTRAINT fk_user_pto_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_pto_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS paid_time_off_adjustments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    calendar_year SMALLINT UNSIGNED NOT NULL,
    category_key VARCHAR(50) NOT NULL,
    hours DECIMAL(7,2) NOT NULL DEFAULT 0.00,
    note VARCHAR(100) NOT NULL DEFAULT 'Adjustment',
    audit_note TEXT NULL,
    created_by_user_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_pto_adjustments_tenant_year (tenant_id, calendar_year, tenant_user_id),
    KEY idx_pto_adjustments_tenant_category (tenant_id, category_key, calendar_year),
    CONSTRAINT fk_pto_adjustments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_pto_adjustments_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pto_adjustments_created_by FOREIGN KEY (created_by_user_id) REFERENCES tenant_users(id)
);

CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    tenant_user_id INT UNSIGNED NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_password_resets_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_password_resets_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id)
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    actor_user_id INT UNSIGNED NOT NULL,
    action VARCHAR(120) NOT NULL,
    entity_type VARCHAR(120) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    payload_json JSON NOT NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_audit_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES tenant_users(id)
);
