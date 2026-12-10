(() => {
    let busy = false;
    let displayedUrl = new URL(location.href);
    const main = () => document.querySelector("main[data-live-page]");
    const localPage = (url) => url.origin === location.origin && url.pathname === displayedUrl.pathname;

    function reportError(form, message) {
        const parent = form?.isConnected ? form : main();
        if (!parent) return;
        const error = document.createElement("p");
        error.className = "page-action-error";
        error.setAttribute("role", "alert");
        error.textContent = message;
        parent.prepend(error);
    }

    async function update(url, { form, submitter, data, fromHistory = false } = {}) {
        const current = main();
        if (!current) return;
        if (busy) {
            if (fromHistory) history.replaceState(null, "", displayedUrl);
            return;
        }
        const change = { form };
        if (!document.dispatchEvent(new CustomEvent("petpoint:before-update", { cancelable: true, detail: change }))) {
            if (fromHistory) history.replaceState(null, "", displayedUrl);
            return;
        }

        document.querySelectorAll(".page-action-error").forEach((error) => error.remove());
        busy = true;
        current.setAttribute("aria-busy", "true");
        form?.setAttribute("aria-busy", "true");
        const wasDisabled = submitter?.disabled;
        if (submitter) submitter.disabled = true;
        try {
            const response = await fetch(url, {
                method: data ? "POST" : "GET",
                body: data,
                headers: { "X-PetPoint-Update": "1" },
                cache: "no-store"
            });
            const nextUrl = new URL(response.url);
            if (response.redirected && !localPage(nextUrl)) {
                location.assign(nextUrl);
                return;
            }
            if (!response.ok || !localPage(nextUrl)) throw new Error("Could not update page");
            nextUrl.hash ||= url.hash;
            const nextDocument = new DOMParser().parseFromString(await response.text(), "text/html");
            const region = nextDocument.querySelector("main[data-live-page]");
            if (!region) throw new Error("Updated page was missing its content");
            const next = document.importNode(region, true);
            const restoreFocus = current.contains(document.activeElement);
            document.dispatchEvent(new CustomEvent("petpoint:before-replace", { detail: change }));
            current.replaceWith(next);
            if (restoreFocus) {
                next.tabIndex = -1;
                next.focus({ preventScroll: true });
            }
            const updatedName = nextDocument.querySelector(".nav-auth .user-name");
            const visibleName = document.querySelector(".nav-auth .user-name");
            if (updatedName && visibleName) visibleName.textContent = updatedName.textContent;
            const previousUrl = displayedUrl;
            displayedUrl = nextUrl;
            if (data || fromHistory) history.replaceState(null, "", nextUrl);
            else if (nextUrl.href !== location.href) history.pushState(null, "", nextUrl);
            document.dispatchEvent(new CustomEvent("petpoint:updated", { detail: change }));
            if (nextUrl.hash && (!data || previousUrl.hash !== nextUrl.hash)) {
                const target = document.getElementById(decodeURIComponent(nextUrl.hash.slice(1)));
                target?.scrollIntoView();
            }
        } catch {
            if (fromHistory) history.replaceState(null, "", displayedUrl);
            reportError(form, data
                ? "Could not confirm the update. Check whether it was saved before trying again."
                : "Could not load the update. Please try again.");
            document.dispatchEvent(new CustomEvent("petpoint:update-failed", { detail: change }));
        } finally {
            busy = false;
            current.removeAttribute("aria-busy");
            form?.removeAttribute("aria-busy");
            if (submitter && !wasDisabled) submitter.disabled = false;
        }
    }

    document.addEventListener("click", (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest("main[data-live-page] a[href], a[data-live-link][href]");
        if (!link || link.hasAttribute("download") || (link.target && link.target !== "_self")) return;
        const url = new URL(link.href);
        if (!localPage(url) || url.searchParams.has("export") || url.searchParams.has("download_id_proof")) return;
        if (url.search === displayedUrl.search && (link.getAttribute("href").startsWith("#") || !url.hash)) return;
        event.preventDefault();
        update(url);
    });

    document.addEventListener("submit", (event) => {
        const form = event.target;
        if (event.defaultPrevented || form.hasAttribute("data-native-submit")
            || !(form.closest("main[data-live-page]") || form.matches("[data-live-form]"))) return;
        const method = form.method.toLowerCase();
        if (method !== "get" && method !== "post") return;
        const url = new URL(form.action);
        if (!localPage(url) || (form.target && form.target !== "_self")) return;
        event.preventDefault();
        if (busy) return;
        const submitter = event.submitter;
        const data = new FormData(form);
        if (submitter?.name) data.append(submitter.name, submitter.value);
        if (method === "get") url.search = new URLSearchParams(data);
        update(url, { form, submitter, data: method === "post" ? data : undefined });
    });

    window.addEventListener("popstate", () => {
        const url = new URL(location.href);
        if (localPage(url) && url.search !== displayedUrl.search) update(url, { fromHistory: true });
    });
})();
