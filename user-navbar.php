<header class="user-navbar">
    <nav class="navbar section-content" aria-label="Main navigation">
        <a href="index.php" class="nav-logo"><h2 class="logo-text"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</h2></a>
        <ul class="nav-menu">
            <button id="menu-close-button" class="fas fa-times" type="button" aria-label="Close menu"></button>
            <li class="nav-item"><a href="index.php#home" class="nav-link"><span class="nav-paw" aria-hidden="true">&#128062;</span>Home</a></li>
            <li class="nav-item"><a href="index.php#about" class="nav-link"><span class="nav-paw" aria-hidden="true">&#128062;</span>About</a></li>
            <li class="nav-item"><a href="adopt.php#pets" class="nav-link" <?= $navPage === 'pets' ? 'aria-current="page"' : '' ?>><span class="nav-paw" aria-hidden="true">&#128062;</span>Pets</a></li>
            <li class="nav-item"><a href="profile.php" class="nav-link" <?= $navPage === 'profile' ? 'aria-current="page"' : '' ?>><span class="nav-paw" aria-hidden="true">&#128062;</span>My Profile</a></li>
            <li class="nav-item"><a href="terms.php#adoption-terms" class="nav-link open-policy-modal"><span class="nav-paw" aria-hidden="true">&#128062;</span>Terms</a></li>
            <li class="nav-item"><a href="adopt.php#contact" class="nav-link open-contact-modal"><span class="nav-paw" aria-hidden="true">&#128062;</span>Contact Us</a></li>
        </ul>
        <div class="nav-auth">
            <span class="user-name"><?= e($navUserName) ?></span>
            <a href="profile.php" class="navbar-profile" aria-label="My Profile" title="My Profile">
                <i class="uil uil-user-circle" aria-hidden="true"></i>
            </a>
            <a href="logout.php" class="login-btn"><span class="nav-paw" aria-hidden="true">&#128062;</span>Logout</a>
            <?php if ($navIsAdmin): ?>
                <a href="admin.php" class="admin-shortcut" aria-label="Admin Dashboard" title="Admin Dashboard"><i class="uil uil-setting" aria-hidden="true"></i></a>
            <?php endif; ?>
        </div>
        <button id="menu-open-button" class="fas fa-bars" type="button" aria-label="Open menu"></button>
    </nav>
</header>
