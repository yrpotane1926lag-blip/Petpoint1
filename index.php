<?php
session_start();
$googleClientId = getenv('PETPOINT_GOOGLE_CLIENT_ID') ?: '';
if (empty($_SESSION['google_login_csrf'])) {
    $_SESSION['google_login_csrf'] = bin2hex(random_bytes(32));
}

// 1. Kunin ang data mula sa session
$errors = [
    'login' => $_SESSION['login_error'] ?? '',
    'signup' => $_SESSION['signup_error'] ?? '',
    'reset' => $_SESSION['reset_error'] ?? ''
];
$successMessages = [
    'login' => $_SESSION['login_success'] ?? '',
    'reset' => $_SESSION['reset_success'] ?? ''
];
$activeForm = $_SESSION['active_form'] ?? ''; // Gawing empty string ang default

// 2. CRITICAL: I-unset na sila agad dito
// Para sa susunod na refresh, malinis na ulit ang page.
unset($_SESSION['login_error']);
unset($_SESSION['signup_error']);
unset($_SESSION['login_success']);
unset($_SESSION['reset_error'], $_SESSION['reset_success']);
unset($_SESSION['active_form']);

function showerror($error) {
    return !empty($error) ? "<p class='error-message' role='alert'>$error</p>" : '';
}

function showSuccess($message) {
    return !empty($message) ? "<p class='success-message' role='status'>" . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "</p>" : '';
}

function isActiveForm($formName, $activeForm) {
    // Kung walang activeForm, default natin ang login class sa HTML
    if (empty($activeForm) && $formName === 'login') return 'active';
    return $formName === $activeForm ? 'active' : '';
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PET ADOPTION</title>
    <!--Link -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="navbar-profile.css?v=<?= filemtime(__DIR__ . '/navbar-profile.css') ?>">
    <script src="navbar-profile.js?v=<?= filemtime(__DIR__ . '/navbar-profile.js') ?>" defer></script>
</head>
<body>
    <!-- Header| Navbar -->
    <header>
        <nav class="navbar section-content">
            <a href="#" class="nav-logo">
                <h2 class="logo-text"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2>
            </a>
            <ul class="nav-menu">
                <button id="menu-close-button" class="fas fa-times" type="button" aria-label="Close menu"></button>

                <li class="nav-item">
                    <a href="#home" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Home</a>
                </li>
                <li class="nav-item">
                    <a href="#about" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>About</a>
                </li>
                <li class="nav-item">
                    <a href="#gallery" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Gallery</a>
                </li>
                <li class="nav-item">
                    <?php if (isset($_SESSION['email'])): ?>
                        <a href="adopt.php#pets" class="nav-link"><span class="nav-paw" aria-hidden="true">🐾</span>Pets</a>
                    <?php else: ?>
                        <button type="button" class="nav-link" data-open-login><span class="nav-paw" aria-hidden="true">🐾</span>Pets</button>
                    <?php endif; ?>
                </li>
                <li class="nav-item">
                    <a href="#contact" class="nav-link open-contact-modal"><span class="nav-paw" aria-hidden="true">🐾</span>Contact</a>
                </li>
                <?php if (!isset($_SESSION['email'])): ?>
                    <button type="button" class="login-btn"><span class="nav-paw" aria-hidden="true">🐾</span>LOGIN</button>
                <?php endif; ?>
            </ul>
            <?php if (isset($_SESSION['email'])): ?>
                <a href="profile.php" class="navbar-profile home-profile-shortcut" aria-label="My Profile" title="My Profile">
                    <i class="fa-regular fa-circle-user" aria-hidden="true"></i>
                </a>
            <?php endif; ?>
            <button id="menu-open-button" class="fas fa-bars" type="button" aria-label="Open menu"></button>
        </nav>
    </header>
    <!--Popup From-->
    <div class="blur-bg-overlay"></div>
    <div class="form-popup">
        <span class="close-btn material-symbols-rounded">close</span>
        <div class="form-box login">
            <div class="form-details">
                <h2>Welcome to <span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2>
                <p>Sign in to manage your adoptions and find a new best friend.
                </p>
            </div>
            <div class="form-content" <?= isActiveForm('login', $activeForm); ?> id="login-form">
                <h2>LOGIN</h2>
                <?=  showError($errors['login']); ?>
                <?= showSuccess($successMessages['login']); ?>
                <?php if ($googleClientId !== ''): ?>
                    <div id="googleSignInButtonLogin" class="google-signin-button"></div>
                    <form id="googleSignInForm" action="google_auth.php" method="post" hidden>
                        <input type="hidden" name="credential" id="googleCredential">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['google_login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    </form>
                    <div class="auth-divider"><span>or sign in with email</span></div>
                <?php else: ?>
                    <p class="google-setup-note">Google sign-in becomes available after the OAuth Client ID is configured.</p>
                <?php endif; ?>
                <form action="login_signup.php" method="post">
                    <div class="input-field">
                        <label for="loginEmail">Email address</label>
                        <input id="loginEmail" type="email" name="email" autocomplete="email" required>
                    </div>
                    <div class="input-field">
                        <label for="loginPassword">Password</label>
                        <div class="password-field">
                            <input id="loginPassword" type="password" name="password" autocomplete="current-password" required>
                            <button class="password-toggle" type="button" aria-controls="loginPassword" aria-label="Show password" title="Show password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <button type="submit" name="login">Log In</button>
                </form>
                <div class="bottom-link forgot-password-link">
                    <a href="#forgot-password" data-auth-view="reset">Forgot your password?</a>
                </div>
                <div class="bottom-link">
                    Don't have an account?
                    <a href="#signup-form" id="signup-link" data-auth-view="signup">Signup</a>
                </div>
            </div>
        </div>
        <div class="form-box signup">
            <div class="form-details">
                <h2>Create Account</h2>
                <p>Join PetPoint today and start your journey toward finding a loving furry companion.
                </p>
            </div>
            <div class="form-content" <?= isActiveForm('signup', $activeForm); ?> id="signup-form">
                <h2>SIGNUP</h2>
                <?=  showError($errors['signup']); ?>
                <?php if ($googleClientId !== ''): ?>
                    <div id="googleSignInButtonSignup" class="google-signin-button"></div>
                    <p id="googleSignupStatus" class="google-signup-status" role="status" hidden></p>
                    <div class="auth-divider"><span>or sign up with email</span></div>
                <?php else: ?>
                    <p class="google-setup-note">Google sign-up becomes available after the OAuth Client ID is configured.</p>
                <?php endif; ?>
                <form action="login_signup.php" method="post">
                    <?php if ($googleClientId !== ''): ?>
                        <input type="hidden" name="google_credential" id="googleSignupCredential">
                        <input type="hidden" name="google_signup_csrf" value="<?= htmlspecialchars($_SESSION['google_login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <div class="input-field">
                        <label for="signupName">Your name</label>
                        <input id="signupName" type="text" name="name" autocomplete="name" required>
                    </div>
                    <div class="input-field">
                        <label for="signupEmail">Email address</label>
                        <input id="signupEmail" type="email" name="email" autocomplete="email" required>
                    </div>
                     <div class="input-field">
                        <label for="signupPassword">Create password</label>
                        <div class="password-field">
                            <input id="signupPassword" type="password" name="password" autocomplete="new-password" required>
                            <button class="password-toggle" type="button" aria-controls="signupPassword" aria-label="Show password" title="Show password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <input type="hidden" name="role" value="USER">
                    <div class="policy-text">
                    
                        <input type="checkbox" id="policy" name="terms_accepted" value="1" required>
                        <label for="policy">
                            I agree the
                            <a href="terms.php" class="open-policy-modal">Terms & Privacy Policy</a>
                        </label>
                    </div>
                    <button type="submit" name="signup">Sign Up</button>
                </form>
                <div class="bottom-link">
                    Already have an account?
                    <a href="#login-form" id="login-link" data-auth-view="login">Login</a>
                </div>
            </div>
        </div>
        <div class="form-box password-reset" id="forgot-password">
            <div class="form-content">
                <h2>Reset password</h2>
                <?= showError($errors['reset']); ?>
                <?= showSuccess($successMessages['reset']); ?>
                <form action="login_signup.php" method="post">
                    <div class="input-field">
                        <label for="resetEmail">Account email</label>
                        <input id="resetEmail" type="email" name="reset_email" autocomplete="email" required>
                    </div>
                    <button type="submit" name="request_password_reset">Send reset link</button>
                </form>
                <div class="bottom-link"><a href="#login-form" data-auth-view="login">Back to login</a></div>
            </div>
        </div>
    </div>

    <main>
        <!-- HERO/HOME SECTION -->
        <section class="hero-section" id="home">
            <div class="section-content">
                <div class="hero-details">
                    <h2 class="title">Pet Adoption</h2>
                    <h3 class="subtitle">Find your perfect companion and give a pet a loving home.</h3>
                    <p class="descript">Welcome to our 🐾PetPoint paradise, where you can adopt pets you want.</p>
                    <div class="buttons">
                        <?php if (isset($_SESSION['email'])): ?>
                            <a href="adopt.php" class="button adopt-me">Adopt me!</a>
                        <?php else: ?>
                            <button type="button" class="button adopt-me" data-open-login>Adopt me!</button>
                        <?php endif; ?>
                        <a href="#contact" class="button contact-us open-contact-modal">Contact Us</a>
                    </div>
                </div>
                <div class="hero-image-wrapper">
                    <img src="img/doggy.png.png " alt="img" class="hero-image">
                </div>
            </div>
        </section>

        <!-- ABOUT SECTION -->
         <section class="about-section" id="about">
            <div class="section-content">
                <div class="about-image-wrapper">
                    <img src="img/cat2.webp" alt="About" class="about-image">
                </div>
                <div class="about-details">
                    <h2 class="section-title">About Us</h2>
                    <p class="text">PetPoint 🐾 is a pet adoption platform that helps loving animals find their forever homes. Our goal is to connect responsible adopters with pets that need care, love, and a safe environment. Through our website, users can browse available pets and start the adoption process. We believe every pet deserves a second chance and every home deserves the joy a pet can bring.
                    </p>
                    <div class="social-link-list">
                        <a href="#" class="social-link"><i class="fa-brands fa-facebook"></i></a>
                        <a href="#" class="social-link"><i class="fa-brands fa-instagram"></i></a>
                        <a href="#" class="social-link"><i class="fa-brands fa-tiktok"></i></a>
                    </div>
                    </div>
                    </div>
                </div>
            </div>
         </section>

        <!-- GALLERY SECTION -->
         <section class="gallery-section" id="gallery">
            <h2 class="section-title">Gallery</h2>
            <ul class="gallery-list">
                <li class="gallery-item">
                    <img src="img/gallery-1.jpg" alt="Gallery" class="gallery-image">
                </li>
                 <li class="gallery-item">
                    <img src="img/gallery-2.jpg" alt="Gallery" class="gallery-image">
                </li>
                 <li class="gallery-item">
                    <img src="img/gallery-3.jpg" alt="Gallery" class="gallery-image">
                </li>
                 <li class="gallery-item">
                    <img src="img/gallery-4.jpg" alt="Gallery" class="gallery-image">
                </li>
                 <li class="gallery-item">
                    <img src="img/gallery-5.jpg" alt="Gallery" class="gallery-image">
                </li>
                 <li class="gallery-item">
                    <img src="img/gallery-6.jpg" alt="Gallery" class="gallery-image">
                </li>
            </ul>
         </section>
         <footer class="footer-section" id="contact">
            <div class="section-content">
                <div class="footer-contact">
                    <strong><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</strong>
                    <a href="mailto:yrpotane1926lag@student.fatima.edu.ph"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Email</span> yrpotane1926lag@student.fatima.edu.ph</a>
                    <a href="tel:09123456789"><i class="fa-solid fa-phone" aria-hidden="true"></i><span>Phone</span> 09123456789</a>
                </div>
                <div class="footer-credits">
                    <p class="copyright-text">© 2026 PetPoint</p>
                    <p class="developer-credit-label">Developed by</p>
                    <ul class="developer-credit" role="list">
                        <li>Yuri Ferenz Miguel R. Potane</li>
                        <li>Ivan Miguel A. Regencia</li>
                    </ul>
                </div>
                <div class="social-link-list">
                    <a href="#" class="social-link"><i class="fa-brands fa-facebook"></i></a>
                    <a href="#" class="social-link"><i class="fa-brands fa-instagram"></i></a>
                    <a href="#" class="social-link"><i class="fa-brands fa-tiktok"></i></a>
                </div>
                <p class="policy-text">
                    <a href="terms.php" class="policy-link open-policy-modal">Privacy policy</a>
                    <span class="seperator">・</span>
                    <a href="terms.php" class="policy-link open-policy-modal">Terms of service</a>
                    <span class="seperator">・</span>
                    <a href="#contact" class="policy-link open-contact-modal">Contact Us</a>
                </p>
            </div>
          </footer>
    </main>

    <div class="policy-modal" id="policyModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="policyModalTitle">
        <section class="policy-modal-panel">
            <button class="policy-modal-close" type="button" aria-label="Close terms and privacy policy">&times;</button>
            <p class="policy-modal-kicker">PetPoint policy</p>
            <h2 id="policyModalTitle">Terms and Privacy Policy</h2>
            <h3>Responsible Adoption</h3><p>Applicants must provide truthful information and commit to safe shelter, food, veterinary care, exercise, and responsible lifelong care. Pets must not be abandoned, harmed, or resold.</p>
            <h3>Information We Collect</h3><p>PetPoint collects account, contact, and adoption application information only when it is needed for adoption management. Adoption applications include an ID document for identity verification by authorized administrators.</p>
            <h3>How We Use Information</h3><p>Information is used to process applications, contact applicants, manage pet records, and provide account features. Only authorized administrators can review adoption records.</p>
            <h3>Recommendations</h3><p>PetPoint may use pet views, favorites, and applications to suggest similar available pets. Recommendations do not automatically approve or reject an adoption application.</p>
            <h3>Data Protection</h3><p>Passwords are securely hashed. The system uses role-based access and prepared database queries to help protect records.</p>
            <h3>Consent</h3><p>By creating an account or submitting an application, you confirm that your information is accurate and you agree to these terms and privacy conditions.</p>
        </section>
    </div>
    <div class="contact-modal" id="contactModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="contactModalTitle">
        <section class="contact-modal-panel">
            <button class="contact-modal-close" type="button" aria-label="Close contact details">&times;</button>
            <p class="contact-modal-kicker">PetPoint support</p>
            <h2 id="contactModalTitle">Contact Us</h2>
            <a href="mailto:yrpotane1926lag@student.fatima.edu.ph"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Email</span> yrpotane1926lag@student.fatima.edu.ph</a>
            <a href="tel:09123456789"><i class="fa-solid fa-phone" aria-hidden="true"></i><span>Phone</span> 09123456789</a>
        </section>
    </div>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <?php if ($googleClientId !== ''): ?>
        <script src="https://accounts.google.com/gsi/client" async defer onload="initializePetPointGoogleSignIn()"></script>
        <script>
            function initializePetPointGoogleSignIn() {
                google.accounts.id.initialize({
                    client_id: <?= json_encode($googleClientId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    callback: (response) => {
                        const signupPanel = document.querySelector('.form-popup').classList.contains('show-signup');
                        if (signupPanel) {
                            try {
                                const payloadPart = response.credential.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
                                const payload = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(payloadPart.padEnd(Math.ceil(payloadPart.length / 4) * 4, '=')), (character) => character.charCodeAt(0))));
                                if (!payload.email || !payload.name || payload.email_verified !== true) throw new Error('Unverified Google profile');
                                document.querySelector('#signupName').value = payload.name;
                                document.querySelector('#signupEmail').value = payload.email;
                                document.querySelector('#signupEmail').readOnly = true;
                                document.querySelector('#googleSignupCredential').value = response.credential;
                                const status = document.querySelector('#googleSignupStatus');
                                status.textContent = 'Name and verified email added. Create a password and accept the Terms to finish signup.';
                                status.hidden = false;
                            } catch (error) {
                                const status = document.querySelector('#googleSignupStatus');
                                status.textContent = 'Could not read the Google profile. Please try again.';
                                status.hidden = false;
                            }
                            return;
                        }
                        document.querySelector('#googleCredential').value = response.credential;
                        document.querySelector('#googleSignInForm').submit();
                    }
                });
                ['googleSignInButtonLogin', 'googleSignInButtonSignup'].forEach((buttonId) => {
                    const button = document.getElementById(buttonId);
                    if (!button) return;
                    let lastWidth = 0;
                    new ResizeObserver(([entry]) => {
                        const width = Math.min(340, Math.floor(entry.contentRect.width));
                        if (width < 1 || width === lastWidth) return;
                        lastWidth = width;
                        button.replaceChildren();
                        google.accounts.id.renderButton(button, {
                            type: 'standard', theme: 'outline', size: 'large',
                            text: buttonId === 'googleSignInButtonSignup' ? 'signup_with' : 'signin_with', shape: 'pill',
                            width
                        });
                    }).observe(button);
                });
            }
        </script>
    <?php endif; ?>
    <script>
    document.addEventListener("DOMContentLoaded", () => {
        const activeFormFromPHP = <?= json_encode($activeForm, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        
        if (activeFormFromPHP !== "") {
            document.body.classList.add("show-popup");
            setAuthView(activeFormFromPHP);
        }
    });
</script>
</body>
</html>
