<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | Terms and Privacy</title>
    <link rel="stylesheet" href="adopt.css?v=<?= filemtime(__DIR__ . '/adopt.css') ?>">
</head>
<body>
    <header>
        <nav class="navbar section-content">
            <a href="index.php" class="nav-logo"><h2 class="logo-text"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2></a>
            <div class="nav-auth"><a href="index.php" class="login-btn"><span class="nav-paw" aria-hidden="true">🐾</span>Back to Login</a></div>
        </nav>
    </header>

    <main class="profile-page terms-page">
        <section class="profile-hero">
            <div class="profile-hero-main"><div><p class="section-kicker">PetPoint policy</p><h1>Terms and Privacy Policy</h1><p>Effective date: November 18, 2026</p></div></div>
        </section>
        <section class="profile-panel profile-wide terms-content">
            <h2>Purpose of the System</h2>
            <p>PetPoint helps users browse pets, submit adoption applications, and monitor their application status. Adoption decisions remain subject to administrator review.</p>

            <h2 id="adoption-terms">Responsible Adoption Agreement</h2>
            <p>Applicants agree to provide proper food, safe shelter, veterinary care, exercise, and responsible lifelong care. Applicants must provide truthful information and may not resell, abandon, or harm an adopted pet.</p>

            <h2 id="privacy-policy">Information We Collect</h2>
            <p>PetPoint collects only information needed for account creation and adoption processing, including name, email address, phone number, address, household information, and adoption questionnaire answers.</p>

            <h2>How Information Is Used</h2>
            <p>Adoption applications require one ID document to verify the applicant's identity. It is available only to authorized administrators and is not attached to notification emails.</p>
            <p>Information is used only to process adoption applications, contact applicants, manage pet records, provide account features, and improve relevant pet recommendations. Only authorized administrators can review adoption records.</p>

            <h2>Recommendation Data</h2>
            <p>PetPoint may record pet detail views, favorites, and submitted applications. These interactions are used to show relevant available pets by matching pet type, breed, and size. This is a rule-based recommendation feature, not automated adoption approval.</p>

            <h2>Data Protection</h2>
            <p>Passwords are stored using secure password hashing. The system uses role-based access, prepared database queries, and limited administrator access to help protect user information.</p>

            <h2>Consent</h2>
            <p>By creating an account or submitting an adoption application, you confirm that the information you provide is accurate and you agree to this Terms and Privacy Policy.</p>
        </section>
    </main>
</body>
</html>
