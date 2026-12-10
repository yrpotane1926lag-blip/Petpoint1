(() => {
    const guide = document.querySelector("#profile-tour");
    const tab = document.querySelector("[data-applications-tab][aria-current=page]");
    if (!guide || !tab) return;

    const url = new URL(location.href);
    url.searchParams.delete("tour");
    history.replaceState(history.state, "", url);

    function dismiss(restoreFocus = false) {
        guide.hidden = true;
        tab.classList.remove("pets-tour-highlight");
        if (restoreFocus) tab.focus({ preventScroll: true });
    }

    guide.hidden = false;
    tab.classList.add("pets-tour-highlight");
    guide.querySelector("h2").focus({ preventScroll: true });
    requestAnimationFrame(() => {
        if (guide.hidden) return;
        const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        tab.scrollIntoView({ block: "center", behavior: reduceMotion ? "instant" : "smooth" });
    });

    guide.querySelector("[data-tour-done]").addEventListener("click", () => dismiss(true));
    guide.addEventListener("keydown", (event) => {
        if (event.key === "Escape") dismiss(true);
    });
    document.addEventListener("petpoint:before-replace", () => dismiss());
})();
