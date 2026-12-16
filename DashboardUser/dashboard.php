
<?php

require_once __DIR__ . '/../includes/theme-init.php';
// ==================================================
// 1. SESSION, AUTHENTIFICATION ET CONNEXION
// ==================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/connexion.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$pageActive = 'dashboard';
$userId = (int) $_SESSION['user_id'];
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

$dateAujourdhui = date('d/m/Y');
$debutMois = date('Y-m-01');
$debutMoisSuivant = date('Y-m-01', strtotime('first day of next month'));
$aujourdhuiSQL = date('Y-m-d');
$devise = 'Ar';

$erreurChargement = false;

// ==================================================
// 2. FONCTIONS UTILITAIRES
// ==================================================
function dash_h($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

function dash_montant($montant, string $devise = 'Ar'): string
{
    return number_format((float) $montant, 0, ',', ' ') . ' ' . $devise;
}

function dash_date($date): string
{
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date('d/m/Y', $timestamp)
        : '—';
}

// ==================================================
// 3. INITIALISER LES DONNÉES
// ==================================================
$soldeTotal = 0;
$totalRevenus = 0;
$totalDepenses = 0;
$epargneNette = 0;

$nombreComptes = 0;
$transactionsRecentes = [];
$donneesGraphique = [];
$budgets = [];
$objectifs = [];
$notifications = [];

$nombreTransactionsMois = 0;
$nombreNotificationsNonLues = 0;

// ==================================================
// 4. SOLDE TOTAL DES COMPTES
// Solde initial + revenus - dépenses
// Les transferts sortants et entrants sont également
// pris en compte si des transferts existent.
// ==================================================
try {
    $sqlSolde = '
        SELECT
            COALESCE(
                SUM(
                    a.initial_balance

                    + COALESCE((
                        SELECT SUM(t.amount)
                        FROM transactions t
                        WHERE t.account_id = a.id
                          AND t.user_id = a.user_id
                          AND t.transaction_type = "income"
                    ), 0)

                    - COALESCE((
                        SELECT SUM(t.amount)
                        FROM transactions t
                        WHERE t.account_id = a.id
                          AND t.user_id = a.user_id
                          AND t.transaction_type = "expense"
                    ), 0)

                    - COALESCE((
                        SELECT SUM(t.amount)
                        FROM transactions t
                        WHERE t.account_id = a.id
                          AND t.user_id = a.user_id
                          AND t.transaction_type = "transfer"
                    ), 0)

                    + COALESCE((
                        SELECT SUM(t.amount)
                        FROM transactions t
                        WHERE t.destination_account_id = a.id
                          AND t.user_id = a.user_id
                          AND t.transaction_type = "transfer"
                    ), 0)
                ),
                0
            ) AS solde_total
        FROM accounts a
        WHERE a.user_id = :user_id
          AND a.is_active = 1
          AND a.currency = "MGA"
    ';

    $requete = $pdo->prepare($sqlSolde);
    $requete->execute(['user_id' => $userId]);

    $soldeTotal = (float) $requete->fetchColumn();

    $requete = $pdo->prepare(
        'SELECT COUNT(*)
         FROM accounts
         WHERE user_id = :user_id
           AND is_active = 1
           AND currency = "MGA"'
    );

    $requete->execute(['user_id' => $userId]);
    $nombreComptes = (int) $requete->fetchColumn();

} catch (PDOException $e) {
    error_log('Dashboard - erreur soldes : ' . $e->getMessage());
    $erreurChargement = true;
}

// ==================================================
// 5. REVENUS ET DÉPENSES DU MOIS
// ==================================================
try {
    $requete = $pdo->prepare(
        'SELECT
            t.transaction_type,
            COALESCE(SUM(t.amount), 0) AS total,
            COUNT(*) AS nombre
         FROM transactions t
         INNER JOIN accounts a
            ON a.id = t.account_id
           AND a.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND a.currency = "MGA"
           AND t.transaction_type IN ("income", "expense")
           AND t.transaction_date >= :debut
           AND t.transaction_date < :fin
         GROUP BY t.transaction_type'
    );

    $requete->execute([
        'user_id' => $userId,
        'debut' => $debutMois,
        'fin' => $debutMoisSuivant
    ]);

    foreach ($requete->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        if ($ligne['transaction_type'] === 'income') {
            $totalRevenus = (float) $ligne['total'];
        } elseif ($ligne['transaction_type'] === 'expense') {
            $totalDepenses = (float) $ligne['total'];
        }

        $nombreTransactionsMois += (int) $ligne['nombre'];
    }

    $epargneNette = $totalRevenus - $totalDepenses;

} catch (PDOException $e) {
    error_log('Dashboard - erreur revenus/dépenses : ' . $e->getMessage());
    $erreurChargement = true;
}

// ==================================================
// 6. GRAPHIQUE DES SIX DERNIERS MOIS
// ==================================================
$moisFrancais = [
    1 => 'Janvier',
    2 => 'Février',
    3 => 'Mars',
    4 => 'Avril',
    5 => 'Mai',
    6 => 'Juin',
    7 => 'Juillet',
    8 => 'Août',
    9 => 'Septembre',
    10 => 'Octobre',
    11 => 'Novembre',
    12 => 'Décembre'
];

$indexMois = [];
$debutGraphique = date(
    'Y-m-01',
    strtotime('-5 months', strtotime($debutMois))
);

for ($i = 0; $i < 6; $i++) {
    $dateMois = date(
        'Y-m',
        strtotime("+$i months", strtotime($debutGraphique))
    );

    $numeroMois = (int) date('n', strtotime($dateMois));

    $indexMois[$dateMois] = [
        'mois' => $moisFrancais[$numeroMois],
        'revenus' => 0,
        'depenses' => 0
    ];
}

try {
    $requete = $pdo->prepare(
        'SELECT
            DATE_FORMAT(t.transaction_date, "%Y-%m") AS mois,
            t.transaction_type,
            SUM(t.amount) AS total
         FROM transactions t
         INNER JOIN accounts a
            ON a.id = t.account_id
           AND a.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND a.currency = "MGA"
           AND t.transaction_type IN ("income", "expense")
           AND t.transaction_date >= :debut
           AND t.transaction_date < :fin
         GROUP BY DATE_FORMAT(t.transaction_date, "%Y-%m"),
                  t.transaction_type
         ORDER BY mois ASC'
    );

    $requete->execute([
        'user_id' => $userId,
        'debut' => $debutGraphique,
        'fin' => $debutMoisSuivant
    ]);

    foreach ($requete->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        if (!isset($indexMois[$ligne['mois']])) {
            continue;
        }

        if ($ligne['transaction_type'] === 'income') {
            $indexMois[$ligne['mois']]['revenus'] = (float) $ligne['total'];
        } elseif ($ligne['transaction_type'] === 'expense') {
            $indexMois[$ligne['mois']]['depenses'] = (float) $ligne['total'];
        }
    }

    $donneesGraphique = array_values($indexMois);

} catch (PDOException $e) {
    error_log('Dashboard - erreur graphique : ' . $e->getMessage());
    $erreurChargement = true;
}

// Échelle du graphique.
$maximumGraphique = 0;

foreach ($donneesGraphique as $mois) {
    $maximumGraphique = max(
        $maximumGraphique,
        $mois['revenus'],
        $mois['depenses']
    );
}

$maximumGraphique = max($maximumGraphique, 1);

// ==================================================
// 7. DERNIÈRES TRANSACTIONS
// ==================================================
try {
    $requete = $pdo->prepare(
        'SELECT
            t.id,
            t.title,
            t.transaction_type,
            t.amount,
            t.transaction_date,
            c.name AS categorie,
            a.name AS compte,
            a.currency AS devise
         FROM transactions t
         INNER JOIN accounts a
            ON a.id = t.account_id
           AND a.user_id = t.user_id
         LEFT JOIN categories c
            ON c.id = t.category_id
           AND c.user_id = t.user_id
         WHERE t.user_id = :user_id
           AND t.transaction_type IN ("income", "expense")
         ORDER BY t.transaction_date DESC, t.id DESC
         LIMIT 5'
    );

    $requete->execute(['user_id' => $userId]);

    $transactionsRecentes = $requete->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Dashboard - erreur transactions récentes : ' . $e->getMessage());
    $erreurChargement = true;
}

// ==================================================
// 8. BUDGETS EN COURS
// ==================================================
try {
    $requete = $pdo->prepare(
        'SELECT
            b.id,
            b.name,
            b.amount,
            b.start_date,
            b.end_date,
            c.name AS categorie,
            COALESCE((
                SELECT SUM(t.amount)
                FROM transactions t
                INNER JOIN accounts a
                    ON a.id = t.account_id
                   AND a.user_id = t.user_id
                WHERE t.user_id = b.user_id
                  AND t.transaction_type = "expense"
                  AND a.currency = "MGA"
                  AND t.transaction_date >= b.start_date
                  AND t.transaction_date < DATE_ADD(
                      LEAST(b.end_date, CURDATE()),
                      INTERVAL 1 DAY
                  )
                  AND (
                      b.category_id IS NULL
                      OR t.category_id = b.category_id
                  )
            ), 0) AS depense
         FROM budgets b
         LEFT JOIN categories c
            ON c.id = b.category_id
           AND c.user_id = b.user_id
         WHERE b.user_id = :user_id
           AND b.start_date <= CURDATE()
           AND b.end_date >= CURDATE()
         ORDER BY b.end_date ASC
         LIMIT 5'
    );

    $requete->execute(['user_id' => $userId]);
    $budgets = $requete->fetchAll(PDO::FETCH_ASSOC);

    foreach ($budgets as &$budget) {
        $montantBudget = (float) $budget['amount'];
        $depenseBudget = (float) $budget['depense'];

        $budget['pourcentage'] = $montantBudget > 0
            ? min(100, ($depenseBudget / $montantBudget) * 100)
            : 0;

        $budget['depasse'] = $montantBudget > 0
            && $depenseBudget > $montantBudget;
    }

    unset($budget);

} catch (PDOException $e) {
    error_log('Dashboard - erreur budgets : ' . $e->getMessage());
    $erreurChargement = true;
}

// ==================================================
// 9. OBJECTIFS D'ÉPARGNE
// ==================================================
try {
    $requete = $pdo->prepare(
        'SELECT id, name, target_amount, current_amount, target_date
         FROM objectifs
         WHERE user_id = :user_id
           AND status = "active"
         ORDER BY target_date ASC
         LIMIT 4'
    );

    $requete->execute(['user_id' => $userId]);
    $objectifs = $requete->fetchAll(PDO::FETCH_ASSOC);

    foreach ($objectifs as &$objectif) {
        $cible = (float) $objectif['target_amount'];
        $actuel = (float) $objectif['current_amount'];

        $objectif['pourcentage'] = $cible > 0
            ? min(100, max(0, ($actuel / $cible) * 100))
            : 0;
    }

    unset($objectif);

} catch (PDOException $e) {
    error_log('Dashboard - erreur objectifs : ' . $e->getMessage());
    $erreurChargement = true;
}

// ==================================================
// 10. NOTIFICATIONS NON LUES
// ==================================================
try {
    $requete = $pdo->prepare(
        'SELECT id, title, message, notification_type, created_at
         FROM notifications
         WHERE user_id = :user_id
           AND is_read = 0
         ORDER BY created_at DESC
         LIMIT 5'
    );

    $requete->execute(['user_id' => $userId]);
    $notifications = $requete->fetchAll(PDO::FETCH_ASSOC);

    $requete = $pdo->prepare(
        'SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
           AND is_read = 0'
    );

    $requete->execute(['user_id' => $userId]);
    $nombreNotificationsNonLues = (int) $requete->fetchColumn();

} catch (PDOException $e) {
    error_log('Dashboard - erreur notifications : ' . $e->getMessage());
    $erreurChargement = true;
}

// Mois affiché dans l'en-tête du graphique.
$moisActuel = $moisFrancais[(int) date('n')] . ' ' . date('Y');
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tableau de bord | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/dashboard.css">
        <link rel="stylesheet" href="../assets/css/theme.css">

    <style>
        .dashboard-chart {
            display: flex;
            align-items: stretch;
            gap: 12px;
            min-height: 230px;
            padding: 20px 0 0;
        }

        .chart-month {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .chart-bars {
            width: 100%;
            flex: 1;
            min-height: 170px;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            gap: 5px;
            border-bottom: 1px solid #dee2e6;
            padding: 0 3px;
        }

        .chart-bar {
            width: min(35%, 22px);
            min-height: 2px;
            border-radius: 5px 5px 0 0;
            transition: opacity .2s ease;
        }

        .chart-bar:hover {
            opacity: .7;
        }

        .chart-income {
            background: #198754;
        }

        .chart-expense {
            background: #dc3545;
        }

        .chart-month-label {
            margin-top: 10px;
            font-size: 12px;
            color: #6c757d;
            text-align: center;
        }

        .chart-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            font-size: 13px;
            color: #6c757d;
            margin-top: 15px;
        }

        .legend-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 3px;
            margin-right: 6px;
        }

        .dashboard-progress {
            height: 8px;
            background: #e9ecef;
            border-radius: 20px;
            overflow: hidden;
        }

        .dashboard-progress-bar {
            height: 100%;
            border-radius: 20px;
        }

        .dashboard-item {
            padding: 14px 0;
            border-bottom: 1px solid #edf0f2;
        }

        .dashboard-item:last-child {
            border-bottom: 0;
        }

        .dashboard-empty {
            padding: 24px 12px;
            text-align: center;
            color: #6c757d;
        }

        .dashboard-empty i {
            display: block;
            font-size: 28px;
            margin-bottom: 10px;
            opacity: .65;
        }

        .dashboard-amount-income {
            color: #198754;
            font-weight: 600;
            white-space: nowrap;
        }

        .dashboard-amount-expense {
            color: #dc3545;
            font-weight: 600;
            white-space: nowrap;
        }

        .dashboard-status {
            font-size: 12px;
            color: #6c757d;
        }

        .dashboard-small-link {
            color: #198754;
            text-decoration: none;
            font-size: 13px;
        }

        .dashboard-small-link:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body>

    <?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

    <main class="dashboard-main">


        <!-- EN-TÊTE -->
        <header class="dashboard-header">
            <div>
                <h1 class="dashboard-title">Tableau de bord</h1>
                <p class="dashboard-subtitle">
                    Retrouvez une vue d'ensemble de vos finances personnelles.
                </p>
            </div>

            <div class="dashboard-date">
                <i class="far fa-calendar-alt me-2"></i>
                <?= dash_h($dateAujourdhui) ?>
            </div>
        </header>

        <!-- BIENVENUE -->
        <section class="welcome-card">
            <div>
                <h2>
                    Bonjour,
                    <?= dash_h($prenom) ?>
                </h2>

                <p>
                    Bienvenue sur votre espace BudgetApp.
                    Suivez vos revenus, vos dépenses et vos objectifs
                    pour garder le contrôle de votre argent.
                </p>
            </div>

            <div class="welcome-icon">
                <i class="fas fa-wallet"></i>
            </div>
        </section>

        <!-- RÉSUMÉ FINANCIER -->
        <section class="mb-4">
            <div class="section-heading">
                <div>
                    <h3>Résumé financier</h3>
                    <p class="section-description">
                        Votre situation financière du mois.
                    </p>
                </div>
            </div>

            <div class="row g-3">

                <div class="col-12 col-sm-6 col-xl-3">
                    <article class="financial-card">
                        <div class="financial-card-top">
                            <span class="financial-label">Solde total</span>
                            <div class="financial-icon icon-balance">
                                <i class="fas fa-wallet"></i>
                            </div>
                        </div>

                        <h2 class="financial-amount">
                            <?= dash_h(dash_montant($soldeTotal, $devise)) ?>
                        </h2>

                        <p class="financial-note">
                            <?= $nombreComptes ?>
                            compte<?= $nombreComptes > 1 ? 's' : '' ?> actif<?= $nombreComptes > 1 ? 's' : '' ?> en MGA
                        </p>
                    </article>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <article class="financial-card">
                        <div class="financial-card-top">
                            <span class="financial-label">Revenus du mois</span>
                            <div class="financial-icon icon-income">
                                <i class="fas fa-arrow-down"></i>
                            </div>
                        </div>

                        <h2 class="financial-amount">
                            <?= dash_h(dash_montant($totalRevenus, $devise)) ?>
                        </h2>

                        <p class="financial-note">Argent reçu ce mois-ci</p>
                    </article>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <article class="financial-card">
                        <div class="financial-card-top">
                            <span class="financial-label">Dépenses du mois</span>
                            <div class="financial-icon icon-expense">
                                <i class="fas fa-arrow-up"></i>
                            </div>
                        </div>

                        <h2 class="financial-amount">
                            <?= dash_h(dash_montant($totalDepenses, $devise)) ?>
                        </h2>

                        <p class="financial-note">Argent dépensé ce mois-ci</p>
                    </article>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <article class="financial-card">
                        <div class="financial-card-top">
                            <span class="financial-label">Épargne nette</span>
                            <div class="financial-icon icon-savings">
                                <i class="fas fa-piggy-bank"></i>
                            </div>
                        </div>

                        <h2 class="financial-amount">
                            <?= dash_h(dash_montant($epargneNette, $devise)) ?>
                        </h2>

                        <p class="financial-note">Revenus moins dépenses du mois</p>
                    </article>
                </div>

            </div>
        </section>

        <!-- ACTIONS RAPIDES -->
        <section class="mb-4">
            <div class="section-heading">
                <div>
                    <h3>Actions rapides</h3>
                    <p class="section-description">
                        Accédez rapidement aux fonctionnalités principales.
                    </p>
                </div>
            </div>

            <div class="row g-3">

                <div class="col-12 col-md-4">
                    <a href="transactions.php?type=depense"
                       class="quick-action">
                        <div class="quick-action-icon">
                            <i class="fas fa-minus"></i>
                        </div>
                        <div>
                            <span class="quick-action-title">Ajouter une dépense</span>
                            <span class="quick-action-description">
                                Enregistrer un achat ou un paiement
                            </span>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-md-4">
                    <a href="transactions.php?type=revenu"
                       class="quick-action">
                        <div class="quick-action-icon">
                            <i class="fas fa-plus"></i>
                        </div>
                        <div>
                            <span class="quick-action-title">Ajouter un revenu</span>
                            <span class="quick-action-description">
                                Enregistrer une entrée d'argent
                            </span>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-md-4">
                    <a href="budgets.php" class="quick-action">
                        <div class="quick-action-icon">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <div>
                            <span class="quick-action-title">Gérer mes budgets</span>
                            <span class="quick-action-description">
                                Consulter vos limites de dépenses
                            </span>
                        </div>
                    </a>
                </div>

            </div>
        </section>

        <!-- GRAPHIQUE ET BUDGETS -->
        <section class="mb-4">
            <div class="row g-3">

                <!-- GRAPHIQUE -->
                <div class="col-12 col-xl-7">
                    <div class="dashboard-panel">

                        <div class="section-heading">
                            <div>
                                <h3>Revenus et dépenses</h3>
                                <p class="section-description">
                                    Évolution des six derniers mois.
                                </p>
                            </div>
                            <span class="badge bg-light text-secondary">
                                <?= dash_h($moisActuel) ?>
                            </span>
                        </div>

                        <?php if (empty($donneesGraphique)): ?>
                            <div class="dashboard-empty">
                                <i class="fas fa-chart-bar"></i>
                                Aucune donnée graphique disponible.
                            </div>
                        <?php else: ?>

                            <div class="dashboard-chart">
                                <?php foreach ($donneesGraphique as $mois): ?>
                                    <?php
                                    $hauteurRevenu = $maximumGraphique > 0
                                        ? ($mois['revenus'] / $maximumGraphique) * 100
                                        : 0;

                                    $hauteurDepense = $maximumGraphique > 0
                                        ? ($mois['depenses'] / $maximumGraphique) * 100
                                        : 0;
                                    ?>

                                    <div class="chart-month">
                                        <div class="chart-bars">
                                            <div
                                                class="chart-bar chart-income"
                                                style="height: <?= $hauteurRevenu ?>%;"
                                                title="Revenus : <?= dash_h(dash_montant($mois['revenus'])) ?>">
                                            </div>

                                            <div
                                                class="chart-bar chart-expense"
                                                style="height: <?= $hauteurDepense ?>%;"
                                                title="Dépenses : <?= dash_h(dash_montant($mois['depenses'])) ?>">
                                            </div>
                                        </div>

                                        <span class="chart-month-label">
                                            <?= dash_h(substr($mois['mois'], 0, 3)) ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="chart-legend">
                                <span>
                                    <span class="legend-dot chart-income"></span>
                                    Revenus
                                </span>
                                <span>
                                    <span class="legend-dot chart-expense"></span>
                                    Dépenses
                                </span>
                            </div>

                        <?php endif; ?>

                    </div>
                </div>

                <!-- BUDGETS -->
                <div class="col-12 col-xl-5">
                    <div class="dashboard-panel">

                        <div class="section-heading">
                            <div>
                                <h3>Mes budgets</h3>
                                <p class="section-description">
                                    Suivez vos limites de dépenses.
                                </p>
                            </div>

                            <a href="budgets.php" class="dashboard-small-link">
                                Voir tout
                            </a>
                        </div>

                        <?php if (empty($budgets)): ?>
                            <div class="dashboard-empty">
                                <i class="fas fa-chart-pie"></i>
                                <p class="mb-2">Aucun budget en cours.</p>
                                <a href="budgets.php" class="dashboard-small-link">
                                    Créer un budget
                                </a>
                            </div>
                        <?php else: ?>

                            <?php foreach ($budgets as $budget): ?>
                                <?php
                                $pourcentage = (float) $budget['pourcentage'];
                                $couleurProgression = $budget['depasse']
                                    ? '#dc3545'
                                    : ($pourcentage >= 80 ? '#ffc107' : '#198754');
                                ?>

                                <div class="dashboard-item">
                                    <div class="d-flex justify-content-between gap-2 mb-2">
                                        <div>
                                            <strong>
                                                <?= dash_h($budget['name']) ?>
                                            </strong>
                                            <div class="dashboard-status">
                                                <?= dash_h($budget['categorie'] ?? 'Toutes catégories') ?>
                                            </div>
                                        </div>

                                        <div class="text-end">
                                            <strong>
                                                <?= dash_h(dash_montant($budget['depense'])) ?>
                                            </strong>
                                            <div class="dashboard-status">
                                                sur <?= dash_h(dash_montant($budget['amount'])) ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="dashboard-progress">
                                        <div class="dashboard-progress-bar"
                                             style="width: <?= $pourcentage ?>%; background: <?= $couleurProgression ?>;">
                                        </div>
                                    </div>

                                    <div class="dashboard-status mt-1">
                                        <?= number_format($pourcentage, 0, ',', ' ') ?> % utilisé
                                        <?php if ($budget['depasse']): ?>
                                            — Budget dépassé
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>
                </div>

            </div>
        </section>

        <!-- TRANSACTIONS RÉCENTES -->
        <section class="mb-4">
            <div class="dashboard-panel">

                <div class="section-heading">
                    <div>
                        <h3>Transactions récentes</h3>
                        <p class="section-description">
                            Consultez vos dernières opérations.
                        </p>
                    </div>

                    <a href="transactions.php" class="dashboard-small-link">
                        Voir tout
                    </a>
                </div>

                <div class="table-responsive">
                    <table class="table transaction-table">
                        <thead>
                            <tr>
                                <th>Transaction</th>
                                <th>Catégorie</th>
                                <th>Date</th>
                                <th>Type</th>
                                <th class="text-end">Montant</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (empty($transactionsRecentes)): ?>
                            <tr>
                                <td colspan="5">
                                    <div class="dashboard-empty">
                                        <i class="fas fa-receipt"></i>
                                        Aucune transaction à afficher.
                                        <div class="mt-2">
                                            <a href="transactions.php?type=depense"
                                               class="dashboard-small-link">
                                                Ajouter une transaction
                                            </a>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>

                            <?php foreach ($transactionsRecentes as $transaction): ?>
                                <?php
                                $estRevenu = $transaction['transaction_type'] === 'income';
                                ?>

                                <tr>
                                    <td>
                                        <strong><?= dash_h($transaction['title']) ?></strong>
                                    </td>

                                    <td>
                                        <?= dash_h($transaction['categorie'] ?? 'Sans catégorie') ?>
                                    </td>

                                    <td>
                                        <?= dash_h(dash_date($transaction['transaction_date'])) ?>
                                    </td>

                                    <td>
                                        <?php if ($estRevenu): ?>
                                            <span class="badge-income">Revenu</span>
                                        <?php else: ?>
                                            <span class="badge-expense">Dépense</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-end">
                                        <span class="<?= $estRevenu ? 'dashboard-amount-income' : 'dashboard-amount-expense' ?>">
                                            <?= $estRevenu ? '+' : '-' ?>
                                            <?= dash_h(dash_montant($transaction['amount'], $transaction['devise'] ?: 'Ar')) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </section>

        <!-- OBJECTIFS ET ALERTES -->
        <section class="mb-4">
            <div class="row g-3">

                <!-- OBJECTIFS -->
                <div class="col-12 col-xl-6">
                    <div class="dashboard-panel">

                        <div class="section-heading">
                            <div>
                                <h3>Objectifs d'épargne</h3>
                                <p class="section-description">
                                    Suivez votre progression.
                                </p>
                            </div>

                            <a href="objectifs.php" class="dashboard-small-link">
                                Voir tout
                            </a>
                        </div>

                        <?php if (empty($objectifs)): ?>
                            <div class="dashboard-empty">
                                <i class="fas fa-bullseye"></i>
                                <p class="mb-2">Aucun objectif actif.</p>
                                <a href="objectifs.php" class="dashboard-small-link">
                                    Créer un objectif
                                </a>
                            </div>
                        <?php else: ?>

                            <?php foreach ($objectifs as $objectif): ?>
                                <div class="dashboard-item">
                                    <div class="d-flex justify-content-between gap-2 mb-2">
                                        <strong><?= dash_h($objectif['name']) ?></strong>

                                        <span class="dashboard-status">
                                            <?= number_format($objectif['pourcentage'], 0, ',', ' ') ?> %
                                        </span>
                                    </div>

                                    <div class="dashboard-progress">
                                        <div class="dashboard-progress-bar"
                                             style="width: <?= $objectif['pourcentage'] ?>%; background: #198754;">
                                        </div>
                                    </div>

                                    <div class="d-flex justify-content-between gap-2 mt-2">
                                        <span class="dashboard-status">
                                            <?= dash_h(dash_montant($objectif['current_amount'])) ?>
                                            économisés
                                        </span>

                                        <span class="dashboard-status">
                                            Objectif :
                                            <?= dash_h(dash_montant($objectif['target_amount'])) ?>
                                        </span>
                                    </div>

                                    <?php if (!empty($objectif['target_date'])): ?>
                                        <div class="dashboard-status mt-1">
                                            Échéance : <?= dash_h(dash_date($objectif['target_date'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>
                </div>

                <!-- ALERTES -->
                <div class="col-12 col-xl-6">
                    <div class="dashboard-panel">

                        <div class="section-heading">
                            <div>
                                <h3>Alertes et rappels</h3>
                                <p class="section-description">
                                    Vos notifications non lues.
                                </p>
                            </div>

                            <span class="badge bg-light text-secondary">
                                <?= $nombreNotificationsNonLues ?>
                            </span>
                        </div>

                        <?php if (empty($notifications)): ?>
                            <div class="dashboard-empty">
                                <i class="fas fa-bell"></i>
                                <p>Aucune notification non lue.</p>
                            </div>
                        <?php else: ?>

                            <?php foreach ($notifications as $notification): ?>
                                <?php
                                $classesNotification = [
                                    'info' => 'text-primary',
                                    'success' => 'text-success',
                                    'warning' => 'text-warning',
                                    'danger' => 'text-danger'
                                ];

                                $classeNotification = $classesNotification[
                                    $notification['notification_type']
                                ] ?? 'text-secondary';
                                ?>

                                <div class="dashboard-item">
                                    <div class="d-flex align-items-start gap-3">
                                        <i class="fas fa-circle <?= dash_h($classeNotification) ?> mt-2"
                                           style="font-size: 9px;"></i>

                                        <div class="flex-grow-1">
                                            <strong><?= dash_h($notification['title']) ?></strong>

                                            <p class="small text-secondary mb-1">
                                                <?= dash_h($notification['message']) ?>
                                            </p>

                                            <span class="dashboard-status">
                                                <?= dash_h(dash_date($notification['created_at'])) ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>
                </div>

            </div>
        </section>

        <!-- PIED DE PAGE -->
        <footer class="text-center py-3">
            <p class="small text-secondary mb-0">
                BudgetApp &copy; <?= date('Y') ?> — Gestion de budget personnel
            </p>
        </footer>

    </main>

    <script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
