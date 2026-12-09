<?php
mysqli_report(MYSQLI_REPORT_OFF);
$host = getenv('MYSQLHOST') ?: 'localhost';
$user = getenv('MYSQLUSER') ?: 'root';
$password = getenv('MYSQLPASSWORD') ?: '';
$dbname = getenv('MYSQLDATABASE') ?: 'user_db';
$port = (int) (getenv('MYSQLPORT') ?: 3306);
$usesManagedDatabase = getenv('MYSQLHOST') !== false && getenv('MYSQLHOST') !== '';

$conn = null;
if ($usesManagedDatabase) {
    $conn = new mysqli($host, $user, $password, $dbname, $port);
} else {
    $serverConn = new mysqli($host, $user, $password, '', $port);
    if ($serverConn->connect_error) {
        die("Connection failed. Please start MySQL in XAMPP, then refresh the page.");
    }

    $serverConn->set_charset("utf8mb4");
    $serverConn->query("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $serverConn->close();
    $conn = new mysqli($host, $user, $password, $dbname, $port);
}

if ($conn->connect_error) {
    die($usesManagedDatabase
        ? "Database connection failed. Check the Railway MySQL service variables."
        : "Database connection failed. Please start MySQL in XAMPP, then refresh the page.");
}

$conn->set_charset("utf8mb4");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function ensureColumn(mysqli $conn, string $table, string $column, string $definition): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $columnResult = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    if ($columnResult && $columnResult->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$definition}");
    }
}

function initializePetPointTables(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'USER',
            phone VARCHAR(30) NULL,
            address TEXT NULL,
            address_parts TEXT NULL,
            profile_photo MEDIUMBLOB NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    ensureColumn($conn, 'users', 'created_at', "created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
    ensureColumn($conn, 'users', 'phone', "phone VARCHAR(30) NULL AFTER role");
    ensureColumn($conn, 'users', 'address', "address TEXT NULL AFTER phone");
    ensureColumn($conn, 'users', 'address_parts', "address_parts TEXT NULL AFTER address");
    ensureColumn($conn, 'users', 'email_verified', "email_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER address");
    ensureColumn($conn, 'users', 'profile_photo', "profile_photo MEDIUMBLOB NULL");
    $conn->query("ALTER TABLE users MODIFY COLUMN role VARCHAR(20) NOT NULL DEFAULT 'USER'");
    $conn->query("UPDATE users SET role = UPPER(role)");

    $conn->query("
        CREATE TABLE IF NOT EXISTS pets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            type VARCHAR(50) NOT NULL,
            breed VARCHAR(100) NOT NULL,
            gender VARCHAR(20) NOT NULL DEFAULT 'Unknown',
            age VARCHAR(50) NOT NULL,
            size VARCHAR(20) NOT NULL,
            image_url TEXT NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'Available',
            health TEXT NOT NULL,
            backstory TEXT NOT NULL,
            pet_condition TEXT NOT NULL,
            temperament TEXT NULL,
            compatibility TEXT NULL,
            spayed_neutered VARCHAR(20) NOT NULL DEFAULT 'Unknown',
            special_needs TEXT NULL,
            intake_date DATE NULL,
            vaccinated TINYINT(1) NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    ensureColumn($conn, 'pets', 'gender', "gender VARCHAR(20) NOT NULL DEFAULT 'Unknown' AFTER breed");
    ensureColumn($conn, 'pets', 'temperament', "temperament TEXT NULL AFTER pet_condition");
    ensureColumn($conn, 'pets', 'compatibility', "compatibility TEXT NULL AFTER temperament");
    ensureColumn($conn, 'pets', 'spayed_neutered', "spayed_neutered VARCHAR(20) NOT NULL DEFAULT 'Unknown' AFTER compatibility");
    ensureColumn($conn, 'pets', 'special_needs', "special_needs TEXT NULL AFTER spayed_neutered");
    ensureColumn($conn, 'pets', 'intake_date', "intake_date DATE NULL AFTER special_needs");
    $vaccinationColumn = $conn->query("SHOW COLUMNS FROM pets WHERE Field = 'vaccinated'")->fetch_assoc();
    if ($vaccinationColumn && $vaccinationColumn['Null'] === 'NO') {
        $conn->query("ALTER TABLE pets MODIFY COLUMN vaccinated TINYINT(1) NULL DEFAULT NULL");
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS adoption_applications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pet_id INT NOT NULL,
            user_email VARCHAR(150) NOT NULL,
            user_name VARCHAR(150) NOT NULL,
            phone VARCHAR(30) NOT NULL,
            address TEXT NOT NULL,
            reason TEXT NOT NULL,
            home_type VARCHAR(80) NOT NULL,
            has_pets VARCHAR(20) NOT NULL,
            applicant_age TINYINT UNSIGNED NULL,
            housing_status VARCHAR(30) NULL,
            landlord_permission VARCHAR(20) NULL,
            household_details TEXT NULL,
            pet_experience TEXT NULL,
            care_plan TEXT NULL,
            terms_accepted TINYINT(1) NOT NULL DEFAULT 0,
            privacy_consent TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL DEFAULT 'Pending',
            admin_notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
        )
    ");

    ensureColumn($conn, 'adoption_applications', 'admin_notes', "admin_notes TEXT NULL AFTER status");
    ensureColumn($conn, 'adoption_applications', 'created_at', "created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
    ensureColumn($conn, 'adoption_applications', 'applicant_age', "applicant_age TINYINT UNSIGNED NULL AFTER has_pets");
    ensureColumn($conn, 'adoption_applications', 'housing_status', "housing_status VARCHAR(30) NULL AFTER applicant_age");
    ensureColumn($conn, 'adoption_applications', 'landlord_permission', "landlord_permission VARCHAR(20) NULL AFTER housing_status");
    ensureColumn($conn, 'adoption_applications', 'household_details', "household_details TEXT NULL AFTER landlord_permission");
    ensureColumn($conn, 'adoption_applications', 'pet_experience', "pet_experience TEXT NULL AFTER household_details");
    ensureColumn($conn, 'adoption_applications', 'care_plan', "care_plan TEXT NULL AFTER pet_experience");
    ensureColumn($conn, 'adoption_applications', 'terms_accepted', "terms_accepted TINYINT(1) NOT NULL DEFAULT 0 AFTER care_plan");
    ensureColumn($conn, 'adoption_applications', 'privacy_consent', "privacy_consent TINYINT(1) NOT NULL DEFAULT 0 AFTER terms_accepted");

    // Older approvals were saved as Adopted. Relabel only unfinished approvals.
    $legacyReservations = "p.status = 'Adopted'
        AND EXISTS (SELECT 1 FROM adoption_applications aa WHERE aa.pet_id = p.id AND aa.status = 'Approved')
        AND NOT EXISTS (SELECT 1 FROM adoption_applications aa WHERE aa.pet_id = p.id AND aa.status = 'Completed')";
    if ($conn->query("SELECT 1 FROM pets p WHERE {$legacyReservations} LIMIT 1")->num_rows > 0) {
        $conn->query("UPDATE pets p SET status = 'Reserved' WHERE {$legacyReservations}");
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS adoption_id_proofs (
            application_id INT NOT NULL PRIMARY KEY,
            content_type VARCHAR(40) NOT NULL,
            document MEDIUMBLOB NOT NULL,
            FOREIGN KEY (application_id) REFERENCES adoption_applications(id) ON DELETE CASCADE
        ) ENGINE=InnoDB
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS application_status_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            application_id INT NOT NULL,
            status VARCHAR(30) NOT NULL,
            notes TEXT NULL,
            changed_by VARCHAR(150) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (application_id) REFERENCES adoption_applications(id) ON DELETE CASCADE
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS password_reset_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_reset_user (user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
    $conn->query("ALTER TABLE password_reset_tokens MODIFY user_id INT NOT NULL");
    $conn->query("
        CREATE TABLE IF NOT EXISTS email_verification_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash VARCHAR(255) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_verification_user (user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
    $conn->query("ALTER TABLE email_verification_tokens MODIFY user_id INT NOT NULL");
    $conn->query("ALTER TABLE email_verification_tokens MODIFY token_hash VARCHAR(255) NOT NULL");
    ensureColumn($conn, 'email_verification_tokens', 'attempts', "attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER used_at");

    $conn->query("
        CREATE TABLE IF NOT EXISTS favorites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_email VARCHAR(150) NOT NULL,
            pet_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_pet (user_email, pet_id),
            FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS user_pet_interactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_email VARCHAR(150) NOT NULL,
            pet_id INT NOT NULL,
            interaction_type VARCHAR(30) NOT NULL,
            points INT NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_interaction_user (user_email),
            INDEX idx_interaction_pet (pet_id),
            FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
        )
    ");


    $conn->query("
        CREATE TABLE IF NOT EXISTS admin_activity_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_email VARCHAR(150) NOT NULL,
            action VARCHAR(100) NOT NULL,
            details TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $adminEmail = strtolower(trim(getenv('PETPOINT_ADMIN_EMAIL') ?: ''));
    $adminPassword = getenv('PETPOINT_ADMIN_PASSWORD') ?: '';
    if ($adminEmail !== '' && $adminPassword !== '') {
        $adminCheck = $conn->prepare("SELECT id, password, role FROM users WHERE email = ? LIMIT 1");
        $adminCheck->bind_param("s", $adminEmail);
        $adminCheck->execute();
        $adminExists = $adminCheck->get_result()->fetch_assoc();
    } else {
        $adminExists = null;
    }
    if (!$adminExists && $adminEmail !== '' && $adminPassword !== '') {
        $adminName = 'PetPoint Admin';
        $adminPasswordHash = password_hash($adminPassword, PASSWORD_DEFAULT);
        $adminRole = 'ADMIN';
        $adminInsert = $conn->prepare("INSERT INTO users (name, email, password, role, email_verified) VALUES (?, ?, ?, ?, 1)");
        $adminInsert->bind_param("ssss", $adminName, $adminEmail, $adminPasswordHash, $adminRole);
        $adminInsert->execute();
    } elseif ($adminExists && strtoupper($adminExists['role']) !== 'ADMIN') {
        $adminPasswordHash = password_hash($adminPassword, PASSWORD_DEFAULT);
        $adminRole = 'ADMIN';
        $adminUpdate = $conn->prepare("UPDATE users SET role = ?, password = ?, email_verified = 1 WHERE id = ?");
        $adminUpdate->bind_param("ssi", $adminRole, $adminPasswordHash, $adminExists['id']);
        $adminUpdate->execute();
    } elseif ($adminExists) {
        $verifyAdmin = $conn->prepare("UPDATE users SET email_verified = 1 WHERE id = ? AND email_verified = 0");
        $verifyAdmin->bind_param("i", $adminExists['id']);
        $verifyAdmin->execute();
    }

    $count = $conn->query("SELECT COUNT(*) AS total FROM pets");
    $total = $count ? (int) $count->fetch_assoc()['total'] : 0;

    if ($total === 0) {
        $stmt = $conn->prepare("
            INSERT INTO pets
                (name, type, breed, gender, age, size, image_url, status, health, backstory, pet_condition, vaccinated)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $samplePets = [
            ['Bantay', 'Dog', 'Beagle', 'Male', '2 Years Old', 'Medium', 'https://images.unsplash.com/photo-1543466835-00a7907e9de1?auto=format&fit=crop&w=500', 'Available', 'Healthy, active, and eating well.', 'Bantay was rescued near a market and quickly became friendly with volunteers.', 'Good with people, playful, and needs daily walks.', 1],
            ['Muning', 'Cat', 'Persian Cat', 'Female', '1 Year Old', 'Small', 'https://images.unsplash.com/photo-1514888286974-6c03e2ca1dba?auto=format&fit=crop&w=500', 'Available', 'Healthy coat, normal appetite, no known illness.', 'Muning was surrendered by a family that could no longer care for her.', 'Calm indoor cat, prefers quiet spaces.', 1],
            ['Browny', 'Dog', 'Golden Retriever', 'Male', '3 Years Old', 'Large', 'https://images.unsplash.com/photo-1583511655857-d19b40a7a54e?auto=format&fit=crop&w=500', 'Pending', 'Recovering well after basic treatment.', 'Browny was found wandering and has adjusted well to shelter care.', 'Gentle, trained with basic commands, best for a home with space.', 0],
        ];

        foreach ($samplePets as $pet) {
            $stmt->bind_param("sssssssssssi", $pet[0], $pet[1], $pet[2], $pet[3], $pet[4], $pet[5], $pet[6], $pet[7], $pet[8], $pet[9], $pet[10], $pet[11]);
            $stmt->execute();
        }
    }
}

function petVaccinationLabel($vaccinated): string
{
    return $vaccinated === null ? 'Unknown' : ((int) $vaccinated === 1 ? 'Yes' : 'No');
}

function importPetPhotoListings(mysqli $conn): void
{
    if (!$conn->query("
        CREATE TABLE IF NOT EXISTS petpoint_data_migrations (
            migration_name VARCHAR(100) PRIMARY KEY
        ) ENGINE=InnoDB
    ")) {
        throw new RuntimeException('Could not initialize PetPoint data migrations: ' . $conn->error);
    }
    $migration = '2026-12-09-pet-photo-listings';
    $check = $conn->prepare("SELECT 1 FROM petpoint_data_migrations WHERE migration_name = ?");
    $check->bind_param('s', $migration);
    if (!$check->execute()) {
        throw new RuntimeException('Could not check the pet listing import: ' . $check->error);
    }
    if ($check->get_result()->num_rows > 0) {
        return;
    }

    $pets = [
        ['Fajita', 'Cat', 'fajita.jpg', 'A calico cat with a white chest and a little purple bell.'],
        ['Pepper', 'Dog', 'gallery-2.jpg', 'A speckled gray-and-black dog with upright ears and a wide grin.'],
        ['Cloud', 'Cat', 'gallery-4.jpg', 'A fluffy white-and-gray cat with blue eyes and one paw raised.'],
        ['Gilly', 'Cat', 'gilly.jpg', 'An orange tabby with a white chin, pictured stretched out and lounging.'],
        ['Mateo', 'Dog', 'mateo.jpg', 'A tan dog with pointed ears and a bright blue collar.'],
        ['Pipo', 'Cat', 'pipo.jpg', 'A mostly white cat with darker markings and a blue collar, pictured with eyes closed.'],
        ['Thorman', 'Dog', 'thorman.jpg', 'A black-and-tan dog with a pale chest and ears that stick out to the sides.'],
    ];

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Could not start the pet listing import: ' . $conn->error);
    }
    try {
        // Claim the migration in the same transaction as the inserts.
        $claim = $conn->prepare("INSERT IGNORE INTO petpoint_data_migrations (migration_name) VALUES (?)");
        $claim->bind_param('s', $migration);
        if (!$claim->execute()) {
            throw new RuntimeException('Could not claim the pet listing import: ' . $claim->error);
        }
        if ($claim->affected_rows === 1) {
            $insert = $conn->prepare("
                INSERT INTO pets
                    (name, type, breed, gender, age, size, image_url, status, health, backstory, pet_condition, special_needs, vaccinated)
                SELECT ?, ?, 'Unknown', 'Unknown', 'Unknown', 'Unknown', ?, 'Available',
                    'Not confirmed', ?, 'Not confirmed', 'Not confirmed', NULL
                WHERE NOT EXISTS (SELECT 1 FROM pets WHERE name = ? AND type = ?)
            ");
            foreach ($pets as [$name, $type, $file, $description]) {
                $image = 'img/pet-listings/' . $file;
                $insert->bind_param('ssssss', $name, $type, $image, $description, $name, $type);
                if (!$insert->execute()) {
                    throw new RuntimeException('Could not import a pet listing: ' . $insert->error);
                }
            }
        }
        if (!$conn->commit()) {
            throw new RuntimeException('Could not commit the pet listing import: ' . $conn->error);
        }
    } catch (Throwable $exception) {
        $conn->rollback();
        throw $exception;
    }
}

initializePetPointTables($conn);
importPetPhotoListings($conn);
?>
