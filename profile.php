<?php
session_start();
require_once 'config.php';
require_once __DIR__ . '/phone.php';
require_once __DIR__ . '/philippine-address.php';

require_once __DIR__ . '/user-session.php';
require_once __DIR__ . '/delete-account.php';
require_once __DIR__ . '/adoption-withdrawal.php';
require __DIR__ . '/support-contact.php';
$userId = requireCurrentUser($conn);

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

const PROFILE_PHOTO_MAX_BYTES = 2 * 1024 * 1024;
const PROFILE_PHOTO_MAX_DIMENSION = 4096;

function profilePhotoMime(string $bytes): ?string
{
    if ($bytes === '' || strlen($bytes) > PROFILE_PHOTO_MAX_BYTES) {
        return null;
    }
    $image = @getimagesizefromstring($bytes);
    if (!$image || min($image[0], $image[1]) < 1 || max($image[0], $image[1]) > PROFILE_PHOTO_MAX_DIMENSION) {
        return null;
    }
    return match ($image[2]) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        default => null,
    };
}

$sessionEmail = $_SESSION['email'];
if (($_GET['photo'] ?? '') === '1') {
    session_write_close();
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    $stmt = $conn->prepare('SELECT profile_photo FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $sessionEmail);
    $stmt->execute();
    $photo = $stmt->get_result()->fetch_column();
    $mime = is_string($photo) ? profilePhotoMime($photo) : null;
    if ($mime === null) {
        http_response_code(($_GET['navbar'] ?? '') === '1' ? 204 : 404);
        exit();
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($photo));
    echo $photo;
    exit();
}

function updateProfilePhoto(mysqli $conn, string $email, bool $remove): array
{
    $token = $_POST['profile_photo_token'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['profile_photo_token'], $token)) {
        return ['Your session could not be verified. Please try again.', true];
    }

    $photo = null;
    if (!$remove) {
        $file = $_FILES['profile_photo'] ?? [];
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['Choose a photo before saving.', true];
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > PROFILE_PHOTO_MAX_BYTES) {
            return ['Choose a photo no larger than 2 MB.', true];
        }
        $path = $file['tmp_name'] ?? null;
        if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            return ['The photo could not be uploaded. Please try again.', true];
        }
        $photo = file_get_contents($path, false, null, 0, PROFILE_PHOTO_MAX_BYTES + 1);
        if (!is_string($photo) || profilePhotoMime($photo) === null) {
            return ['Choose a JPEG, PNG, or WebP photo up to 2 MB and 4096 px per side.', true];
        }
    }

    try {
        $stmt = $conn->prepare('UPDATE users SET profile_photo = ? WHERE email = ?');
        $stmt->bind_param('ss', $photo, $email);
        $stmt->execute();
    } catch (mysqli_sql_exception $exception) {
        error_log('PetPoint profile photo update failed: ' . $exception->getCode());
        return ['The profile picture could not be saved. Please try again.', true];
    }
    return [$remove ? 'Profile picture removed.' : 'Profile picture updated.', false];
}

function profileApplicationStatus(array $application): array
{
    return match ($application['status']) {
        'Pending', 'Under Review' => match ($application['pet_status']) {
            'Reserved' => ['Waitlisted', 'pending', 'No action needed. This pet is reserved for another applicant.'],
            'Adopted' => [$application['status'], 'pending', 'The pet has been adopted and the queue is closed. Contact PetPoint if you have questions.'],
            default => [$application['status'], 'pending', 'No action needed. PetPoint will review your application.'],
        },
        'Approved' => ['Approved', 'approved', 'This pet is reserved for you. Contact PetPoint to arrange the handover.'],
        'Completed' => ['Completed', 'approved', 'The adoption is complete. No further action is required.'],
        'Rejected' => ['Rejected', 'rejected', 'This application is closed. You can browse other pets that are accepting applications.'],
        'Withdrawn' => ['Withdrawn', 'withdrawn', 'Your application is closed. You can apply for another pet.'],
        default => [$application['status'], 'pending', 'Contact PetPoint for an update.'],
    };
}

$tab = $_GET['tab'] ?? 'applications';
if (!in_array($tab, ['applications', 'favorites', 'settings'], true)) {
    $tab = 'applications';
}
$showApplicationsTour = $tab === 'applications' && ($_GET['tour'] ?? '') === 'applications';
$applicationView = ($_GET['status'] ?? '') === 'past' ? 'past' : 'active';
$selectedApplication = filter_var($_GET['application'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$flash = $_SESSION['flash_message'] ?? '';
$flashError = $_SESSION['profile_flash_error'] ?? false;
$addressDraft = $_SESSION['profile_address_draft'] ?? null;
unset($_SESSION['flash_message'], $_SESSION['profile_flash_error'], $_SESSION['profile_address_draft']);
$_SESSION['profile_photo_token'] ??= bin2hex(random_bytes(32));
$_SESSION['withdraw_application_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['withdraw_application'])) {
        $token = $_POST['withdraw_application_token'] ?? null;
        $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $withdrawal = null;
        $error = 'This application could not be withdrawn. It may already be closed.';
        if ($applicationId && is_string($token) && hash_equals($_SESSION['withdraw_application_token'], $token)) {
            try {
                $withdrawal = withdrawAdoptionApplication($conn, $userId, $sessionEmail, $applicationId);
            } catch (Throwable $exception) {
                error_log('[PetPoint adoption] Withdrawal failed: ' . $exception->getCode());
                $error = 'The application could not be withdrawn right now. Please try again.';
            }
        } else {
            $error = 'Your confirmation could not be verified. Please try again.';
        }

        $_SESSION['profile_flash_error'] = $withdrawal === null;
        $_SESSION['flash_message'] = $withdrawal ? 'Application withdrawn. You can apply for another pet.' : $error;
        if ($withdrawal && $withdrawal['was_approved']) {
            require_once __DIR__ . '/mailer.php';
            $adminEmail = trim(getenv('PETPOINT_ADMIN_EMAIL') ?: '');
            $recipient = filter_var($adminEmail, FILTER_VALIDATE_EMAIL) ? $adminEmail : $contactEmail;
            $sent = false;
            try {
                $sent = sendPetPointMail($recipient, 'PetPoint: Approved adoption application withdrawn',
                    "Application #{$applicationId} for {$withdrawal['pet_name']} was withdrawn by the applicant. Check Adoption Requests for any remaining applicants.");
            } catch (Throwable $exception) {
                error_log('[PetPoint adoption] Withdrawal notification failed: ' . $exception->getCode());
            }
            if (!$sent) {
                error_log('[PetPoint adoption] Admin email not sent for withdrawn application #' . $applicationId);
            }
        }

        header('Location: ' . ($withdrawal ? 'profile.php?status=past' : 'profile.php'), true, 303);
        exit();
    }
    if (isset($_POST['delete_own_account'])) {
        $token = $_POST['delete_account_token'] ?? null;
        $password = $_POST['delete_account_password'] ?? null;
        $error = !is_string($token) || !is_string($password) || !isset($_SESSION['delete_account_token'])
            || !hash_equals($_SESSION['delete_account_token'], $token)
            ? 'Your confirmation could not be verified. Please try again.'
            : deleteOwnAccount($conn, $userId, $sessionEmail, $password);
        if ($error !== null) {
            $_SESSION['flash_message'] = $error;
            $_SESSION['profile_flash_error'] = true;
            header('Location: profile.php?tab=settings', true, 303);
            exit();
        }
        $_SESSION = ['login_success' => 'Your account was deleted.', 'active_form' => 'login'];
        session_regenerate_id(true);
        header('Location: index.php', true, 303);
        exit();
    }
    if (($_GET['profile_photo'] ?? '') === '1') {
        [$_SESSION['flash_message'], $_SESSION['profile_flash_error']] = updateProfilePhoto(
            $conn, $sessionEmail, isset($_POST['remove_profile_photo'])
        );
        header('Location: profile.php?tab=settings', true, 303);
        exit();
    }
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name']);
        $enteredPhone = $_POST['phone'] ?? '';
        $phone = $enteredPhone === '' ? '' : (is_string($enteredPhone) ? normalizePhilippineMobile($enteredPhone) : null);
        if ($phone === null) {
            $_SESSION['flash_message'] = 'Enter the 10 digits after +63, starting with 9.';
            header('Location: profile.php?tab=settings');
            exit();
        }
        $parts = readPhilippineAddress($_POST['address'] ?? null, false);
        if ($parts === null) {
            $_SESSION['profile_address_draft'] = philippineAddressValues($_POST['address'] ?? null);
            $_SESSION['profile_flash_error'] = true;
            $_SESSION['flash_message'] = 'Enter your street address, barangay, city or municipality, and province or Metro Manila. Check the ZIP code if you entered one.';
            header('Location: profile.php?tab=settings');
            exit();
        }
        $address = $parts ? formatPhilippineAddress($parts) : null;
        $addressPartsJson = $parts ? json_encode($parts, JSON_THROW_ON_ERROR) : null;
        $email = $_SESSION['email'];
        $stmt = $conn->prepare("UPDATE users SET name = ?, phone = ?, address = COALESCE(?, address), address_parts = COALESCE(?, address_parts) WHERE email = ?");
        $stmt->bind_param("sssss", $name, $phone, $address, $addressPartsJson, $email);
        $stmt->execute();
        $_SESSION['name'] = $name;
        $_SESSION['flash_message'] = 'Profile updated successfully.';
        header('Location: profile.php?tab=settings');
        exit();
    }

    if (isset($_POST['update_password'])) {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $email = $_SESSION['email'];
        $stmt = $conn->prepare("SELECT password FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $userPassword = $stmt->get_result()->fetch_assoc();
        if ($userPassword && password_verify($currentPassword, $userPassword['password']) && strlen($newPassword) >= 6) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updateStmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $updateStmt->bind_param("ss", $hash, $email);
            $updateStmt->execute();
            $_SESSION['flash_message'] = 'Password updated successfully.';
        } else {
            $_SESSION['flash_message'] = 'Password was not changed. Check your current password and use at least 6 characters.';
        }
        header('Location: profile.php?tab=settings');
        exit();
    }

    if (isset($_POST['remove_favorite'])) {
        $petId = (int) $_POST['pet_id'];
        $email = $_SESSION['email'];
        $stmt = $conn->prepare("DELETE FROM favorites WHERE user_email = ? AND pet_id = ?");
        $stmt->bind_param("si", $email, $petId);
        $stmt->execute();
        $_SESSION['flash_message'] = 'Favorite removed.';
        header('Location: profile.php?tab=favorites');
        exit();
    }
}

$userStmt = $conn->prepare("SELECT name, email, role, phone, address, address_parts, created_at, profile_photo IS NOT NULL AS has_profile_photo FROM users WHERE email = ? LIMIT 1");
$userStmt->bind_param("s", $_SESSION['email']);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();

$profileName = $user['name'] ?? ($_SESSION['name'] ?? 'User');
$hasProfilePhoto = !empty($user['has_profile_photo']);
$profileEmail = $user['email'] ?? ($_SESSION['email'] ?? '');
$profileRole = strtoupper($user['role'] ?? ($_SESSION['role'] ?? 'USER'));
if ($tab === 'settings' && $profileRole === 'USER') {
    $_SESSION['delete_account_token'] ??= bin2hex(random_bytes(32));
}
$profilePhone = $user['phone'] ?? '';
$normalizedProfilePhone = normalizePhilippineMobile($profilePhone);
$profilePhoneDigits = $normalizedProfilePhone !== null ? substr($normalizedProfilePhone, 3) : $profilePhone;
$profileAddress = $user['address'] ?? '';
$savedAddressParts = json_decode($user['address_parts'] ?? '', true);
$addressFields = philippineAddressValues($addressDraft ?? $savedAddressParts);
$addressRequired = false;
$createdAt = $user['created_at'] ?? 'Not available';

$applicationsByView = ['active' => [], 'past' => []];
if ($tab === 'applications') {
    $appStmt = $conn->prepare("SELECT aa.*, p.name AS pet_name, p.type, p.breed, p.gender, p.age, p.size, p.image_url, p.status AS pet_status, p.health, p.backstory, p.pet_condition, p.vaccinated FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id WHERE aa.user_email = ? ORDER BY aa.created_at DESC, aa.id DESC");
    $appStmt->bind_param('s', $profileEmail);
    $appStmt->execute();
    $applications = $appStmt->get_result();
    while ($row = $applications->fetch_assoc()) {
        $view = in_array($row['status'], ['Completed', 'Rejected', 'Withdrawn'], true) ? 'past' : 'active';
        $applicationsByView[$view][] = $row;
        if ((int) $row['id'] === $selectedApplication) {
            $applicationView = $view;
        }
    }
}
$applicationRows = $applicationsByView[$applicationView];
$applicationIds = array_map('intval', array_column($applicationRows, 'id'));

$historyByApplication = [];
if ($applicationIds) {
    $idList = implode(',', $applicationIds);
    $historyResult = $conn->query("SELECT * FROM application_status_history WHERE application_id IN ({$idList}) ORDER BY created_at DESC");
    while ($history = $historyResult->fetch_assoc()) {
        $historyByApplication[(int) $history['application_id']][] = $history;
    }
}

$favorites = [];
if ($tab === 'favorites') {
    $favoritesStmt = $conn->prepare("SELECT p.* FROM favorites f JOIN pets p ON p.id = f.pet_id WHERE f.user_email = ? ORDER BY f.created_at DESC");
    $favoritesStmt->bind_param('s', $profileEmail);
    $favoritesStmt->execute();
    $favorites = $favoritesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | My Profile</title>
    <link rel="stylesheet" href="adopt.css?v=<?= filemtime(__DIR__ . '/adopt.css') ?>">
    <link rel="stylesheet" href="profile.css?v=<?= filemtime(__DIR__ . '/profile.css') ?>">
    <link rel="stylesheet" href="site-footer.css?v=<?= filemtime(__DIR__ . '/site-footer.css') ?>">
    <link rel="stylesheet" href="contact.css?v=<?= filemtime(__DIR__ . '/contact.css') ?>">
    <script src="contact.js?v=<?= filemtime(__DIR__ . '/contact.js') ?>" defer></script>
    <link rel="stylesheet" href="navbar-profile.css?v=<?= filemtime(__DIR__ . '/navbar-profile.css') ?>">
    <link rel="stylesheet" href="page-actions.css?v=<?= filemtime(__DIR__ . '/page-actions.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="https://unicons.iconscout.com/release/v4.2.0/css/line.css">
    <script src="adopt.js?v=<?= filemtime(__DIR__ . '/adopt.js') ?>" defer></script>
    <?php if ($showApplicationsTour): ?>
        <link rel="stylesheet" href="pets-tour.css?v=<?= filemtime(__DIR__ . '/pets-tour.css') ?>">
        <script src="profile-tour.js?v=<?= filemtime(__DIR__ . '/profile-tour.js') ?>" defer></script>
    <?php endif; ?>
    <script src="page-actions.js?v=<?= filemtime(__DIR__ . '/page-actions.js') ?>" defer></script>
    <script src="navbar-profile.js?v=<?= filemtime(__DIR__ . '/navbar-profile.js') ?>" defer></script>
</head>
<body>
<?php
$navPage = 'profile';
$navUserName = $profileName;
$navIsAdmin = $profileRole === 'ADMIN';
require __DIR__ . '/user-navbar.php';
?>

<main class="profile-page profile-workspace" data-live-page>
    <section class="profile-hero">
        <div class="profile-hero-main">
            <div class="profile-avatar" aria-hidden="true">
                <i class="uil uil-user"></i>
                <?php if ($hasProfilePhoto): ?><img src="profile.php?photo=1" alt=""><?php endif; ?>
            </div>
            <div class="profile-hero-identity">
                <h1><?= e($profileName) ?></h1>
                <dl class="profile-hero-contact">
                    <div><dt><i class="fa-solid fa-envelope" aria-hidden="true"></i> Email</dt><dd><?= e($profileEmail) ?></dd></div>
                    <?php if ($profilePhone !== ''): ?><div><dt><i class="fa-solid fa-phone" aria-hidden="true"></i> Phone</dt><dd><?= e($profilePhone) ?></dd></div><?php endif; ?>
                    <?php if ($profileAddress !== ''): ?><div><dt><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Address</dt><dd><?= e($profileAddress) ?></dd></div><?php endif; ?>
                </dl>
            </div>
        </div>
        <a class="profile-outline-action" href="adopt.php#pets">Browse Pets</a>
    </section>

    <nav class="profile-view-nav" aria-label="Profile sections">
        <?php foreach (['applications' => 'Applications', 'favorites' => 'Saved Pets', 'settings' => 'Account Settings'] as $key => $label): ?>
            <a href="profile.php?tab=<?= $key ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> <?= $key === 'applications' ? 'data-applications-tab' : '' ?>><?= $label ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($flash): ?><div class="flash-message profile-flash<?= $flashError ? ' profile-flash-error' : '' ?>" role="<?= $flashError ? 'alert' : 'status' ?>"><?= e($flash) ?></div><?php endif; ?>

    <?php if ($tab === 'applications'): ?>
        <section class="profile-workspace-section" aria-labelledby="profile-applications-heading">
            <h2 id="profile-applications-heading">Adoption Applications</h2>
            <nav class="profile-status-nav" aria-label="Application status">
                <?php foreach (['active' => 'Active', 'past' => 'Past'] as $key => $label): ?>
                    <a href="profile.php?status=<?= $key ?>" <?= $applicationView === $key ? 'aria-current="page"' : '' ?>>
                        <?= $label ?> <span class="profile-tab-count"><?= count($applicationsByView[$key]) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <?php if (!$applicationRows): ?>
                <p class="profile-empty"><?= $applicationView === 'active' ? 'No active applications.' : 'No past applications yet.' ?></p>
            <?php endif; ?>
            <?php foreach ($applicationRows as $application): ?>
                <?php
                $applicationId = (int) $application['id'];
                [$statusLabel, $statusClass, $nextStep] = profileApplicationStatus($application);
                $appliedAt = strtotime($application['created_at'] ?? '');
                $appliedDate = $appliedAt === false ? 'Date not available' : date('M j, Y', $appliedAt);
                ?>
                <article class="profile-application-card" id="application-<?= $applicationId ?>" aria-labelledby="application-name-<?= $applicationId ?>">
                    <img src="<?= e($application['image_url']) ?>" alt="" loading="lazy">
                    <div class="application-content">
                        <div class="application-heading">
                            <div>
                                <h3 id="application-name-<?= $applicationId ?>"><?= e($application['pet_name']) ?></h3>
                                <p><?= e($application['type']) ?> &bull; <?= e($application['breed']) ?> &bull; Applied <?= e($appliedDate) ?></p>
                            </div>
                            <span class="status-tag <?= $statusClass ?>"><?= e($statusLabel) ?></span>
                        </div>
                        <p class="profile-next-step"><strong>Next step:</strong> <?= e($nextStep) ?>
                            <?php if ($application['status'] === 'Approved'): ?><a href="adopt.php#contact">Contact PetPoint</a><?php endif; ?>
                            <?php if ($application['status'] === 'Withdrawn'): ?><a href="adopt.php#pets">Browse Pets</a><?php endif; ?>
                        </p>
                        <details class="profile-application-details" <?= $selectedApplication === $applicationId ? 'open' : '' ?>>
                            <summary>
                                <i class="uil uil-angle-down" aria-hidden="true"></i>
                                <span class="profile-show-details">View Details</span>
                                <span class="profile-hide-details">Hide Details</span>
                            </summary>
                            <div class="profile-expanded-details">
                                <div class="application-details-grid">
                                    <p><strong>Age:</strong> <?= e($application['age']) ?></p>
                                    <p><strong>Size:</strong> <?= e($application['size']) ?></p>
                                    <p><strong>Vaccinated:</strong> <?= petVaccinationLabel($application['vaccinated']) ?></p>
                                    <p><strong>Pet status:</strong> <?= e($application['pet_status']) ?></p>
                                    <p><strong>Phone:</strong> <?= e($application['phone']) ?></p>
                                    <p><strong>Home type:</strong> <?= e($application['home_type']) ?></p>
                                    <p><strong>Has pets:</strong> <?= e($application['has_pets']) ?></p>
                                    <?php if (!empty($application['housing_status'])): ?><p><strong>Housing:</strong> <?= e($application['housing_status']) ?></p><?php endif; ?>
                                    <?php if (!empty($application['landlord_permission'])): ?><p><strong>Landlord permission:</strong> <?= e($application['landlord_permission']) ?></p><?php endif; ?>
                                </div>
                                <p><strong>Address:</strong> <?= e($application['address']) ?></p>
                                <p><strong>Reason for applying:</strong> <?= e($application['reason']) ?></p>
                                <?php foreach (['household_details' => 'Household', 'pet_experience' => 'Pet experience', 'care_plan' => 'Care plan'] as $field => $label): ?>
                                    <?php if (!empty($application[$field])): ?><p><strong><?= $label ?>:</strong> <?= e($application[$field]) ?></p><?php endif; ?>
                                <?php endforeach; ?>
                                <p><strong>Health:</strong> <?= e($application['health'] ?? 'Not provided') ?></p>
                                <p><strong>Condition:</strong> <?= e($application['pet_condition'] ?? 'Not provided') ?></p>
                                <p><strong>Backstory:</strong> <?= e($application['backstory'] ?? 'Not provided') ?></p>
                                <?php if (!empty($application['admin_notes'])): ?>
                                    <p class="admin-notes"><strong>Admin note:</strong> <?= e($application['admin_notes']) ?></p>
                                <?php endif; ?>
                                <div class="history-list">
                                    <h4>Status History</h4>
                                    <?php if (empty($historyByApplication[$applicationId])): ?>
                                        <p>No status changes yet.</p>
                                    <?php else: ?>
                                        <?php foreach ($historyByApplication[$applicationId] as $history): ?>
                                            <p><?= e($history['created_at']) ?> &middot; <strong><?= e($history['status']) ?></strong><?= $history['notes'] ? ': ' . e($history['notes']) : '' ?></p>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </details>
                        <?php if (in_array($application['status'], WITHDRAWABLE_APPLICATION_STATUSES, true)): ?>
                            <form class="profile-withdraw-form" method="post" action="profile.php" onsubmit="return confirm('Withdraw this application? You will lose your place in the queue<?= $application['status'] === 'Approved' ? ' and your reservation will be released' : '' ?>.');">
                                <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                                <input type="hidden" name="withdraw_application_token" value="<?= e($_SESSION['withdraw_application_token']) ?>">
                                <button class="profile-outline-action profile-withdraw-button" type="submit" name="withdraw_application">Withdraw Application</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php elseif ($tab === 'favorites'): ?>
        <section class="profile-workspace-section" id="favorites" aria-labelledby="profile-favorites-heading">
            <h2 id="profile-favorites-heading">Saved Pets</h2>
            <?php if (!$favorites): ?><p class="profile-empty">No saved pets yet.</p><?php endif; ?>
            <div class="favorite-grid">
                <?php foreach ($favorites as $pet): ?>
                    <?php
                    $canApply = in_array($pet['status'], ['Available', 'Pending'], true);
                    $availabilityClass = $canApply ? 'available' : ($pet['status'] === 'Adopted' ? 'adopted' : 'pending');
                    ?>
                    <article class="favorite-card">
                        <img src="<?= e($pet['image_url']) ?>" alt="" loading="lazy">
                        <div>
                            <h3><?= e($pet['name']) ?></h3>
                            <p><?= e($pet['type']) ?> &bull; <?= e($pet['breed']) ?></p>
                            <span class="status-tag <?= $availabilityClass ?>"><?= $canApply ? 'Accepting applications' : e($pet['status']) ?></span>
                            <?php if (!$canApply): ?><p>Not accepting applications.</p><?php endif; ?>
                            <form method="post" action="profile.php?tab=favorites">
                                <input type="hidden" name="pet_id" value="<?= (int) $pet['id'] ?>">
                                <button class="profile-outline-action" type="submit" name="remove_favorite" aria-label="Remove <?= e($pet['name']) ?> from saved pets">Remove</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php else: ?>
        <section class="profile-workspace-section" aria-labelledby="profile-settings-heading">
            <h2 id="profile-settings-heading">Account Settings</h2>
            <section class="profile-photo-settings" id="profile-picture" aria-labelledby="profile-picture-heading">
                <div class="profile-avatar profile-avatar-preview" aria-hidden="true">
                    <i class="uil uil-user"></i>
                    <?php if ($hasProfilePhoto): ?><img src="profile.php?photo=1" alt=""><?php endif; ?>
                </div>
                <div class="profile-photo-fields">
                    <h3 id="profile-picture-heading">Profile Picture</h3>
                    <form method="post" action="profile.php?tab=settings&amp;profile_photo=1" enctype="multipart/form-data" class="profile-form" id="profile-picture-form">
                        <input type="hidden" name="profile_photo_token" value="<?= e($_SESSION['profile_photo_token']) ?>">
                        <label for="profilePhoto" class="profile-visually-hidden">Choose a profile picture</label>
                        <input id="profilePhoto" type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" aria-describedby="profilePhotoHint" required>
                        <p id="profilePhotoHint" class="profile-photo-hint">JPEG, PNG, or WebP. Up to 2 MB and 4096 px per side.</p>
                        <div class="profile-form-actions">
                            <button class="submit-btn" type="submit"><?= $hasProfilePhoto ? 'Replace Picture' : 'Save Picture' ?></button>
                            <?php if ($hasProfilePhoto): ?>
                                <button class="profile-outline-action" type="submit" name="remove_profile_photo" value="1" formnovalidate>Remove Picture</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </section>
            <div class="profile-settings-grid">
                <section>
                    <h3>Contact Details</h3>
                    <form method="post" action="profile.php?tab=settings" class="profile-form">
                        <label>Name<input type="text" name="name" value="<?= e($profileName) ?>" autocomplete="name" required></label>
                        <label>Email address<input type="email" value="<?= e($profileEmail) ?>" readonly></label>
                        <label>Philippine mobile number<span class="phone-field"><span class="phone-prefix">+63</span><input type="tel" name="phone" inputmode="numeric" autocomplete="tel-national" pattern="9[0-9]{9}" maxlength="10" placeholder="9123456789" title="Enter 10 digits starting with 9" value="<?= e($profilePhoneDigits) ?>"></span></label>
                        <?php if ($profileAddress !== '' && !$savedAddressParts): ?>
                            <p class="legacy-profile-address"><strong>Previously saved address:</strong> <?= e($profileAddress) ?></p>
                        <?php endif; ?>
                        <?php require __DIR__ . '/address-fields.php'; ?>
                        <button class="submit-btn" type="submit" name="update_profile">Save Profile</button>
                    </form>
                </section>
                <section>
                    <h3>Change Password</h3>
                    <form method="post" action="profile.php?tab=settings" class="profile-form">
                        <label for="profileCurrentPassword">Current password</label>
                        <div class="profile-password-field">
                            <input id="profileCurrentPassword" type="password" name="current_password" autocomplete="current-password" required>
                            <button type="button" class="profile-password-toggle" aria-controls="profileCurrentPassword" aria-label="Show current password" data-password-label="current password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                        </div>
                        <label for="profileNewPassword">New password</label>
                        <div class="profile-password-field">
                            <input id="profileNewPassword" type="password" name="new_password" autocomplete="new-password" minlength="6" required>
                            <button type="button" class="profile-password-toggle" aria-controls="profileNewPassword" aria-label="Show new password" data-password-label="new password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                        </div>
                        <button class="submit-btn" type="submit" name="update_password">Update Password</button>
                    </form>
                    <dl class="profile-details-list profile-account-meta">
                        <div><dt>Role</dt><dd><?= e($profileRole) ?></dd></div>
                        <div><dt>Registered</dt><dd><?= e($createdAt) ?></dd></div>
                    </dl>
                </section>
            </div>
            <?php if ($profileRole === 'USER'): ?>
                <section class="profile-delete-section">
                    <h3>Delete Account</h3>
                    <button type="button" class="profile-delete-button" data-open-delete-account>Delete My Account</button>
                </section>
                <dialog class="profile-delete-dialog" id="delete-account-dialog" aria-labelledby="delete-account-heading">
                    <h3 id="delete-account-heading">Permanently delete your account?</h3>
                    <p>Your profile and saved pets will be removed. Closed applications remain in staff records. You cannot delete your account while an application is active.</p>
                    <form method="post" action="profile.php?tab=settings" class="profile-form" data-native-submit>
                        <input type="hidden" name="delete_account_token" value="<?= e($_SESSION['delete_account_token']) ?>">
                        <label>Current password<input type="password" name="delete_account_password" autocomplete="current-password" required></label>
                        <div class="profile-form-actions">
                            <button type="button" class="profile-outline-action" data-close-delete-account autofocus>Cancel</button>
                            <button type="submit" class="profile-delete-button" name="delete_own_account" value="1">Confirm Deletion</button>
                        </div>
                    </form>
                </dialog>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<?php if ($showApplicationsTour): ?>
    <section class="pets-tour" id="profile-tour" aria-labelledby="profile-tour-heading" hidden>
        <p class="pets-tour-progress">Step 3 of 3</p>
        <div data-tour-step>
            <h2 id="profile-tour-heading" tabindex="-1">Check your applications</h2>
            <p>This is the Applications tab. Check Active for a request in progress or Past for a completed or rejected request.</p>
        </div>
        <div class="pets-tour-actions">
            <button type="button" data-tour-done>Done</button>
        </div>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/site-footer.php'; ?>
<?php require __DIR__ . '/user-navbar-dialogs.php'; ?>
</body>
</html>
