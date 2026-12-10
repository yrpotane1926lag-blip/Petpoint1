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
    let scrollTarget = null;
    let revealFrame = 0;

    function syncHelp() {
        document.querySelectorAll("[data-open-pets-tour]").forEach((help) => {
            help.hidden = false;
            help.setAttribute("aria-expanded", String(!tour.hidden));
        });
    }

    function clearHighlights() {
        cancelAnimationFrame(revealFrame);
        highlighted.forEach((element) => element.classList.remove("pets-tour-highlight"));
        highlighted = [];
        scrollTarget = null;
    }

    function revealHighlights(align = false) {
        cancelAnimationFrame(revealFrame);
        revealFrame = requestAnimationFrame(() => {
            if (tour.hidden || !scrollTarget || currentStep === 2) return;
            const viewport = window.visualViewport;
            const viewportTop = viewport?.offsetTop ?? 0;
            const viewportBottom = viewportTop + (viewport?.height ?? window.innerHeight);
            const panel = tour.getBoundingClientRect();
            const target = scrollTarget.getBoundingClientRect();
            const boxes = highlighted.map((element) => element.getBoundingClientRect());
            const headerBottom = document.querySelector(".user-navbar")?.getBoundingClientRect().bottom ?? viewportTop;
            const visibleTop = Math.max(viewportTop, headerBottom) + 12;
            const overlapsPanel = boxes.some((box) => box.left < panel.right && box.right > panel.left);
            const visibleBottom = Math.min(viewportBottom, overlapsPanel ? panel.top : viewportBottom) - 12;
            const room = visibleBottom - visibleTop;
            const groupTop = Math.min(...boxes.map((box) => box.top));
            const groupBottom = Math.max(...boxes.map((box) => box.bottom));
            // When both parts cannot fit, keep the actual action above the tour panel.
            const fitsTogether = groupBottom - groupTop <= room;
            const top = fitsTogether ? groupTop : target.top;
            const bottom = fitsTogether ? groupBottom : target.bottom;
            if (!align && top >= visibleTop && bottom <= visibleBottom) return;
            const inset = Math.max(0, (room - (bottom - top)) / 2);
            const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            window.scrollBy({
                top: top - (visibleTop + inset),
                behavior: align && !reduceMotion ? "smooth" : "instant"
            });
        });
    }

    function highlightStep(reveal, align = false) {
        clearHighlights();
        if (tour.hidden) return;
        if (currentStep === 0) {
            highlighted = [document.querySelector(".pet-filter-main")];
            scrollTarget = highlighted[0]?.querySelector("button[type=submit]");
        } else if (currentStep === 1) {
            const apply = document.querySelector(".pet-listing-section:not(.pet-recommendations) [data-open-adopt]");
            highlighted = apply
                ? [apply, apply.closest(".pet-card")?.querySelector(".pet-queue-count")]
                : [document.querySelector(".pet-status-tabs")];
            scrollTarget = apply;
        } else {
            highlighted = [document.querySelector(".user-navbar .navbar-profile")];
        }
        highlighted = highlighted.filter(Boolean);
        scrollTarget ??= highlighted[0];
        highlighted.forEach((element) => element.classList.add("pets-tour-highlight"));
        if (reveal) revealHighlights(align);
    }

    function showStep(index, focusHeading, align = false) {
        currentStep = index;
        steps.forEach((step, position) => { step.hidden = index !== position; });
        progress.textContent = "Step " + (index + 1) + " of " + steps.length;
        back.hidden = index === 0;
        next.hidden = index === steps.length - 1;
        done.hidden = !next.hidden;
        if (focusHeading) steps[index].querySelector("h2").focus({ preventScroll: true });
        highlightStep(true, align);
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
            revealHighlights(true);
        });
    });
    tour.addEventListener("keydown", (event) => {
        if (event.key === "Escape") close();
    });
    back.addEventListener("click", () => showStep(currentStep - 1, true, true));
    next.addEventListener("click", () => showStep(currentStep + 1, true, true));
    skip.addEventListener("click", close);
    done.addEventListener("click", close);

    syncHelp();
    if (tour.dataset.firstVisit === "1") {
        try {
            if (!localStorage.getItem(storageKey)) open(false);
        } catch {}
    }
})();
