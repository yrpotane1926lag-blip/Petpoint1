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
        $imageUrl = trim($_POST['image_url']);
        $status = trim($_POST['status']);
        $health = trim($_POST['health']);
        $backstory = trim($_POST['backstory']);
        $condition = trim($_POST['pet_condition']);
        $temperament = trim($_POST['temperament'] ?? '');
        $compatibility = trim($_POST['compatibility'] ?? '');
        $spayedNeutered = trim($_POST['spayed_neutered'] ?? 'Unknown');
        $specialNeeds = trim($_POST['special_needs'] ?? '');
        $intakeDate = trim($_POST['intake_date'] ?? '');
        $vaccinated = isset($_POST['vaccinated']) ? 1 : 0;
        $imageUrl = uploadPetImage($_FILES['pet_image'] ?? [], $imageUrl);

        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE pets SET name=?, type=?, breed=?, gender=?, age=?, size=?, image_url=?, status=?, health=?, backstory=?, pet_condition=?, temperament=?, compatibility=?, spayed_neutered=?, special_needs=?, intake_date=?, vaccinated=? WHERE id=?");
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

    if (isset($_POST['update_application'])) {
        $applicationId = (int) $_POST['application_id'];
        $status = $_POST['application_status'];
        $adminNotes = trim($_POST['admin_notes']);

        if (!in_array($status, $statusOptions, true)) { $status = 'Pending'; }

        $stmt = $conn->prepare("UPDATE adoption_applications SET status = ?, admin_notes = ? WHERE id = ?");
        $stmt->bind_param("ssi", $status, $adminNotes, $applicationId);
        $stmt->execute();

        $historyStmt = $conn->prepare("INSERT INTO application_status_history (application_id, status, notes, changed_by) VALUES (?, ?, ?, ?)");
        $changedBy = $_SESSION['email'];
        $historyStmt->bind_param("isss", $applicationId, $status, $adminNotes, $changedBy);
        $historyStmt->execute();

        $appStmt = $conn->prepare("SELECT aa.user_email, aa.user_name, p.id AS pet_id, p.name AS pet_name FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id WHERE aa.id = ?");
        $appStmt->bind_param("i", $applicationId);
        $appStmt->execute();
        $application = $appStmt->get_result()->fetch_assoc();

        if ($application) {
            $petStatus = $status === 'Approved' || $status === 'Completed' ? 'Adopted' : ($status === 'Rejected' ? 'Available' : 'Pending');
            $petStmt = $conn->prepare("UPDATE pets SET status = ? WHERE id = ?");
            $petStmt->bind_param("si", $petStatus, $application['pet_id']);
            $petStmt->execute();
            logAdminActivity($conn, 'Updated application status', "Application ID {$applicationId}: {$status}");
            sendPetPointMail($application['user_email'], "PetPoint Adoption Application {$status}", "Hello {$application['user_name']},\n\nYour adoption application for {$application['pet_name']} is now {$status}.\n\n" . ($adminNotes ? "Admin note: {$adminNotes}\n\n" : "") . "Thank you,\nPetPoint");
        }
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

    header("Location: admin.php");
    exit();
}

$editPet = null;
if (isset($_GET['edit_pet'])) {
    $id = (int) $_GET['edit_pet'];
    $stmt = $conn->prepare("SELECT * FROM pets WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editPet = $stmt->get_result()->fetch_assoc();
}

$pets = $conn->query("SELECT * FROM pets ORDER BY created_at DESC");
$applications = $conn->query("SELECT aa.*, p.name AS pet_name, p.type, p.breed,
    (SELECT COUNT(*)
     FROM adoption_applications prior
     WHERE LOWER(TRIM(prior.user_email)) = LOWER(TRIM(aa.user_email))
       AND prior.id <> aa.id
       AND prior.status IN ('Approved', 'Completed')) AS previous_adoption_count,
    (SELECT GROUP_CONCAT(CONCAT(prior_pet.name, ' - ', prior.status, ' - ', DATE_FORMAT(prior.created_at, '%Y-%m-%d')) ORDER BY prior.created_at DESC SEPARATOR '||')
     FROM adoption_applications prior
     JOIN pets prior_pet ON prior_pet.id = prior.pet_id
     WHERE LOWER(TRIM(prior.user_email)) = LOWER(TRIM(aa.user_email))
       AND prior.id <> aa.id
       AND prior.status IN ('Approved', 'Completed')) AS previous_adoption_history
    FROM adoption_applications aa
    JOIN pets p ON p.id = aa.pet_id
    ORDER BY FIELD(aa.status, 'Pending', 'Under Review', 'Approved', 'Rejected', 'Completed'), aa.created_at DESC");
$applicationGroups = [
    ['title' => 'Pending / Under Review', 'id' => 'pending-requests', 'rows' => []],
    ['title' => 'Approved', 'id' => 'approved-requests', 'rows' => []],
    ['title' => 'Other Requests', 'id' => 'other-requests', 'rows' => []],
];
while ($application = $applications->fetch_assoc()) {
    if (in_array($application['status'], ['Pending', 'Under Review'], true)) {
        $applicationGroups[0]['rows'][] = $application;
    } elseif ($application['status'] === 'Approved') {
        $applicationGroups[1]['rows'][] = $application;
    } else {
        $applicationGroups[2]['rows'][] = $application;
    }
}
$users = $conn->query("SELECT id, name, email, role, phone, address, created_at FROM users ORDER BY created_at DESC");
$activityRows = resultRows($conn->query("SELECT * FROM admin_activity_log ORDER BY created_at DESC LIMIT 25"));

$totalPets = (int) ($conn->query("SELECT COUNT(*) AS total FROM pets")->fetch_assoc()['total'] ?? 0);
$availablePets = (int) ($conn->query("SELECT COUNT(*) AS total FROM pets WHERE status = 'Available'")->fetch_assoc()['total'] ?? 0);
$unavailablePets = (int) ($conn->query("SELECT COUNT(*) AS total FROM pets WHERE status <> 'Available'")->fetch_assoc()['total'] ?? 0);
$totalApplications = (int) ($conn->query("SELECT COUNT(*) AS total FROM adoption_applications")->fetch_assoc()['total'] ?? 0);
$pendingAdoptions = (int) ($conn->query("SELECT COUNT(*) AS total FROM adoption_applications WHERE status = 'Pending'")->fetch_assoc()['total'] ?? 0);
$approvedAdoptions = (int) ($conn->query("SELECT COUNT(*) AS total FROM adoption_applications WHERE status = 'Approved'")->fetch_assoc()['total'] ?? 0);
$rejectedAdoptions = (int) ($conn->query("SELECT COUNT(*) AS total FROM adoption_applications WHERE status = 'Rejected'")->fetch_assoc()['total'] ?? 0);
$totalUsers = (int) ($conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'] ?? 0);

$statusRows = resultRows($conn->query("SELECT status AS label, COUNT(*) AS total FROM pets GROUP BY status ORDER BY total DESC"));
$genderRows = resultRows($conn->query("SELECT gender AS label, COUNT(*) AS total FROM pets GROUP BY gender ORDER BY total DESC"));
$typeRows = resultRows($conn->query("SELECT type AS label, COUNT(*) AS total FROM pets GROUP BY type ORDER BY total DESC"));
$monthlyRows = resultRows($conn->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS label, COUNT(*) AS total FROM adoption_applications GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY label DESC LIMIT 6"));
$mostAdoptedRows = resultRows($conn->query("SELECT p.name, p.type, p.breed, p.gender, COUNT(aa.id) AS total FROM pets p LEFT JOIN adoption_applications aa ON aa.pet_id = p.id AND aa.status IN ('Approved', 'Completed') GROUP BY p.id, p.name, p.type, p.breed, p.gender ORDER BY total DESC, p.name ASC LIMIT 5"));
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
        <div class="sidebar-logo">PetPoint Admin</div>
        <ul>
            <li><a href="#dashboard" class="active">Dashboard</a></li>
            <li><a href="#analysis">Data Analysis</a></li>
            <li><a href="#pet-form">Pet Form</a></li>
            <li><a href="#pets">Manage Pets</a></li>
            <li><a href="#requests">Adoption Requests</a></li>
            <li><a href="#users">Users</a></li>
            <li><a href="profile.php">My Profile</a></li>
            <li><a href="adopt.php">User Page</a></li>
        </ul>
        <div class="sidebar-footer"><a href="logout.php">Sign Out</a></div>
    </nav>

    <main class="content" id="dashboard">
        <header class="content-header"><div><h1>Welcome back, Admin!</h1><p>Manage listings, adoption requests, users, and reports.</p></div><div class="content-actions"><a href="profile.php" class="admin-profile-shortcut" title="My Profile"><?= e(strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1))) ?></a><a class="btn-add" href="#pet-form">+ Add New Pet</a></div></header>
        <div class="stats-container">
            <div class="stat-card"><h3><?= $totalPets ?></h3><p>Total Pets</p></div><div class="stat-card"><h3><?= $availablePets ?></h3><p>Available Pets</p></div><div class="stat-card"><h3><?= $unavailablePets ?></h3><p>Not Available</p></div><div class="stat-card"><h3><?= $totalApplications ?></h3><p>Total Applications</p></div><div class="stat-card"><h3><?= $pendingAdoptions ?></h3><p>Pending</p></div><div class="stat-card"><h3><?= $approvedAdoptions ?></h3><p>Approved</p></div><div class="stat-card"><h3><?= $rejectedAdoptions ?></h3><p>Rejected</p></div><div class="stat-card"><h3><?= $totalUsers ?></h3><p>Users</p></div>
        </div>

        <section class="analysis-section" id="analysis">
            <p><a class="btn-add" href="admin.php?export=applications">Download Applications CSV</a></p>
            <h2>Data Analysis</h2>
            <div class="analysis-grid">
                <div class="analysis-card"><h3>Pet Availability</h3><?php foreach ($statusRows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div>
                <div class="analysis-card"><h3>Gender Count</h3><?php foreach ($genderRows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div>
                <div class="analysis-card"><h3>Pet Type Count</h3><?php foreach ($typeRows as $row): ?><div class="metric-row"><span><?= e($row['label']) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?></div>
                <div class="analysis-card chart-card"><h3>Pet Availability</h3><canvas id="availabilityChart" aria-label="Pet availability chart"></canvas></div>
                <div class="analysis-card chart-card"><h3>Pets by Type</h3><canvas id="petTypeChart" aria-label="Pets by type bar graph"></canvas></div>
                <div class="analysis-card chart-card wide-analysis"><h3>Monthly Applications</h3><canvas id="monthlyApplicationsChart" aria-label="Monthly adoption applications line graph"></canvas></div>
                <div class="analysis-card wide-analysis"><h3>Most Adopted Pets</h3><table class="mini-table"><thead><tr><th>Pet</th><th>Type</th><th>Gender</th><th>Approved/Completed</th></tr></thead><tbody><?php foreach ($mostAdoptedRows as $row): ?><tr><td><strong><?= e($row['name']) ?></strong><br><?= e($row['breed']) ?></td><td><?= e($row['type']) ?></td><td><?= e($row['gender']) ?></td><td><?= (int) $row['total'] ?></td></tr><?php endforeach; ?></tbody></table></div>
            </div>
        </section>

        <section class="form-container" id="pet-form"><h2><?= $editPet ? 'Edit Pet' : 'Add New Pet' ?></h2><form method="post" class="pet-form" enctype="multipart/form-data"><input type="hidden" name="pet_id" value="<?= (int) ($editPet['id'] ?? 0) ?>"><label>Name<input type="text" name="name" value="<?= e($editPet['name'] ?? '') ?>" required></label><label>Type<select name="type" required><?php foreach (['Dog','Cat','Rabbit','Bird','Fish','Reptile','Other'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['type'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label><label>Breed<input type="text" name="breed" value="<?= e($editPet['breed'] ?? '') ?>" required></label><label>Gender<select name="gender" required><?php foreach (['Male','Female','Unknown'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['gender'] ?? 'Unknown') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label><label>Age<input type="text" name="age" value="<?= e($editPet['age'] ?? '') ?>" required></label><label>Size<select name="size" required><?php foreach (['Small','Medium','Large'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['size'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label><label>Status<select name="status" required><?php foreach ($petStatusOptions as $option): ?><option value="<?= $option ?>" <?= ($editPet['status'] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label><label>Spayed/Neutered<select name="spayed_neutered" required><?php foreach (['Yes','No','Unknown'] as $option): ?><option value="<?= $option ?>" <?= ($editPet['spayed_neutered'] ?? 'Unknown') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></label><label>Intake/Rescue Date<input type="date" name="intake_date" value="<?= e($editPet['intake_date'] ?? '') ?>"></label><label class="wide">Image URL<input type="url" name="image_url" value="<?= e($editPet['image_url'] ?? '') ?>"></label><label class="wide">Upload Pet Photo<input type="file" name="pet_image" accept="image/*"></label><label class="wide">Health<textarea name="health" required><?= e($editPet['health'] ?? '') ?></textarea></label><label class="wide">Temperament<textarea name="temperament" placeholder="Example: Friendly, playful, shy around strangers."><?= e($editPet['temperament'] ?? '') ?></textarea></label><label class="wide">Compatibility<textarea name="compatibility" placeholder="Example: Good with children and dogs; not recommended with cats."><?= e($editPet['compatibility'] ?? '') ?></textarea></label><label class="wide">Special Needs<textarea name="special_needs" placeholder="Write None if no special medical or care needs."><?= e($editPet['special_needs'] ?? '') ?></textarea></label><label class="wide">Back Story<textarea name="backstory" required><?= e($editPet['backstory'] ?? '') ?></textarea></label><label class="wide">Condition<textarea name="pet_condition" required><?= e($editPet['pet_condition'] ?? '') ?></textarea></label><label class="checkbox-label"><input type="checkbox" name="vaccinated" <?= !empty($editPet['vaccinated']) ? 'checked' : '' ?>> Vaccinated</label><div class="form-actions"><button class="btn-add" type="submit" name="save_pet"><?= $editPet ? 'Update Pet' : 'Add Pet' ?></button><?php if ($editPet): ?><a class="btn-cancel" href="admin.php#pet-form">Cancel</a><?php endif; ?></div></form></section>

        <section class="table-container" id="pets"><h2>Pet Listings</h2><table><thead><tr><th>Photo</th><th>Name</th><th>Type</th><th>Breed</th><th>Gender</th><th>Size</th><th>Status</th><th>Vaccinated</th><th>Actions</th></tr></thead><tbody><?php while ($pet = $pets->fetch_assoc()): ?><tr><td><img src="<?= e($pet['image_url']) ?>" class="img-thumb" alt="<?= e($pet['name']) ?>"></td><td><strong><?= e($pet['name']) ?></strong></td><td><?= e($pet['type']) ?></td><td><?= e($pet['breed']) ?></td><td><?= e($pet['gender']) ?></td><td><?= e($pet['size']) ?></td><td><span class="badge <?= strtolower(e($pet['status'])) ?>"><?= e($pet['status']) ?></span></td><td><?= $pet['vaccinated'] ? 'Yes' : 'No' ?></td><td class="table-actions"><a class="btn-edit" href="admin.php?edit_pet=<?= (int) $pet['id'] ?>#pet-form">Edit</a><form method="post" onsubmit="return confirm('Delete this pet?');"><input type="hidden" name="pet_id" value="<?= (int) $pet['id'] ?>"><button class="btn-delete" type="submit" name="delete_pet">Delete</button></form></td></tr><?php endwhile; ?></tbody></table></section>

        <section class="table-container" id="requests"><h2>Adoption Requests</h2>
            <?php foreach ($applicationGroups as $group): ?>
                <div class="application-group" id="<?= e($group['id']) ?>">
                    <h3><?= e($group['title']) ?><span class="application-group-count"><?= count($group['rows']) ?></span></h3>
                    <?php if (!$group['rows']): ?><p class="application-group-empty">No requests in this group.</p><?php else: ?>
                        <table><thead><tr><th>Pet</th><th>Applicant</th><th>Contact</th><th>Application Details</th><th>Status</th><th>Decision</th></tr></thead><tbody>
                        <?php foreach ($group['rows'] as $request): ?><tr><td><strong><?= e($request['pet_name']) ?></strong><br><?= e($request['type']) ?> - <?= e($request['breed']) ?></td><td><?= e($request['user_name']) ?><br><?= e($request['address']) ?></td><td><?= e($request['user_email']) ?><br><?= e($request['phone']) ?></td><td><strong>Reason:</strong> <?= e($request['reason']) ?><details class="application-details"><summary>View screening answers</summary><p><strong>Previous adoptions:</strong> <?= (int) $request['previous_adoption_count'] ?></p><?php if (!empty($request['previous_adoption_history'])): ?><ul class="adoption-history"><?php foreach (explode('||', $request['previous_adoption_history']) as $historyItem): ?><li><?= e($historyItem) ?></li><?php endforeach; ?></ul><?php else: ?><p class="adoption-history-empty">No previous approved or completed adoptions recorded.</p><?php endif; ?><p><strong>Age:</strong> <?= (int) ($request['applicant_age'] ?? 0) ?></p><p><strong>Housing:</strong> <?= e($request['housing_status'] ?? 'Not provided') ?></p><p><strong>Landlord permission:</strong> <?= e($request['landlord_permission'] ?? 'Not provided') ?></p><p><strong>Household:</strong> <?= e($request['household_details'] ?? 'Not provided') ?></p><p><strong>Pet experience:</strong> <?= e($request['pet_experience'] ?? 'Not provided') ?></p><p><strong>Care plan:</strong> <?= e($request['care_plan'] ?? 'Not provided') ?></p><p><strong>Agreements:</strong> Terms <?= !empty($request['terms_accepted']) ? 'accepted' : 'not accepted' ?>; privacy <?= !empty($request['privacy_consent']) ? 'accepted' : 'not accepted' ?></p></details></td><td><span class="badge <?= strtolower(str_replace(' ', '-', e($request['status']))) ?>"><?= e($request['status']) ?></span></td><td><form method="post" class="decision-form"><input type="hidden" name="application_id" value="<?= (int) $request['id'] ?>"><textarea name="admin_notes" placeholder="Admin notes"><?= e($request['admin_notes'] ?? '') ?></textarea><select name="application_status"><?php foreach ($statusOptions as $option): ?><option value="<?= $option ?>" <?= $request['status'] === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select><button class="btn-add" type="submit" name="update_application">Save</button></form></td></tr><?php endforeach; ?>
                        </tbody></table>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="table-container" id="users"><h2>User Management</h2><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Phone</th><th>Registered</th><th>Actions</th></tr></thead><tbody><?php while ($user = $users->fetch_assoc()): ?><tr><form method="post"><td><input type="text" name="name" value="<?= e($user['name']) ?>" required></td><td><input type="email" name="email" value="<?= e($user['email']) ?>" required></td><td><select name="role"><option value="USER" <?= strtoupper($user['role']) === 'USER' ? 'selected' : '' ?>>USER</option><option value="ADMIN" <?= strtoupper($user['role']) === 'ADMIN' ? 'selected' : '' ?>>ADMIN</option></select></td><td><?= e($user['phone'] ?? '') ?></td><td><?= e($user['created_at']) ?></td><td class="table-actions"><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>"><button class="btn-edit" type="submit" name="update_user">Save</button><button class="btn-delete" type="submit" name="delete_user" onclick="return confirm('Delete this user?');" <?= $user['email'] === $_SESSION['email'] ? 'disabled' : '' ?>>Delete</button></td></form></tr><?php endwhile; ?></tbody></table></section>
    </main>
</div>
<script>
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

    new Chart(document.querySelector('#monthlyApplicationsChart'), {
        type: 'line',
        data: { labels: monthlyLabels, datasets: [{ label: 'Applications', data: monthlyValues, borderColor: '#3b141c', backgroundColor: 'rgba(243, 150, 28, 0.2)', fill: true, tension: 0.3, pointBackgroundColor: '#f3961c', pointRadius: 5 }] },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
});
</script>
</body>
</html>
