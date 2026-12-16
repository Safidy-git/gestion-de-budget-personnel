
<?php
// Traitement du formulaire d'inscription
require_once __DIR__ . '/auth/inscription.php';
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BudgetApp - Créer un compte</title>

    <!-- Bootstrap CSS -->
<link rel="stylesheet" href="assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

<!-- Font Awesome -->
<link rel="stylesheet" href="assets/fontawesome/css/all.min.css">

<!-- CSS de la page -->
<link rel="stylesheet" href="assets/css/login.css">
<link rel="stylesheet" href="assets/css/register.css">
</head>

<body>

    <?php include __DIR__ . '/includes/Navbar.php'; ?>

    <main>
        <section id="inscription" class="register-section">

            <div class="register-container">

                <header class="register-heading">

                    <div class="login-logo" aria-hidden="true">
                        <i class="fas fa-wallet"></i>
                    </div>

                    <div style="margin-top: 40px;">
                        <h1>Créer votre compte</h1>
                        <p>
                            Rejoignez BudgetApp et gérez votre argent
                            plus simplement.
                        </p>
                    </div>

                </header>

                <div class="register-card">

                    <div class="register-card-body">

                        <div class="register-intro">
                            <h2>Commencez gratuitement</h2>
                            <p>Quelques informations suffisent pour démarrer.</p>
                        </div>

                        <!-- Affichage des erreurs -->
                        <?php if (!empty($erreurs)): ?>
                            <div class="alert alert-danger" role="alert">
                                <ul class="mb-0">
                                    <?php foreach ($erreurs as $erreur): ?>
                                        <li>
                                            <?= htmlspecialchars(
                                                $erreur,
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <!-- Formulaire d'inscription -->
                        <form action="" method="post">

                            <div class="row g-3">

                                <!-- Prénom -->
                                <div class="col-12 col-md-6">
                                    <label for="prenom" class="form-label">
                                        Prénom
                                    </label>

                                    <div class="register-input-group">
                                        <span class="input-group-text">
                                            <i class="fas fa-user"></i>
                                        </span>

                                        <input
                                            type="text"
                                            class="form-control"
                                            id="prenom"
                                            name="prenom"
                                            placeholder="Marie"
                                            autocomplete="given-name"
                                            maxlength="100"
                                            value="<?= htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') ?>"
                                            required
                                        >
                                    </div>
                                </div>

                                <!-- Nom -->
                                <div class="col-12 col-md-6">
                                    <label for="nom" class="form-label">
                                        Nom
                                    </label>

                                    <div class="register-input-group">
                                        <span class="input-group-text">
                                            <i class="fas fa-user"></i>
                                        </span>

                                        <input
                                            type="text"
                                            class="form-control"
                                            id="nom"
                                            name="nom"
                                            placeholder="Dupont"
                                            autocomplete="family-name"
                                            maxlength="100"
                                            value="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                                            required
                                        >
                                    </div>
                                </div>

                                <!-- Adresse e-mail -->
                                <div class="col-12">
                                    <label for="email" class="form-label">
                                        Adresse e-mail
                                    </label>

                                    <div class="register-input-group">
                                        <span class="input-group-text">
                                            <i class="fas fa-envelope"></i>
                                        </span>

                                        <input
                                            type="email"
                                            class="form-control"
                                            id="email"
                                            name="email"
                                            placeholder="marie@exemple.com"
                                            autocomplete="email"
                                            maxlength="190"
                                            value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                                            required
                                        >
                                    </div>
                                </div>

                                <!-- Mot de passe -->
                                <div class="col-12 col-md-6">
                                    <label for="password" class="form-label">
                                        Mot de passe
                                    </label>

                                    <div class="register-input-group">
                                        <span class="input-group-text">
                                            <i class="fas fa-lock"></i>
                                        </span>

                                        <input
                                            type="password"
                                            class="form-control"
                                            id="password"
                                            name="password"
                                            placeholder="8 caractères minimum"
                                            minlength="8"
                                            autocomplete="new-password"
                                            aria-describedby="passwordHelp"
                                            required
                                        >
                                    </div>

                                    <div id="passwordHelp" class="register-help">
                                        8 caractères minimum.
                                    </div>
                                </div>

                                <!-- Confirmation du mot de passe -->
                                <div class="col-12 col-md-6">
                                    <label for="password2" class="form-label">
                                        Confirmer le mot de passe
                                    </label>

                                    <div class="register-input-group">
                                        <span class="input-group-text">
                                            <i class="fas fa-shield-alt"></i>
                                        </span>

                                        <input
                                            type="password"
                                            class="form-control"
                                            id="password2"
                                            name="password2"
                                            placeholder="Répétez le mot de passe"
                                            minlength="8"
                                            autocomplete="new-password"
                                            required
                                        >
                                    </div>
                                </div>

                                <!-- Conditions d'utilisation -->
                                <div class="col-12 mt-4">
                                    <div class="form-check">

                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            id="cgu"
                                            name="cgu"
                                            value="1"
                                            required
                                        >

                                        <label class="form-check-label" for="cgu">
                                            J'accepte les
                                            <a href="../conditions.php">
                                                conditions d'utilisation
                                            </a>
                                            et la
                                            <a href="../confidentialite.php">
                                                politique de confidentialité
                                            </a>.
                                        </label>

                                    </div>
                                </div>

                                <!-- Bouton d'inscription -->
                                <div class="col-12 mt-3">
                                    <button
                                        type="submit"
                                        class="btn register-button"
                                    >
                                        <i class="fas fa-user-plus"
                                           aria-hidden="true"></i>
                                        Créer mon compte
                                    </button>
                                </div>

                            </div>

                        </form>

                        <!-- Séparateur Google -->
                        <div class="register-divider">
                            <span>ou continuer avec</span>
                        </div>

                        <!-- Connexion Google : nécessite une configuration dédiée -->
                        <a href="/Gestion%20de%20budget%20personnel/google-login.php" class="register-google">
                            <img
                                src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg"
                                alt=""
                            >
                            <span>Continuer avec Google</span>
                        </a>

                    </div>

                    <!-- Lien vers la connexion -->
                    <div class="register-card-footer">
                        <p>
                            Vous avez déjà un compte ?
                            <a href="../login.php">Se connecter</a>
                        </p>
                    </div>

                </div>

                <div class="text-center">
                    <a href="../index.php" class="register-back">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        Retour à l'accueil
                    </a>
                </div>

            </div>

            <!-- Partie visuelle à droite -->
            <aside class="register-visual">

                <div class="register-visual-heading">

                    <span class="register-visual-badge">
                        <i class="fas fa-leaf"></i>
                        Votre avenir financier commence ici
                    </span>

                    <h2>
                        Prenez le contrôle<br>
                        <span>de votre budget.</span>
                    </h2>

                    <p>
                        Organisez vos dépenses, suivez vos habitudes
                        et avancez vers vos objectifs financiers
                        depuis un seul espace.
                    </p>

                </div>

                <div class="register-collage">

                    <div class="register-orb register-orb-one"></div>
                    <div class="register-orb register-orb-two"></div>

                    <div class="register-photo register-photo-main">
                        <img
                            src="assets/image/image1.jfif"
                            alt="Illustration de gestion financière"
                        >

                        <div class="register-photo-caption">
                            <strong>Votre budget, en un coup d'œil</strong>
                            <small>Gardez une vision claire de vos finances</small>
                        </div>
                    </div>

                    <div class="register-photo register-photo-secondary">
                        <img
                            src="assets/image/téléchargement (2).jfif"
                            alt="Illustration de finances personnelles"
                        >
                    </div>

                    <div class="register-floating-card register-floating-top">
                        <span class="register-floating-icon">
                            <i class="fas fa-chart-pie"></i>
                        </span>

                        <div>
                            <small>Votre espace</small>
                            <strong>Tout est organisé</strong>
                        </div>
                    </div>

                    <div class="register-floating-card register-floating-bottom">
                        <i class="fas fa-check-circle"></i>
                        <span>Un budget mieux maîtrisé</span>
                    </div>

                </div>

                <div class="register-visual-footer">
                    <span>
                        <i class="fas fa-wallet"></i>
                        Suivi de votre budget
                    </span>

                    <span>
                        <i class="fas fa-chart-line"></i>
                        Vision plus claire
                    </span>
                </div>

            </aside>

        </section>
    </main>

    <?php include __DIR__ . '/includes/Footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

    <!-- Vérification de la confirmation du mot de passe -->
    <script>
        const registerForm = document.querySelector('#inscription form');
        const password = document.getElementById('password');
        const password2 = document.getElementById('password2');

        function checkPasswords() {
            if (password2.value === '') {
                password2.setCustomValidity('');
                return;
            }

            if (password.value !== password2.value) {
                password2.setCustomValidity(
                    'Les deux mots de passe ne correspondent pas.'
                );
            } else {
                password2.setCustomValidity('');
            }
        }

        password.addEventListener('input', checkPasswords);
        password2.addEventListener('input', checkPasswords);

        registerForm.addEventListener('submit', function (event) {
            checkPasswords();

            if (!registerForm.checkValidity()) {
                event.preventDefault();
                registerForm.reportValidity();
            }
        });
    </script>

</body>
</html>
