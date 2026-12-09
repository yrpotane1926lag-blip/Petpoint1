const menuOpenButton = document.querySelector("#menu-open-button");
const menuCloseButton = document.querySelector("#menu-close-button");

menuOpenButton.addEventListener("click", () => {

    document.body.classList.toggle("show-mobile-menu");
});

// close menu
menuCloseButton.addEventListener("click",() => menuOpenButton.click());
document.querySelectorAll(".navbar .nav-menu .nav-link").forEach((link) => {
    link.addEventListener("click", () => document.body.classList.remove("show-mobile-menu"));
});

// login/Signup
const loginTriggers = document.querySelectorAll(".login-btn, [data-open-login]");
const hidePopupBtn = document.querySelector(".form-popup .close-btn");
const formPopup = document.querySelector(".form-popup");
const passwordToggles = Array.from(document.querySelectorAll(".password-toggle"), (button) => ({
    button,
    input: document.getElementById(button.getAttribute("aria-controls")),
    icon: button.querySelector("i")
}));

function setPasswordVisibility({ button, input, icon }, visible) {
    input.type = visible ? "text" : "password";
    const label = visible ? "Hide password" : "Show password";
    button.setAttribute("aria-label", label);
    button.title = label;
    icon.classList.toggle("fa-eye", !visible);
    icon.classList.toggle("fa-eye-slash", visible);
}

for (const control of passwordToggles) {
    control.button.addEventListener("click", () => setPasswordVisibility(control, control.input.type === "password"));
}

function maskPasswords() {
    passwordToggles.forEach((control) => setPasswordVisibility(control, false));
}

function setAuthView(view) {
    maskPasswords();
    formPopup.classList.toggle("show-signup", view === "signup");
    formPopup.classList.toggle("show-reset", view === "reset");
    formPopup.scrollTop = 0;
}
// show popup
loginTriggers.forEach((trigger) => {
    trigger.addEventListener("click", () => {
        document.body.classList.remove("show-mobile-menu");
        setAuthView("login");
        document.body.classList.add("show-popup");
    });
});
// hide popup
hidePopupBtn.addEventListener("click", () => {
    maskPasswords();
    document.body.classList.remove("show-popup");
});
document.querySelectorAll("[data-auth-view]").forEach(link => {
    link.addEventListener("click", (e) => {
        e.preventDefault();
        const view = link.dataset.authView;
        setAuthView(view);
        formPopup.querySelector({ login: "#loginEmail", signup: "#signupName", reset: "#resetEmail" }[view])?.focus();
    });
});

const policyModal = document.querySelector("#policyModal");
const policyModalClose = document.querySelector(".policy-modal-close");

document.querySelectorAll(".open-policy-modal").forEach((link) => {
    link.addEventListener("click", (event) => {
        event.preventDefault();
        const topic = link.dataset.policy;
        policyModal.querySelector("#policyModalTitle").textContent = topic === "terms"
            ? "Responsible Adoption Terms"
            : topic === "privacy" ? "Privacy Policy" : "Terms and Privacy Policy";
        policyModal.querySelectorAll("[data-policy-topic]").forEach((section) => {
            section.hidden = Boolean(topic) && section.dataset.policyTopic !== topic;
        });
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
