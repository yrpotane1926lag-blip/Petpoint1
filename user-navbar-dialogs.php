<div class="modal" id="policyModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="policyModalTitle">
    <div class="modal-panel policy-modal-panel">
        <button class="modal-close" type="button" data-close-modal aria-label="Close adoption terms">&times;</button>
        <h2 id="policyModalTitle">Responsible Adoption Terms</h2>
        <h3>Responsible Adoption</h3><p>Applicants must provide truthful information and commit to safe shelter, food, veterinary care, exercise, and responsible lifelong care. Pets must not be abandoned, harmed, or resold.</p>
        <h3>Agreement</h3><p>By accepting these terms, you confirm that your application is accurate and that you agree to provide responsible lifelong care.</p>
    </div>
</div>
<div class="modal" id="privacyModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="privacyModalTitle">
    <div class="modal-panel policy-modal-panel">
        <button class="modal-close" type="button" data-close-modal aria-label="Close privacy policy">&times;</button>
        <h2 id="privacyModalTitle">Privacy Policy</h2>
        <h3>Information We Collect</h3><p>PetPoint collects account, contact, and adoption application information only when needed for adoption management. Adoption applications include an ID document for identity verification by authorized administrators.</p>
        <h3>How We Use Information</h3><p>Information is used to process applications, contact applicants, manage pet records, and provide account features. Only authorized administrators can review adoption records.</p>
        <h3>Recommendations</h3><p>PetPoint may use pet views, favorites, and applications to suggest similar available pets. Recommendations never automatically approve or reject an adoption application.</p>
        <h3>Data Protection</h3><p>Passwords are securely hashed. The system uses role-based access and prepared database queries to help protect records.</p>
        <h3>Consent</h3><p>Accepting this policy allows PetPoint to process your application information and use pet activity for recommendations as described above.</p>
    </div>
</div>
<div class="modal contact-modal" id="contactModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="contactModalTitle">
    <div class="modal-panel contact-modal-panel">
        <button class="modal-close" type="button" data-close-modal aria-label="Close contact details">&times;</button>
        <p class="policy-modal-kicker">PetPoint support</p>
        <h2 id="contactModalTitle">Contact Us</h2>
        <a href="mailto:<?= e($contactEmail) ?>"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Email</span> <?= e($contactEmail) ?></a>
        <a href="tel:<?= e($contactNumber) ?>"><i class="fa-solid fa-phone" aria-hidden="true"></i><span>Phone</span> <?= e($contactNumber) ?></a>
    </div>
</div>
