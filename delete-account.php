<?php

function deleteOwnAccount(mysqli $conn, int $id, string $email, string $password): ?string
{
    $conn->begin_transaction();
    try {
        $account = $conn->prepare('SELECT role, password FROM users WHERE id = ? AND email = ? FOR UPDATE');
        $account->execute([$id, $email]);
        $user = $account->get_result()->fetch_assoc();
        if (!$user || strtoupper($user['role']) !== 'USER' || !password_verify($password, $user['password'])) {
            $conn->rollback();
            return 'The account could not be deleted. Check your current password.';
        }

        $applications = $conn->prepare('SELECT status FROM adoption_applications WHERE user_email = ? FOR UPDATE');
        $applications->execute([$email]);
        foreach ($applications->get_result() as $application) {
            if (!in_array($application['status'], ['Completed', 'Rejected', 'Withdrawn'], true)) {
                $conn->rollback();
                return 'You still have an active adoption application. Contact PetPoint before deleting your account.';
            }
        }

        // Keep closed records separate from any future account using this email.
        $history = $conn->prepare("UPDATE adoption_applications SET user_email = ? WHERE user_email = ? AND status IN ('Completed', 'Rejected', 'Withdrawn')");
        $history->execute(['deleted-' . bin2hex(random_bytes(16)) . '@petpoint.invalid', $email]);
        $conn->prepare('DELETE FROM favorites WHERE user_email = ?')->execute([$email]);
        $conn->prepare('DELETE FROM user_pet_interactions WHERE user_email = ?')->execute([$email]);
        $conn->prepare('DELETE FROM users WHERE id = ? AND email = ?')->execute([$id, $email]);
        $conn->commit();
        return null;
    } catch (Throwable $exception) {
        $conn->rollback();
        error_log('[PetPoint account] Deletion failed.');
        return 'The account could not be deleted right now. Please try again.';
    }
}
