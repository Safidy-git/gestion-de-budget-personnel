
<?php
session_start();

/* =========================================================
1. AUTHENTIFICATION ET CONFIGURATION
========================================================= */

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
require_once __DIR__ . '/../includes/theme-init.php';

require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$pageActive = 'rapports';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

/* =========================================================
   2. FONCTIONS UTILITAIRES
========================================================= */

function montantAr($montant)
{
    return number_format((float) $montant, 0, ',', ' ') . ' Ar';
}

function echapper($valeur)
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

function nomMoisFrancais($date)
{
    $mois = [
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

    $numero = (int) date('n', strtotime($date));
    $annee = date('Y', strtotime($date));

    return $mois[$numero] . ' ' . $annee;
}

function tauxEpargne($revenus, $depenses)
{
    if ((float) $revenus <= 0) {
        return 0;
    }

    return round(
        (($revenus - $depenses) / $revenus) * 100,
        1
    );
}

/* =========================================================
   3. FILTRE DE PÉRIODE
========================================================= */

$periodesAutorisees = [3, 6, 12];

$periode = isset($_GET['periode'])
    ? (int) $_GET['periode']
    : 6;

if (!in_array($periode, $periodesAutorisees, true)) {
    $periode = 6;
}

/*
 * Le mois courant est inclus.
 * Exemple : pour 6 mois, on récupère le mois courant
 * et les 5 mois précédents.
 */

$debutMois = new DateTimeImmutable('first day of this month 00:00:00');

$dateDebut = $debutMois
    ->modify('-' . ($periode - 1) . ' months')
    ->format('Y-m-d H:i:s');

$dateFin = $debutMois
    ->modify('+1 month')
    ->format('Y-m-d H:i:s');

/* =========================================================
   4. INITIALISATION DES VARIABLES
========================================================= */

$mois = [];
$revenus = [];
$depenses = [];
$soldesMensuels = [];
$tauxMensuels = [];

$totalRevenus = 0;
$totalDepenses = 0;
$solde = 0;
$epargneMoyenne = 0;

$dernierRevenu = 0;
$derniereDepense = 0;
$dernierSolde = 0;

$categories = [];
$totalDepensesCategories = 0;

try {

    /* =====================================================
       5. REVENUS ET DÉPENSES PAR MOIS
    ===================================================== */

    $sqlMensuel = "
        SELECT
            YEAR(transaction_date) AS annee,
            MONTH(transaction_date) AS numero_mois,

            SUM(
                CASE
                    WHEN transaction_type = 'income'
                    THEN amount
                    ELSE 0
                END
            ) AS total_revenus,

            SUM(
                CASE
                    WHEN transaction_type = 'expense'
                    THEN amount
                    ELSE 0
                END
            ) AS total_depenses

        FROM transactions

        WHERE user_id = :user_id
          AND transaction_date >= :date_debut
          AND transaction_date < :date_fin
          AND transaction_type IN ('income', 'expense')

        GROUP BY
            YEAR(transaction_date),
            MONTH(transaction_date)

        ORDER BY
            YEAR(transaction_date),
            MONTH(transaction_date)
    ";

    $stmtMensuel = $pdo->prepare($sqlMensuel);

    $stmtMensuel->execute([
        ':user_id' => $userId,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin
    ]);

    $resultatsMensuels = $stmtMensuel->fetchAll(PDO::FETCH_ASSOC);

    /*
     * On indexe les résultats par année et mois
     * pour conserver les mois sans transactions.
     */

    $donneesMensuelles = [];

    foreach ($resultatsMensuels as $ligne) {
        $cle = sprintf(
            '%04d-%02d',
            $ligne['annee'],
            $ligne['numero_mois']
        );

        $donneesMensuelles[$cle] = [
            'revenus' => (float) $ligne['total_revenus'],
            'depenses' => (float) $ligne['total_depenses']
        ];
    }

    /* =====================================================
       6. CONSTRUCTION DE L'HISTORIQUE MENSUEL
    ===================================================== */

    for ($i = 0; $i < $periode; $i++) {

        $dateMois = $debutMois
            ->modify('-' . ($periode - 1 - $i) . ' months');

        $cle = $dateMois->format('Y-m');

        $nom = nomMoisFrancais($dateMois->format('Y-m-d'));

        $revenuMois = $donneesMensuelles[$cle]['revenus'] ?? 0;
        $depenseMois = $donneesMensuelles[$cle]['depenses'] ?? 0;

        $soldeMois = $revenuMois - $depenseMois;

        $mois[] = $nom;
        $revenus[] = $revenuMois;
        $depenses[] = $depenseMois;
        $soldesMensuels[] = $soldeMois;

        $tauxMensuels[] = tauxEpargne(
            $revenuMois,
            $depenseMois
        );

        $totalRevenus += $revenuMois;
        $totalDepenses += $depenseMois;
    }

    $solde = $totalRevenus - $totalDepenses;

    $tauxGlobal = tauxEpargne(
        $totalRevenus,
        $totalDepenses
    );

    $epargneMoyenne = $periode > 0
        ? round(array_sum($tauxMensuels) / $periode, 1)
        : 0;

    $dernierIndex = count($mois) - 1;

    if ($dernierIndex >= 0) {
        $dernierRevenu = $revenus[$dernierIndex];
        $derniereDepense = $depenses[$dernierIndex];
        $dernierSolde = $soldesMensuels[$dernierIndex];
        $nomDernierMois = $mois[$dernierIndex];
    } else {
        $nomDernierMois = '';
    }

    /* =====================================================
       7. RÉPARTITION DES DÉPENSES PAR CATÉGORIE
    ===================================================== */

    /*
     * LEFT JOIN permet de conserver les dépenses
     * même si aucune catégorie ne leur est associée.
     */

    $sqlCategories = "
        SELECT
            COALESCE(c.name, 'Sans catégorie') AS nom_categorie,
            SUM(t.amount) AS total

        FROM transactions t

        LEFT JOIN categories c
            ON c.id = t.category_id
            AND c.user_id = t.user_id

        WHERE t.user_id = :user_id
          AND t.transaction_type = 'expense'
          AND t.transaction_date >= :date_debut
          AND t.transaction_date < :date_fin

        GROUP BY
            c.id,
            c.name

        ORDER BY total DESC
    ";

    $stmtCategories = $pdo->prepare($sqlCategories);

    $stmtCategories->execute([
        ':user_id' => $userId,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin
    ]);

    $resultatsCategories = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);

    foreach ($resultatsCategories as $ligne) {
        $nomCategorie = $ligne['nom_categorie'];

        $montantCategorie = (float) $ligne['total'];

        $categories[$nomCategorie] = $montantCategorie;

        $totalDepensesCategories += $montantCategorie;
    }

    /* =====================================================
       8. EXPORT CSV
    ===================================================== */

    if (
        isset($_GET['export'])
        && $_GET['export'] === 'csv'
    ) {
        $nomFichier = 'rapport-budget-' . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');

        header(
            'Content-Disposition: attachment; filename="' .
            $nomFichier .
            '"'
        );

        header('Pragma: no-cache');
        header('Expires: 0');

        $fichier = fopen('php://output', 'w');

        // BOM UTF-8 pour Excel.
        fwrite($fichier, "\xEF\xBB\xBF");

        fputcsv(
            $fichier,
            [
                'Mois',
                'Revenus (Ar)',
                'Dépenses (Ar)',
                'Solde (Ar)',
                'Taux d’épargne (%)'
            ],
            ';'
        );

        foreach ($mois as $index => $nomMois) {
            fputcsv(
                $fichier,
                [
                    $nomMois,
                    $revenus[$index],
                    $depenses[$index],
                    $soldesMensuels[$index],
                    $tauxMensuels[$index]
                ],
                ';'
            );
        }

        fputcsv($fichier, [], ';');

        fputcsv(
            $fichier,
            [
                'TOTAL DE LA PÉRIODE',
                $totalRevenus,
                $totalDepenses,
                $solde,
                $tauxGlobal
            ],
            ';'
        );

        fputcsv($fichier, [], ';');

        fputcsv(
            $fichier,
            ['Catégorie', 'Dépenses (Ar)', 'Part (%)'],
            ';'
        );

        foreach ($categories as $nom => $montant) {
            $part = $totalDepensesCategories > 0
                ? round(
                    ($montant / $totalDepensesCategories) * 100,
                    1
                )
                : 0;

            fputcsv(
                $fichier,
                [$nom, $montant, $part],
                ';'
            );
        }

        fclose($fichier);
        exit;
    }

} catch (PDOException $e) {

    error_log(
        'Erreur rapports BudgetApp : ' . $e->getMessage()
    );

    http_response_code(500);

    exit(
        'Une erreur est survenue lors du chargement des rapports. ' .
        'Vérifie la structure de la base de données et les journaux PHP.'
    );
}

/* =========================================================
   9. DONNÉES POUR LES GRAPHIQUES
========================================================= */

$jsonOptions = JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
    | JSON_HEX_AMP;

$jsonMois = json_encode($mois, $jsonOptions);
$jsonRevenus = json_encode($revenus, $jsonOptions);
$jsonDepenses = json_encode($depenses, $jsonOptions);

$jsonCategories = json_encode(
    array_keys($categories),
    $jsonOptions
);

$jsonMontantsCategories = json_encode(
    array_values($categories),
    $jsonOptions
);

?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Rapports et statistiques | BudgetApp</title>

    <link
        rel="stylesheet"
        href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css"
    >

    <link
        rel="stylesheet"
        href="../assets/fontawesome/css/all.min.css"
    >

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/rapports.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="main-content">

    <!-- En-tête -->
    <div class="page-header">

        <div>
            <span class="page-eyebrow">ANALYSE FINANCIÈRE</span>

            <h1>Rapports et statistiques</h1>

            <p>
                Analyse tes revenus, tes dépenses et l'évolution
                de ton budget à partir de tes transactions.
            </p>
        </div>

        <a
            href="?periode=<?= $periode ?>&export=csv"
            class="btn btn-export"
        >
            <i class="fas fa-file-csv me-2"></i>
            Exporter en CSV
        </a>

    </div>

    <!-- Filtres -->
    <section class="filter-panel">

        <form method="GET" action="rapports.php">

            <label for="periode" class="form-label">
                Période d'analyse
            </label>

            <select
                id="periode"
                name="periode"
                class="form-select"
                onchange="this.form.submit()"
            >
                <option
                    value="3"
                    <?= $periode === 3 ? 'selected' : '' ?>
                >
                    3 derniers mois
                </option>

                <option
                    value="6"
                    <?= $periode === 6 ? 'selected' : '' ?>
                >
                    6 derniers mois
                </option>

                <option
                    value="12"
                    <?= $periode === 12 ? 'selected' : '' ?>
                >
                    12 derniers mois
                </option>
            </select>

        </form>

        <div class="filter-note">
            <i class="fas fa-info-circle me-2"></i>

            Les statistiques sont calculées à partir de tes transactions.
        </div>

    </section>

    <!-- Cartes statistiques -->
    <section class="stats-grid">

        <article class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    Revenus cumulés
                </span>

                <span class="stat-icon income-icon">
                    <i class="fas fa-arrow-down"></i>
                </span>

            </div>

            <h2><?= montantAr($totalRevenus) ?></h2>

            <p class="stat-description">
                Sur <?= $periode ?> derniers mois
            </p>

        </article>

        <article class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    Dépenses cumulées
                </span>

                <span class="stat-icon expense-icon">
                    <i class="fas fa-arrow-up"></i>
                </span>

            </div>

            <h2><?= montantAr($totalDepenses) ?></h2>

            <p class="stat-description">
                Sur <?= $periode ?> derniers mois
            </p>

        </article>

        <article class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    Solde cumulé
                </span>

                <span class="stat-icon balance-icon">
                    <i class="fas fa-wallet"></i>
                </span>

            </div>

            <h2 class="<?= $solde >= 0 ? 'positive' : 'negative' ?>">
                <?= montantAr($solde) ?>
            </h2>

            <p class="stat-description">
                Revenus moins dépenses
            </p>

        </article>

        <article class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    Taux d'épargne
                </span>

                <span class="stat-icon savings-icon">
                    <i class="fas fa-piggy-bank"></i>
                </span>

            </div>

            <h2><?= $tauxGlobal ?> %</h2>

            <div class="progress savings-progress">

                <div
                    class="progress-bar"
                    role="progressbar"
                    style="width: <?= max(0, min(100, $tauxGlobal)) ?>%"
                    aria-valuenow="<?= $tauxGlobal ?>"
                    aria-valuemin="0"
                    aria-valuemax="100"
                ></div>

            </div>

            <p class="stat-description">
                Calculé sur la période sélectionnée
            </p>

        </article>

    </section>

    <!-- Graphique revenus et dépenses -->
    <section class="report-card">

        <div class="section-heading">

            <div>
                <h2>Évolution financière</h2>

                <p>
                    Comparaison des revenus et dépenses par mois
                </p>
            </div>

            <span class="period-badge">
                <?= $periode ?> derniers mois
            </span>

        </div>

        <div class="chart-container">

            <canvas id="evolutionChart"></canvas>

        </div>

    </section>

    <!-- Répartition et résumé -->
    <section class="reports-grid">

        <!-- Répartition des dépenses -->
        <article class="report-card">

            <div class="section-heading">

                <div>
                    <h2>Répartition des dépenses</h2>

                    <p>
                        Montants dépensés par catégorie
                    </p>
                </div>

            </div>

            <div class="chart-container doughnut-container">

                <canvas id="categoriesChart"></canvas>

            </div>

            <div class="category-list">

                <?php if (empty($categories)): ?>

                    <p class="text-muted text-center py-3">
                        Aucune dépense enregistrée sur cette période.
                    </p>

                <?php else: ?>

                    <?php foreach ($categories as $nom => $montant): ?>

                        <?php
                        $pourcentage = $totalDepensesCategories > 0
                            ? round(
                                ($montant / $totalDepensesCategories) * 100
                            )
                            : 0;
                        ?>

                        <div class="category-row">

                            <div>
                                <span class="category-dot"></span>

                                <span><?= echapper($nom) ?></span>
                            </div>

                            <div class="category-value">

                                <strong>
                                    <?= montantAr($montant) ?>
                                </strong>

                                <span><?= $pourcentage ?> %</span>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </article>

        <!-- Résumé du dernier mois affiché -->
        <article class="report-card monthly-card">

            <div class="section-heading">

                <div>
                    <h2>Résumé du mois</h2>

                    <p><?= echapper($nomDernierMois) ?></p>
                </div>

                <span class="monthly-icon">
                    <i class="fas fa-calendar-alt"></i>
                </span>

            </div>

            <div class="monthly-item">

                <div class="monthly-item-icon income-icon">
                    <i class="fas fa-plus"></i>
                </div>

                <div>
                    <span>Revenus</span>

                    <strong>
                        <?= montantAr($dernierRevenu) ?>
                    </strong>
                </div>

            </div>

            <div class="monthly-item">

                <div class="monthly-item-icon expense-icon">
                    <i class="fas fa-minus"></i>
                </div>

                <div>
                    <span>Dépenses</span>

                    <strong>
                        <?= montantAr($derniereDepense) ?>
                    </strong>
                </div>

            </div>

            <div class="monthly-balance">

                <span>Solde du mois</span>

                <strong
                    class="<?= $dernierSolde >= 0 ? 'positive' : 'negative' ?>"
                >
                    <?= montantAr($dernierSolde) ?>
                </strong>

            </div>

            <div class="advice-panel">

                <i class="fas fa-lightbulb"></i>

                <div>

                    <strong>Conseil budgétaire</strong>

                    <p>
                        <?php if ($dernierRevenu == 0 && $derniereDepense == 0): ?>

                            Aucune transaction enregistrée ce mois-ci.
                            Pense à enregistrer tes revenus et dépenses.

                        <?php elseif ($dernierSolde > 0): ?>

                            Tes revenus dépassent tes dépenses ce mois-ci.
                            Tu peux envisager de mettre une partie du solde
                            de côté.

                        <?php elseif ($dernierSolde < 0): ?>

                            Tes dépenses dépassent tes revenus ce mois-ci.
                            Examine les catégories de dépenses pour repérer
                            les économies possibles.

                        <?php else: ?>

                            Tes revenus et tes dépenses sont équilibrés
                            ce mois-ci.

                        <?php endif; ?>
                    </p>

                </div>

            </div>

        </article>

    </section>

    <!-- Historique mensuel -->
    <section class="report-card history-card">

        <div class="section-heading">

            <div>
                <h2>Historique mensuel</h2>

                <p>
                    Détail des revenus et dépenses sur la période choisie
                </p>
            </div>

        </div>

        <div class="table-responsive">

            <table class="table report-table">

                <thead>
                    <tr>
                        <th>Mois</th>
                        <th>Revenus</th>
                        <th>Dépenses</th>
                        <th>Solde</th>
                        <th>Taux d'épargne</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($mois)): ?>

                        <tr>
                            <td colspan="5" class="text-center py-4">
                                Aucune donnée disponible.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($mois as $index => $nomMois): ?>

                            <tr>

                                <td>
                                    <strong><?= echapper($nomMois) ?></strong>
                                </td>

                                <td class="positive">
                                    <?= montantAr($revenus[$index]) ?>
                                </td>

                                <td class="negative">
                                    <?= montantAr($depenses[$index]) ?>
                                </td>

                                <td
                                    class="<?= $soldesMensuels[$index] >= 0
                                        ? 'positive'
                                        : 'negative' ?>"
                                >
                                    <?= montantAr($soldesMensuels[$index]) ?>
                                </td>

                                <td>
                                    <span class="savings-badge">
                                        <?= $tauxMensuels[$index] ?> %
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

                <tfoot>
                    <tr>
                        <th>Total</th>

                        <th class="positive">
                            <?= montantAr($totalRevenus) ?>
                        </th>

                        <th class="negative">
                            <?= montantAr($totalDepenses) ?>
                        </th>

                        <th
                            class="<?= $solde >= 0 ? 'positive' : 'negative' ?>"
                        >
                            <?= montantAr($solde) ?>
                        </th>

                        <th>
                            <span class="savings-badge">
                                <?= $tauxGlobal ?> %
                            </span>
                        </th>
                    </tr>
                </tfoot>

            </table>

        </div>

    </section>

</main>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
/* =========================================================
   10. DONNÉES PHP TRANSMISES AUX GRAPHIQUES
========================================================= */

const mois = <?= $jsonMois ?: '[]' ?>;
const revenus = <?= $jsonRevenus ?: '[]' ?>;
const depenses = <?= $jsonDepenses ?: '[]' ?>;

const categories = <?= $jsonCategories ?: '[]' ?>;
const montantsCategories = <?= $jsonMontantsCategories ?: '[]' ?>;

const formatAr = montant =>
    new Intl.NumberFormat('fr-FR').format(montant) + ' Ar';

/* =========================================================
   11. GRAPHIQUE D'ÉVOLUTION FINANCIÈRE
========================================================= */

const canvasEvolution = document.getElementById('evolutionChart');

if (canvasEvolution) {

    new Chart(canvasEvolution.getContext('2d'), {

        type: 'bar',

        data: {
            labels: mois,

            datasets: [
                {
                    label: 'Revenus',
                    data: revenus,
                    backgroundColor: '#22c55e',
                    borderRadius: 6,
                    maxBarThickness: 34
                },
                {
                    label: 'Dépenses',
                    data: depenses,
                    backgroundColor: '#f97373',
                    borderRadius: 6,
                    maxBarThickness: 34
                }
            ]
        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            interaction: {
                mode: 'index',
                intersect: false
            },

            plugins: {

                legend: {
                    position: 'top',
                    align: 'end'
                },

                tooltip: {
                    callbacks: {
                        label: contexte =>
                            contexte.dataset.label + ' : ' +
                            formatAr(contexte.raw)
                    }
                }
            },

            scales: {

                y: {

                    beginAtZero: true,

                    ticks: {
                        callback: valeur =>
                            new Intl.NumberFormat('fr-FR', {
                                notation: 'compact'
                            }).format(valeur) + ' Ar'
                    },

                    grid: {
                        color: '#edf0f5'
                    }
                },

                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
}

/* =========================================================
   12. GRAPHIQUE DES CATÉGORIES
========================================================= */

const canvasCategories = document.getElementById('categoriesChart');

if (canvasCategories) {

    const couleursCategories = [
        '#6366f1',
        '#22c55e',
        '#f59e0b',
        '#ec4899',
        '#06b6d4',
        '#94a3b8',
        '#8b5cf6',
        '#ef4444',
        '#14b8a6',
        '#f97316'
    ];

    new Chart(canvasCategories, {

        type: 'doughnut',

        data: {

            labels: categories,

            datasets: [
                {
                    data: montantsCategories,

                    backgroundColor: categories.map(
                        (_, index) =>
                            couleursCategories[
                                index % couleursCategories.length
                            ]
                    ),

                    borderWidth: 0,
                    hoverOffset: 6
                }
            ]
        },

        options: {

            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',

            plugins: {

                legend: {
                    display: false
                },

                tooltip: {
                    callbacks: {
                        label: contexte =>
                            contexte.label + ' : ' +
                            formatAr(contexte.raw)
                    }
                }
            }
        }
    });
}
</script>

</body>
</html>
