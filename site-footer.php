<footer class="site-footer" id="contact">
    <div class="site-footer-inner">
        <div class="site-footer-contact">
            <a href="index.php" class="site-footer-brand"><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</a>
            <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></span></a>
            <a href="tel:<?= htmlspecialchars($contactNumber, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-phone" aria-hidden="true"></i><span><?= htmlspecialchars($contactNumber, ENT_QUOTES, 'UTF-8') ?></span></a>
        </div>
        <?php require __DIR__ . '/footer-credits.php'; ?>
        <nav class="site-footer-links" aria-label="Footer">
            <a href="terms.php#adoption-terms" class="open-policy-modal" data-policy="terms">Terms of Service</a>
            <a href="terms.php#privacy-policy" class="open-policy-modal" data-policy="privacy">Privacy Policy</a>
            <a href="#contact" class="open-contact-modal">Contact Us</a>
        </nav>
    </div>
</footer>
