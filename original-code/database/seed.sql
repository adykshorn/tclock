INSERT INTO users (full_name, email, password_hash, role, is_active, created_at, updated_at)
SELECT 'System Administrator', 'admin@ichs-int.org', '$2y$10$9pWE7ZpsKEMX4IzRsN38y.9TPYoE6yUbGa3eJI9dT0UNa6ovZEHV2', 'admin', 1, NOW(), NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM users WHERE email = 'admin@ichs-int.org'
);

INSERT INTO teams (name, description, created_at, updated_at)
SELECT 'Operations', 'Default starter team', NOW(), NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM teams WHERE name = 'Operations'
);
