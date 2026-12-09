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
const contactModal = document.querySelector("#contactModal");

document.querySelectorAll(".pet-image img").forEach((image) => {
    const showFallback = () => image.parentElement.classList.add("is-missing");
    image.addEventListener("error", showFallback, { once: true });
    if (!image.getAttribute("src") || (image.complete && image.naturalWidth === 0)) showFallback();
});

function openModal(modal) {
    modal.classList.add("is-open");
    modal.setAttribute("aria-hidden", "false");
}

function closeModal(modal) {
    modal.classList.remove("is-open");
    modal.setAttribute("aria-hidden", "true");
}

document.querySelectorAll("[data-open-adopt]").forEach((button) => {
    button.addEventListener("click", () => {
        document.querySelector("#adoptPetId").value = button.dataset.petId;
        document.querySelector("#adoptPetName").textContent = `Applying for ${button.dataset.petName}`;
        openModal(adoptModal);
    });
});

document.querySelectorAll(".open-policy-modal").forEach((link) => {
    link.addEventListener("click", (event) => {
        event.preventDefault();
        openModal(policyModal);
    });
});

document.querySelectorAll(".open-contact-modal").forEach((link) => {
    link.addEventListener("click", (event) => {
        event.preventDefault();
        openModal(contactModal);
    });
});

document.querySelectorAll("[data-open-details]").forEach((button) => {
    button.addEventListener("click", () => {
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
    });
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
        document.querySelectorAll(".modal.is-open").forEach(closeModal);
    }
});
