<?php
require_once __DIR__ . '/../components/icons.php';

if (!isset($csrfToken)) {
    throw new RuntimeException('Token keamanan tidak tersedia.');
}

$error = $error ?? '';
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | ReconBank</title>

    <script>
        (function () {
            try {
                var saved = localStorage.getItem("reconbank-theme");
                if (saved === "dark" || saved === "light") {
                    document.documentElement.setAttribute("data-theme", saved);
                }
            } catch (error) { }
        })();
    </script>

    <link rel="stylesheet" href="assets/css/tokens.css">
    <link rel="stylesheet" href="assets/css/login.css">
</head>

<body>

    <div class="page-shell">

        <!-- Brand Column -->
        <section class="brand-column">

            <div class="brand-top">
                <div class="logo-frame">
                    <img
                        src="assets/img/reconbank-logo.jpg"
                        alt="ReconBank Monogram"
                        class="brand-logo">
                </div>

                <div class="brand-name">
                    <span class="brand-title">RECONBANK</span>
                    <span class="brand-subtitle">FINANCIAL OPERATIONS</span>
                </div>
            </div>

            <div class="brand-main">
                <span class="section-label">BANK RECONCILIATION SYSTEM</span>

                <h1>
                    Precision in<br>
                    Every <span>Transaction.</span>
                </h1>

                <p>
                    A centralized workspace for financial reconciliation,
                    transaction verification, and audit-ready records.
                </p>

                <div class="brand-divider"></div>

                <div class="ledger-information">
                    <div class="ledger-item">
                        <span class="ledger-number">01</span>
                        <div>
                            <strong>Internal Ledger</strong>
                            <small>Financial transaction records</small>
                        </div>
                    </div>

                    <div class="ledger-item">
                        <span class="ledger-number">02</span>
                        <div>
                            <strong>Bank Statement</strong>
                            <small>External transaction verification</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="brand-bottom">
                <span>RECONBANK SYSTEM</span>
                <span>VERSION 1.0</span>
            </div>

        </section>


        <!-- Login Column -->
        <main class="login-column">

            <div class="login-container">

                <div class="theme-control">
                    <span id="themeLabel">Light Mode</span>

                    <button
                        type="button"
                        id="themeToggle"
                        class="theme-toggle"
                        aria-label="Aktifkan dark mode"
                        title="Ganti tema">
                        <span id="themeIcon" class="icon-slot">
                            <span class="theme-icon theme-icon-moon"><?= rb_icon('moon') ?></span>
                            <span class="theme-icon theme-icon-sun"><?= rb_icon('sun') ?></span>
                        </span>
                    </button>
                </div>

                <div class="mobile-brand">
                    <img
                        src="assets/img/reconbank-logo.jpg"
                        alt="ReconBank">
                    <span>RECONBANK</span>
                </div>

                <div class="login-heading">
                    <span class="section-label">SECURE AUTHENTICATION</span>

                    <h2>Welcome back.</h2>

                    <p>
                        Sign in to access your financial operations workspace.
                    </p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="error-message">
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="index.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                                    $csrfToken,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">

                    <div class="form-group">
                        <label for="username">Username</label>

                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Enter your username"
                            autocomplete="username"
                            required
                            autofocus>
                    </div>

                    <div class="form-group">
                        <div class="label-row">
                            <label for="password">Password</label>
                            <span class="required-label">REQUIRED</span>
                        </div>

                        <div class="password-wrapper">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required>

                            <button
                                type="button"
                                id="togglePassword"
                                class="toggle-password"
                                aria-label="Tampilkan password">
                                Show
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="login-button">
                        <span>Sign In</span>
                        <span class="button-arrow"><?= rb_icon('arrow-right') ?></span>
                    </button>

                </form>

                <div class="access-notice">
                    <span class="notice-icon"><?= rb_icon('shield', 'icon icon-sm') ?></span>

                    <p>
                        Authorized personnel only.
                        All access may be recorded for audit purposes.
                    </p>
                </div>

                <footer class="login-footer">
                    <span>© <?= date('Y') ?> ReconBank</span>
                    <span>Internal Financial System</span>
                </footer>

            </div>

            <div class="corner-decoration corner-top"></div>
            <div class="corner-decoration corner-bottom"></div>

        </main>

    </div>

    <script src="assets/js/login.js?v=2"></script>

</body>

</html>