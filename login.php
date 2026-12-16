<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$erreurs = $_SESSION['login_erreurs'] ?? [];
$email = $_SESSION['login_email'] ?? '';

unset($_SESSION['login_erreurs'], $_SESSION['login_email']);
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BudgetApp - Connexion</title>

    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/login.css">
    <style>
       
    </style>
</head>

<body>

    <?php include 'includes/Navbar.php'; ?>

    <!-- =========================
         SECTION CONNEXION
    ========================== -->

    <main>
        
        <section id="connexion" class="login-section">

            <!-- Formulaire à gauche -->
            <div class="login-container">

                <header class="login-heading">
                    <div class="login-logo" aria-hidden="true">
                        <i class="fas fa-wallet"></i>
                    </div>

                    <div>
                        <span class="login-eyebrow">
                            <i class="fas fa-leaf me-1"></i>
                            Votre espace financier
                        </span>
                    </div>
                </header>

                <div class="login-card">

                    <div class="login-card-body">

                        <div class="form-intro">
                            <h2>Content de vous revoir</h2>
                            <p>Connectez-vous pour gérer votre budget.</p>
                        </div>
                        <?php if (!empty($erreurs)): ?>
                            <div class="alert alert-danger" role="alert">
                                <ul class="mb-0">
                                    <?php foreach ($erreurs as $erreur): ?>
                                        <li>
                                            <?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        <form action="auth/connexion.php" method="POST">

                            <div class="mb-4">
                                <label for="email" class="form-label">
                                    Adresse e-mail
                                </label>

                                <div class="login-input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-envelope"></i>
                                    </span>

                                    <input
                                        type="email"
                                        class="form-control"
                                        id="email"
                                        name="email"
                                        placeholder="nom@exemple.com"
                                        autocomplete="email"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label">
                                    Mot de passe
                                </label>

                                <div class="login-input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-lock"></i>
                                    </span>

                                    <input
                                        type="password"
                                        class="form-control"
                                        id="password"
                                        name="password"
                                        placeholder="Entrez votre mot de passe"
                                        autocomplete="current-password"
                                        required
                                    >

                                    <button
                                        class="password-toggle"
                                        type="button"
                                        id="togglePassword"
                                        aria-label="Afficher le mot de passe"
                                        aria-controls="password"
                                        aria-pressed="false"
                                    >
                                        <i class="fas fa-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="text-end mb-4">
                                <a href="mdp_oublie.php" class="forgot-link">
                                    Mot de passe oublié ?
                                </a>
                            </div>

                            <button type="submit" class="btn login-button">
                                <i class="fas fa-arrow-right-to-bracket"
                                aria-hidden="true"></i>
                                <span>Se connecter</span>
                            </button>
                                                <!-- Séparateur -->
                            <div class="login-divider">
                                <span>ou continuer avec</span>
                            </div>

                            <!-- Connexion Google -->
                            <a href="/Gestion%20de%20budget%20personnel/google-login.php" class="google-login-button">
                                <img
                                    src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg"
                                    alt="Google"
                                >
                                <span>Continuer avec Google</span>
                            </a>
                        </form>

                    </div>

                    <div class="login-card-footer">
                        <p>
                            Vous n'avez pas encore de compte ?
                            <a href="register.php" class="register-link">
                                Créer un compte
                            </a>
                        </p>
                    </div>

                </div>

                <div class="text-center">
                    <a href="index.php" class="back-home">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        Retour à l'accueil
                    </a>
                </div>

            </div>

            <!-- Composition d'images à droite -->
            <div class="login-visual">

                <div class="visual-heading">
                    <span class="visual-badge">
                        <i class="fas fa-sparkles"></i>
                        Gérez mieux votre argent
                    </span>

                    <h2>Vos finances,<br>
                        <span>en toute simplicité.</span>
                    </h2>

                    <p>
                        Une vision claire de votre budget pour avancer
                        vers vos objectifs financiers.
                    </p>
                </div>

                <div class="photo-collage">

                    <div class="photo-card photo-main">
                        <img
                            src="assets/image/Affiliate Marketing.jfif"
                            alt="Illustration de gestion financière"
                        >

                        <div class="photo-overlay">
                            <span class="photo-icon">
                                <i class="fas fa-chart-pie"></i>
                            </span>
                            <div>
                                <strong>Gardez le contrôle</strong>
                                <small>Suivez votre budget</small>
                            </div>
                        </div>
                    </div>

                    <div class="photo-card photo-secondary">
                        <img
                            src="assets/image/téléchargement.jfif"
                            alt="Illustration de finances personnelles"
                        >
                    </div>

                    <div class="floating-card floating-budget">
                        <span class="floating-icon">
                            <i class="fas fa-wallet"></i>
                        </span>
                        <div>
                            <small>Votre budget</small>
                            <strong>Simple et organisé</strong>
                        </div>
                    </div>

                    <div class="floating-card floating-check">
                        <i class="fas fa-check-circle"></i>
                        <span>Objectifs en vue</span>
                    </div>

                    <div class="collage-orb orb-one"></div>
                    <div class="collage-orb orb-two"></div>

                </div>

                <div class="visual-footer">
                    <span><i class="fas fa-shield-alt"></i> Votre espace personnel</span>
                    <span><i class="fas fa-chart-line"></i> Une meilleure visibilité</span>
                </div>

            </div>

        </section>

    </main>

    <?php include 'includes/Footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

    <!-- Afficher / masquer le mot de passe -->
    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');

        togglePassword.addEventListener('click', function () {
            const isPassword = passwordInput.type === 'password';

            passwordInput.type = isPassword ? 'text' : 'password';

            this.innerHTML = isPassword
                ? '<i class="fas fa-eye-slash" aria-hidden="true"></i>'
                : '<i class="fas fa-eye" aria-hidden="true"></i>';

            this.setAttribute(
                'aria-label',
                isPassword
                    ? 'Masquer le mot de passe'
                    : 'Afficher le mot de passe'
            );

            this.setAttribute('aria-pressed', String(isPassword));
        });
    </script>

</body>

</html>
