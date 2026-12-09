function loadNavbarPhoto(shortcut, refresh = false) {
    const currentPhoto = shortcut.querySelector("img");
    const photo = new Image();
    photo.alt = "";
    photo.addEventListener("load", () => {
        currentPhoto?.remove();
        shortcut.append(photo);
        shortcut.classList.add("has-photo");
    }, { once: true });
    photo.addEventListener("error", () => {
        currentPhoto?.remove();
        shortcut.classList.remove("has-photo");
    }, { once: true });
    photo.src = "profile.php?photo=1&navbar=1" + (refresh ? "&v=" + Date.now() : "");
}

document.querySelectorAll(".navbar-profile").forEach((shortcut) => loadNavbarPhoto(shortcut));
document.addEventListener("petpoint:updated", (event) => {
    if (event.detail.form?.id === "profile-picture-form") {
        document.querySelectorAll(".navbar-profile").forEach((shortcut) => loadNavbarPhoto(shortcut, true));
    }
});
