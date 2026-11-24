document.addEventListener("DOMContentLoaded", function () {

    // =================================
    // PASSWORD VISIBILITY
    // =================================

    const passwordInput = document.getElementById("password");
    const togglePassword = document.getElementById("togglePassword");

    if (passwordInput && togglePassword) {
        togglePassword.addEventListener("click", function () {
            const isPassword = passwordInput.type === "password";

            passwordInput.type = isPassword ? "text" : "password";
            togglePassword.textContent = isPassword ? "Hide" : "Show";

            togglePassword.setAttribute(
                "aria-label",
                isPassword ? "Sembunyikan password" : "Tampilkan password"
            );
        });
    }

    // =================================
    // LIGHT / DARK MODE
    // =================================

    const themeToggle = document.getElementById("themeToggle");
    const themeIcon = document.getElementById("themeIcon");
    const themeLabel = document.getElementById("themeLabel");

    if (!themeToggle || !themeIcon || !themeLabel) {
        console.error("Elemen tombol tema tidak ditemukan.");
        return;
    }

    function applyTheme(theme) {
        document.documentElement.setAttribute("data-theme", theme);

        const darkMode = theme === "dark";

        themeIcon.textContent = darkMode ? "☀" : "☾";
        themeLabel.textContent = darkMode ? "Dark Mode" : "Light Mode";

        themeToggle.setAttribute(
            "aria-label",
            darkMode ? "Aktifkan Light Mode" : "Aktifkan Dark Mode"
        );
    }

    // Baca tema yang tersimpan
    let currentTheme = "light";

    try {
        const savedTheme = localStorage.getItem("reconbank-theme");

        if (savedTheme === "dark" || savedTheme === "light") {
            currentTheme = savedTheme;
        }
    } catch (error) {
        console.warn("Penyimpanan tema tidak tersedia.");
    }

    applyTheme(currentTheme);

    // Klik tombol untuk mengganti tema
    themeToggle.addEventListener("click", function () {

        const activeTheme =
            document.documentElement.getAttribute("data-theme") || "light";

        const newTheme = activeTheme === "light" ? "dark" : "light";

        applyTheme(newTheme);

        try {
            localStorage.setItem("reconbank-theme", newTheme);
        } catch (error) {
            console.warn("Tema tidak dapat disimpan.");
        }

    });

});
