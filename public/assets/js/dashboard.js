
document.addEventListener("DOMContentLoaded", function () {

    // =================================
    // LIGHT / DARK MODE
    // =================================

    const themeToggle = document.getElementById("themeToggle");
    const themeIcon = document.getElementById("themeIcon");

    function applyTheme(theme) {
        document.documentElement.setAttribute("data-theme", theme);

        if (themeIcon) {
            themeIcon.textContent = theme === "dark" ? "☀" : "☾";
        }

        if (themeToggle) {
            themeToggle.setAttribute(
                "aria-label",
                theme === "dark"
                    ? "Aktifkan Light Mode"
                    : "Aktifkan Dark Mode"
            );
        }
    }

    let savedTheme = "light";

    try {
        const storedTheme = localStorage.getItem("reconbank-theme");

        if (storedTheme === "light" || storedTheme === "dark") {
            savedTheme = storedTheme;
        }
    } catch (error) {
        console.warn("Preferensi tema tidak dapat dibaca.");
    }

    applyTheme(savedTheme);

    if (themeToggle) {
        themeToggle.addEventListener("click", function () {
            const currentTheme =
                document.documentElement.getAttribute("data-theme") || "light";

            const newTheme =
                currentTheme === "light" ? "dark" : "light";

            applyTheme(newTheme);

            try {
                localStorage.setItem("reconbank-theme", newTheme);
            } catch (error) {
                console.warn("Preferensi tema tidak dapat disimpan.");
            }
        });
    }

    // =================================
    // SIDEBAR COLLAPSE / EXPAND
    // =================================

    const appShell = document.getElementById("appShell");
    const sidebarToggle = document.getElementById("sidebarToggle");

    if (appShell && sidebarToggle) {
        sidebarToggle.addEventListener("click", function () {
            const collapsed = appShell.classList.toggle("sidebar-collapsed");

            sidebarToggle.setAttribute(
                "aria-label",
                collapsed ? "Perbesar sidebar" : "Ciutkan sidebar"
            );
        });
    }

});
