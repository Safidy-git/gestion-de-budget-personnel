
<?php
require_once __DIR__ . '/../includes/theme-init.php';
// ==================================================
// 1. SESSION ET AUTHENTIFICATION
// ==================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/connexion.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$pageActive = 'depenses';
$userId = (int) $_SESSION['user_id'];
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

// ==================================================
// 2. FONCTIONS UTILITAIRES
// ==================================================
function depense_h($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

function depense_date_valide(string $date): bool
{
    $objetDate = DateTime::createFromFormat('!Y-m-d', $date);

    return $objetDate !== false
        && $objetDate->format('Y-m-d') === $date;
}

function depense_rediriger(): void
{
    header('Location: depenses.php');
    exit;
}

// ==================================================
// 3. TOKEN CSRF ET MESSAGES
// ==================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = $_SESSION['depenses_message'] ?? null;
unset($_SESSION['depenses_message']);

// ==================================================
// 4. TRAITEMENT DES FORMULAIRES
// ==================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // Vérifier le token de sécurité.
        $tokenRecu = $_POST['csrf_token'] ?? '';

        if (
            !is_string($tokenRecu)
            || !hash_equals($csrfToken, $tokenRecu)
        ) {
            throw new RuntimeException(
                'Le formulaire a expiré. Veuillez réessayer.'
            );
        }

        // ------------------------------------------
        // A. AJOUTER UNE DÉPENSE
        // ------------------------------------------
        if ($action === 'ajouter') {
            $montant = filter_var(
                $_POST['montant'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            $categorieId = filter_var(
                $_POST['categorie'] ?? null,
                FILTER_VALIDATE_INT
            );

            $compteId = filter_var(
                $_POST['compte'] ?? null,
                FILTER_VALIDATE_INT
            );

            $titre = trim($_POST['description'] ?? '');
            $note = trim($_POST['note'] ?? '');
            $date = $_POST['date'] ?? '';

            // Vérifier le montant.
            if ($montant === false || $montant <= 0) {
                throw new RuntimeException(
                    'Le montant doit être supérieur à zéro.'
                );
            }

            // Vérifier le compte et la catégorie.
            if (
                $categorieId === false || $categorieId <= 0
                || $compteId === false || $compteId <= 0
            ) {
                throw new RuntimeException(
                    'Veuillez choisir un compte et une catégorie.'
                );
            }

            // Vérifier la description.
            if ($titre === '' || mb_strlen($titre) > 150) {
                throw new RuntimeException(
                    'La description est obligatoire et limitée à 150 caractères.'
                );
            }

            if (mb_strlen($note) > 1000) {
                throw new RuntimeException(
                    'La note ne doit pas dépasser 1 000 caractères.'
                );
            }

            if (
                !is_string($date)
                || !depense_date_valide($date)
            ) {
                throw new RuntimeException(
                    'Veuillez saisir une date valide.'
                );
            }

            $pdo->beginTransaction();

            // Verrouiller le compte pendant la vérification du solde.
            $requeteCompte = $pdo->prepare(
                "SELECT id, name, currency, initial_balance
                 FROM accounts
                 WHERE id = :compte_id
                   AND user_id = :user_id
                   AND is_active = 1
                 FOR UPDATE"
            );

            $requeteCompte->execute([
                'compte_id' => $compteId,
                'user_id' => $userId
            ]);

            $compte = $requeteCompte->fetch(PDO::FETCH_ASSOC);

            if (!$compte) {
                throw new RuntimeException(
                    'Le compte choisi est invalide ou inactif.'
                );
            }

            // Vérifier que la catégorie est une catégorie
            // de dépense appartenant à l'utilisateur.
            $requeteCategorie = $pdo->prepare(
                "SELECT id
                 FROM categories
                 WHERE id = :categorie_id
                   AND user_id = :user_id
                   AND category_type = 'expense'
                 LIMIT 1"
            );

            $requeteCategorie->execute([
                'categorie_id' => $categorieId,
                'user_id' => $userId
            ]);

            if (!$requeteCategorie->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException(
                    'La catégorie de dépense sélectionnée est invalide.'
                );
            }

            // Calculer le solde actuel :
            // solde initial + revenus - dépenses
            // - transferts sortants + transferts entrants.
            $requeteSolde = $pdo->prepare(
                "SELECT
                    COALESCE(
                        SUM(
                            CASE
                                WHEN transaction_type = 'income'
                                    AND account_id = :compte_revenu
                                    THEN amount

                                WHEN transaction_type = 'expense'
                                    AND account_id = :compte_depense
                                    THEN -amount

                                WHEN transaction_type = 'transfer'
                                    AND account_id = :compte_sortant
                                    THEN -amount

                                WHEN transaction_type = 'transfer'
                                    AND destination_account_id = :compte_entrant
                                    THEN amount

                                ELSE 0
                            END
                        ),
                        0
                    ) AS mouvements
                 FROM transactions
                 WHERE user_id = :user_id
                   AND (
                       account_id = :compte_filtre
                       OR destination_account_id = :destination_filtre
                   )"
            );

            $requeteSolde->execute([
                'compte_revenu' => $compteId,
                'compte_depense' => $compteId,
                'compte_sortant' => $compteId,
                'compte_entrant' => $compteId,
                'user_id' => $userId,
                'compte_filtre' => $compteId,
                'destination_filtre' => $compteId
            ]);

            $mouvements = (float) $requeteSolde->fetchColumn();

            $soldeDisponible =
                (float) $compte['initial_balance'] + $mouvements;

            // Refuser la dépense si le solde est insuffisant.
            if ($montant > $soldeDisponible) {
                throw new RuntimeException(
                    'Solde insuffisant sur le compte « '
                    . $compte['name']
                    . ' ». Solde disponible : '
                    . number_format($soldeDisponible, 0, ',', ' ')
                    . ' '
                    . $compte['currency']
                    . ' ; montant demandé : '
                    . number_format((float) $montant, 0, ',', ' ')
                    . ' '
                    . $compte['currency']
                    . '.'
                );
            }

            // Enregistrer la dépense dans la table transactions.
            $requeteInsertion = $pdo->prepare(
                "INSERT INTO transactions (
                    user_id,
                    account_id,
                    category_id,
                    title,
                    transaction_type,
                    amount,
                    transaction_date,
                    description
                ) VALUES (
                    :user_id,
                    :account_id,
                    :category_id,
                    :title,
                    'expense',
                    :amount,
                    :transaction_date,
                    :description
                )"
            );

            $requeteInsertion->execute([
                'user_id' => $userId,
                'account_id' => $compteId,
                'category_id' => $categorieId,
                'title' => $titre,
                'amount' => $montant,
                'transaction_date' => $date . ' 12:00:00',
                'description' => $note !== '' ? $note : null
            ]);

            $pdo->commit();

            $_SESSION['depenses_message'] = [
                'type' => 'success',
                'texte' => 'La dépense a été enregistrée avec succès.'
            ];

            depense_rediriger();
        }

        // ------------------------------------------
        // B. SUPPRIMER UNE DÉPENSE
        // ------------------------------------------
        elseif ($action === 'supprimer') {
            $transactionId = filter_var(
                $_POST['transaction_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($transactionId === false || $transactionId <= 0) {
                throw new RuntimeException(
                    'La dépense sélectionnée est invalide.'
                );
            }

            // Ne supprimer que les dépenses de l'utilisateur connecté.
            $requeteSuppression = $pdo->prepare(
                "DELETE FROM transactions
                 WHERE id = :transaction_id
                   AND user_id = :user_id
                   AND transaction_type = 'expense'"
            );

            $requeteSuppression->execute([
                'transaction_id' => $transactionId,
                'user_id' => $userId
            ]);

            if ($requeteSuppression->rowCount() === 0) {
                throw new RuntimeException(
                    'Cette dépense est introuvable ou a déjà été supprimée.'
                );
            }

            $_SESSION['depenses_message'] = [
                'type' => 'success',
                'texte' => 'La dépense a été supprimée avec succès.'
            ];

            depense_rediriger();
        } else {
            throw new RuntimeException(
                'Action non reconnue.'
            );
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if (!($e instanceof RuntimeException)) {
            error_log(
                'Erreur depenses.php : ' . $e->getMessage()
            );
        }

        $_SESSION['depenses_message'] = [
            'type' => 'danger',
            'texte' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Une erreur est survenue. Veuillez réessayer.'
        ];

        depense_rediriger();
    }
}

// ==================================================
// 5. FILTRES
// ==================================================
$recherche = trim($_GET['recherche'] ?? '');
$categorieFiltre = $_GET['categorie'] ?? '';
$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';

if (!is_string($categorieFiltre)) {
    $categorieFiltre = '';
}

if (!is_string($dateDebut) || !depense_date_valide($dateDebut)) {
    $dateDebut = '';
}

if (!is_string($dateFin) || !depense_date_valide($dateFin)) {
    $dateFin = '';
}

// ==================================================
// 6. CHARGER LES CATÉGORIES
// ==================================================
$requeteCategories = $pdo->prepare(
    "SELECT id, name
     FROM categories
     WHERE user_id = :user_id
       AND category_type = 'expense'
     ORDER BY name ASC"
);

$requeteCategories->execute(['user_id' => $userId]);
$categories = $requeteCategories->fetchAll(PDO::FETCH_ASSOC);

// ==================================================
// 7. CHARGER LES COMPTES ACTIFS
// ==================================================
$requeteComptes = $pdo->prepare(
    "SELECT id, name, currency
     FROM accounts
     WHERE user_id = :user_id
       AND is_active = 1
     ORDER BY name ASC"
);

$requeteComptes->execute(['user_id' => $userId]);
$comptes = $requeteComptes->fetchAll(PDO::FETCH_ASSOC);

// ==================================================
// 8. CONSTRUIRE LES CONDITIONS DES FILTRES
// ==================================================
$conditions = [
    "t.user_id = :user_id",
    "t.transaction_type = 'expense'"
];

$parametres = ['user_id' => $userId];

if ($recherche !== '') {
    $conditions[] = "(
        t.title LIKE :recherche_titre
        OR t.description LIKE :recherche_note
        OR c.name LIKE :recherche_categorie
    )";

    $motCle = '%' . $recherche . '%';

    $parametres['recherche_titre'] = $motCle;
    $parametres['recherche_note'] = $motCle;
    $parametres['recherche_categorie'] = $motCle;
}

if (
    $categorieFiltre !== ''
    && ctype_digit($categorieFiltre)
) {
    $conditions[] = 't.category_id = :categorie_filtre';
    $parametres['categorie_filtre'] = (int) $categorieFiltre;
}

if ($dateDebut !== '') {
    $conditions[] = 't.transaction_date >= :date_debut';
    $parametres['date_debut'] = $dateDebut . ' 00:00:00';
}

if ($dateFin !== '') {
    $conditions[] = 't.transaction_date < :date_fin_exclusive';

    $dateFinObjet = new DateTimeImmutable($dateFin);

    $parametres['date_fin_exclusive'] =
        $dateFinObjet->modify('+1 day')->format('Y-m-d')
        . ' 00:00:00';
}

$sqlConditions = implode(' AND ', $conditions);

// ==================================================
// 9. CHARGER L'HISTORIQUE
// ==================================================
$sqlDepenses = "
    SELECT
        t.id,
        t.title AS description,
        t.description AS note,
        c.name AS categorie,
        a.name AS compte,
        a.currency AS devise,
        DATE_FORMAT(
            t.transaction_date,
            '%d/%m/%Y'
        ) AS date,
        t.amount AS montant
    FROM transactions t
    INNER JOIN accounts a
        ON a.id = t.account_id
       AND a.user_id = t.user_id
    LEFT JOIN categories c
        ON c.id = t.category_id
       AND c.user_id = t.user_id
    WHERE $sqlConditions
    ORDER BY t.transaction_date DESC, t.id DESC
";

$requeteDepenses = $pdo->prepare($sqlDepenses);
$requeteDepenses->execute($parametres);

$depenses = $requeteDepenses->fetchAll(PDO::FETCH_ASSOC);

// Nombre d'opérations affichées après les filtres.
$nombreDepensesAffichees = count($depenses);

// ==================================================
// 10. STATISTIQUES GÉNÉRALES
// Les statistiques ne dépendent pas des filtres.
// ==================================================
$requeteStats = $pdo->prepare(
    "SELECT
        COALESCE(SUM(amount), 0) AS total_depenses,
        COALESCE(
            SUM(
                CASE
                    WHEN transaction_date >= :debut_mois
                     AND transaction_date < :debut_mois_suivant
                    THEN amount
                    ELSE 0
                END
            ),
            0
        ) AS depenses_du_mois,
        COUNT(*) AS nombre_depenses
     FROM transactions
     WHERE user_id = :user_id
       AND transaction_type = 'expense'"
);

$debutMois = date('Y-m-01');

$debutMoisSuivant = date(
    'Y-m-01',
    strtotime('first day of next month')
);

$requeteStats->execute([
    'debut_mois' => $debutMois . ' 00:00:00',
    'debut_mois_suivant' => $debutMoisSuivant . ' 00:00:00',
    'user_id' => $userId
]);

$stats = $requeteStats->fetch(PDO::FETCH_ASSOC);

$totalDepenses = (float) $stats['total_depenses'];
$depensesDuMois = (float) $stats['depenses_du_mois'];
$nombreDepenses = (int) $stats['nombre_depenses'];

$depenseMoyenne = $nombreDepenses > 0
    ? $totalDepenses / $nombreDepenses
    : 0;

// ==================================================
// 11. FORMATAGE DES MONTANTS
// ==================================================
function formaterMontant($montant, string $devise = 'MGA'): string
{
    return number_format((float) $montant, 0, ',', ' ')
        . ' '
        . $devise;
}
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mes dépenses | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/depenses.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="expenses-main">

    <!-- MESSAGES -->
    <?php if ($message): ?>
        <div class="alert alert-<?= depense_h($message['type']) ?> alert-dismissible fade show"
             role="alert">
            <?= depense_h($message['texte']) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <!-- EN-TÊTE -->
    <section class="page-header">
        <div>
            <span class="page-eyebrow">GESTION FINANCIÈRE</span>

            <h1>Mes dépenses</h1>

            <p>
                Suivez vos dépenses et gardez le contrôle de votre budget.
            </p>
        </div>

        <button class="btn-add-expense"
                type="button"
                data-bs-toggle="modal"
                data-bs-target="#modalDepense">
            <i class="fas fa-plus"></i>
            Nouvelle dépense
        </button>
    </section>

    <!-- STATISTIQUES -->
    <section class="row g-4 stats-section">

        <div class="col-12 col-md-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-icon expense-icon">
                    <i class="fas fa-wallet"></i>
                </div>

                <div class="stat-label">Total des dépenses</div>

                <div class="stat-value">
                    <?= depense_h(formaterMontant($totalDepenses)) ?>
                </div>

                <div class="stat-description">
                    Toutes les dépenses enregistrées
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-icon month-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>

                <div class="stat-label">Dépenses du mois</div>

                <div class="stat-value">
                    <?= depense_h(formaterMontant($depensesDuMois)) ?>
                </div>

                <div class="stat-description">
                    Montant dépensé ce mois-ci
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="stat-card">
                <div class="stat-icon count-icon">
                    <i class="fas fa-receipt"></i>
                </div>

                <div class="stat-label">Nombre de dépenses</div>

                <div class="stat-value">
                    <?= $nombreDepenses ?>
                </div>

                <div class="stat-description">
                    Dépenses enregistrées
                </div>
            </div>
        </div>

    </section>

    <!-- HISTORIQUE -->
    <section class="expenses-panel">

        <div class="panel-header">
            <div>
                <h2>Historique des dépenses</h2>
                <p>Consultez et recherchez vos opérations.</p>
            </div>

            <span class="transaction-count">
                <?= $nombreDepensesAffichees ?> opération(s) affichée(s)
            </span>
        </div>

        <!-- FILTRES -->
        <form method="GET"
              action="depenses.php"
              class="filters-form">

            <div class="filter-search">
                <i class="fas fa-search"></i>

                <input
                    type="search"
                    name="recherche"
                    placeholder="Rechercher une dépense..."
                    value="<?= depense_h($recherche) ?>"
                >
            </div>

            <div class="filter-field">
                <label for="categorie">Catégorie</label>

                <select name="categorie" id="categorie">
                    <option value="">Toutes les catégories</option>

                    <?php foreach ($categories as $categorie): ?>
                        <option
                            value="<?= (int) $categorie['id'] ?>"
                            <?= $categorieFiltre === (string) $categorie['id']
                                ? 'selected'
                                : '' ?>>
                            <?= depense_h($categorie['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="date_debut">Du</label>

                <input
                    type="date"
                    name="date_debut"
                    id="date_debut"
                    value="<?= depense_h($dateDebut) ?>"
                >
            </div>

            <div class="filter-field">
                <label for="date_fin">Au</label>

                <input
                    type="date"
                    name="date_fin"
                    id="date_fin"
                    value="<?= depense_h($dateFin) ?>"
                >
            </div>

            <button type="submit" class="btn-filter">
                <i class="fas fa-filter"></i>
                Filtrer
            </button>

            <a href="depenses.php" class="btn-reset">
                Réinitialiser
            </a>

        </form>

        <!-- TABLEAU -->
        <div class="table-responsive">
            <table class="table expenses-table">

                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Catégorie</th>
                        <th>Date</th>
                        <th>Compte</th>
                        <th class="text-end">Montant</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($depenses)): ?>

                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <div class="empty-icon">
                                        <i class="fas fa-receipt"></i>
                                    </div>

                                    <h3>Aucune dépense trouvée</h3>

                                    <p>
                                        <?php if (
                                            $recherche !== ''
                                            || $categorieFiltre !== ''
                                            || $dateDebut !== ''
                                            || $dateFin !== ''
                                        ): ?>
                                            Essayez de modifier vos filtres
                                            ou ajoutez une nouvelle dépense.
                                        <?php else: ?>
                                            Vos dépenses apparaîtront ici
                                            après leur enregistrement.
                                        <?php endif; ?>
                                    </p>

                                    <button
                                        type="button"
                                        class="btn-add-expense"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalDepense">
                                        <i class="fas fa-plus"></i>
                                        Ajouter une dépense
                                    </button>
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($depenses as $depense): ?>
                            <tr>
                                <td>
                                    <span>
                                        <?= depense_h($depense['description']) ?>
                                    </span>

                                    <?php if (!empty($depense['note'])): ?>
                                        <br>
                                        <small class="text-secondary">
                                            <?= depense_h($depense['note']) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= depense_h($depense['categorie'] ?? 'Sans catégorie') ?>
                                </td>

                                <td>
                                    <?= depense_h($depense['date']) ?>
                                </td>

                                <td>
                                    <?= depense_h($depense['compte']) ?>
                                </td>

                                <td class="text-end amount-expense">
                                    -<?= depense_h(
                                        formaterMontant(
                                            $depense['montant'],
                                            $depense['devise']
                                        )
                                    ) ?>
                                </td>

                                <td class="text-center">
                                    <form method="POST"
                                          action="depenses.php"
                                          class="d-inline"
                                          onsubmit="return confirm('Voulez-vous vraiment supprimer cette dépense ?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= depense_h($csrfToken) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="supprimer">

                                        <input type="hidden"
                                               name="transaction_id"
                                               value="<?= (int) $depense['id'] ?>">

                                        <button
                                            type="submit"
                                            class="btn-action delete-action"
                                            title="Supprimer"
                                            aria-label="Supprimer cette dépense">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php endif; ?>
                </tbody>

            </table>
        </div>

    </section>

    <footer class="text-center py-4">
        <p class="small text-secondary mb-0">
            BudgetApp &copy; <?= date('Y') ?>
        </p>
    </footer>

</main>

<!-- MODALE : NOUVELLE DÉPENSE -->
<div class="modal fade"
     id="modalDepense"
     tabindex="-1"
     aria-labelledby="modalDepenseLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content expense-modal">

            <div class="modal-header">
                <div>
                    <h2 class="modal-title" id="modalDepenseLabel">
                        Nouvelle dépense
                    </h2>

                    <p class="mb-0">
                        Renseignez les informations de votre dépense.
                    </p>
                </div>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Fermer"></button>
            </div>

            <form id="formDepense"
                  method="POST"
                  action="depenses.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= depense_h($csrfToken) ?>">

                <input type="hidden"
                       name="action"
                       value="ajouter">

                <div class="modal-body">

                    <div class="mb-4">
                        <label for="montant" class="form-label">
                            Montant *
                        </label>

                        <input
                            type="number"
                            class="form-control form-control-lg"
                            id="montant"
                            name="montant"
                            min="1"
                            step="1"
                            placeholder="Ex. : 25000"
                            required
                        >
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label for="description" class="form-label">
                                Description *
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                id="description"
                                name="description"
                                maxlength="150"
                                placeholder="Ex. : Courses alimentaires"
                                required
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="categorie_depense" class="form-label">
                                Catégorie *
                            </label>

                            <select
                                class="form-select"
                                id="categorie_depense"
                                name="categorie"
                                required>

                                <option value="">Choisir une catégorie</option>

                                <?php foreach ($categories as $categorie): ?>
                                    <option value="<?= (int) $categorie['id'] ?>">
                                        <?= depense_h($categorie['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="compte" class="form-label">
                                Compte utilisé *
                            </label>

                            <select
                                class="form-select"
                                id="compte"
                                name="compte"
                                required>

                                <option value="">Choisir un compte</option>

                                <?php foreach ($comptes as $compte): ?>
                                    <option value="<?= (int) $compte['id'] ?>">
                                        <?= depense_h($compte['name']) ?>
                                        (<?= depense_h($compte['currency']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <?php if (empty($comptes)): ?>
                                <small class="text-danger">
                                    Vous devez d'abord créer un compte actif
                                    dans la page Comptes.
                                </small>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="date_depense" class="form-label">
                                Date de la dépense *
                            </label>

                            <input
                                type="date"
                                class="form-control"
                                id="date_depense"
                                name="date"
                                value="<?= date('Y-m-d') ?>"
                                required
                            >
                        </div>

                        <div class="col-12">
                            <label for="note" class="form-label">
                                Note (facultatif)
                            </label>

                            <textarea
                                class="form-control"
                                id="note"
                                name="note"
                                rows="3"
                                maxlength="1000"
                                placeholder="Ajouter une précision..."
                            ></textarea>
                        </div>

                    </div>

                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn-cancel"
                        data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit"
                            class="btn-add-expense"
                            <?= empty($comptes) || empty($categories)
                                ? 'disabled'
                                : '' ?>>
                        <i class="fas fa-save"></i>
                        Enregistrer la dépense
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
