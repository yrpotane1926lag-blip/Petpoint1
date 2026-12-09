<?php
session_start();
require_once 'config.php';
require_once 'mailer.php';
require_once __DIR__ . '/phone.php';

if (!isset($_SESSION['email'])) {
    header("Location: index.php");
    exit();
}

$contactEmail = "yrpotane1926lag@student.fatima.edu.ph";
$contactNumber = "09123456789";
$userEmail = $_SESSION['email'];
$_SESSION['adoption_submit_csrf'] ??= bin2hex(random_bytes(32));

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function petBrowseUrl(array $query, array $overrides = []): string
{
    return 'adopt.php?' . http_build_query(array_replace($query, $overrides)) . '#pet-search';
}

function petSearchTerm(string $query): string
{
    return '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

$browseQuery = [];
foreach (['search', 'type', 'breed', 'size', 'gender', 'vaccinated'] as $key) {
    $browseQuery[$key] = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}
$requestedTab = $_GET['tab'] ?? match ($_GET['status'] ?? '') {
    'Reserved' => 'reserved',
    'Adopted' => 'adopted',
    default => 'accepting',
};
$browseQuery['tab'] = in_array($requestedTab, ['accepting', 'reserved', 'adopted'], true) ? $requestedTab : 'accepting';
$browseQuery['page'] = filter_var($_GET['page'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['track_interaction'])) {
        $petId = (int) ($_POST['pet_id'] ?? 0);
        $interactionType = $_POST['interaction_type'] ?? '';
        $interactionPoints = ['view' => 1, 'favorite' => 4, 'application' => 6];

        if ($petId > 0 && isset($interactionPoints[$interactionType])) {
            $trackStmt = $conn->prepare("INSERT INTO user_pet_interactions (user_email, pet_id, interaction_type, points) VALUES (?, ?, ?, ?)");
            $points = $interactionPoints[$interactionType];
            $trackStmt->bind_param("sisi", $userEmail, $petId, $interactionType, $points);
            $trackStmt->execute();
        }

        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit();
    }

    if (isset($_POST['toggle_favorite'])) {
        $petId = (int) $_POST['pet_id'];
        $favoriteStmt = $conn->prepare("SELECT id FROM favorites WHERE user_email = ? AND pet_id = ?");
        $favoriteStmt->bind_param("si", $userEmail, $petId);
        $favoriteStmt->execute();
        $favorite = $favoriteStmt->get_result()->fetch_assoc();

        if ($favorite) {
            $deleteFavorite = $conn->prepare("DELETE FROM favorites WHERE id = ?");
            $deleteFavorite->bind_param("i", $favorite['id']);
            $deleteFavorite->execute();
            $_SESSION['flash_message'] = 'Pet removed from favorites.';
        } else {
            $insertFavorite = $conn->prepare("INSERT IGNORE INTO favorites (user_email, pet_id) VALUES (?, ?)");
            $insertFavorite->bind_param("si", $userEmail, $petId);
            $insertFavorite->execute();
            $trackStmt = $conn->prepare("INSERT INTO user_pet_interactions (user_email, pet_id, interaction_type, points) VALUES (?, ?, 'favorite', 4)");
            $trackStmt->bind_param("si", $userEmail, $petId);
            $trackStmt->execute();
            $_SESSION['flash_message'] = 'Pet added to favorites.';
        }

        header('Location: ' . petBrowseUrl($browseQuery));
        exit();
    }

    if (isset($_POST['submit_application'])) {
        $csrf = $_POST['adoption_submit_csrf'] ?? '';
        if (!is_string($csrf) || !hash_equals($_SESSION['adoption_submit_csrf'], $csrf)) {
            http_response_code(403);
            exit('Reload the application form and try again.');
        }
        $petId = (int) $_POST['pet_id'];
        $userName = trim($_POST['user_name']);
        $phone = normalizePhilippineMobile(is_string($_POST['phone'] ?? null) ? $_POST['phone'] : '');
        if ($phone === null) {
            $_SESSION['flash_message'] = 'Enter the 10 digits after +63, starting with 9.';
            header('Location: adopt.php#pets');
            exit();
        }
        $address = trim($_POST['address']);
        $reason = trim($_POST['reason']);
        $homeType = trim($_POST['home_type']);
        $hasPets = trim($_POST['has_pets']);
        $applicantAge = (int) ($_POST['applicant_age'] ?? 0);
        $housingStatus = trim($_POST['housing_status'] ?? '');
        $landlordPermission = trim($_POST['landlord_permission'] ?? '');
        $householdDetails = trim($_POST['household_details'] ?? '');
        $petExperience = trim($_POST['pet_experience'] ?? '');
        $carePlan = trim($_POST['care_plan'] ?? '');
        $termsAccepted = isset($_POST['terms_accepted']) ? 1 : 0;
        $privacyConsent = isset($_POST['privacy_consent']) ? 1 : 0;

        if ($applicantAge < 18 || $applicantAge > 120 || $housingStatus === '' || $householdDetails === '' || $petExperience === '' || $carePlan === '' || !$termsAccepted || !$privacyConsent) {
            $_SESSION['flash_message'] = 'Please complete every required adoption question and accept both agreements.';
            header("Location: adopt.php#pets");
            exit();
        }

        if ($housingStatus === 'Rent' && $landlordPermission !== 'Yes') {
            $_SESSION['flash_message'] = 'Rental applicants need landlord permission before submitting an adoption application.';
            header("Location: adopt.php#pets");
            exit();
        }

        $idFile = $_FILES['id_proof'] ?? [];
        $idPath = $idFile['tmp_name'] ?? '';
        $idDocument = false;
        $idType = false;
        if (($idFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_string($idPath) && is_uploaded_file($idPath)
            && ($idFile['size'] ?? 0) > 0 && $idFile['size'] <= 2 * 1024 * 1024) {
            $idType = mime_content_type($idPath);
            if (in_array($idType, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
                $idDocument = file_get_contents($idPath);
            }
        }
        if ($idDocument === false || $idDocument === '') {
            $_SESSION['flash_message'] = 'Upload one valid ID as a JPG, PNG, or PDF (maximum 2 MB).';
            header('Location: adopt.php#pets');
            exit();
        }

        try {
            $conn->begin_transaction();
            // Serialize applications and admin selections for this pet.
            $petLookup = $conn->prepare("SELECT name, breed, type, status FROM pets WHERE id = ? FOR UPDATE");
            $petLookup->execute([$petId]);
            $pet = $petLookup->get_result()->fetch_assoc();
            if (!$pet || !in_array($pet['status'], ['Available', 'Pending'], true)) {
                $conn->rollback();
                $_SESSION['flash_message'] = 'This pet is no longer accepting applications.';
                header('Location: adopt.php#pets');
                exit();
            }
            $active = $conn->prepare("SELECT status FROM adoption_applications WHERE pet_id = ?
                AND (status IN ('Approved', 'Completed') OR (user_email = ? AND status IN ('Pending', 'Under Review')))
                ORDER BY status IN ('Approved', 'Completed') DESC LIMIT 1");
            $active->execute([$petId, $userEmail]);
            if ($existing = $active->get_result()->fetch_assoc()) {
                $conn->rollback();
                $alreadyQueued = in_array($existing['status'], ['Pending', 'Under Review'], true);
                $_SESSION['flash_message'] = $alreadyQueued
                    ? 'You already have an application in this queue.'
                    : 'This pet is no longer accepting applications.';
                $openProfile = $alreadyQueued && ($_SERVER['HTTP_X_PETPOINT_UPDATE'] ?? '') !== '1';
                header($openProfile ? 'Location: profile.php' : 'Location: ' . petBrowseUrl($browseQuery));
                exit();
            }
            $stmt = $conn->prepare("
                INSERT INTO adoption_applications
                    (pet_id, user_email, user_name, phone, address, reason, home_type, has_pets, applicant_age, housing_status, landlord_permission, household_details, pet_experience, care_plan, terms_accepted, privacy_consent)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("isssssssisssssii", $petId, $userEmail, $userName, $phone, $address, $reason, $homeType, $hasPets, $applicantAge, $housingStatus, $landlordPermission, $householdDetails, $petExperience, $carePlan, $termsAccepted, $privacyConsent);
            $stmt->execute();
            $applicationId = $conn->insert_id;

            $proof = $conn->prepare("INSERT INTO adoption_id_proofs (application_id, content_type, document) VALUES (?, ?, ?)");
            $blob = null;
            $proof->bind_param("isb", $applicationId, $idType, $blob);
            $proof->send_long_data(2, $idDocument);
            $proof->execute();

            $trackStmt = $conn->prepare("INSERT INTO user_pet_interactions (user_email, pet_id, interaction_type, points) VALUES (?, ?, 'application', 6)");
            $trackStmt->bind_param("si", $userEmail, $petId);
            $trackStmt->execute();

            $historyStmt = $conn->prepare("INSERT INTO application_status_history (application_id, status, notes, changed_by) VALUES (?, 'Pending', 'Application submitted by user.', ?)");
            $historyStmt->bind_param("is", $applicationId, $userEmail);
            $historyStmt->execute();

            $conn->query("UPDATE pets SET status = 'Pending' WHERE id = {$petId} AND status = 'Available'");
            $conn->commit();
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            error_log('[PetPoint] Adoption application save failed (database error ' . $exception->getCode() . ').');
            $_SESSION['flash_message'] = 'Your application was not saved. Please try again.';
            header('Location: adopt.php#pets');
            exit();
        }

        $subject = "New PetPoint Adoption Application";
        $message = "New adoption application\n\n"
            . "Pet: {$pet['name']} ({$pet['type']} - {$pet['breed']})\n"
            . "Applicant: {$userName}\n"
            . "Email: {$userEmail}\n"
            . "Phone: {$phone}\n"
            . "Address: {$address}\n"
            . "Home Type: {$homeType}\n"
            . "Has Other Pets: {$hasPets}\n\n"
            . "Age: {$applicantAge}\n"
            . "Housing Status: {$housingStatus}\n"
            . "Landlord Permission: {$landlordPermission}\n"
            . "Household: {$householdDetails}\n"
            . "Pet Experience: {$petExperience}\n"
            . "Care Plan: {$carePlan}\n\n"
            . "Reason:\n{$reason}\n";
        sendPetPointMail($contactEmail, $subject, $message, $userEmail);

        $_SESSION['flash_message'] = 'Application submitted. You are in the queue for admin review.';
        if (($_SERVER['HTTP_X_PETPOINT_UPDATE'] ?? '') === '1') {
            $_SESSION['application_submitted'] = true;
            header('Location: ' . petBrowseUrl($browseQuery), true, 303);
        } else {
            header('Location: profile.php');
        }
        exit();
    }
}

$type = $browseQuery['type'];
$breed = $browseQuery['breed'];
$size = $browseQuery['size'];
$gender = $browseQuery['gender'];
$vaccinated = $browseQuery['vaccinated'];
$search = $browseQuery['search'];
$tab = $browseQuery['tab'];
$petTabs = ['accepting' => 'Accepting Applications', 'reserved' => 'Reserved', 'adopted' => 'Already Adopted'];

$where = [match ($tab) {
    'reserved' => "status = 'Reserved'",
    'adopted' => "status = 'Adopted'",
    default => "status IN ('Available', 'Pending')",
}];
$params = [];

if ($type !== '') { $where[] = "type = ?"; $params[] = $type; }
if ($breed !== '') { $where[] = "breed LIKE ? ESCAPE '!'"; $params[] = petSearchTerm($breed); }
if ($size !== '') { $where[] = "size = ?"; $params[] = $size; }
if ($gender !== '') { $where[] = "gender = ?"; $params[] = $gender; }
if (in_array($vaccinated, ['0', '1'], true)) { $where[] = "vaccinated = ?"; $params[] = $vaccinated; }
if ($search !== '') {
    $where[] = "(name LIKE ? ESCAPE '!' OR breed LIKE ? ESCAPE '!' OR type LIKE ? ESCAPE '!')";
    $term = petSearchTerm($search);
    array_push($params, $term, $term, $term);
}

$condition = implode(' AND ', $where);
$countStmt = $conn->prepare("SELECT COUNT(*) FROM pets WHERE {$condition}");
$countStmt->execute($params);
$petTotal = (int) $countStmt->get_result()->fetch_row()[0];
$perPage = 12;
$pageCount = max(1, (int) ceil($petTotal / $perPage));
$page = min($browseQuery['page'], $pageCount);
$browseQuery['page'] = $page;
$offset = ($page - 1) * $perPage;
$petStmt = $conn->prepare("SELECT * FROM pets WHERE {$condition}
    ORDER BY FIELD(status, 'Available', 'Pending', 'Reserved', 'Adopted'), name, id LIMIT {$perPage} OFFSET {$offset}");
$petStmt->execute($params);
$petRows = $petStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$hasMoreFilters = $breed !== '' || $size !== '' || $gender !== '' || $vaccinated !== '';
$hasFilters = $hasMoreFilters || $search !== '' || $type !== '';
$petCountLabel = number_format($petTotal) . ($petTotal === 1 ? ' pet' : ' pets') . match (true) {
    $hasFilters => $petTotal === 1 ? ' matches your search' : ' match your search',
    $tab === 'adopted' => ' already adopted',
    $tab === 'reserved' => ' reserved',
    default => ' accepting applications',
};
$showRecommendations = $tab === 'accepting' && $page === 1 && !$hasFilters;

$applicationIdsByPet = [];
$applicationStmt = $conn->prepare("SELECT id, pet_id FROM adoption_applications
    WHERE user_email = ? AND status IN ('Pending', 'Under Review', 'Approved', 'Completed') ORDER BY id DESC");
$applicationStmt->execute([$userEmail]);
foreach ($applicationStmt->get_result() as $application) {
    $applicationIdsByPet[(int) $application['pet_id']] ??= (int) $application['id'];
}

$favoriteRows = [];
$favoriteStmt = $conn->prepare("SELECT pet_id FROM favorites WHERE user_email = ?");
$favoriteStmt->bind_param("s", $userEmail);
$favoriteStmt->execute();
$favoriteResult = $favoriteStmt->get_result();
while ($favorite = $favoriteResult->fetch_assoc()) {
    $favoriteRows[(int) $favorite['pet_id']] = true;
}

$typePreferences = [];
$breedPreferences = [];
$sizePreferences = [];
$preferenceStmt = $conn->prepare("SELECT p.type, p.breed, p.size, SUM(i.points) AS total_points FROM user_pet_interactions i JOIN pets p ON p.id = i.pet_id WHERE i.user_email = ? GROUP BY p.type, p.breed, p.size");
$preferenceStmt->bind_param("s", $userEmail);
$preferenceStmt->execute();
$preferenceResult = $preferenceStmt->get_result();
while ($preference = $preferenceResult->fetch_assoc()) {
    $points = (int) $preference['total_points'];
    $typePreferences[$preference['type']] = ($typePreferences[$preference['type']] ?? 0) + ($points * 3);
    $breedPreferences[$preference['breed']] = ($breedPreferences[$preference['breed']] ?? 0) + ($points * 5);
    $sizePreferences[$preference['size']] = ($sizePreferences[$preference['size']] ?? 0) + ($points * 2);
}

$recommendedPets = [];
if ($showRecommendations && ($typePreferences || $breedPreferences || $sizePreferences)) {
    $availablePets = $conn->query("SELECT * FROM pets WHERE status = 'Available'");
    while ($pet = $availablePets->fetch_assoc()) {
        $score = ($typePreferences[$pet['type']] ?? 0) + ($breedPreferences[$pet['breed']] ?? 0) + ($sizePreferences[$pet['size']] ?? 0);
        if ($score > 0) {
            $pet['recommendation_score'] = $score;
            $recommendedPets[] = $pet;
        }
    }
    usort($recommendedPets, fn($first, $second) => $second['recommendation_score'] <=> $first['recommendation_score']);
    $recommendedPets = array_slice($recommendedPets, 0, 4);
}

$flash = $_SESSION['flash_message'] ?? '';
$applicationSubmitted = !empty($_SESSION['application_submitted']);
unset($_SESSION['flash_message'], $_SESSION['application_submitted']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | Adopt</title>
    <link rel="stylesheet" href="adopt.css?v=<?= filemtime(__DIR__ . '/adopt.css') ?>">
    <link rel="stylesheet" href="page-actions.css?v=<?= filemtime(__DIR__ . '/page-actions.css') ?>">
    <link rel="stylesheet" href="footer-credits.css?v=<?= filemtime(__DIR__ . '/footer-credits.css') ?>">
    <link rel="stylesheet" href="navbar-profile.css?v=<?= filemtime(__DIR__ . '/navbar-profile.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="https://unicons.iconscout.com/release/v4.2.0/css/line.css">
    <script src="adopt.js?v=<?= filemtime(__DIR__ . '/adopt.js') ?>" defer></script>
    <script src="page-actions.js?v=<?= filemtime(__DIR__ . '/page-actions.js') ?>" defer></script>
    <script src="navbar-profile.js?v=<?= filemtime(__DIR__ . '/navbar-profile.js') ?>" defer></script>
</head>
<body class="pet-browse-page">
    <header>
        <nav class="navbar section-content">
            <a href="index.php" class="nav-logo"><h2 class="logo-text"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2></a>
            <ul class="nav-menu">
                <button id="menu-close-button" class="fas fa-times" type="button" aria-label="Close menu"></button>
                <li class="nav-item"><a href="index.php#home" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Home</a></li>
                <li class="nav-item"><a href="index.php#about" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>About</a></li>
                <li class="nav-item"><a href="#pets" class="nav-link" aria-current="page"><span class="nav-paw" aria-hidden="true">🐾</span>Pets</a></li>
                <li class="nav-item"><a href="profile.php" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>My Profile</a></li>
                <li class="nav-item"><a href="terms.php" class="nav-link open-policy-modal"><span class="nav-paw" aria-hidden="true">🐾</span>Terms</a></li>
                <li class="nav-item"><a href="#contact" class="nav-link open-contact-modal"><span class="nav-paw" aria-hidden="true">🐾</span>Contact Us</a></li>
            </ul>
            <div class="nav-auth">
                <span class="user-name"><?= e($_SESSION['name'] ?? 'User') ?></span>
                <a href="profile.php" class="navbar-profile" aria-label="My Profile" title="My Profile">
                    <i class="uil uil-user-circle" aria-hidden="true"></i>
                </a>
                <a href="logout.php" class="login-btn"><span class="nav-paw" aria-hidden="true">🐾</span>Logout</a>
                <?php if (($_SESSION['role'] ?? '') === 'ADMIN'): ?>
                    <a href="admin.php" class="admin-shortcut" title="Admin Dashboard"><i class="uil uil-setting"></i></a>
                <?php endif; ?>
            </div>
            <button id="menu-open-button" class="fas fa-bars" type="button" aria-label="Open menu"></button>
        </nav>
    </header>

    <main class="adoption-section" data-live-page>
        <section class="pets-banner" id="pets" aria-labelledby="pets-heading">
            <img class="pets-banner-photo" src="img/pets-banner.webp" alt="" width="1440" height="785" fetchpriority="high">
            <div class="pets-banner-content">
                <h1 id="pets-heading"><span aria-hidden="true">&#128062;</span>&nbsp;Find a Pet to Adopt&nbsp;<span aria-hidden="true">&#128062;</span></h1>
                <p>Meet the pets looking for a home.</p>
            </div>
        </section>

        <div class="pet-search-band" id="pet-search">
        <?php if ($flash): ?><div class="flash-message" role="status" <?= $applicationSubmitted ? 'data-application-submitted' : '' ?>><?= e($flash) ?></div><?php endif; ?>
        <nav class="pet-status-tabs" aria-label="Pet availability">
            <?php foreach ($petTabs as $value => $label): ?>
                <a href="<?= e(petBrowseUrl($browseQuery, ['tab' => $value, 'page' => 1])) ?>" <?= $tab === $value ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <form class="filter-bar pet-browse-filters" method="get" action="adopt.php#pet-search" role="search" aria-label="Search pets">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <div class="pet-filter-main">
                <label class="pet-search-field">Search pets<input type="search" name="search" placeholder="Pet name, breed, or type" value="<?= e($search) ?>"></label>
                <label>Pet type<select name="type"><option value="">All types</option><?php foreach (['Dog' => 'Dogs', 'Cat' => 'Cats', 'Rabbit' => 'Rabbits', 'Bird' => 'Birds', 'Fish' => 'Fish', 'Reptile' => 'Reptiles', 'Other' => 'Other'] as $value => $label): ?><option value="<?= $value ?>" <?= $type === (string) $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
                <button type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>
            </div>
            <details class="pet-more-filters" <?= $hasMoreFilters ? 'open' : '' ?>>
                <summary>More filters</summary>
                <div class="pet-filter-options">
                    <label>Breed<input type="text" name="breed" value="<?= e($breed) ?>"></label>
                    <label>Size<select name="size"><option value="">All sizes</option><?php foreach (['Small' => 'Small', 'Medium' => 'Medium', 'Large' => 'Large'] as $value => $label): ?><option value="<?= $value ?>" <?= $size === (string) $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
                    <label>Gender<select name="gender"><option value="">All genders</option><?php foreach (['Male' => 'Male', 'Female' => 'Female', 'Unknown' => 'Unknown'] as $value => $label): ?><option value="<?= $value ?>" <?= $gender === (string) $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
                    <label>Vaccination<select name="vaccinated"><option value="">Any status</option><?php foreach (['1' => 'Vaccinated', '0' => 'Not vaccinated'] as $value => $label): ?><option value="<?= $value ?>" <?= $vaccinated === (string) $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
                </div>
            </details>
            <?php if ($hasFilters): ?><a class="pet-clear-filters" href="<?= e(petBrowseUrl(['tab' => $tab])) ?>">Clear filters</a><?php endif; ?>
        </form>
        </div>

        <?php
        $cardGroups = $recommendedPets ? ['recommended' => $recommendedPets] : [];
        $cardGroups['results'] = $petRows;
        ?>
        <?php foreach ($cardGroups as $group => $cards): ?>
            <?php $isRecommendation = $group === 'recommended'; ?>
            <section class="pet-listing-section<?= $isRecommendation ? ' pet-recommendations' : '' ?>" aria-labelledby="pet-<?= $group ?>-heading">
                <div class="pet-results-heading">
                    <h2 id="pet-<?= $group ?>-heading"><?= $isRecommendation ? 'Recommended for You' : e($petTabs[$tab]) ?></h2>
                    <?php if (!$isRecommendation): ?><p><?= e($petCountLabel) ?></p><?php endif; ?>
                </div>
                <?php if (!$cards): ?>
                    <p class="empty-state"><?= $hasFilters ? 'No pets match your filters.' : 'No pets in this section yet.' ?></p>
                <?php endif; ?>
                <div class="pet-container pet-browse-grid">
                    <?php foreach ($cards as $pet): ?>
                        <?php
                        $petId = (int) $pet['id'];
                        $isFavorite = isset($favoriteRows[$petId]);
                        $applicationId = $applicationIdsByPet[$petId] ?? null;
                        $canApply = in_array($pet['status'], ['Available', 'Pending'], true);
                        ?>
                        <article class="pet-card">
                            <div class="pet-image"><img src="<?= e($pet['image_url']) ?>" alt="<?= e($pet['name']) ?>" loading="lazy"></div>
                            <div class="pet-details">
                                <h3 class="pet-name"><?= e($pet['name']) ?></h3>
                                <p class="pet-breed"><?= e($pet['breed']) ?> &bull; <?= e($pet['age']) ?> &bull; <?= e($pet['size']) ?></p>
                                <span class="status-tag <?= strtolower(e($pet['status'])) ?>"><?= $canApply ? 'Accepting Applications' : e($pet['status']) ?></span>
                                <div class="pet-browse-actions">
                                    <?php if ($applicationId !== null): ?>
                                        <a class="btn-adopt pet-primary-action" href="profile.php?application=<?= $applicationId ?>#application-<?= $applicationId ?>">View My Application</a>
                                    <?php elseif ($canApply): ?>
                                        <button class="btn-adopt pet-primary-action" type="button" data-open-adopt data-pet-id="<?= $petId ?>" data-pet-name="<?= e($pet['name']) ?>">Apply to Adopt</button>
                                    <?php endif; ?>
                                    <button class="btn-details" type="button" data-open-details data-pet-id="<?= (int) $pet['id'] ?>" data-application-id="<?= $applicationId ?? '' ?>" data-status="<?= e($pet['status']) ?>" data-name="<?= e($pet['name']) ?>" data-health="<?= e($pet['health']) ?>" data-backstory="<?= e($pet['backstory']) ?>" data-condition="<?= e($pet['pet_condition']) ?>" data-temperament="<?= e($pet['temperament'] ?? 'Not provided') ?>" data-compatibility="<?= e($pet['compatibility'] ?? 'Not provided') ?>" data-spayed-neutered="<?= e($pet['spayed_neutered'] ?? 'Unknown') ?>" data-special-needs="<?= e($pet['special_needs'] ?? 'None reported') ?>" data-intake-date="<?= e($pet['intake_date'] ?? 'Not provided') ?>" data-vaccinated="<?= petVaccinationLabel($pet['vaccinated']) ?>">Details</button>
                                    <?php if ($canApply): ?>
                                        <form method="post" action="<?= e(petBrowseUrl($browseQuery)) ?>" class="favorite-form">
                                            <input type="hidden" name="pet_id" value="<?= $petId ?>">
                                            <button class="btn-favorite <?= $isFavorite ? 'is-favorite' : '' ?>" type="submit" name="toggle_favorite" aria-label="<?= $isFavorite ? 'Remove favorite' : 'Add favorite' ?>" title="<?= $isFavorite ? 'Remove favorite' : 'Add favorite' ?>"><i class="fa-solid fa-heart" aria-hidden="true"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if (!$isRecommendation && $pageCount > 1): ?>
                    <nav class="pet-pagination" aria-label="Pet listing pagination">
                        <?php if ($page > 1): ?><a href="<?= e(petBrowseUrl($browseQuery, ['page' => $page - 1])) ?>" rel="prev">Previous</a><?php endif; ?>
                        <span>Page <?= $page ?> of <?= $pageCount ?></span>
                        <?php if ($page < $pageCount): ?><a href="<?= e(petBrowseUrl($browseQuery, ['page' => $page + 1])) ?>" rel="next">Next</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

    </main>

    <footer class="site-footer" id="contact">
        <a class="footer-brand" href="index.php"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</a>
        <div class="footer-contact-links"><a href="mailto:<?= e($contactEmail) ?>"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Email</span> <?= e($contactEmail) ?></a><a href="tel:<?= e($contactNumber) ?>"><i class="fa-solid fa-phone" aria-hidden="true"></i><span>Phone</span> <?= e($contactNumber) ?></a></div>
        <?php require __DIR__ . '/footer-credits.php'; ?>
    </footer>

    <div class="modal" id="adoptModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="adoptionApplicationTitle" aria-describedby="adoptPetName">
        <div class="modal-panel application-modal-panel">
            <button class="modal-close" type="button" aria-label="Close adoption application" data-close-modal>&times;</button>
            <h2 id="adoptionApplicationTitle">Adoption Application</h2>
            <p class="modal-subtitle" id="adoptPetName"></p>
            <form method="post" action="<?= e(petBrowseUrl($browseQuery)) ?>" enctype="multipart/form-data" class="adoption-application-form" data-live-form>
                <input type="hidden" name="adoption_submit_csrf" value="<?= e($_SESSION['adoption_submit_csrf']) ?>">
                <input type="hidden" name="pet_id" id="adoptPetId">

                <fieldset class="application-section">
                    <legend>Applicant details</legend>
                    <div class="application-fields">
                        <label class="application-wide">Full name<input type="text" name="user_name" autocomplete="name" value="<?= e($_SESSION['name'] ?? '') ?>" required></label>
                        <label>Philippine mobile number<span class="phone-field"><span class="phone-prefix">+63</span><input type="tel" name="phone" inputmode="numeric" autocomplete="off" pattern="9[0-9]{9}" maxlength="10" placeholder="9123456789" title="Enter 10 digits starting with 9" required></span></label>
                        <label>Age<input type="number" name="applicant_age" min="18" max="120" required></label>
                        <label class="application-wide">Address<textarea name="address" autocomplete="street-address" required></textarea></label>
                    </div>
                </fieldset>

                <fieldset class="application-section">
                    <legend>Home and household</legend>
                    <div class="application-fields">
                        <label>Home type<select name="home_type" required><option value="">Select one</option><option value="House">House</option><option value="Apartment">Apartment</option><option value="Condo">Condo</option><option value="Other">Other</option></select></label>
                        <label>Housing status<select name="housing_status" required><option value="">Select one</option><option value="Own">I own the home</option><option value="Rent">I rent the home</option><option value="Family">I live with family</option><option value="Other">Other</option></select></label>
                        <label>Do you have landlord permission?<select name="landlord_permission" required><option value="">Select one</option><option value="Yes">Yes</option><option value="No">No</option><option value="Not Applicable">Not applicable</option></select></label>
                        <label>Do you have other pets?<select name="has_pets" required><option value="">Select one</option><option value="Yes">Yes</option><option value="No">No</option></select></label>
                        <label class="application-wide">Who lives in your household?<textarea name="household_details" placeholder="Example: 2 adults, 1 child age 8" required></textarea></label>
                    </div>
                </fieldset>

                <fieldset class="application-section">
                    <legend>Adoption and care plan</legend>
                    <div class="application-fields">
                        <label class="application-wide">Why do you want to adopt this pet?<textarea name="reason" required></textarea></label>
                        <label class="application-wide">Previous pet experience<textarea name="pet_experience" placeholder="Describe pets you have cared for before, or write None." required></textarea></label>
                        <label class="application-wide">Daily care plan<textarea name="care_plan" placeholder="Describe feeding, exercise, grooming, and veterinary care." required></textarea></label>
                    </div>
                </fieldset>

                <fieldset class="application-section">
                    <legend>Identity and agreements</legend>
                    <div class="application-fields">
                        <label class="application-wide">Proof of identity
                            <input type="file" name="id_proof" accept=".jpg,.jpeg,.png,.pdf" aria-describedby="id-proof-help" required>
                            <small id="id-proof-help">One valid ID, JPG, PNG, or PDF, up to 2 MB. Only authorized administrators can download it for identity verification.</small>
                        </label>
                        <label class="consent-label application-wide"><input type="checkbox" name="terms_accepted" value="1" required> <span>I agree to the <a href="terms.php" class="open-policy-modal">Responsible Adoption Terms</a> and will provide lifelong care.</span></label>
                        <label class="consent-label application-wide"><input type="checkbox" name="privacy_consent" value="1" required> <span>I agree to the <a href="terms.php" class="open-policy-modal">Privacy Policy</a> for adoption processing and recommendations.</span></label>
                    </div>
                </fieldset>

                <div class="application-submit">
                    <button class="submit-btn" type="submit" name="submit_application">Submit Application</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="detailsModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="detailsName">
        <div class="modal-panel details-modal-panel">
            <button class="modal-close" type="button" data-close-modal>&times;</button>
            <p class="detail-kicker">Pet profile</p>
            <h2 id="detailsName">Pet Details</h2>
            <p class="details-intro">Health, personality, and care information</p>
            <dl class="details-list">
                <div class="detail-item"><dt>Health</dt><dd id="detailsHealth"></dd></div>
                <div class="detail-item"><dt>Temperament</dt><dd id="detailsTemperament"></dd></div>
                <div class="detail-item"><dt>Compatibility</dt><dd id="detailsCompatibility"></dd></div>
                <div class="detail-item"><dt>Spayed / Neutered</dt><dd id="detailsSpayedNeutered"></dd></div>
                <div class="detail-item"><dt>Special Needs</dt><dd id="detailsSpecialNeeds"></dd></div>
                <div class="detail-item"><dt>Intake Date</dt><dd id="detailsIntakeDate"></dd></div>
                <div class="detail-item"><dt>Back Story</dt><dd id="detailsBackstory"></dd></div>
                <div class="detail-item"><dt>Condition</dt><dd id="detailsCondition"></dd></div>
                <div class="detail-item"><dt>Vaccinated</dt><dd id="detailsVaccinated"></dd></div>
            </dl>
            <div class="details-actions">
                <p id="detailsAdoptHint">Ready to meet your new companion?</p>
                <button class="submit-btn details-adopt-button" id="detailsAdoptButton" type="button">Apply to Adopt</button>
                <a class="btn-adopt details-adopt-button" id="detailsApplicationLink" href="profile.php" hidden>View My Application</a>
            </div>
        </div>
    </div>

    <div class="modal" id="policyModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="policyModalTitle">
        <div class="modal-panel policy-modal-panel">
            <button class="modal-close" type="button" data-close-modal>&times;</button>
            <p class="policy-modal-kicker">PetPoint policy</p>
            <h2 id="policyModalTitle">Terms and Privacy Policy</h2>
            <h3>Responsible Adoption</h3><p>Applicants must provide truthful information and commit to safe shelter, food, veterinary care, exercise, and responsible lifelong care. Pets must not be abandoned, harmed, or resold.</p>
            <h3>Information We Collect</h3><p>PetPoint collects account, contact, and adoption application information only when needed for adoption management. Adoption applications include an ID document for identity verification by authorized administrators.</p>
            <h3>How We Use Information</h3><p>Information is used to process applications, contact applicants, manage pet records, and provide account features. Only authorized administrators can review adoption records.</p>
            <h3>Recommendations</h3><p>PetPoint may use pet views, favorites, and applications to suggest similar available pets. Recommendations never automatically approve or reject an adoption application.</p>
            <h3>Data Protection</h3><p>Passwords are securely hashed. The system uses role-based access and prepared database queries to help protect records.</p>
            <h3>Consent</h3><p>By submitting an application, you confirm that your information is accurate and you agree to these terms and privacy conditions.</p>
        </div>
    </div>
    <div class="modal contact-modal" id="contactModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="contactModalTitle">
        <div class="modal-panel contact-modal-panel">
            <button class="modal-close" type="button" data-close-modal aria-label="Close contact details">&times;</button>
            <p class="policy-modal-kicker">PetPoint support</p>
            <h2 id="contactModalTitle">Contact Us</h2>
            <a href="mailto:<?= e($contactEmail) ?>"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Email</span> <?= e($contactEmail) ?></a>
            <a href="tel:<?= e($contactNumber) ?>"><i class="fa-solid fa-phone" aria-hidden="true"></i><span>Phone</span> <?= e($contactNumber) ?></a>
        </div>
    </div>
</body>
</html>
