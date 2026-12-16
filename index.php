<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BudgetApp - Gérez votre budget simplement</title>

    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/Hero.css">
    <link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/fonctionnalites.css">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
</head>

<body>

    
    <?php include 'includes/Navbar.php'; ?>


    
    <!-- =========================
        HERO
    ========================== -->
    <section class="hero-section" id="accueil">
    
        <!-- Fond : dégradés radiaux animés (derrière le verre) -->
        <div class="hero-bg" aria-hidden="true">
            <span class="orb orb-1"></span>
            <span class="orb orb-2"></span>
            <span class="orb orb-3"></span>
            <span class="orb orb-4"></span>
            <span class="orb orb-5"></span>
        </div>
    
        <div class="container position-relative">
            <div class="row align-items-center g-5">
    
                <!-- =========================
                    TEXTE À GAUCHE
                ========================== -->
                <div class="col-lg-6">
                    <div class="hero-content">
    
                        <span class="hero-badge glass">
                            <span class="dot" aria-hidden="true"></span>
                            Gestion financière simplifiée
                        </span>
    
                        <h1 class="hero-title">
                            Prenez le contrôle de votre budget.
                        </h1>
    
                        <p class="hero-lead">
                            Suivez vos revenus, vos dépenses et vos objectifs
                            d'épargne depuis une seule application.
                        </p>
    
                        <div class="hero-actions">
                            <a href="register.php" class="btn btn-hero-primary">
                                Commencer gratuitement
                            </a>
                            <a href="#fonctionnalites" class="btn btn-hero-ghost glass">
                                Découvrir
                            </a>
                        </div>
    
                        <!-- Preuve sociale -->
                        <div class="social-proof glass">
                            <div class="avatars">
                                <img src="assets/img/avatar-1.svg" alt="">
                                <img src="assets/img/avatar-2.svg" alt="">
                                <img src="assets/img/avatar-3.svg" alt="">
                                <img src="assets/img/avatar-4.svg" alt="">
                            </div>
                            <div class="proof-text">
                                <div class="stars" aria-label="Note de 4,9 sur 5">
                                    <i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i><i class="bi bi-star-fill"></i>
                                    <strong>4,9/5</strong>
                                </div>
                                <small>Adopté par plus de 12 000 utilisateurs</small>
                            </div>
                        </div>
    
                    </div>
                </div>
    
    
                <!-- =========================
                    VISUEL À DROITE
                ========================== -->
                <div class="col-lg-6">
                    <div class="finance-wrap">
    
                        <!-- Pièces décoratives -->
                        <img src="assets/img/coin.svg" alt="" class="coin coin-1" aria-hidden="true">
                        <img src="assets/img/coin.svg" alt="" class="coin coin-2" aria-hidden="true">
    
                        <!-- Carte principale -->
                        <div class="finance-card glass">
    
                            <div class="finance-head">
                                <div>
                                    <span class="finance-label">Solde disponible</span>
                                    <h2 class="balance-value">2 845,00 €</h2>
                                    <div class="balance-growth">
                                        <i class="bi bi-arrow-up-right"></i>
                                        +18,6 %
                                        <span>ce mois-ci</span>
                                    </div>
                                </div>
                                <div class="balance-icon" aria-hidden="true">
                                    <i class="bi bi-wallet2"></i>
                                </div>
                            </div>
    
                            <div class="finance-divider"></div>
    
                            <div class="chart-head">
                                <div>
                                    <h3 class="chart-title">Revenus mensuels</h3>
                                    <small class="chart-sub">Évolution sur les 6 derniers mois</small>
                                </div>
                                <div class="period-selector">
                                    6 mois <i class="bi bi-chevron-down"></i>
                                </div>
                            </div>
    
                            <!-- GRAPHIQUE -->
                            <div class="bar-chart" role="img"
                                aria-label="Revenus mensuels de mai à octobre : de 1 850 € à 3 420 €">
    
                                <div class="chart-lines" aria-hidden="true">
                                    <span></span><span></span><span></span><span></span>
                                </div>
    
                                <div class="bars-wrapper">
                                    <div class="bar-column" style="--h: 0.54">
                                        <div class="bar-value">1 850 €</div>
                                        <div class="bar"></div>
                                        <span class="bar-label">Mai</span>
                                    </div>
                                    <div class="bar-column" style="--h: 0.61">
                                        <div class="bar-value">2 100 €</div>
                                        <div class="bar"></div>
                                        <span class="bar-label">Juin</span>
                                    </div>
                                    <div class="bar-column" style="--h: 0.67">
                                        <div class="bar-value">2 300 €</div>
                                        <div class="bar"></div>
                                        <span class="bar-label">Juil.</span>
                                    </div>
                                    <div class="bar-column" style="--h: 0.6">
                                        <div class="bar-value">2 050 €</div>
                                        <div class="bar"></div>
                                        <span class="bar-label">Août</span>
                                    </div>
                                    <div class="bar-column" style="--h: 0.77">
                                        <div class="bar-value">2 650 €</div>
                                        <div class="bar"></div>
                                        <span class="bar-label">Sept.</span>
                                    </div>
                                    <div class="bar-column active" style="--h: 1">
                                        <div class="bar-value">3 420 €</div>
                                        <div class="bar"></div>
                                        <span class="bar-label">Oct.</span>
                                    </div>
                                </div>
                            </div>
    
                            <!-- STATISTIQUES -->
                            <div class="row g-3 mt-1">
                                <div class="col-6">
                                    <div class="finance-stat">
                                        <div class="stat-icon income" aria-hidden="true">
                                            <i class="bi bi-arrow-down-left"></i>
                                        </div>
                                        <div>
                                            <small>Revenus</small>
                                            <h4>+3 420 €</h4>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="finance-stat">
                                        <div class="stat-icon expense" aria-hidden="true">
                                            <i class="bi bi-arrow-up-right"></i>
                                        </div>
                                        <div>
                                            <small>Dépenses</small>
                                            <h4>-1 275 €</h4>
                                        </div>
                                    </div>
                                </div>
                            </div>
    
                        </div>
    
                        <!-- Carte bancaire -->
                        <div class="bank-card" aria-hidden="true">
                            <div class="bank-top">
                                <span class="bank-brand">BudgetApp</span>
                                <i class="bi bi-wifi"></i>
                            </div>
                            <div class="bank-chip"></div>
                            <div class="bank-number">•••• •••• •••• 4829</div>
                            <div class="bank-bottom">
                                <span>Marie Dupont</span>
                                <span class="bank-circles"><i></i><i></i></span>
                            </div>
                        </div>
    
                        <!-- Notification -->
                        <div class="toast-chip glass">
                            <div class="toast-icon"><i class="bi bi-arrow-down-left"></i></div>
                            <div>
                                <strong>Salaire reçu</strong>
                                <small>il y a 2 min</small>
                            </div>
                            <span class="toast-amount">+2 400 €</span>
                        </div>
    
                        <!-- Objectif -->
                        <div class="goal-chip glass">
                            <div class="goal-top">
                                <span class="goal-name"><i class="bi bi-airplane"></i> Vacances</span>
                                <span class="goal-percent">68 %</span>
                            </div>
                            <div class="goal-track"><div class="goal-fill"></div></div>
                            <small class="goal-sub">1 360 € sur 2 000 €</small>
                        </div>
    
                    </div>
                </div>
    
            </div>
    
            
    
        </div>
    </section>


    

<!-- =========================================
     FONCTIONNALITÉS — BUDGETAPP
========================================= -->

<section id="fonctionnalites" class="features-section">

    <div class="container">

        <!-- EN-TÊTE -->
        <div class="features-heading text-center mx-auto">

            

            <h2>
                Vos finances méritent
                <span class="heading-highlight">mieux.</span>
            </h2>

            <p>
                Toutes vos finances au même endroit.
                Une vision claire de vos revenus, de vos dépenses
                et de vos objectifs pour prendre de meilleures décisions.
            </p>

        </div>


        <!-- GRILLE BENTO -->
        <div class="row g-4 features-grid">


            <!-- =================================
                 01. REVENUS
            ================================== -->

            <div class="col-lg-7">

                <article class="feature-card feature-income h-100">

                    <div class="feature-card-content">

                        <div class="feature-topline">

                            <div class="feature-icon icon-green">
                                <i class="bi bi-wallet2"></i>
                            </div>

                            <span class="feature-number">01 / REVENUS</span>

                        </div>

                        <h3>Chaque revenu compte.</h3>

                        <p class="feature-description">
                            Centralisez vos sources de revenus et visualisez
                            précisément ce que vous gagnez chaque mois.
                        </p>


                        <!-- APERÇU FINANCIER -->

                        <div class="income-preview">

                            <div class="income-summary">

                                <div>
                                    <span class="preview-label">
                                        Revenus ce mois
                                    </span>

                                    <div class="income-total">
                                        3 530 <span>€</span>
                                    </div>
                                </div>

                                <div class="income-trend">
                                    <i class="bi bi-arrow-up-right"></i>
                                    +12,8 %
                                </div>

                            </div>


                            <div class="income-divider"></div>


                            <div class="income-item">

                                <div class="income-item-left">
                                    <div class="income-mini-icon">
                                        <i class="bi bi-briefcase"></i>
                                    </div>

                                    <div>
                                        <span class="income-name">Salaire</span>
                                        <small>Revenu principal</small>
                                    </div>
                                </div>

                                <span class="income-amount">+ 2 400 €</span>

                            </div>


                            <div class="income-item">

                                <div class="income-item-left">
                                    <div class="income-mini-icon freelance-icon">
                                        <i class="bi bi-laptop"></i>
                                    </div>

                                    <div>
                                        <span class="income-name">Freelance</span>
                                        <small>Revenu complémentaire</small>
                                    </div>
                                </div>

                                <span class="income-amount">+ 650 €</span>

                            </div>


                            <div class="income-item">

                                <div class="income-item-left">
                                    <div class="income-mini-icon rent-icon">
                                        <i class="bi bi-house"></i>
                                    </div>

                                    <div>
                                        <span class="income-name">Loyer perçu</span>
                                        <small>Revenu immobilier</small>
                                    </div>
                                </div>

                                <span class="income-amount">+ 480 €</span>

                            </div>

                        </div>


                        <a href="#" class="feature-link">
                            Gérer mes revenus
                            <span><i class="bi bi-arrow-up-right"></i></span>
                        </a>

                    </div>

                    <div class="income-decoration"></div>

                </article>

            </div>



            <!-- =================================
                 02. DÉPENSES
            ================================== -->

            <div class="col-lg-5">

                <article class="feature-card feature-expenses h-100">

                    <div class="feature-topline">

                        <div class="feature-icon icon-coral">
                            <i class="bi bi-receipt-cutoff"></i>
                        </div>

                        <span class="feature-number">02 / DÉPENSES</span>

                    </div>

                    <h3>Comprenez où va votre argent.</h3>

                    <p class="feature-description">
                        Identifiez vos principales dépenses et gardez
                        une meilleure maîtrise de votre budget.
                    </p>


                    <!-- APERÇU DES DÉPENSES -->

                    <div class="expense-summary">

                        <div>
                            <span class="preview-label">
                                Total des dépenses
                            </span>

                            <div class="expense-total">1 245,60 €</div>
                        </div>

                        <div class="expense-symbol">
                            <i class="bi bi-arrow-down-right"></i>
                        </div>

                    </div>


                    <div class="expense-category">

                        <div class="category-heading">
                            <span>
                                <i class="bi bi-house-door"></i>
                                Logement
                            </span>
                            <strong>45 %</strong>
                        </div>

                        <div class="feature-progress">
                            <span class="progress-housing"></span>
                        </div>

                    </div>


                    <div class="expense-category">

                        <div class="category-heading">
                            <span>
                                <i class="bi bi-basket2"></i>
                                Alimentation
                            </span>
                            <strong>28 %</strong>
                        </div>

                        <div class="feature-progress">
                            <span class="progress-food"></span>
                        </div>

                    </div>


                    <div class="expense-category">

                        <div class="category-heading">
                            <span>
                                <i class="bi bi-controller"></i>
                                Loisirs
                            </span>
                            <strong>15 %</strong>
                        </div>

                        <div class="feature-progress">
                            <span class="progress-leisure"></span>
                        </div>

                    </div>


                    <a href="#" class="feature-link">
                        Analyser mes dépenses
                        <span><i class="bi bi-arrow-up-right"></i></span>
                    </a>

                </article>

            </div>



            <!-- =================================
                 03. BUDGETS
            ================================== -->

            <div class="col-md-6 col-lg-4">

                <article class="feature-card feature-budget h-100">

                    <div class="feature-topline">

                        <div class="feature-icon icon-blue">
                            <i class="bi bi-pie-chart"></i>
                        </div>

                        <span class="feature-number">03 / BUDGETS</span>

                    </div>

                    <h3>Fixez vos propres limites.</h3>

                    <p class="feature-description">
                        Créez des budgets adaptés à votre quotidien
                        et suivez leur évolution en temps réel.
                    </p>


                    <div class="budget-preview">

                        <div class="budget-ring">

                            <div class="budget-ring-center">
                                <strong>80%</strong>
                                <small>utilisé</small>
                            </div>

                        </div>

                        <div class="budget-info">

                            <span class="preview-label">
                                Budget courses
                            </span>

                            <strong>320 € <small>/ 400 €</small></strong>

                            <span class="budget-status">
                                <i class="bi bi-check-circle-fill"></i>
                                Dans votre limite
                            </span>

                        </div>

                    </div>


                    <a href="#" class="feature-link">
                        Gérer mes budgets
                        <span><i class="bi bi-arrow-up-right"></i></span>
                    </a>

                </article>

            </div>



            <!-- =================================
                 04. STATISTIQUES
            ================================== -->

            <div class="col-md-6 col-lg-4">

                <article class="feature-card feature-statistics h-100">

                    <div class="feature-topline">

                        <div class="feature-icon icon-statistics">
                            <i class="bi bi-bar-chart-line"></i>
                        </div>

                        <span class="feature-number">04 / ANALYSE</span>

                    </div>

                    <h3>Voyez plus loin.</h3>

                    <p class="feature-description">
                        Transformez vos opérations en informations utiles
                        pour comprendre vos habitudes financières.
                    </p>


                    <div class="statistics-preview">

                        <div class="statistics-heading">
                            <div>
                                <span>Évolution financière</span>
                                <strong>Cette année</strong>
                            </div>

                            <i class="bi bi-three-dots"></i>
                        </div>


                        <div class="statistics-chart">

                            <div class="chart-column">
                                <div class="chart-bar" style="--bar-height: 36%"></div>
                                <small>Jan</small>
                            </div>

                            <div class="chart-column">
                                <div class="chart-bar" style="--bar-height: 53%"></div>
                                <small>Fév</small>
                            </div>

                            <div class="chart-column">
                                <div class="chart-bar" style="--bar-height: 43%"></div>
                                <small>Mar</small>
                            </div>

                            <div class="chart-column">
                                <div class="chart-bar" style="--bar-height: 68%"></div>
                                <small>Avr</small>
                            </div>

                            <div class="chart-column">
                                <div class="chart-bar" style="--bar-height: 57%"></div>
                                <small>Mai</small>
                            </div>

                            <div class="chart-column">
                                <div class="chart-bar chart-bar-highlight"
                                     style="--bar-height: 90%"></div>
                                <small>Juin</small>
                            </div>

                        </div>

                    </div>


                    <a href="#" class="feature-link">
                        Explorer mes statistiques
                        <span><i class="bi bi-arrow-up-right"></i></span>
                    </a>

                </article>

            </div>



            <!-- =================================
                 05. OBJECTIFS
            ================================== -->

            <div class="col-md-12 col-lg-4">

                <article class="feature-card feature-goals h-100">

                    <div class="feature-topline">

                        <div class="feature-icon icon-lime">
                            <i class="bi bi-bullseye"></i>
                        </div>

                        <span class="feature-number">05 / OBJECTIFS</span>

                    </div>

                    <h3>Donnez un but à votre épargne.</h3>

                    <p class="feature-description">
                        Préparez vos projets, fixez un montant cible
                        et mesurez le chemin déjà parcouru.
                    </p>


                    <div class="goal-preview">

                        <div class="goal-illustration">
                            <div class="goal-sun"></div>
                            <i class="bi bi-airplane-fill"></i>
                            <div class="goal-cloud cloud-one"></div>
                            <div class="goal-cloud cloud-two"></div>
                        </div>

                        <div class="goal-details">

                            <div class="goal-heading">
                                <div>
                                    <strong>Voyage au Japon</strong>
                                    <small>Objectif d'épargne</small>
                                </div>

                                <span class="goal-percent">60%</span>
                            </div>

                            <div class="feature-progress goal-progress">
                                <span></span>
                            </div>

                            <div class="goal-amounts">
                                <strong>1 500 €</strong>
                                <span>sur 2 500 €</span>
                            </div>

                        </div>

                    </div>


                    <a href="#" class="feature-link">
                        Suivre mes objectifs
                        <span><i class="bi bi-arrow-up-right"></i></span>
                    </a>

                </article>

            </div>



            <!-- =================================
                 06. TRANSACTIONS
            ================================== -->

            <div class="col-12">

                <article class="feature-card feature-transactions">

                    <div class="row align-items-center g-4">

                        <div class="col-lg-5">

                            <div class="feature-card-content">

                                <div class="feature-topline">

                                    <div class="feature-icon icon-green">
                                        <i class="bi bi-arrow-left-right"></i>
                                    </div>

                                    <span class="feature-number">
                                        06 / TRANSACTIONS
                                    </span>

                                </div>

                                <h3>Tout votre historique. Rien de caché.</h3>

                                <p class="feature-description">
                                    Retrouvez vos opérations, recherchez une
                                    transaction et filtrez vos mouvements
                                    par date, catégorie ou montant.
                                </p>

                                <a href="#" class="feature-link">
                                    Consulter mes transactions
                                    <span><i class="bi bi-arrow-up-right"></i></span>
                                </a>

                            </div>

                        </div>


                        <!-- APERÇU DES OPÉRATIONS -->

                        <div class="col-lg-7">

                            <div class="transaction-window">

                                <div class="transaction-window-header">

                                    <div>
                                        <strong>Activité récente</strong>
                                        <small>Exemple de transactions</small>
                                    </div>

                                    <span class="transaction-filter">
                                        <i class="bi bi-sliders2"></i>
                                        Filtrer
                                    </span>

                                </div>


                                <div class="transaction-row">

                                    <div class="transaction-left">

                                        <div class="transaction-icon transaction-red">
                                            <i class="bi bi-cart3"></i>
                                        </div>

                                        <div>
                                            <strong>Supermarché</strong>
                                            <small>Alimentation · Aujourd'hui</small>
                                        </div>

                                    </div>

                                    <strong class="transaction-expense">
                                        − 64,20 €
                                    </strong>

                                </div>


                                <div class="transaction-row">

                                    <div class="transaction-left">

                                        <div class="transaction-icon transaction-green">
                                            <i class="bi bi-briefcase"></i>
                                        </div>

                                        <div>
                                            <strong>Salaire</strong>
                                            <small>Revenu · Hier</small>
                                        </div>

                                    </div>

                                    <strong class="transaction-income">
                                        + 2 400 €
                                    </strong>

                                </div>


                                <div class="transaction-row">

                                    <div class="transaction-left">

                                        <div class="transaction-icon transaction-orange">
                                            <i class="bi bi-lightning-charge"></i>
                                        </div>

                                        <div>
                                            <strong>Électricité</strong>
                                            <small>Factures · 3 jours</small>
                                        </div>

                                    </div>

                                    <strong class="transaction-expense">
                                        − 82,00 €
                                    </strong>

                                </div>


                                <div class="transaction-row">

                                    <div class="transaction-left">

                                        <div class="transaction-icon transaction-blue">
                                            <i class="bi bi-cup-hot"></i>
                                        </div>

                                        <div>
                                            <strong>Café</strong>
                                            <small>Restaurants · 4 jours</small>
                                        </div>

                                    </div>

                                    <strong class="transaction-expense">
                                        − 8,50 €
                                    </strong>

                                </div>

                            </div>

                        </div>

                    </div>

                </article>

            </div>


        </div>


        <!-- SIGNATURE DE LA SECTION -->

        <div class="features-footer">

            <div class="features-footer-icon">
                <i class="bi bi-shield-check"></i>
            </div>

            <p>
                Une vision plus claire.
                <strong>Des décisions plus intelligentes.</strong>
            </p>

        </div>

    </div>

</section>




    <!-- =========================
         CTA
    ========================== -->
    <section class="py-5">

        <div class="container">

            <div class="bg-dark text-white rounded-3 p-5 text-center">

                <h2 class="fw-bold">
                    Commencez à mieux gérer votre budget
                </h2>

                <p class="text-white-50 mt-3 mb-4">
                    Créez votre compte gratuitement et commencez
                    à suivre vos finances.
                </p>

                <a href="#" class="btn btn-light btn-lg px-4">
                    Créer mon compte
                </a>

            </div>

        </div>

    </section>
    <!-- Footer -->
    <?php include 'includes/Footer.php'; ?>





    <!-- Bootstrap JS -->
    <script src="/assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>