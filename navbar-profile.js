document.querySelectorAll(".navbar-profile").forEach((shortcut) => {
    const photo = new Image();
    photo.alt = "";
    photo.addEventListener("load", () => {
        shortcut.append(photo);
        shortcut.classList.add("has-photo");
    }, { once: true });
    photo.src = "profile.php?photo=1&navbar=1";
});
