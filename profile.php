<?php
session_start();
require_once 'config.php';
require_once __DIR__ . '/phone.php';

if (!isset($_SESSION['email'])) {
    header("Location: index.php");
    exit();
}

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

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
        default => [$application['status'], 'pending', 'Contact PetPoint for an update.'],
    };
}

$tab = $_GET['tab'] ?? 'applications';
if (!in_array($tab, ['applications', 'favorites', 'settings'], true)) {
    $tab = 'applications';
}
$applicationView = ($_GET['status'] ?? '') === 'past' ? 'past' : 'active';
$selectedApplication = filter_var($_GET['application'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$flash = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name']);
        $enteredPhone = $_POST['phone'] ?? '';
        $phone = $enteredPhone === '' ? '' : (is_string($enteredPhone) ? normalizePhilippineMobile($enteredPhone) : null);
        if ($phone === null) {
            $_SESSION['flash_message'] = 'Enter the 10 digits after +63, starting with 9.';
            header('Location: profile.php?tab=settings');
            exit();
        }
        $address = trim($_POST['address']);
        $email = $_SESSION['email'];
        $stmt = $conn->prepare("UPDATE users SET name = ?, phone = ?, address = ? WHERE email = ?");
        $stmt->bind_param("ssss", $name, $phone, $address, $email);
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

$userStmt = $conn->prepare("SELECT name, email, role, phone, address, created_at FROM users WHERE email = ? LIMIT 1");
$userStmt->bind_param("s", $_SESSION['email']);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();

$profileName = $user['name'] ?? ($_SESSION['name'] ?? 'User');
$profileEmail = $user['email'] ?? ($_SESSION['email'] ?? '');
$profileRole = strtoupper($user['role'] ?? ($_SESSION['role'] ?? 'USER'));
$profilePhone = $user['phone'] ?? '';
$normalizedProfilePhone = normalizePhilippineMobile($profilePhone);
$profilePhoneDigits = $normalizedProfilePhone !== null ? substr($normalizedProfilePhone, 3) : $profilePhone;
$profileAddress = $user['address'] ?? '';
$createdAt = $user['created_at'] ?? 'Not available';

$applicationsByView = ['active' => [], 'past' => []];
if ($tab === 'applications') {
    $appStmt = $conn->prepare("SELECT aa.*, p.name AS pet_name, p.type, p.breed, p.gender, p.age, p.size, p.image_url, p.status AS pet_status, p.health, p.backstory, p.pet_condition, p.vaccinated FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id WHERE aa.user_email = ? ORDER BY aa.created_at DESC, aa.id DESC");
    $appStmt->bind_param('s', $profileEmail);
    $appStmt->execute();
    $applications = $appStmt->get_result();
    while ($row = $applications->fetch_assoc()) {
        $view = in_array($row['status'], ['Completed', 'Rejected'], true) ? 'past' : 'active';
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="https://unicons.iconscout.com/release/v4.2.0/css/line.css">
    <script src="adopt.js" defer></script>
</head>
<body>
<header><nav class="navbar section-content"><a href="index.php" class="nav-logo"><h2 class="logo-text"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2></a><ul class="nav-menu"><button id="menu-close-button" class="fas fa-times"></button><li class="nav-item"><a href="index.php#home" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Home</a></li><li class="nav-item"><a href="adopt.php#pets" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Pets</a></li><li class="nav-item"><a href="adopt.php#contact" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Contact Us</a></li><?php if ($profileRole === 'ADMIN'): ?><li class="nav-item"><a href="admin.php" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Admin</a></li><?php endif; ?></ul><div class="nav-auth"><span class="user-name"><?= e($profileName) ?></span><a href="profile.php" class="profile-shortcut" title="My Profile"><i class="uil uil-user-circle"></i></a><a href="logout.php" class="login-btn"><span class="nav-paw" aria-hidden="true">🐾</span>Logout</a></div><button id="menu-open-button" class="fas fa-bars"></button></nav></header>

<main class="profile-page profile-workspace">
    <section class="profile-hero">
        <div class="profile-hero-main">
            <div class="profile-avatar" aria-hidden="true"><i class="uil uil-user"></i></div>
            <div><h1>My Profile</h1><p class="profile-email"><?= e($profileName) ?></p></div>
        </div>
        <a class="profile-outline-action" href="adopt.php#pets">Browse Pets</a>
    </section>

    <nav class="profile-view-nav" aria-label="Profile sections">
        <?php foreach (['applications' => 'Applications', 'favorites' => 'Saved Pets', 'settings' => 'Account Settings'] as $key => $label): ?>
            <a href="profile.php?tab=<?= $key ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($flash): ?><div class="flash-message profile-flash" role="status"><?= e($flash) ?></div><?php endif; ?>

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
                <p class="profile-empty"><?= $applicationView === 'active' ? 'No active applications.' : 'No completed or rejected applications yet.' ?></p>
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
            <div class="profile-settings-grid">
                <section>
                    <h3>Contact Details</h3>
                    <form method="post" action="profile.php?tab=settings" class="profile-form">
                        <label>Name<input type="text" name="name" value="<?= e($profileName) ?>" autocomplete="name" required></label>
                        <label>Email address<input type="email" value="<?= e($profileEmail) ?>" readonly></label>
                        <label>Philippine mobile number<span class="phone-field"><span class="phone-prefix">+63</span><input type="tel" name="phone" inputmode="numeric" autocomplete="tel-national" pattern="9[0-9]{9}" maxlength="10" placeholder="9123456789" title="Enter 10 digits starting with 9" value="<?= e($profilePhoneDigits) ?>"></span></label>
                        <label>Address<textarea name="address" autocomplete="street-address"><?= e($profileAddress) ?></textarea></label>
                        <button class="submit-btn" type="submit" name="update_profile">Save Profile</button>
                    </form>
                </section>
                <section>
                    <h3>Change Password</h3>
                    <form method="post" action="profile.php?tab=settings" class="profile-form">
                        <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
                        <label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="6" required></label>
                        <button class="submit-btn" type="submit" name="update_password">Update Password</button>
                    </form>
                    <dl class="profile-details-list profile-account-meta">
                        <div><dt>Role</dt><dd><?= e($profileRole) ?></dd></div>
                        <div><dt>Registered</dt><dd><?= e($createdAt) ?></dd></div>
                    </dl>
                </section>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
