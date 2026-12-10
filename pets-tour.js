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

    function syncHelp() {
        document.querySelectorAll("[data-open-pets-tour]").forEach((help) => {
            help.hidden = false;
            help.setAttribute("aria-expanded", String(!tour.hidden));
        });
    }

    function showStep(index, focusHeading) {
        currentStep = index;
        steps.forEach((step, position) => { step.hidden = index !== position; });
        progress.textContent = "Step " + (index + 1) + " of " + steps.length;
        back.hidden = index === 0;
        next.hidden = index === steps.length - 1;
        done.hidden = !next.hidden;
        if (focusHeading) steps[index].querySelector("h2").focus({ preventScroll: true });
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
        syncHelp();
        if (restore) document.querySelector("[data-open-pets-tour]")?.focus({ preventScroll: true });
    }

    document.addEventListener("click", (event) => {
        if (event.target.closest("[data-open-pets-tour]")) open(true);
    });
    document.addEventListener("petpoint:updated", syncHelp);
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
