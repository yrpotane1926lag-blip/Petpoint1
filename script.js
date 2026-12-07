const menuOpenButton = document.querySelector("#menu-open-button");
const menuCloseButton = document.querySelector("#menu-close-button");

menuOpenButton.addEventListener("click", () => {

    document.body.classList.toggle("show-mobile-menu");
});

// close menu
menuCloseButton.addEventListener("click",() => menuOpenButton.click());

// login/Signup
const loginTriggers = document.querySelectorAll(".login-btn, [data-open-login]");
const hidePopupBtn = document.querySelector(".form-popup .close-btn");
const formPopup = document.querySelector(".form-popup");
const loginSignupLink = document.querySelectorAll(".form-box .bottom-link a");
// show popup
loginTriggers.forEach((trigger) => {
    trigger.addEventListener("click", () => {
        document.body.classList.remove("show-mobile-menu");
        formPopup.classList.remove("show-signup");
        document.body.classList.add("show-popup");
    });
});
// hide popup
hidePopupBtn.addEventListener("click", () => document.body.classList.remove("show-popup"));
loginSignupLink.forEach(link => {
    link.addEventListener("click", (e) => {
        e.preventDefault();
        formPopup.classList[link.id === "signup-link" ? 'add' : 'remove']("show-signup");
    });
});

const policyModal = document.querySelector("#policyModal");
const policyModalClose = document.querySelector(".policy-modal-close");

document.querySelectorAll(".open-policy-modal").forEach((link) => {
    link.addEventListener("click", (event) => {
        event.preventDefault();
        policyModal.classList.add("is-open");
        policyModal.setAttribute("aria-hidden", "false");
    });
});

function closePolicyModal() {
    if (!policyModal) return;
    policyModal.classList.remove("is-open");
    policyModal.setAttribute("aria-hidden", "true");
}

policyModalClose?.addEventListener("click", closePolicyModal);
policyModal?.addEventListener("click", (event) => {
    if (event.target === policyModal) closePolicyModal();
});

document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closePolicyModal();
});

const contactModal = document.querySelector("#contactModal");
const contactModalClose = document.querySelector(".contact-modal-close");
document.querySelectorAll(".open-contact-modal").forEach((link) => {
    link.addEventListener("click", (event) => {
        event.preventDefault();
        contactModal?.classList.add("is-open");
        contactModal?.setAttribute("aria-hidden", "false");
        document.body.classList.remove("show-mobile-menu");
    });
});
function closeContactModal() {
    contactModal?.classList.remove("is-open");
    contactModal?.setAttribute("aria-hidden", "true");
}
contactModalClose?.addEventListener("click", closeContactModal);
contactModal?.addEventListener("click", (event) => {
    if (event.target === contactModal) closeContactModal();
});
document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeContactModal();
});
