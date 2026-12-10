<?php $_SESSION['contact_csrf'] ??= bin2hex(random_bytes(32)); ?>
<dialog class="support-dialog" id="contactModal" aria-labelledby="contactModalTitle">
    <div class="support-dialog-panel">
        <button type="button" class="support-dialog-close" data-close-contact aria-label="Close contact form">&times;</button>
        <h2 id="contactModalTitle">Contact Us</h2>
        <div class="support-direct">
            <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></span></a>
            <a href="tel:<?= htmlspecialchars($contactNumber, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-phone" aria-hidden="true"></i><span><?= htmlspecialchars($contactNumber, ENT_QUOTES, 'UTF-8') ?></span></a>
        </div>
        <form method="post" action="send-contact.php" class="support-form">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['contact_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <div hidden><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="support-contact-fields">
                <label>Name<input name="name" autocomplete="name" maxlength="100" required autofocus value="<?= htmlspecialchars($_SESSION['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
                <label>Email<input type="email" name="email" autocomplete="email" maxlength="254" required value="<?= htmlspecialchars($_SESSION['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></label>
            </div>
            <label>Message<textarea name="message" rows="5" maxlength="2000" required></textarea></label>
            <p class="support-form-status" role="status" aria-live="polite"></p>
            <button type="submit" class="support-submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send Message</button>
        </form>
    </div>
</dialog>
