<?php

const WITHDRAWABLE_APPLICATION_STATUSES = ['Pending', 'Under Review', 'Approved'];

function withdrawAdoptionApplication(mysqli $conn, int $userId, string $email, int $applicationId): ?array
{
    $conn->begin_transaction();
    try {
        // Match the account, pet, and application lock order used when applying.
        $account = $conn->prepare('SELECT id FROM users WHERE id = ? AND email = ? FOR UPDATE');
        $account->execute([$userId, $email]);
        if (!$account->get_result()->fetch_column()) {
            $conn->rollback();
            return null;
        }

        $findPet = $conn->prepare('SELECT pet_id FROM adoption_applications WHERE id = ? AND user_email = ?');
        $findPet->execute([$applicationId, $email]);
        $petId = (int) $findPet->get_result()->fetch_column();
        if (!$petId) {
            $conn->rollback();
            return null;
        }

        $lockPet = $conn->prepare('SELECT name, status FROM pets WHERE id = ? FOR UPDATE');
        $lockPet->execute([$petId]);
        $pet = $lockPet->get_result()->fetch_assoc();
        $lockApplications = $conn->prepare('SELECT id, status FROM adoption_applications WHERE pet_id = ? FOR UPDATE');
        $lockApplications->execute([$petId]);
        $results = $lockApplications->get_result()->fetch_all(MYSQLI_ASSOC);
        $statuses = array_column($results, 'status', 'id');
        $previousStatus = $statuses[$applicationId] ?? '';
        if (!$pet || !in_array($previousStatus, WITHDRAWABLE_APPLICATION_STATUSES, true)) {
            $conn->rollback();
            return null;
        }

        $conn->prepare("UPDATE adoption_applications SET status = 'Withdrawn' WHERE id = ? AND user_email = ?")
            ->execute([$applicationId, $email]);
        $conn->prepare("INSERT INTO application_status_history (application_id, status, notes, changed_by)
            VALUES (?, 'Withdrawn', 'Application withdrawn by the applicant.', ?)")->execute([$applicationId, $email]);

        unset($statuses[$applicationId]);
        if ($pet['status'] !== 'Adopted') {
            $petStatus = in_array('Completed', $statuses, true) ? 'Adopted'
                : (in_array('Approved', $statuses, true) ? 'Reserved'
                    : (array_intersect(['Pending', 'Under Review'], $statuses) ? 'Pending' : 'Available'));
            if ($petStatus !== $pet['status']) {
                $conn->prepare('UPDATE pets SET status = ? WHERE id = ?')->execute([$petStatus, $petId]);
            }
        }

        $conn->commit();
        return ['pet_name' => $pet['name'], 'was_approved' => $previousStatus === 'Approved'];
    } catch (Throwable $exception) {
        $conn->rollback();
        throw $exception;
    }
}
