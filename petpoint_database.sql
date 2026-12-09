CREATE DATABASE IF NOT EXISTS user_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE user_db;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'USER',
    phone VARCHAR(30) NULL,
    address TEXT NULL,
    address_parts TEXT NULL,
    email_verified TINYINT(1) NOT NULL DEFAULT 1,
    profile_photo MEDIUMBLOB NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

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
);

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
    CONSTRAINT fk_adoption_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS adoption_id_proofs (
    application_id INT NOT NULL PRIMARY KEY,
    content_type VARCHAR(40) NOT NULL,
    document MEDIUMBLOB NOT NULL,
    FOREIGN KEY (application_id) REFERENCES adoption_applications(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS application_status_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    notes TEXT NULL,
    changed_by VARCHAR(150) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_history_application FOREIGN KEY (application_id) REFERENCES adoption_applications(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reset_user (user_id),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS email_verification_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_verification_user (user_id),
    CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_email VARCHAR(150) NOT NULL,
    pet_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_pet (user_email, pet_id),
    CONSTRAINT fk_favorite_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_pet_interactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_email VARCHAR(150) NOT NULL,
    pet_id INT NOT NULL,
    interaction_type VARCHAR(30) NOT NULL,
    points INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_interaction_user (user_email),
    INDEX idx_interaction_pet (pet_id),
    CONSTRAINT fk_interaction_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS admin_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_email VARCHAR(150) NOT NULL,
    action VARCHAR(120) NOT NULL,
    details TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO pets
    (name, type, breed, gender, age, size, image_url, status, health, backstory, pet_condition, vaccinated)
SELECT 'Bantay', 'Dog', 'Beagle', 'Male', '2 Years Old', 'Medium',
    'https://images.unsplash.com/photo-1543466835-00a7907e9de1?auto=format&fit=crop&w=500',
    'Available', 'Healthy, active, and eating well.',
    'Bantay was rescued near a market and quickly became friendly with volunteers.',
    'Good with people, playful, and needs daily walks.', 1
WHERE NOT EXISTS (SELECT 1 FROM pets WHERE name = 'Bantay' AND breed = 'Beagle');

INSERT INTO pets
    (name, type, breed, gender, age, size, image_url, status, health, backstory, pet_condition, vaccinated)
SELECT 'Muning', 'Cat', 'Persian Cat', 'Female', '1 Year Old', 'Small',
    'https://images.unsplash.com/photo-1514888286974-6c03e2ca1dba?auto=format&fit=crop&w=500',
    'Available', 'Healthy coat, normal appetite, no known illness.',
    'Muning was surrendered by a family that could no longer care for her.',
    'Calm indoor cat, prefers quiet spaces.', 1
WHERE NOT EXISTS (SELECT 1 FROM pets WHERE name = 'Muning' AND breed = 'Persian Cat');

INSERT INTO pets
    (name, type, breed, gender, age, size, image_url, status, health, backstory, pet_condition, vaccinated)
SELECT 'Browny', 'Dog', 'Golden Retriever', 'Male', '3 Years Old', 'Large',
    'https://images.unsplash.com/photo-1583511655857-d19b40a7a54e?auto=format&fit=crop&w=500',
    'Pending', 'Recovering well after basic treatment.',
    'Browny was found wandering and has adjusted well to shelter care.',
    'Gentle, trained with basic commands, best for a home with space.', 0
WHERE NOT EXISTS (SELECT 1 FROM pets WHERE name = 'Browny' AND breed = 'Golden Retriever');
