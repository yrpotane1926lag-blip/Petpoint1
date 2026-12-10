<?php

function requireCurrentUser(mysqli $conn): int
{
    $id = (int) ($_SESSION['user_id'] ?? 0);
    $email = $_SESSION['email'] ?? null;
    if ($id > 0 && is_string($email)) {
        $stmt = $conn->prepare('SELECT role FROM users WHERE id = ? AND email = ?');
        $stmt->execute([$id, $email]);
        $role = $stmt->get_result()->fetch_column();
        if (is_string($role)) {
            $_SESSION['role'] = strtoupper($role);
            return $id;
        }
    }
    if (isset($_SESSION['email'])) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    header('Location: index.php');
    exit;
}
