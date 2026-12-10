<section class="pets-tour" id="pets-tour" aria-label="Pets page tour" data-user-id="<?= $userId ?>"
    data-first-visit="<?= $tab === 'accepting' && !$hasFilters && $page === 1 && !$flash ? '1' : '0' ?>" hidden>
    <p class="pets-tour-progress" data-tour-progress aria-live="polite">Step 1 of 3</p>
    <div data-tour-step>
        <h2 tabindex="-1">Find a pet</h2>
        <p>Search by name, breed, or type. Use filters to narrow the list, then select Details to learn more about a pet.</p>
        <a href="#pet-search" data-tour-point>Go to search</a>
    </div>
    <div data-tour-step hidden>
        <h2 tabindex="-1">Apply and check the queue</h2>
        <p>Select Apply to Adopt on a pet accepting applications. The queue count shows how many applicants are waiting. The admin reviews the applications and chooses the adopter.</p>
        <a href="#pet-results-heading" data-tour-point>Go to pet listings</a>
    </div>
    <div data-tour-step hidden>
        <h2 tabindex="-1">Track your application</h2>
        <p>Open My Profile and select Applications to see your status and next step. Active shows requests in progress, and Past shows completed or rejected requests.</p>
        <a href="profile.php">Open My Profile</a>
    </div>
    <div class="pets-tour-actions">
        <button type="button" data-tour-back hidden>Back</button>
        <button type="button" data-tour-skip>Skip</button>
        <button type="button" data-tour-next>Next</button>
        <button type="button" data-tour-done hidden>Done</button>
    </div>
</section>
