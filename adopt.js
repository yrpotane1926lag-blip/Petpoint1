const menuOpenButton = document.querySelector("#menu-open-button");
const menuCloseButton = document.querySelector("#menu-close-button");

if (menuOpenButton && menuCloseButton) {
    menuOpenButton.addEventListener("click", () => {
        document.body.classList.toggle("show-mobile-menu");
    });

    menuCloseButton.addEventListener("click", () => menuOpenButton.click());
    document.querySelectorAll(".navbar .nav-menu .nav-link").forEach((link) => {
        link.addEventListener("click", () => document.body.classList.remove("show-mobile-menu"));
    });
}

const adoptModal = document.querySelector("#adoptModal");
const detailsModal = document.querySelector("#detailsModal");
const detailsAdoptButton = document.querySelector("#detailsAdoptButton");
const detailsApplicationLink = document.querySelector("#detailsApplicationLink");
const policyModal = document.querySelector("#policyModal");
const privacyModal = document.querySelector("#privacyModal");
const policyTriggers = new WeakMap();

document.addEventListener("click", (event) => {
    if (event.target.closest("[data-open-delete-account]")) {
        document.getElementById("delete-account-dialog")?.showModal();
    } else if (event.target.closest("[data-close-delete-account]")) {
        document.getElementById("delete-account-dialog")?.close();
    }
});

function syncOtherAnswer(select) {
    const other = select.closest(".adoption-choice").querySelector(".adoption-other");
    const input = other.querySelector("textarea");
    const show = select.value === "Other";
    other.hidden = !show;
    input.disabled = !show;
    input.required = show;
}

function syncLandlordPermission() {
    const permission = adoptModal?.querySelector("[name=landlord_permission]");
    if (!permission) return;
    const renting = adoptModal.querySelector("[name=housing_status]").value === "Rent";
    permission.closest("label").hidden = !renting;
    permission.disabled = !renting;
    permission.required = renting;
    if (!renting) permission.value = "";
}

adoptModal?.querySelectorAll("[data-adoption-choice]").forEach((select) => {
    select.addEventListener("change", () => syncOtherAnswer(select));
    syncOtherAnswer(select);
});
adoptModal?.querySelector("[name=housing_status]")?.addEventListener("change", syncLandlordPermission);
syncLandlordPermission();

document.addEventListener("click", (event) => {
    const button = event.target.closest(".profile-password-toggle");
    if (!button) return;
    const input = document.getElementById(button.getAttribute("aria-controls"));
    if (!input) return;
    const show = input.type === "password";
    input.type = show ? "text" : "password";
    button.setAttribute("aria-label", `${show ? "Hide" : "Show"} ${button.dataset.passwordLabel}`);
    button.firstElementChild.classList.toggle("fa-eye", !show);
    button.firstElementChild.classList.toggle("fa-eye-slash", show);
});

function markPetImageMissing(container) {
    container.classList.add("is-missing");
    if (container instanceof HTMLButtonElement) container.disabled = true;
}

function checkPetImages() {
    document.querySelectorAll(".pet-image img").forEach((image) => {
        if (!image.getAttribute("src") || (image.complete && image.naturalWidth === 0)) {
            markPetImageMissing(image.parentElement);
        }
    });
}

document.addEventListener("error", (event) => {
    if (event.target instanceof HTMLImageElement && event.target.parentElement?.classList.contains("pet-image")) {
        markPetImageMissing(event.target.parentElement);
    }
}, true);
checkPetImages();

const petPhotoDialog = document.getElementById("petPhotoDialog");
if (petPhotoDialog) {
    const preview = document.getElementById("petPhotoPreview");
    const feedback = document.getElementById("petPhotoError");

    document.addEventListener("click", (event) => {
        const button = event.target.closest("[data-open-pet-photo]");
        if (!button || button.disabled || petPhotoDialog.open) return;
        const image = button.querySelector("img");
        document.getElementById("petPhotoTitle").textContent = image.alt;
        preview.alt = image.alt;
        preview.hidden = false;
        feedback.hidden = true;
        preview.src = image.currentSrc || image.src;
        petPhotoDialog.showModal();
    });

    preview.addEventListener("error", () => {
        preview.hidden = true;
        feedback.hidden = false;
    });

    petPhotoDialog.addEventListener("click", (event) => {
        if (event.target === petPhotoDialog) petPhotoDialog.close();
    });
}

function openModal(modal) {
    modal.classList.add("is-open");
    modal.setAttribute("aria-hidden", "false");
}

function closeModal(modal) {
    modal.classList.remove("is-open");
    modal.setAttribute("aria-hidden", "true");
    const trigger = policyTriggers.get(modal);
    policyTriggers.delete(modal);
    if (trigger?.isConnected && trigger.getBoundingClientRect().width > 0) trigger.focus();
}

document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-open-adopt]");
    if (button && adoptModal) {
        document.querySelector("#adoptPetId").value = button.dataset.petId;
        document.querySelector("#adoptPetName").textContent = `Applying for ${button.dataset.petName}`;
        openModal(adoptModal);
    }
});

document.querySelectorAll(".open-policy-modal").forEach((link) => {
    link.addEventListener("click", (event) => {
        const modal = link.dataset.policy === "privacy" ? privacyModal : policyModal;
        if (!modal) return;
        event.preventDefault();
        policyTriggers.set(modal, link);
        openModal(modal);
        modal.querySelector("[data-close-modal]")?.focus();
    });
});

document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-open-details]");
    if (button && detailsModal) {
        if (button.dataset.petId) {
            fetch("adopt.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: new URLSearchParams({ track_interaction: "1", pet_id: button.dataset.petId, interaction_type: "view" })
            }).catch(() => {});
        }
        document.querySelector("#detailsName").textContent = button.dataset.name;
        document.querySelector("#detailsHealth").textContent = button.dataset.health;
        document.querySelector("#detailsTemperament").textContent = button.dataset.temperament;
        document.querySelector("#detailsCompatibility").textContent = button.dataset.compatibility;
        document.querySelector("#detailsSpayedNeutered").textContent = button.dataset.spayedNeutered;
        document.querySelector("#detailsSpecialNeeds").textContent = button.dataset.specialNeeds;
        document.querySelector("#detailsIntakeDate").textContent = button.dataset.intakeDate;
        document.querySelector("#detailsBackstory").textContent = button.dataset.backstory;
        document.querySelector("#detailsCondition").textContent = button.dataset.condition;
        document.querySelector("#detailsVaccinated").textContent = button.dataset.vaccinated;
        const canApply = ["Available", "Pending"].includes(button.dataset.status);
        const applicationId = button.dataset.applicationId;
        const hasApplication = Boolean(applicationId);
        detailsAdoptButton.dataset.petId = button.dataset.petId;
        detailsAdoptButton.dataset.petName = button.dataset.name;
        detailsAdoptButton.disabled = !canApply || hasApplication;
        detailsAdoptButton.hidden = !canApply || hasApplication;
        detailsApplicationLink.hidden = !hasApplication;
        if (hasApplication) detailsApplicationLink.href = `profile.php?application=${applicationId}#application-${applicationId}`;
        document.querySelector("#detailsAdoptHint").textContent = hasApplication
            ? "You have an application for this pet."
            : canApply ? "Applications are reviewed by an administrator." : "This pet is not accepting applications.";
        openModal(detailsModal);
    }
});

document.addEventListener("petpoint:updated", (event) => {
    checkPetImages();
    const form = adoptModal?.querySelector(".adoption-application-form");
    if (!form) return;
    const resultsUrl = new URL(location.href);
    resultsUrl.hash = "pet-search";
    form.action = resultsUrl;
    if (event.detail.form !== form) return;
    const feedback = document.querySelector(".pet-search-band .flash-message");
    if (feedback?.hasAttribute("data-application-submitted")) {
        form.reset();
        form.querySelectorAll("[data-adoption-choice]").forEach(syncOtherAnswer);
        syncLandlordPermission();
        closeModal(adoptModal);
        feedback.scrollIntoView({ block: "nearest" });
    } else if (feedback) {
        feedback.classList.add("page-action-error");
        feedback.setAttribute("role", "alert");
        form.prepend(feedback);
        feedback.scrollIntoView({ block: "nearest" });
    }
});

detailsAdoptButton?.addEventListener("click", () => {
    if (detailsAdoptButton.disabled) return;
    document.querySelector("#adoptPetId").value = detailsAdoptButton.dataset.petId;
    document.querySelector("#adoptPetName").textContent = `Applying for ${detailsAdoptButton.dataset.petName}`;
    closeModal(detailsModal);
    openModal(adoptModal);
});

document.querySelectorAll("[data-close-modal]").forEach((button) => {
    button.addEventListener("click", () => closeModal(button.closest(".modal")));
});

document.querySelectorAll(".modal").forEach((modal) => {
    modal.addEventListener("click", (event) => {
        if (event.target === modal) {
            closeModal(modal);
        }
    });
});

document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
        const openModals = document.querySelectorAll(".modal.is-open");
        if (openModals.length) closeModal(openModals[openModals.length - 1]);
    }
});
