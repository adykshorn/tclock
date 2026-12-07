<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Auth
{
    public function __construct(private PDO $db)
    {
    }

    public function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT u.*,
                GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ", ") AS teams
             FROM users u
             LEFT JOIN (
                SELECT team_id, user_id FROM team_users
                UNION
                SELECT team_id, user_id FROM team_managers
             ) memberships ON memberships.user_id = u.id
             LEFT JOIN teams t ON t.id = memberships.team_id
             WHERE u.id = :id
             GROUP BY u.id'
        );
        $stmt->execute(['id' => $_SESSION['user_id']]);
        return $stmt->fetch() ?: null;
    }

    public function attempt(int $userId, string $password): bool
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];

        $update = $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $update->execute(['id' => $user['id']]);

        return true;
    }

    public function logout(): void
    {
        unset($_SESSION['user_id']);
        session_regenerate_id(true);
    }

    public function requireLogin(): array
    {
        $user = $this->user();
        if (!$user) {
            flash('error', 'Please sign in.');
            redirect_to('/');
        }

        return $user;
    }

    public function requireRole(array $roles): array
    {
        $user = $this->requireLogin();
        if (!in_array($user['role'], $roles, true)) {
            abort(403, 'Forbidden');
        }

        return $user;
    }
}
