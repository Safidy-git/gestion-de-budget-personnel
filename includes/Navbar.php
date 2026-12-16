<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BudgetApp</title>

    <!-- Police -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap (nécessaire pour navbar + collapse) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/Nav.css">
</head>
<body>

    <!-- =========================
        NAVBAR
    ========================== -->
    <nav class="navbar navbar-expand-lg hero-navbar" aria-label="Navigation principale">
        <div class="container">
            <div class="nav-shell">

                <!-- Logo -->
                <a class="navbar-brand" href="#accueil">
                    <span class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                             stroke-width="2.6" stroke-linecap="round">
                            <path d="M6 19v-5M12 19V9M18 19V5"/>
                        </svg>
                    </span>
                    <span class="brand-name">BudgetApp</span>
                </a>

                <!-- Bouton mobile -->
                <button class="nav-toggler d-lg-none" type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#navbarMenu"
                        aria-controls="navbarMenu"
                        aria-expanded="false"
                        aria-label="Afficher le menu">
                    <span class="bar"></span>
                    <span class="bar"></span>
                </button>

                <!-- Menu -->
                <div class="collapse navbar-collapse" id="navbarMenu">

                    <ul class="navbar-nav nav-links mx-auto">
                        <li class="nav-item">
                            <a class="nav-link active" href="#accueil" aria-current="page">Accueil</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#fonctionnalites">Fonctionnalités</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#apropos">À propos</a>
                        </li>
                    </ul>

                    <!-- Boutons -->
                    <div class="nav-actions">
                        <a href="login.php" class="btn btn-nav-ghost">Connexion</a>
                        <a href="register.php" class="btn btn-nav-primary">Créer un compte</a>
                    </div>

                </div>
            </div>
        </div>
    </nav>

    <!-- Bootstrap JS (collapse) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/Nav.js"></script>

</body>
</html>