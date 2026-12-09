<?php
session_start();
require_once 'config.php';
require_once __DIR__ . '/phone.php';

if (!isset($_SESSION['email'])) {
    header("Location: index.php");
    exit();
}

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

$flash = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name']);
        $enteredPhone = $_POST['phone'] ?? '';
        $phone = $enteredPhone === '' ? '' : (is_string($enteredPhone) ? normalizePhilippineMobile($enteredPhone) : null);
        if ($phone === null) {
            $_SESSION['flash_message'] = 'Enter the 10 digits after +63, starting with 9.';
            header('Location: profile.php');
            exit();
        }
        $address = trim($_POST['address']);
        $email = $_SESSION['email'];
        $stmt = $conn->prepare("UPDATE users SET name = ?, phone = ?, address = ? WHERE email = ?");
        $stmt->bind_param("ssss", $name, $phone, $address, $email);
        $stmt->execute();
        $_SESSION['name'] = $name;
        $_SESSION['flash_message'] = 'Profile updated successfully.';
        header("Location: profile.php");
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
        header("Location: profile.php");
        exit();
    }

    if (isset($_POST['remove_favorite'])) {
        $petId = (int) $_POST['pet_id'];
        $email = $_SESSION['email'];
        $stmt = $conn->prepare("DELETE FROM favorites WHERE user_email = ? AND pet_id = ?");
        $stmt->bind_param("si", $email, $petId);
        $stmt->execute();
        $_SESSION['flash_message'] = 'Favorite removed.';
        header("Location: profile.php#favorites");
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

$appStmt = $conn->prepare("SELECT aa.*, p.name AS pet_name, p.type, p.breed, p.gender, p.age, p.size, p.image_url, p.status AS pet_status, p.health, p.backstory, p.pet_condition, p.vaccinated FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id WHERE aa.user_email = ? ORDER BY aa.created_at DESC");
$appStmt->bind_param("s", $profileEmail);
$appStmt->execute();
$applications = $appStmt->get_result();
$applicationRows = [];
$applicationIds = [];
$pendingCount = $approvedCount = $rejectedCount = 0;
while ($row = $applications->fetch_assoc()) {
    $applicationRows[] = $row;
    $applicationIds[] = (int) $row['id'];
    if ($row['status'] === 'Pending' || $row['status'] === 'Under Review') { $pendingCount++; }
    elseif ($row['status'] === 'Approved' || $row['status'] === 'Completed') { $approvedCount++; }
    elseif ($row['status'] === 'Rejected') { $rejectedCount++; }
}
$applicationCount = count($applicationRows);

$historyByApplication = [];
if ($applicationIds) {
    $idList = implode(',', $applicationIds);
    $historyResult = $conn->query("SELECT * FROM application_status_history WHERE application_id IN ({$idList}) ORDER BY created_at DESC");
    while ($history = $historyResult->fetch_assoc()) {
        $historyByApplication[(int) $history['application_id']][] = $history;
    }
}

$favoritesStmt = $conn->prepare("SELECT p.* FROM favorites f JOIN pets p ON p.id = f.pet_id WHERE f.user_email = ? ORDER BY f.created_at DESC");
$favoritesStmt->bind_param("s", $profileEmail);
$favoritesStmt->execute();
$favorites = $favoritesStmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | My Profile</title>
    <link rel="stylesheet" href="adopt.css?v=<?= filemtime(__DIR__ . '/adopt.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="https://unicons.iconscout.com/release/v4.2.0/css/line.css">
    <script src="adopt.js" defer></script>
</head>
<body>
<header><nav class="navbar section-content"><a href="index.php" class="nav-logo"><h2 class="logo-text"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2></a><ul class="nav-menu"><button id="menu-close-button" class="fas fa-times"></button><li class="nav-item"><a href="index.php#home" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Home</a></li><li class="nav-item"><a href="adopt.php#pets" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Pets</a></li><li class="nav-item"><a href="adopt.php#contact" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Contact Us</a></li><?php if ($profileRole === 'ADMIN'): ?><li class="nav-item"><a href="admin.php" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Admin</a></li><?php endif; ?></ul><div class="nav-auth"><span class="user-name"><?= e($profileName) ?></span><a href="profile.php" class="profile-shortcut" title="My Profile"><i class="uil uil-user-circle"></i></a><a href="logout.php" class="login-btn"><span class="nav-paw" aria-hidden="true">🐾</span>Logout</a></div><button id="menu-open-button" class="fas fa-bars"></button></nav></header>

<main class="profile-page">
    <?php if ($flash): ?><div class="flash-message profile-flash"><?= e($flash) ?></div><?php endif; ?>
    <section class="profile-hero"><div class="profile-hero-main"><div class="profile-avatar"><?= e(strtoupper(substr($profileName, 0, 1))) ?></div><div><p class="profile-eyebrow">PetPoint Profile</p><h1><?= e($profileName) ?></h1><p class="profile-email"><i class="uil uil-envelope"></i><?= e($profileEmail) ?></p><span class="status-tag approved"><?= e($profileRole) ?></span></div></div><div class="profile-summary"><div><strong><?= $applicationCount ?></strong><span>Applications</span></div><div><strong><?= $pendingCount ?></strong><span>Active</span></div><div><strong><?= $approvedCount ?></strong><span>Approved</span></div><div><strong><?= $rejectedCount ?></strong><span>Rejected</span></div></div></section>

    <section class="profile-grid">
        <article class="profile-panel"><h2>Account Details</h2><dl class="profile-details-list"><div><dt>Name</dt><dd><?= e($profileName) ?></dd></div><div><dt>Email</dt><dd><?= e($profileEmail) ?></dd></div><div><dt>Phone</dt><dd><?= e($profilePhone ?: 'Not set') ?></dd></div><div><dt>Address</dt><dd><?= e($profileAddress ?: 'Not set') ?></dd></div><div><dt>Role</dt><dd><?= e($profileRole) ?></dd></div><div><dt>Registered</dt><dd><?= e($createdAt) ?></dd></div></dl><div class="profile-actions"><a href="adopt.php#pets">Browse Pets</a><?php if ($profileRole === 'ADMIN'): ?><a href="admin.php">Admin Dashboard</a><?php endif; ?></div></article>

        <article class="profile-panel"><h2>Edit Profile</h2><form method="post" class="profile-form"><label>Name<input type="text" name="name" value="<?= e($profileName) ?>" required></label><label>Philippine mobile number<span class="phone-field"><span class="phone-prefix">+63</span><input type="tel" name="phone" inputmode="numeric" autocomplete="off" pattern="9[0-9]{9}" maxlength="10" placeholder="9123456789" title="Enter 10 digits starting with 9" value="<?= e($profilePhoneDigits) ?>"></span></label><label>Address<textarea name="address"><?= e($profileAddress) ?></textarea></label><button class="submit-btn" type="submit" name="update_profile">Save Profile</button></form><h2 class="profile-subtitle">Change Password</h2><form method="post" class="profile-form"><label>Current Password<input type="password" name="current_password" required></label><label>New Password<input type="password" name="new_password" minlength="6" required></label><button class="submit-btn" type="submit" name="update_password">Update Password</button></form></article>
    </section>

    <section class="profile-panel profile-wide" id="favorites"><h2>Favorite Pets</h2><div class="favorite-grid"><?php if ($favorites->num_rows === 0): ?><p class="profile-empty">No favorite pets yet.</p><?php endif; ?><?php while ($pet = $favorites->fetch_assoc()): ?><article class="favorite-card"><img src="<?= e($pet['image_url']) ?>" alt="<?= e($pet['name']) ?>"><div><h3><?= e($pet['name']) ?></h3><p><?= e($pet['type']) ?> &bull; <?= e($pet['breed']) ?> &bull; <?= e($pet['gender']) ?></p><span class="status-tag <?= strtolower(e($pet['status'])) ?>"><?= e($pet['status']) ?></span><form method="post"><input type="hidden" name="pet_id" value="<?= (int) $pet['id'] ?>"><button class="btn-delete" name="remove_favorite" type="submit">Remove</button></form></div></article><?php endwhile; ?></div></section>

    <section class="profile-panel profile-applications profile-wide"><h2>Adoption Applications</h2><?php if ($applicationCount === 0): ?><p class="profile-empty">No adoption applications yet.</p><?php endif; ?><?php foreach ($applicationRows as $application): ?><div class="profile-application-card" id="application-<?= (int) $application['id'] ?>"><img src="<?= e($application['image_url']) ?>" alt="<?= e($application['pet_name']) ?>"><div class="application-content"><div class="application-heading"><div><h3><?= e($application['pet_name']) ?></h3><p><?= e($application['type']) ?> &bull; <?= e($application['breed']) ?> &bull; <?= e($application['gender']) ?></p></div><span class="status-tag <?= strtolower(str_replace(' ', '-', e($application['status']))) ?>"><?= e($application['status']) ?></span></div><?php if (in_array($application['status'], ['Pending', 'Under Review'], true)): ?><p><?= match ($application['pet_status']) { 'Reserved' => 'On the waitlist while this pet is reserved.', 'Adopted' => 'Queue closed; your application remains on file.', default => 'In the adoption queue for admin review.' } ?></p><?php elseif ($application['status'] === 'Approved'): ?><p>This pet is reserved for you until the adoption is completed. Contact PetPoint to arrange the handover.</p><?php endif; ?><div class="application-details-grid"><p><strong>Age:</strong> <?= e($application['age']) ?></p><p><strong>Size:</strong> <?= e($application['size']) ?></p><p><strong>Vaccinated:</strong> <?= petVaccinationLabel($application['vaccinated']) ?></p><p><strong>Pet Status:</strong> <?= e($application['pet_status']) ?></p><p><strong>Phone:</strong> <?= e($application['phone']) ?></p><p><strong>Home Type:</strong> <?= e($application['home_type']) ?></p><p><strong>Has Pets:</strong> <?= e($application['has_pets']) ?></p><p><strong>Applied:</strong> <?= e($application['created_at']) ?></p></div><p><strong>Address:</strong> <?= e($application['address']) ?></p><p><strong>Reason:</strong> <?= e($application['reason']) ?></p><p><strong>Health:</strong> <?= e($application['health']) ?></p><p><strong>Condition:</strong> <?= e($application['pet_condition']) ?></p><p><strong>Back Story:</strong> <?= e($application['backstory']) ?></p><?php if (!empty($application['admin_notes'])): ?><p class="admin-notes"><strong>Admin Note:</strong> <?= e($application['admin_notes']) ?></p><?php endif; ?><?php if (!empty($historyByApplication[(int) $application['id']])): ?><div class="history-list"><strong>Status History</strong><?php foreach ($historyByApplication[(int) $application['id']] as $history): ?><p><?= e($history['created_at']) ?> - <?= e($history['status']) ?><?= $history['notes'] ? ': ' . e($history['notes']) : '' ?></p><?php endforeach; ?></div><?php endif; ?></div></div><?php endforeach; ?></section>
</main>
</body>
</html>
