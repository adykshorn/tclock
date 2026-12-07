CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'manager', 'user') NOT NULL DEFAULT 'user',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS teams (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    hours_rounding ENUM('none', 'tenth', 'quarter', 'half') NOT NULL DEFAULT 'none',
    overtime_mode ENUM('weekly', 'daily') NOT NULL DEFAULT 'weekly',
    overtime_threshold_hours DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    meal_break_deduct_hours DECIMAL(5,2) NOT NULL DEFAULT 0.50,
    meal_break_trigger_hours DECIMAL(5,2) NOT NULL DEFAULT 5.00,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS team_users (
    team_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (team_id, user_id),
    CONSTRAINT fk_team_users_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_team_users_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS team_managers (
    team_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (team_id, user_id),
    CONSTRAINT fk_team_managers_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_team_managers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(120) PRIMARY KEY,
    setting_value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS punches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NULL,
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
    CONSTRAINT fk_punches_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_punches_team FOREIGN KEY (team_id) REFERENCES teams(id),
    CONSTRAINT fk_punches_created_by FOREIGN KEY (created_by_user_id) REFERENCES users(id),
    CONSTRAINT fk_punches_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users(id),
    CONSTRAINT fk_punches_deleted_by FOREIGN KEY (deleted_by_user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS missed_punch_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NULL,
    requested_type ENUM('in', 'out') NOT NULL,
    requested_at DATETIME NOT NULL,
    reason TEXT NOT NULL,
    status ENUM('pending', 'approved', 'denied') NOT NULL DEFAULT 'pending',
    review_note TEXT NULL,
    reviewed_by_user_id INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_missed_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_missed_team FOREIGN KEY (team_id) REFERENCES teams(id),
    CONSTRAINT fk_missed_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id INT UNSIGNED NOT NULL,
    action VARCHAR(120) NOT NULL,
    entity_type VARCHAR(120) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    payload_json JSON NOT NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
);

INSERT INTO settings (setting_key, setting_value) VALUES
('app_timezone', 'America/Chicago'),
('app_header_color', '#252328'),
('app_background_color', '#eef2eb'),
('app_button_color', '#252328'),
('app_button_text_color', '#ffffff'),
('app_clock_card_color', '#355f34'),
('allow_all_public_ips', '0'),
('login_allowed_public_ips', ''),
('login_blocked_public_ips', ''),
('app_header_logo', '/public/assets/img/logo_header.png'),
('app_login_logo', '/public/assets/img/logo.png'),
('app_favicon', '/public/assets/img/logo.png'),
('pay_period_cadence', 'biweekly'),
('pay_period_start_date', '2026-03-02 00:00:00')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
