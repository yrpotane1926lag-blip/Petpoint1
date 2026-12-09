<?php
session_start();
require_once 'config.php';
require_once 'mailer.php';

if (!isset($_SESSION['email']) || ($_SESSION['role'] ?? '') !== 'ADMIN') {
    header("Location: index.php");
    exit();
}

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function resultRows($result): array { $rows = []; if ($result) { while ($row = $result->fetch_assoc()) { $rows[] = $row; } } return $rows; }

const ADMIN_PAGE_SIZE = 10;

function adminListResult(mysqli $conn, string $sql, array $params): mysqli_result
{
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt->get_result();
}

function adminSearchTerm(string $query): string
{
    return '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

function adminPageCount(int $total): int
{
    return max(1, (int) ceil($total / ADMIN_PAGE_SIZE));
}

function adminListUrl(array $query, string $section, array $changes = []): string
{
    return 'admin.php?' . http_build_query(array_replace($query, $changes)) . '#' . $section;
}

function renderAdminPagination(array $query, string $section, string $pageKey, int $total, string $unit): void
{
    $page = $query[$pageKey];
    $pages = adminPageCount($total);
    $first = $total ? ($page - 1) * ADMIN_PAGE_SIZE + 1 : 0;
    $last = min($page * ADMIN_PAGE_SIZE, $total);
    ?>
    <nav class="list-pagination" aria-label="<?= e(ucfirst($unit)) ?> pagination">
        <span>Showing <?= $first ?>–<?= $last ?> of <?= $total ?> <?= e($unit) ?></span>
        <?php if ($pages > 1): ?>
            <div class="list-page-links">
                <?php if ($page > 1): ?><a href="<?= e(adminListUrl($query, $section, [$pageKey => $page - 1])) ?>" rel="prev">Previous</a><?php endif; ?>
                <span>Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?><a href="<?= e(adminListUrl($query, $section, [$pageKey => $page + 1])) ?>" rel="next">Next</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </nav>
    <?php
}

$listQuery = [
    'request_tab' => is_string($_GET['request_tab'] ?? null) ? $_GET['request_tab'] : 'queue',
    'request_q' => is_string($_GET['request_q'] ?? null) ? trim($_GET['request_q']) : '',
    'request_page' => filter_var($_GET['request_page'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1,
    'user_q' => is_string($_GET['user_q'] ?? null) ? trim($_GET['user_q']) : '',
    'user_page' => filter_var($_GET['user_page'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1,
    'pet_q' => is_string($_GET['pet_q'] ?? null) ? trim($_GET['pet_q']) : '',
    'pet_page' => filter_var($_GET['pet_page'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1,
];

function logAdminActivity(mysqli $conn, string $action, string $details = ''): void
{
    $adminEmail = $_SESSION['email'] ?? 'unknown';
    $stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_email, action, details) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $adminEmail, $action, $details);
    $stmt->execute();
}

function deleteUploadedPetImage(?string $imageUrl): void
{
    if (!$imageUrl || !str_starts_with($imageUrl, 'uploads/pets/')) {
        return;
    }
    $path = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imageUrl);
    if (is_file($path)) {
        unlink($path);
    }
}
function uploadPetImage(array $file, string $fallback): string
{
    if (empty($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return $fallback;
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = mime_content_type($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        return $fallback;
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pets';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $filename = 'pet_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;
    if (move_uploaded_file($file['tmp_name'], $target)) {
        return 'uploads/pets/' . $filename;
    }

    return $fallback;
}

if (isset($_GET['download_id_proof'])) {
    $applicationId = filter_var($_GET['download_id_proof'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($applicationId === false) {
        http_response_code(400);
        exit('Invalid application.');
    }
    $stmt = $conn->prepare("SELECT content_type, document FROM adoption_id_proofs WHERE application_id = ?");
    $stmt->bind_param("i", $applicationId);
    $stmt->execute();
    $proof = $stmt->get_result()->fetch_assoc();
    if (!$proof) {
        http_response_code(404);
        exit('No ID was uploaded for this application.');
    }
    $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][$proof['content_type']] ?? 'bin';
    logAdminActivity($conn, 'Downloaded ID proof', "Application ID {$applicationId}");
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="application-' . $applicationId . '-id.' . $extension . '"');
    echo $proof['document'];
    exit();
}

if (isset($_GET['export']) && $_GET['export'] === 'applications') {
    logAdminActivity($conn, 'Exported adoption applications', 'Downloaded CSV report.');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=petpoint_adoption_applications.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Pet', 'Type', 'Breed', 'Applicant', 'Email', 'Phone', 'Address', 'Home Type', 'Has Pets', 'Age', 'Housing Status', 'Landlord Permission', 'Household Details', 'Pet Experience', 'Care Plan', 'Terms Accepted', 'Privacy Consent', 'Status', 'Admin Notes', 'Applied At']);
    $exportRows = $conn->query("SELECT aa.*, p.name AS pet_name, p.type, p.breed FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id ORDER BY aa.created_at DESC");
    while ($row = $exportRows->fetch_assoc()) {
        fputcsv($output, [$row['id'], $row['pet_name'], $row['type'], $row['breed'], $row['user_name'], $row['user_email'], $row['phone'], $row['address'], $row['home_type'], $row['has_pets'], $row['applicant_age'], $row['housing_status'], $row['landlord_permission'], $row['household_details'], $row['pet_experience'], $row['care_plan'], $row['terms_accepted'] ? 'Yes' : 'No', $row['privacy_consent'] ? 'Yes' : 'No', $row['status'], $row['admin_notes'], $row['created_at']]);
    }
    fclose($output);
    exit();
}
$statusOptions = ['Pending', 'Under Review', 'Approved', 'Rejected', 'Completed'];
$_SESSION['decision_csrf'] ??= bin2hex(random_bytes(32));
$petStatusOptions = ['Available', 'Pending', 'Adopted'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_pet'])) {
        $id = (int) ($_POST['pet_id'] ?? 0);
        $name = trim($_POST['name']);
        $type = trim($_POST['type']);
        $breed = trim($_POST['breed']);
        $gender = trim($_POST['gender']);
        $age = trim($_POST['age']);
        $size = trim($_POST['size']);
        $status = trim($_POST['status']);
        if (!in_array($status, $petStatusOptions, true)) {
            $status = 'Available';
        }
        $health = trim($_POST['health']);
        $backstory = trim($_POST['backstory']);
        $condition = trim($_POST['pet_condition']);
        $temperament = trim($_POST['temperament'] ?? '');
        $compatibility = trim($_POST['compatibility'] ?? '');
        $spayedNeutered = trim($_POST['spayed_neutered'] ?? 'Unknown');
        $specialNeeds = trim($_POST['special_needs'] ?? '');
        $intakeDate = trim($_POST['intake_date'] ?? '');
        $vaccinated = match ($_POST['vaccinated'] ?? '') {
            '1' => 1,
            '0' => 0,
            default => null,
        };
        $imageUrl = uploadPetImage($_FILES['pet_image'] ?? [], '');

        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE pets SET name=?, type=?, breed=?, gender=?, age=?, size=?, image_url=COALESCE(NULLIF(?, ''), image_url),
                status=CASE
                    WHEN EXISTS (SELECT 1 FROM adoption_applications aa WHERE aa.pet_id = pets.id AND aa.status = 'Completed') THEN 'Adopted'
                    WHEN EXISTS (SELECT 1 FROM adoption_applications aa WHERE aa.pet_id = pets.id AND aa.status = 'Approved') THEN 'Reserved'
                    ELSE ? END,
                health=?, backstory=?, pet_condition=?, temperament=?, compatibility=?, spayed_neutered=?, special_needs=?, intake_date=?, vaccinated=? WHERE id=?");
            $stmt->bind_param("ssssssssssssssssii", $name, $type, $breed, $gender, $age, $size, $imageUrl, $status, $health, $backstory, $condition, $temperament, $compatibility, $spayedNeutered, $specialNeeds, $intakeDate, $vaccinated, $id);
            $stmt->execute();
            logAdminActivity($conn, 'Updated pet', "Pet ID {$id}: {$name}");
        } else {
            $stmt = $conn->prepare("INSERT INTO pets (name, type, breed, gender, age, size, image_url, status, health, backstory, pet_condition, temperament, compatibility, spayed_neutered, special_needs, intake_date, vaccinated) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssssssssssi", $name, $type, $breed, $gender, $age, $size, $imageUrl, $status, $health, $backstory, $condition, $temperament, $compatibility, $spayedNeutered, $specialNeeds, $intakeDate, $vaccinated);
            $stmt->execute();
            logAdminActivity($conn, 'Added pet', "Pet: {$name}");
        }
    }

    if (isset($_POST['delete_pet'])) {
        $id = (int) $_POST['pet_id'];
        $petImageStmt = $conn->prepare("SELECT name, image_url FROM pets WHERE id = ? LIMIT 1");
        $petImageStmt->bind_param("i", $id);
        $petImageStmt->execute();
        $petToDelete = $petImageStmt->get_result()->fetch_assoc();
        $stmt = $conn->prepare("DELETE FROM pets WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        if ($petToDelete) {
            deleteUploadedPetImage($petToDelete['image_url']);
            logAdminActivity($conn, 'Deleted pet', "Pet ID {$id}: {$petToDelete['name']}");
        }
    }

    if (isset($_POST['save_decisions'])) {
        $csrf = $_POST['decision_csrf'] ?? '';
        if (!is_string($csrf) || !hash_equals($_SESSION['decision_csrf'], $csrf)) {
            http_response_code(403);
            exit('Invalid request. Reload the adoption requests page and try again.');
        }
        $payload = $_POST['decisions'] ?? '';
        $decisions = is_string($payload) ? json_decode($payload, true) : null;
        $flash = 'Invalid decisions. No changes were saved.';
        $valid = is_array($decisions);
        foreach ($valid ? $decisions : [] as $id => $decision) {
            if (!is_int($id) || $id < 1 || !is_array($decision)
                || !in_array($decision['status'] ?? null, $statusOptions, true)
                || !is_string($decision['notes'] ?? null)) {
                $valid = false;
                break;
            }
        }

        if ($valid) {
            ksort($decisions, SORT_NUMERIC);
            $changed = [];
            $affectedPets = [];
            $newCompletions = [];
            $autoRejected = 0;
            try {
                $conn->begin_transaction();
                if ($decisions) {
                    // Take the same pet locks used by the adoption form before updating requests.
                    $placeholders = implode(',', array_fill(0, count($decisions), '?'));
                    $lockPets = $conn->prepare("SELECT id FROM pets WHERE id IN
                        (SELECT pet_id FROM adoption_applications WHERE id IN ({$placeholders})) ORDER BY id FOR UPDATE");
                    $lockPets->execute(array_keys($decisions));
                    $lockPets->get_result()->free();
                }
                $lookup = $conn->prepare("SELECT aa.status, aa.admin_notes, aa.user_email, aa.user_name, aa.pet_id, p.name AS pet_name FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id WHERE aa.id = ? FOR UPDATE");
                $update = $conn->prepare("UPDATE adoption_applications SET status = ?, admin_notes = ? WHERE id = ?");
                $history = $conn->prepare("INSERT INTO application_status_history (application_id, status, notes, changed_by) VALUES (?, ?, ?, ?)");
                $changedBy = $_SESSION['email'];
                foreach ($decisions as $id => $decision) {
                    $status = $decision['status'];
                    $notes = trim($decision['notes']);
                    $lookup->bind_param("i", $id);
                    $lookup->execute();
                    $application = $lookup->get_result()->fetch_assoc();
                    if (!$application) {
                        throw new RuntimeException('Application no longer exists.');
                    }
                    if ($status === $application['status'] && $notes === ($application['admin_notes'] ?? '')) {
                        continue;
                    }
                    if ($application['status'] === 'Completed') {
                        throw new DomainException("Completed application #{$id} is read-only. No decisions were saved.");
                    }
                    if ($status === 'Completed' && $application['status'] !== 'Approved') {
                        throw new DomainException("Approve application #{$id} before marking it completed. No decisions were saved.");
                    }
                    $update->bind_param("ssi", $status, $notes, $id);
                    $update->execute();
                    $history->bind_param("isss", $id, $status, $notes, $changedBy);
                    $history->execute();
                    logAdminActivity($conn, 'Updated application decision', "Application ID {$id}: {$status}");
                    $changed[$id] = [$application, $status, $notes, false];
                    if ($status !== $application['status']) {
                        $affectedPets[$application['pet_id']] = true;
                        if ($status === 'Completed') {
                            $newCompletions[$application['pet_id']] = $application['pet_name'];
                        }
                    }
                }

                $petDecision = $conn->prepare("SELECT id, status, user_email, user_name FROM adoption_applications WHERE pet_id = ? FOR UPDATE");
                $updatePet = $conn->prepare("UPDATE pets SET status = ? WHERE id = ?");
                $reject = $conn->prepare("UPDATE adoption_applications SET status = 'Rejected' WHERE id = ?");
                $rejectedStatus = 'Rejected';
                $rejectionReason = 'This pet was adopted and its waitlist was closed.';
                foreach (array_keys($affectedPets) as $petId) {
                    $petDecision->bind_param("i", $petId);
                    $petDecision->execute();
                    $applicationsForPet = $petDecision->get_result()->fetch_all(MYSQLI_ASSOC);
                    $statuses = array_count_values(array_column($applicationsForPet, 'status'));
                    $chosen = ($statuses['Approved'] ?? 0) + ($statuses['Completed'] ?? 0);
                    $queued = ($statuses['Pending'] ?? 0) + ($statuses['Under Review'] ?? 0);
                    if ($chosen > 1) {
                        throw new DomainException("Only one applicant can be selected per pet (pet #{$petId}). No decisions were saved.");
                    }
                    if ($chosen === 1 && ($statuses['Completed'] ?? 0) === 1 && isset($newCompletions[$petId])) {
                        foreach ($applicationsForPet as $other) {
                            if (!in_array($other['status'], ['Pending', 'Under Review'], true)) {
                                continue;
                            }
                            $otherId = (int) $other['id'];
                            $reject->bind_param("i", $otherId);
                            $reject->execute();
                            $history->bind_param("isss", $otherId, $rejectedStatus, $rejectionReason, $changedBy);
                            $history->execute();
                            logAdminActivity($conn, 'Closed queued application', "Application ID {$otherId}: Rejected");
                            $other['pet_name'] = $newCompletions[$petId];
                            $changed[$otherId] = [$other, $rejectedStatus, '', true];
                            $autoRejected++;
                        }
                    }
                    $petStatus = ($statuses['Completed'] ?? 0) > 0 ? 'Adopted'
                        : (($statuses['Approved'] ?? 0) > 0 ? 'Reserved' : ($queued ? 'Pending' : 'Available'));
                    $updatePet->bind_param("si", $petStatus, $petId);
                    $updatePet->execute();
                }
                $conn->commit();
                $flash = $changed ? count($changed) . ' decision(s) saved.' : 'No decisions changed.';
                if ($autoRejected) {
                    $flash .= " {$autoRejected} queued application(s) automatically rejected.";
                }
            } catch (DomainException $exception) {
                $conn->rollback();
                $changed = [];
                $flash = $exception->getMessage();
            } catch (RuntimeException $exception) {
                $conn->rollback();
                $changed = [];
                error_log('[PetPoint admin] Adoption decision batch rolled back: ' . get_class($exception));
                $flash = 'No decisions were saved. Reload the page and try again.';
            }

            $failedEmails = 0;
            foreach ($changed as [$application, $status, $notes, $automatic]) {
                $message = $automatic
                    ? "Thank you for applying to adopt {$application['pet_name']}. This pet has been adopted, so your waitlisted application has been closed."
                    : "Your adoption application for {$application['pet_name']} is now {$status}."
                        . ($notes !== '' ? "\n\nAdmin note: {$notes}" : '');
                if ($status === 'Approved') {
                    $message .= "\n\n{$application['pet_name']} is reserved for you. Contact PetPoint to arrange the handover.";
                }
                try {
                    $saved = sendPetPointMail($application['user_email'], "PetPoint Adoption Application {$status}",
                        "Hello {$application['user_name']},\n\n{$message}\n\nThank you,\nPetPoint");
                } catch (Throwable $exception) {
                    error_log('[PetPoint admin] Application notification failed: ' . get_class($exception));
                    $saved = false;
                }
                if (!$saved) {
                    $failedEmails++;
                }
            }
            if ($failedEmails > 0) {
                $flash .= " {$failedEmails} notification(s) could not be sent.";
            }
        }
        $_SESSION['decision_flash'] = $flash;
        header('Location: ' . adminListUrl($listQuery, 'requests'));
        exit();
    }

    if (isset($_POST['update_user'])) {
        $userId = (int) $_POST['user_id'];
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $role = strtoupper(trim($_POST['role']));
        if (!in_array($role, ['USER', 'ADMIN'], true)) { $role = 'USER'; }
        $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?");
        $stmt->bind_param("sssi", $name, $email, $role, $userId);
        $stmt->execute();
        logAdminActivity($conn, 'Updated user', "User ID {$userId}: {$email} role {$role}");
    }

    if (isset($_POST['delete_user'])) {
        $userId = (int) $_POST['user_id'];
        $currentEmail = $_SESSION['email'];
        $userLookup = $conn->prepare("SELECT email FROM users WHERE id = ? AND email <> ? LIMIT 1");
        $userLookup->bind_param("is", $userId, $currentEmail);
        $userLookup->execute();
        $userToDelete = $userLookup->get_result()->fetch_assoc();
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND email <> ?");
        $stmt->bind_param("is", $userId, $currentEmail);
        $stmt->execute();
        if ($userToDelete && $stmt->affected_rows > 0) {
            logAdminActivity($conn, 'Deleted user', "User ID {$userId}: {$userToDelete['email']}");
        }
    }

    $returnSection = isset($_POST['update_user']) || isset($_POST['delete_user']) ? 'users' : 'pets';
    header('Location: ' . adminListUrl($listQuery, $returnSection));
    exit();
}

$editPet = null;
$decisionFlash = $_SESSION['decision_flash'] ?? '';
unset($_SESSION['decision_flash']);
if (isset($_GET['edit_pet'])) {
    $id = (int) $_GET['edit_pet'];
    $stmt = $conn->prepare("SELECT * FROM pets WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editPet = $stmt->get_result()->fetch_assoc();
}

$pageSize = ADMIN_PAGE_SIZE;
$petWhere = '';
$petParams = [];
if ($listQuery['pet_q'] !== '') {
    $term = adminSearchTerm($listQuery['pet_q']);
    $petWhere = " WHERE (name LIKE ? ESCAPE '!' OR type LIKE ? ESCAPE '!' OR breed LIKE ? ESCAPE '!')";
    $petParams = [$term, $term, $term];
}
$petTotal = (int) adminListResult($conn, "SELECT COUNT(*) FROM pets{$petWhere}", $petParams)->fetch_row()[0];
$petPage = min($listQuery['pet_page'], adminPageCount($petTotal));
$listQuery['pet_page'] = $petPage;
$petOffset = ($petPage - 1) * $pageSize;
$pets = adminListResult($conn, "SELECT * FROM pets{$petWhere}
    ORDER BY created_at DESC, id DESC LIMIT {$pageSize} OFFSET {$petOffset}", $petParams);
$requestTabs = ['queue' => 'Queues & Waitlists', 'Approved' => 'Approved', 'Completed' => 'Completed', 'Rejected' => 'Rejected'];
$requestTab = array_key_exists($listQuery['request_tab'], $requestTabs) ? $listQuery['request_tab'] : 'queue';
$listQuery['request_tab'] = $requestTab;
$inQueue = $requestTab === 'queue';
$requestWhere = $inQueue ? "aa.status IN ('Pending', 'Under Review')" : "aa.status = ?";
$requestParams = $inQueue ? [] : [$requestTab];
$requestFilter = $requestWhere;
if ($listQuery['request_q'] !== '') {
    $term = adminSearchTerm($listQuery['request_q']);
    $requestFilter .= " AND (p.name LIKE ? ESCAPE '!' OR aa.user_name LIKE ? ESCAPE '!')";
    array_push($requestParams, $term, $term);
}
$queuePetTotal = (int) $conn->query("SELECT COUNT(DISTINCT pet_id) FROM adoption_applications WHERE status IN ('Pending', 'Under Review')")->fetch_row()[0];
$countExpression = $inQueue ? 'COUNT(DISTINCT aa.pet_id)' : 'COUNT(*)';
$requestTotal = (int) adminListResult($conn, "SELECT {$countExpression} FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id WHERE {$requestFilter}", $requestParams)->fetch_row()[0];
$requestPage = min($listQuery['request_page'], adminPageCount($requestTotal));
$listQuery['request_page'] = $requestPage;
$requestOffset = ($requestPage - 1) * ADMIN_PAGE_SIZE;
$applicationSelect = "SELECT aa.*, p.name AS pet_name, p.type, p.breed, p.status AS pet_status,
    EXISTS (SELECT 1 FROM adoption_id_proofs proof WHERE proof.application_id = aa.id) AS has_id_proof,
    (SELECT COUNT(*)
     FROM adoption_applications prior
     WHERE LOWER(TRIM(prior.user_email)) = LOWER(TRIM(aa.user_email))
       AND prior.id <> aa.id
       AND prior.status = 'Completed') AS previous_adoption_count,
    (SELECT GROUP_CONCAT(CONCAT(prior_pet.name, ' - ', prior.status, ' - ', DATE_FORMAT(prior.created_at, '%Y-%m-%d')) ORDER BY prior.created_at DESC SEPARATOR '||')
     FROM adoption_applications prior
     JOIN pets prior_pet ON prior_pet.id = prior.pet_id
     WHERE LOWER(TRIM(prior.user_email)) = LOWER(TRIM(aa.user_email))
       AND prior.id <> aa.id
       AND prior.status = 'Completed') AS previous_adoption_history
    FROM adoption_applications aa
    JOIN pets p ON p.id = aa.pet_id";
$requestBatches = [];
if ($inQueue) {
    $petIds = array_column(resultRows(adminListResult($conn,
        "SELECT DISTINCT p.id, p.name FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id
        WHERE {$requestFilter} ORDER BY p.name, p.id LIMIT {$pageSize} OFFSET {$requestOffset}", $requestParams)), 'id');
    if ($petIds) {
        $placeholders = implode(',', array_fill(0, count($petIds), '?'));
        $queueRows = adminListResult($conn, "{$applicationSelect} WHERE {$requestWhere} AND p.id IN ({$placeholders})
            ORDER BY p.name, p.id, aa.created_at, aa.id", $petIds);
        while ($application = $queueRows->fetch_assoc()) {
            $requestBatches[(int) $application['pet_id']][] = $application;
        }
    }
} else {
    $requestRows = resultRows(adminListResult($conn, "{$applicationSelect} WHERE {$requestFilter}
        ORDER BY aa.created_at DESC, aa.id DESC LIMIT {$pageSize} OFFSET {$requestOffset}", $requestParams));
    if ($requestRows) {
        $requestBatches[] = $requestRows;
    }
}

$userWhere = '';
$userParams = [];
if ($listQuery['user_q'] !== '') {
    $term = adminSearchTerm($listQuery['user_q']);
    $userWhere = " WHERE (name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
    $userParams = [$term, $term];
}
$userTotal = (int) adminListResult($conn, "SELECT COUNT(*) FROM users{$userWhere}", $userParams)->fetch_row()[0];
$userPage = min($listQuery['user_page'], adminPageCount($userTotal));
$listQuery['user_page'] = $userPage;
$userOffset = ($userPage - 1) * ADMIN_PAGE_SIZE;
$users = adminListResult($conn, "SELECT id, name, email, role, phone, created_at FROM users{$userWhere}
    ORDER BY created_at DESC, id DESC LIMIT {$pageSize} OFFSET {$userOffset}", $userParams);
$activityRows = resultRows($conn->query("SELECT * FROM admin_activity_log ORDER BY created_at DESC LIMIT 25"));

$totalPets = (int) ($conn->query("SELECT COUNT(*) AS total FROM pets")->fetch_assoc()['total'] ?? 0);
$availablePets = (int) ($conn->query("SELECT COUNT(*) AS total FROM pets WHERE status = 'Available'")->fetch_assoc()['total'] ?? 0);
$unavailablePets = (int) ($conn->query("SELECT COUNT(*) AS total FROM pets WHERE status <> 'Available'")->fetch_assoc()['total'] ?? 0);
$applicationCounts = array_map('intval', array_column(
    resultRows($conn->query("SELECT status, COUNT(*) AS total FROM adoption_applications GROUP BY status")),
    'total', 'status'
));
$totalApplications = array_sum($applicationCounts);
$pendingAdoptions = $applicationCounts['Pending'] ?? 0;
$approvedAdoptions = $applicationCounts['Approved'] ?? 0;
$rejectedAdoptions = $applicationCounts['Rejected'] ?? 0;
$outcomeCounts = array_map(static fn ($status) => $applicationCounts[$status] ?? 0, $statusOptions);
$outcomeSummary = implode(', ', array_map(
    static fn ($status, $count) => "{$status}: {$count}", $statusOptions, $outcomeCounts
));
$totalUsers = (int) ($conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'] ?? 0);

$statusRows = resultRows($conn->query("SELECT status AS label, COUNT(*) AS total FROM pets GROUP BY status ORDER BY total DESC"));
$genderRows = resultRows($conn->query("SELECT gender AS label, COUNT(*) AS total FROM pets GROUP BY gender ORDER BY total DESC"));
$typeRows = resultRows($conn->query("SELECT type AS label, COUNT(*) AS total FROM pets GROUP BY type ORDER BY total DESC"));
$monthlyRows = resultRows($conn->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total FROM adoption_applications GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label DESC LIMIT 6"));
$mostAdoptedRows = resultRows($conn->query("SELECT p.name, p.type, p.breed, p.gender, COUNT(aa.id) AS total FROM pets p LEFT JOIN adoption_applications aa ON aa.pet_id = p.id AND aa.status = 'Completed' GROUP BY p.id, p.name, p.type, p.breed, p.gender ORDER BY total DESC, p.name ASC LIMIT 5"));
$chartStatusLabels = array_column($statusRows, 'label');
$chartStatusValues = array_map('intval', array_column($statusRows, 'total'));
$chartTypeLabels = array_column($typeRows, 'label');
$chartTypeValues = array_map('intval', array_column($typeRows, 'total'));
$chartMonthlyRows = array_reverse($monthlyRows);
$chartMonthlyLabels = array_column($chartMonthlyRows, 'label');
$chartMonthlyValues = array_map('intval', array_column($chartMonthlyRows, 'total'));
$maxMonthly = 1;
foreach ($monthlyRows as $row) { $maxMonthly = max($maxMonthly, (int) $row['total']); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | Admin Dashboard</title>
    <link rel="stylesheet" href="admin.css?v=<?= filemtime(__DIR__ . '/admin.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
</head>
<body>
<div class="admin-wrapper">
    <nav class="sidebar">
        <div class="sidebar-logo"><span><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint Admin</span></div>
        <ul>
            <li><a href="#dashboard" class="active"><span class="nav-paw" aria-hidden="true">🐾</span>Dashboard</a></li>
            <li><a href="#analysis"><span class="nav-paw" aria-hidden="true">🐾</span>Data Analytics</a></li>
            <li><a href="#pet-form"><span class="nav-paw" aria-hidden="true">🐾</span>Pet Form</a></li>
            <li><a href="#pets"><span class="nav-paw" aria-hidden="true">🐾</span>Manage Pets</a></li>
            <li><a href="#requests"><span class="nav-paw" aria-hidden="true">🐾</span>Adoption Requests</a></li>
            <li><a href="#users"><span class="nav-paw" aria-hidden="true">🐾</span>Users</a></li>
            <li><a href="profile.php"><span class="nav-paw" aria-hidden="true">🐾</span>My Profile</a></li>
            <li><a href="adopt.php"><span class="nav-paw" aria-hidden="true">🐾</span>User Page</a></li>
        </ul>
        <div class="sidebar-footer"><a href="logout.php"><span class="nav-paw" aria-hidden="true">🐾</span>Sign Out</a></div>
    </nav>

    <main class="content" id="dashboard">
        <header class="content-header"><div><h1>Welcome back, Admin!</h1><p>Manage listings, adoption requests, users, and reports.</p></div><div class="content-actions"><a href="profile.php" class="admin-profile-shortcut" title="My Profile"><?= e(strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1))) ?></a><a class="btn-add" href="#pet-form">+ Add New Pet</a></div></header>
        <div class="stats-container">
            <div class="stat-card"><h3><?= $totalPets ?></h3><p>Total Pets</p></div><div class="stat-card"><h3><?= $availablePets ?></h3><p>Available Pets</p></div><div class="stat-card"><h3><?= $unavailablePets ?></h3><p>Not Available</p></div><div class="stat-card"><h3><?= $totalApplications ?></h3><p>Total Applications</p></div><div class="stat-card"><h3><?= $pendingAdoptions ?></h3><p>Pending</p></div><div class="stat-card"><h3><?= $approvedAdoptions ?></h3><p>Approved</p></div><div class="stat-card"><h3><?= $rejectedAdoptions ?></h3><p>Rejected</p></div><div class="stat-card"><h3><?= $totalUsers ?></h3><p>Users</p></div>
        </div>

        <section class="analysis-section" id="analysis">
            <p><a class="btn-add" href="admin.php?export=applications">Download Applications</a></p>
            <h2>Data Analytics</h2>
            <div class="analysis-grid">
                <div class="analysis-card"><h3>Pet Availability</h3><?php foreach ($statusRows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div>
                <div class="analysis-card"><h3>Gender Count</h3><?php foreach ($genderRows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div>
                <div class="analysis-card"><h3>Pet Type Count</h3><?php foreach ($typeRows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div>
                <div class="analysis-card chart-card"><h3>Pet Availability</h3><canvas id="availabilityChart" aria-label="Pet availability chart"></canvas></div>
                <div class="analysis-card chart-card"><h3>Pets by Type</h3><canvas id="petTypeChart" aria-label="Pets by type bar graph"></canvas></div>
                <div class="analysis-card chart-card"><h3>Application Outcomes</h3><canvas id="applicationOutcomesChart" role="img" aria-label="<?= e($outcomeSummary) ?>"><?= e($outcomeSummary) ?></canvas></div>
                <div class="analysis-card chart-card wide-analysis"><h3>Monthly Applications</h3><canvas id="monthlyApplicationsChart" aria-label="Monthly adoption applications line graph"></canvas></div>
                <div class="analysis-card wide-analysis"><h3>Most Adopted Pets</h3><div class="admin-table-scroll adoption-summary" tabindex="0" role="region" aria-label="Most adopted pets"><table class="mini-table"><thead><tr><th>Pet</th><th>Type</th><th>Gender</th><th>Completed</th></tr></thead><tbody><?php foreach ($mostAdoptedRows as $row): ?><tr><td><strong><?= e($row['name']) ?></strong><br><?= e($row['breed']) ?></td><td><?= e($row['type']) ?></td><td><?= e($row['gender']) ?></td><td><?= (int) $row['total'] ?></td></tr><?php endforeach; ?></tbody></table></div></div>
            </div>
        </section>

        <section class="form-container" id="pet-form">
            <h2><?= $editPet ? 'Edit Pet' : 'Add New Pet' ?></h2>
            <form method="post" class="pet-form" enctype="multipart/form-data" action="<?= e(adminListUrl($listQuery, 'pets')) ?>">
                <input type="hidden" name="pet_id" value="<?= (int) ($editPet['id'] ?? 0) ?>">
                <fieldset class="pet-form-section">
                    <legend>Pet profile</legend>
                    <div class="pet-form-fields">
                        <label>Name<input type="text" name="name" value="<?= e($editPet['name'] ?? '') ?>" required></label>
                        <label>Type<select name="type" required><?php foreach (['Dog','Cat','Rabbit','Bird','Fish','Reptile','Other'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['type'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label>
                        <label>Breed<input type="text" name="breed" value="<?= e($editPet['breed'] ?? '') ?>" required></label>
                        <label>Gender<select name="gender" required><?php foreach (['Male','Female','Unknown'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['gender'] ?? 'Unknown') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label>
                        <label>Age<input type="text" name="age" value="<?= e($editPet['age'] ?? '') ?>" required></label>
                        <label>Size<select name="size" required><?php foreach (['Unknown','Small','Medium','Large'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['size'] ?? 'Unknown') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label>
                        <?php if (($editPet['status'] ?? '') === 'Reserved'): ?>
                            <label>Status<input value="Reserved" readonly><input type="hidden" name="status" value="Pending"></label>
                        <?php else: ?>
                            <label>Status<select name="status" required><?php foreach ($petStatusOptions as $option): ?><option value="<?= $option ?>" <?= ($editPet['status'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label>
                        <?php endif; ?>
                        <label>Intake/Rescue Date<input type="date" name="intake_date" value="<?= e($editPet['intake_date'] ?? '') ?>"></label>
                    </div>
                </fieldset>
                <fieldset class="pet-form-section">
                    <legend>Pet photo</legend>
                    <div class="pet-form-photo">
                        <?php if (!empty($editPet['image_url'])): ?>
                            <img src="<?= e($editPet['image_url']) ?>" alt="Current photo of <?= e($editPet['name']) ?>">
                        <?php endif; ?>
                        <label class="wide">Upload Pet Photo<input type="file" name="pet_image" accept="image/*"></label>
                    </div>
                </fieldset>
                <fieldset class="pet-form-section">
                    <legend>Health and care</legend>
                    <div class="pet-form-fields">
                        <label>Vaccination<select name="vaccinated">
                            <option value="" <?= ($editPet['vaccinated'] ?? null) === null ? 'selected' : '' ?>>Unknown</option>
                            <option value="1" <?= (string) ($editPet['vaccinated'] ?? '') === '1' ? 'selected' : '' ?>>Yes</option>
                            <option value="0" <?= (string) ($editPet['vaccinated'] ?? '') === '0' ? 'selected' : '' ?>>No</option>
                        </select></label>
                        <label>Spayed/Neutered<select name="spayed_neutered" required><?php foreach (['Yes','No','Unknown'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['spayed_neutered'] ?? 'Unknown') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label>
                        <label class="wide">Health<textarea name="health" required><?= e($editPet['health'] ?? '') ?></textarea></label>
                        <label class="wide">Condition<textarea name="pet_condition" required><?= e($editPet['pet_condition'] ?? '') ?></textarea></label>
                        <label class="wide">Special Needs<textarea name="special_needs" placeholder="Write None if no special medical or care needs."><?= e($editPet['special_needs'] ?? '') ?></textarea></label>
                    </div>
                </fieldset>
                <fieldset class="pet-form-section">
                    <legend>Behavior and background</legend>
                    <div class="pet-form-fields">
                        <label class="wide">Temperament<textarea name="temperament" placeholder="Example: Friendly, playful, shy around strangers."><?= e($editPet['temperament'] ?? '') ?></textarea></label>
                        <label class="wide">Compatibility<textarea name="compatibility" placeholder="Example: Good with children and dogs; not recommended with cats."><?= e($editPet['compatibility'] ?? '') ?></textarea></label>
                        <label class="wide">Back Story<textarea name="backstory" required><?= e($editPet['backstory'] ?? '') ?></textarea></label>
                    </div>
                </fieldset>
                <div class="form-actions">
                    <button class="btn-add" type="submit" name="save_pet"><?= $editPet ? 'Update Pet' : 'Add Pet' ?></button>
                    <?php if ($editPet): ?><a class="btn-cancel" href="<?= e(adminListUrl($listQuery, 'pets')) ?>">Cancel</a><?php endif; ?>
                </div>
            </form>
        </section>

        <section class="table-container" id="pets">
            <h2>Pet Listings</h2>
            <form method="get" action="admin.php#pets" class="admin-list-search" role="search" aria-label="Search pet listings">
                <?php foreach (array_diff_key($listQuery, ['pet_q' => true, 'pet_page' => true]) as $key => $value): ?>
                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $value) ?>">
                <?php endforeach; ?>
                <label for="pet-search">Search pets</label>
                <div class="list-search-controls">
                    <input type="search" id="pet-search" name="pet_q" placeholder="Name, type, or breed" value="<?= e($listQuery['pet_q']) ?>">
                    <button type="submit" class="btn-add">Search</button>
                    <?php if ($listQuery['pet_q'] !== ''): ?><a href="<?= e(adminListUrl($listQuery, 'pets', ['pet_q' => '', 'pet_page' => 1])) ?>">Clear search</a><?php endif; ?>
                </div>
            </form>
            <?php if ($pets->num_rows): ?>
                <div class="admin-table-scroll pet-listings" tabindex="0" role="region" aria-label="Pet listings"><table><thead><tr><th>Photo</th><th>Name</th><th>Type</th><th>Breed</th><th>Gender</th><th>Size</th><th>Status</th><th>Vaccinated</th><th>Actions</th></tr></thead><tbody><?php while ($pet = $pets->fetch_assoc()): ?><tr><td><img src="<?= e($pet['image_url']) ?>" class="img-thumb" alt="<?= e($pet['name']) ?>"></td><td><strong><?= e($pet['name']) ?></strong></td><td><?= e($pet['type']) ?></td><td><?= e($pet['breed']) ?></td><td><?= e($pet['gender']) ?></td><td><?= e($pet['size']) ?></td><td><span class="badge <?= strtolower(e($pet['status'])) ?>"><?= e($pet['status']) ?></span></td><td><?= petVaccinationLabel($pet['vaccinated']) ?></td><td class="table-actions"><a class="btn-edit" href="<?= e(adminListUrl($listQuery, 'pet-form', ['edit_pet' => (int) $pet['id']])) ?>">Edit</a><form method="post" action="<?= e(adminListUrl($listQuery, 'pets')) ?>" onsubmit="return confirm('Delete this pet?');"><input type="hidden" name="pet_id" value="<?= (int) $pet['id'] ?>"><button class="btn-delete" type="submit" name="delete_pet">Delete</button></form></td></tr><?php endwhile; ?></tbody></table></div>
            <?php else: ?>
                <p class="application-group-empty"><?= $listQuery['pet_q'] === '' ? 'No pets have been added yet.' : 'No pets match your search.' ?></p>
            <?php endif; ?>
            <?php renderAdminPagination($listQuery, 'pets', 'pet_page', $petTotal, 'pets'); ?>
        </section>

        <section class="table-container" id="requests">
            <div class="request-toolbar">
                <h2>Adoption Requests</h2>
                <form method="post" id="bulk-decisions" action="<?= e(adminListUrl($listQuery, 'requests')) ?>">
                    <input type="hidden" name="decision_csrf" value="<?= e($_SESSION['decision_csrf']) ?>">
                    <input type="hidden" name="decisions" value="{}">
                    <input type="hidden" name="save_decisions" value="1">
                    <span id="pending-decisions" role="status"></span>
                    <button class="btn-add" type="submit" disabled>Save decisions</button>
                </form>
            </div>
            <?php if ($decisionFlash !== ''): ?><p class="decision-feedback" role="status"><?= e($decisionFlash) ?></p><?php endif; ?>
            <nav class="request-tabs" aria-label="Application status">
                <?php foreach ($requestTabs as $value => $label): ?>
                    <a href="<?= e(adminListUrl($listQuery, 'requests', ['request_tab' => $value, 'request_page' => 1])) ?>" <?= $requestTab === $value ? 'aria-current="page"' : '' ?>>
                        <?= e($label) ?><span class="application-group-count"><?= $value === 'queue' ? $queuePetTotal : ($applicationCounts[$value] ?? 0) ?><?= $value === 'queue' ? ' pets' : '' ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <form method="get" action="admin.php#requests" class="admin-list-search" role="search" aria-label="Search adoption requests">
                <?php foreach (array_diff_key($listQuery, ['request_q' => true, 'request_page' => true]) as $key => $value): ?>
                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $value) ?>">
                <?php endforeach; ?>
                <label for="request-search">Search requests</label>
                <div class="list-search-controls">
                    <input type="search" id="request-search" name="request_q" placeholder="Pet or applicant name" value="<?= e($listQuery['request_q']) ?>">
                    <button type="submit" class="btn-add">Search</button>
                    <?php if ($listQuery['request_q'] !== ''): ?><a href="<?= e(adminListUrl($listQuery, 'requests', ['request_q' => '', 'request_page' => 1])) ?>">Clear search</a><?php endif; ?>
                </div>
            </form>
            <section class="application-group" aria-label="<?= e($requestTabs[$requestTab]) ?>">
                <?php if (!$requestBatches): ?><p class="application-group-empty">No matching requests in this view.</p><?php endif; ?>
                <?php foreach ($requestBatches as $batch): ?>
                    <?php if ($inQueue): ?>
                        <details class="request-queue">
                            <summary class="queue-heading">
                                <strong><?= e($batch[0]['pet_name']) ?></strong>
                                <span><?= count($batch) ?> <?= $batch[0]['pet_status'] === 'Reserved' ? 'on waitlist' : 'in queue' ?></span>
                            </summary>
                            <div class="queue-requests">
                    <?php endif; ?>
                    <?php foreach ($batch as $index => $request): ?>
                        <?php
                        $requestId = (int) $request['id'];
                        $queuePosition = $inQueue ? $index + 1 : null;
                        $badgeClass = strtolower(str_replace(' ', '-', $request['status']));
                        ?>
                        <article class="request-row" aria-labelledby="request-name-<?= $requestId ?>">
                            <div class="request-summary">
                                <div class="request-meta">
                                    <span class="badge <?= e($badgeClass) ?>"><?= e($request['status']) ?></span>
                                    <?php if ($queuePosition !== null): ?><span>Queue #<?= $queuePosition ?></span><?php endif; ?>
                                </div>
                                <h4 id="request-name-<?= $requestId ?>"><?= e($request['user_name']) ?></h4>
                                <p><?= e($request['pet_name']) ?> &middot; <?= e($request['type']) ?> &middot; <?= e($request['breed']) ?></p>
                                <button class="screening-open" type="button" data-screening="screening-<?= $requestId ?>" aria-haspopup="dialog">View details</button>
                            </div>
                            <?php if ($request['status'] !== 'Completed'): ?>
                            <div class="decision-form" data-decision-id="<?= $requestId ?>">
                                <label for="request-status-<?= $requestId ?>">Decision</label>
                                <select id="request-status-<?= $requestId ?>">
                                    <?php foreach ($statusOptions as $option): ?>
                                        <?php if ($option === 'Completed' && $request['status'] !== 'Approved') continue; ?>
                                        <option value="<?= $option ?>" <?= $request['status'] === $option ? 'selected' : '' ?>><?= $option ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label for="request-notes-<?= $requestId ?>">Admin notes</label>
                                <textarea id="request-notes-<?= $requestId ?>" rows="2"><?= e($request['admin_notes'] ?? '') ?></textarea>
                            </div>
                            <?php endif; ?>
                            <dialog id="screening-<?= $requestId ?>" class="screening-dialog" aria-labelledby="screening-title-<?= $requestId ?>">
                                <div class="screening-header">
                                    <div><h3 id="screening-title-<?= $requestId ?>">Application details</h3><p><?= e($request['user_name']) ?> &middot; <?= e($request['pet_name']) ?></p></div>
                                    <form method="dialog"><button type="submit" aria-label="Close application details" autofocus>&times;</button></form>
                                </div>
                                <section class="screening-section">
                                    <h4>Applicant information</h4>
                                    <dl class="screening-answers screening-grid">
                                        <div><dt>Email</dt><dd><?= e($request['user_email'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Mobile number</dt><dd><?= e($request['phone'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Address</dt><dd><?= e($request['address'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Age</dt><dd><?= e((string) ($request['applicant_age'] ?? 'Not provided')) ?></dd></div>
                                        <div><dt>Applied on</dt><dd><?= e($request['created_at'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Proof of identity</dt><dd><?php if ($request['has_id_proof']): ?><a href="admin.php?download_id_proof=<?= $requestId ?>">Download uploaded ID</a><?php else: ?>No ID on file<?php endif; ?></dd></div>
                                    </dl>
                                </section>
                                <section class="screening-section">
                                    <h4>Home and household</h4>
                                    <dl class="screening-answers screening-grid">
                                        <div><dt>Home type</dt><dd><?= e($request['home_type'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Housing status</dt><dd><?= e($request['housing_status'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Landlord permission</dt><dd><?= e($request['landlord_permission'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Other pets</dt><dd><?= e($request['has_pets'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Household</dt><dd><?= e($request['household_details'] ?: 'Not provided') ?></dd></div>
                                    </dl>
                                </section>
                                <section class="screening-section">
                                    <h4>Adoption and care</h4>
                                    <dl class="screening-answers">
                                        <div><dt>Reason for adopting</dt><dd><?= e($request['reason'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Pet experience</dt><dd><?= e($request['pet_experience'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Care plan</dt><dd><?= e($request['care_plan'] ?: 'Not provided') ?></dd></div>
                                        <div><dt>Previous adoptions</dt><dd>
                                            <?= (int) $request['previous_adoption_count'] ?>
                                            <?php if (!empty($request['previous_adoption_history'])): ?>
                                                <ul class="adoption-history">
                                                    <?php foreach (explode('||', $request['previous_adoption_history']) as $historyItem): ?>
                                                        <li><?= e($historyItem) ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </dd></div>
                                        <div><dt>Agreements</dt><dd>Terms: <?= !empty($request['terms_accepted']) ? 'Accepted' : 'Not accepted' ?> &middot; Privacy: <?= !empty($request['privacy_consent']) ? 'Accepted' : 'Not accepted' ?></dd></div>
                                    </dl>
                                </section>
                            </dialog>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($inQueue): ?></div></details><?php endif; ?>
                <?php endforeach; ?>
            </section>
            <?php renderAdminPagination($listQuery, 'requests', 'request_page', $requestTotal, $inQueue ? 'pets' : 'requests'); ?>
        </section>

        <section class="table-container" id="users">
            <h2>User Management</h2>
            <form method="get" action="admin.php#users" class="admin-list-search" role="search" aria-label="Search user accounts">
                <?php foreach (array_diff_key($listQuery, ['user_q' => true, 'user_page' => true]) as $key => $value): ?>
                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $value) ?>">
                <?php endforeach; ?>
                <label for="user-search">Search accounts</label>
                <div class="list-search-controls">
                    <input type="search" id="user-search" name="user_q" placeholder="Name or email" value="<?= e($listQuery['user_q']) ?>">
                    <button type="submit" class="btn-add">Search</button>
                    <?php if ($listQuery['user_q'] !== ''): ?><a href="<?= e(adminListUrl($listQuery, 'users', ['user_q' => '', 'user_page' => 1])) ?>">Clear search</a><?php endif; ?>
                </div>
            </form>
            <?php if ($users->num_rows): ?>
                <div class="admin-table-scroll user-listings" tabindex="0" role="region" aria-label="User management">
                    <table>
                        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Phone</th><th>Registered</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php while ($user = $users->fetch_assoc()): ?>
                                <?php $userFormId = 'user-form-' . (int) $user['id']; ?>
                                <tr>
                                    <td><input form="<?= $userFormId ?>" type="text" name="name" aria-label="Name" value="<?= e($user['name']) ?>" required></td>
                                    <td><input form="<?= $userFormId ?>" type="email" name="email" aria-label="Email" value="<?= e($user['email']) ?>" required></td>
                                    <td><select form="<?= $userFormId ?>" name="role" aria-label="Role">
                                        <option value="USER" <?= strtoupper($user['role']) === 'USER' ? 'selected' : '' ?>>USER</option>
                                        <option value="ADMIN" <?= strtoupper($user['role']) === 'ADMIN' ? 'selected' : '' ?>>ADMIN</option>
                                    </select></td>
                                    <td><?= e($user['phone'] ?? '') ?></td>
                                    <td><?= e($user['created_at']) ?></td>
                                    <td class="table-actions">
                                        <form id="<?= $userFormId ?>" method="post" action="<?= e(adminListUrl($listQuery, 'users')) ?>">
                                            <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                            <button class="btn-edit" type="submit" name="update_user">Save</button>
                                            <button class="btn-delete" type="submit" name="delete_user" formnovalidate onclick="return confirm('Delete this user?');" <?= $user['email'] === $_SESSION['email'] ? 'disabled' : '' ?>>Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="application-group-empty">No accounts match your search.</p>
            <?php endif; ?>
            <?php renderAdminPagination($listQuery, 'users', 'user_page', $userTotal, 'accounts'); ?>
        </section>
    </main>
</div>
<script>
const decisionForm = document.querySelector('#bulk-decisions');
const saveDecisions = decisionForm.querySelector('button');
const pendingDecisions = document.querySelector('#pending-decisions');
const decisionRows = Array.from(document.querySelectorAll('[data-decision-id]'), (row) => {
    const status = row.querySelector('select');
    const notes = row.querySelector('textarea');
    return { id: row.dataset.decisionId, status, notes, initialStatus: status.value, initialNotes: notes.value };
});
const hasEdits = ({ status, notes, initialStatus, initialNotes }) =>
    status.value !== initialStatus || notes.value !== initialNotes;
function warnUnsavedDecisions(event) {
    event.preventDefault();
    event.returnValue = true;
}
function updateSaveDecisions() {
    const count = decisionRows.filter(hasEdits).length;
    if (count) {
        window.addEventListener('beforeunload', warnUnsavedDecisions);
    } else {
        window.removeEventListener('beforeunload', warnUnsavedDecisions);
    }
    saveDecisions.disabled = count === 0;
    pendingDecisions.textContent = count ? `${count} unsaved ${count === 1 ? 'decision' : 'decisions'}` : '';
}
for (const { status, notes } of decisionRows) {
    status.addEventListener('change', updateSaveDecisions);
    notes.addEventListener('input', updateSaveDecisions);
}
decisionForm.addEventListener('submit', (event) => {
    const changes = decisionRows.filter(hasEdits);
    if (!changes.length) {
        event.preventDefault();
        return;
    }
    if (changes.some(({ status, initialStatus }) => status.value === "Completed" && initialStatus !== "Completed")
        && !window.confirm("Completing an adoption closes its waitlist, rejects the remaining applicants, and sends them an email. Save decisions?")) {
        event.preventDefault();
        return;
    }
    decisionForm.elements.decisions.value = JSON.stringify(Object.fromEntries(changes.map(({ id, status, notes }) =>
        [id, { status: status.value, notes: notes.value }])));
    window.removeEventListener('beforeunload', warnUnsavedDecisions);
    saveDecisions.disabled = true;
});
window.addEventListener('pageshow', updateSaveDecisions);
for (const button of document.querySelectorAll('[data-screening]')) {
    button.addEventListener('click', () => document.getElementById(button.dataset.screening).showModal());
}

window.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;

    const statusLabels = <?= json_encode($chartStatusLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const statusValues = <?= json_encode($chartStatusValues) ?>;
    const typeLabels = <?= json_encode($chartTypeLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const typeValues = <?= json_encode($chartTypeValues) ?>;
    const monthlyLabels = <?= json_encode($chartMonthlyLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const monthlyValues = <?= json_encode($chartMonthlyValues) ?>;
    const palette = ['#f3961c', '#3b141c', '#3b82f6', '#16a34a', '#9333ea'];

    new Chart(document.querySelector('#availabilityChart'), {
        type: 'doughnut',
        data: { labels: statusLabels, datasets: [{ data: statusValues, backgroundColor: palette, borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    new Chart(document.querySelector('#petTypeChart'), {
        type: 'bar',
        data: { labels: typeLabels, datasets: [{ label: 'Pets', data: typeValues, backgroundColor: '#f3961c', borderRadius: 6 }] },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }, plugins: { legend: { display: false } } }
    });

    new Chart(document.querySelector('#applicationOutcomesChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($statusOptions) ?>,
            datasets: [{
                label: 'Applications',
                data: <?= json_encode($outcomeCounts) ?>,
                backgroundColor: ['#a85e04', '#2563a6', '#218051', '#a83443', '#654599'],
                borderRadius: 5
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { beginAtZero: true, suggestedMax: 1, ticks: { precision: 0 } } },
            plugins: { legend: { display: false } }
        }
    });

    new Chart(document.querySelector('#monthlyApplicationsChart'), {
        type: 'line',
        data: { labels: monthlyLabels, datasets: [{ label: 'Applications', data: monthlyValues, borderColor: '#3b141c', backgroundColor: 'rgba(243, 150, 28, 0.2)', fill: true, tension: 0.3, pointBackgroundColor: '#f3961c', pointRadius: 5 }] },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
});
</script>
</body>
</html>
