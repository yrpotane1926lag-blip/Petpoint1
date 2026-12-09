<?php
[$questionLabel, $questionOptions, $otherLimit] = adoptionQuestions()[$question];
$optionsAreList = array_is_list($questionOptions);
?>
<div class="adoption-choice">
    <label>
        <span><?= e($questionLabel) ?> <span class="required-mark" aria-hidden="true">*</span></span>
        <select name="<?= e($question) ?>" data-adoption-choice required>
            <option value="">Select one</option>
            <?php foreach ($questionOptions as $value => $option): ?>
                <option value="<?= e($optionsAreList ? $option : $value) ?>"><?= e($option) ?></option>
            <?php endforeach; ?>
            <option value="Other">Other</option>
        </select>
    </label>
    <label class="adoption-other" hidden>
        <span>Please specify <span class="required-mark" aria-hidden="true">*</span></span>
        <textarea name="<?= e($question) ?>_other" rows="2" maxlength="<?= $otherLimit ?>" disabled></textarea>
    </label>
</div>
