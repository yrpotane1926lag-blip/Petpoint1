(() => {
    const tour = document.querySelector("#pets-tour");
    if (!tour) return;

    const steps = Array.from(tour.querySelectorAll("[data-tour-step]"));
    const progress = tour.querySelector("[data-tour-progress]");
    const back = tour.querySelector("[data-tour-back]");
    const skip = tour.querySelector("[data-tour-skip]");
    const next = tour.querySelector("[data-tour-next]");
    const done = tour.querySelector("[data-tour-done]");
    const storageKey = "petpoint-pets-tour-v1:" + tour.dataset.userId;
    let currentStep = 0;
    let returnFocus = false;
    let highlighted = [];

    function syncHelp() {
        document.querySelectorAll("[data-open-pets-tour]").forEach((help) => {
            help.hidden = false;
            help.setAttribute("aria-expanded", String(!tour.hidden));
        });
    }

    function clearHighlights() {
        highlighted.forEach((element) => element.classList.remove("pets-tour-highlight"));
        highlighted = [];
    }

    function revealHighlights() {
        if (!highlighted.length || currentStep === 2) return;
        const boxes = highlighted.map((element) => element.getBoundingClientRect());
        const panel = tour.getBoundingClientRect();
        const header = document.querySelector(".user-navbar")?.getBoundingClientRect();
        const top = Math.min(...boxes.map((box) => box.top));
        const bottom = Math.max(...boxes.map((box) => box.bottom));
        const visibleTop = Math.max(0, header?.bottom ?? 0) + 10;
        const overlapsPanel = boxes.some((box) => box.left < panel.right && box.right > panel.left);
        const visibleBottom = (overlapsPanel ? panel.top : window.innerHeight) - 10;
        if (top >= visibleTop && bottom <= visibleBottom) return;

        const available = Math.max(0, visibleBottom - visibleTop - (bottom - top));
        window.scrollBy({ top: top - (visibleTop + Math.min(available / 2, 24)), behavior: "instant" });
    }

    function highlightStep(reveal) {
        clearHighlights();
        if (tour.hidden) return;
        if (currentStep === 0) {
            highlighted = [document.querySelector(".pet-filter-main")];
        } else if (currentStep === 1) {
            const apply = document.querySelector(".pet-listing-section:not(.pet-recommendations) [data-open-adopt]");
            highlighted = apply
                ? [apply, apply.closest(".pet-card")?.querySelector(".pet-queue-count")]
                : [document.querySelector(".pet-status-tabs")];
        } else {
            highlighted = [document.querySelector(".user-navbar .navbar-profile")];
        }
        highlighted = highlighted.filter(Boolean);
        highlighted.forEach((element) => element.classList.add("pets-tour-highlight"));
        if (reveal) revealHighlights();
    }

    function showStep(index, focusHeading) {
        currentStep = index;
        steps.forEach((step, position) => { step.hidden = index !== position; });
        progress.textContent = "Step " + (index + 1) + " of " + steps.length;
        back.hidden = index === 0;
        next.hidden = index === steps.length - 1;
        done.hidden = !next.hidden;
        if (focusHeading) steps[index].querySelector("h2").focus({ preventScroll: true });
        highlightStep(true);
    }

    function open(fromHelp) {
        tour.hidden = false;
        returnFocus = fromHelp;
        showStep(0, fromHelp);
        syncHelp();
        try { localStorage.setItem(storageKey, "seen"); } catch {}
    }

    function close() {
        const restore = returnFocus || tour.contains(document.activeElement);
        tour.hidden = true;
        clearHighlights();
        syncHelp();
        if (restore) document.querySelector("[data-open-pets-tour]")?.focus({ preventScroll: true });
    }

    document.addEventListener("click", (event) => {
        if (event.target.closest("[data-open-pets-tour]")) open(true);
    });
    document.addEventListener("petpoint:updated", () => {
        syncHelp();
        highlightStep(false);
    });
    tour.querySelectorAll("[data-tour-point]").forEach((link) => {
        link.addEventListener("click", (event) => {
            if (!highlighted.length) return;
            event.preventDefault();
            revealHighlights();
        });
    });
    tour.addEventListener("keydown", (event) => {
        if (event.key === "Escape") close();
    });
    back.addEventListener("click", () => showStep(currentStep - 1, true));
    next.addEventListener("click", () => showStep(currentStep + 1, true));
    skip.addEventListener("click", close);
    done.addEventListener("click", close);

    syncHelp();
    if (tour.dataset.firstVisit === "1") {
        try {
            if (!localStorage.getItem(storageKey)) open(false);
        } catch {}
    }
})();
