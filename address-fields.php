<fieldset class="address-fields">
    <legend>Home Address</legend>
    <?php foreach (philippineAddressFields() as $key => [$label, $autocomplete, $required]): ?>
        <?php $isPostal = $key === 'postal_code'; ?>
        <label>
            <span><?= e($label) ?><?php if ($addressRequired && $required): ?> <span class="required-mark" aria-hidden="true">*</span><?php endif; ?></span>
            <input type="text" name="address[<?= $key ?>]" autocomplete="<?= $autocomplete ?>"
                value="<?= e($addressFields[$key] ?? '') ?>" maxlength="<?= $isPostal ? 7 : 100 ?>"
                <?= $isPostal ? 'pattern="([0-9]{4}|[A-Za-z0-9]{7})"' : '' ?>
                <?= $addressRequired && $required ? 'required' : '' ?>>
        </label>
    <?php endforeach; ?>
</fieldset>
