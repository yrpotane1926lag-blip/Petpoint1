(() => {
    const dialog = document.getElementById("contactModal");
    if (!dialog || typeof dialog.showModal !== "function") return;
    const form = dialog.querySelector(".support-form");
    const status = form.querySelector(".support-form-status");
    const submit = form.querySelector(".support-submit");
    let busy = false;

    function showStatus(message, state) {
        status.textContent = message;
        status.dataset.state = state;
    }

    document.querySelectorAll(".open-contact-modal").forEach((link) => {
        link.addEventListener("click", (event) => {
            event.preventDefault();
            if (!dialog.open) dialog.showModal();
        });
    });
    dialog.querySelector("[data-close-contact]").addEventListener("click", () => dialog.close());
    dialog.addEventListener("click", (event) => {
        if (event.target === dialog) dialog.close();
    });

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        submit.disabled = true;
        form.setAttribute("aria-busy", "true");
        showStatus("Sending message...", "pending");
        try {
            const response = await fetch(form.action, { method: "POST", body: new FormData(form) });
            const result = await response.json();
            if (response.ok) form.elements.message.value = "";
            showStatus(result.message, response.ok ? "success" : "error");
        } catch {
            showStatus("Delivery could not be confirmed. Your message has been kept.", "error");
        } finally {
            form.removeAttribute("aria-busy");
            submit.disabled = false;
            busy = false;
        }
    });
})();
