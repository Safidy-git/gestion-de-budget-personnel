
<?php
require_once __DIR__ . '/../includes/theme-init.php';
// ==================================================
// 1. SESSION, AUTHENTIFICATION ET CONFIGURATION
// ==================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/connexion.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$pageActive = 'revenus';
$userId = (int) $_SESSION['user_id'];
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

// ==================================================
// 2. FONCTIONS UTILITAIRES
// ==================================================
function revenu_h($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

function revenu_date_valide(string $date): bool
{
    $objetDate = DateTime::createFromFormat('!Y-m-d', $date);

    return $objetDate !== false
        && $objetDate->format('Y-m-d') === $date;
}

// ==================================================
// 3. TOKEN CSRF
// ==================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// ==================================================
// 4. TRAITEMENT DES FORMULAIRES
// ==================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Vérifier le jeton de sécurité.
        $tokenRecu = $_POST['csrf_token'] ?? '';

        if (
            !is_string($tokenRecu)
            || !hash_equals($csrfToken, $tokenRecu)
        ) {
            throw new RuntimeException(
                'Le formulaire a expiré. Veuillez réessayer.'
            );
        }

        $action = $_POST['action'] ?? '';

        // ------------------------------------------
        // 4A. SUPPRIMER UN REVENU
        // ------------------------------------------
        if ($action === 'supprimer') {
            $revenuId = filter_var(
                $_POST['revenu_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($revenuId === false || $revenuId <= 0) {
                throw new RuntimeException(
                    'Le revenu sélectionné est invalide.'
                );
            }

            // Supprimer uniquement un revenu appartenant
            // à l'utilisateur connecté.
            $requeteSuppression = $pdo->prepare(
                "DELETE FROM transactions
                 WHERE id = :id
                   AND user_id = :user_id
                   AND transaction_type = 'income'"
            );

            $requeteSuppression->execute([
                'id' => $revenuId,
                'user_id' => $userId
            ]);

            if ($requeteSuppression->rowCount() === 0) {
                throw new RuntimeException(
                    'Ce revenu est introuvable ou a déjà été supprimé.'
                );
            }

            $_SESSION['revenus_message'] = [
                'type' => 'success',
                'texte' => 'Le revenu a été supprimé avec succès.'
            ];

            header('Location: revenus.php');
            exit;
        }

        // ------------------------------------------
        // 4B. AJOUTER UN REVENU
        // ------------------------------------------
        if ($action !== 'ajouter') {
            throw new RuntimeException(
                'Action non reconnue.'
            );
        }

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

        $titre = trim((string) ($_POST['description'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $date = $_POST['date'] ?? '';

        if ($montant === false || $montant <= 0) {
            throw new RuntimeException(
                'Le montant doit être supérieur à zéro.'
            );
        }

        if (
            $categorieId === false || $categorieId <= 0
            || $compteId === false || $compteId <= 0
        ) {
            throw new RuntimeException(
                'Veuillez sélectionner une catégorie et un compte.'
            );
        }

        if ($titre === '' || mb_strlen($titre) > 150) {
            throw new RuntimeException(
                'La description est obligatoire et limitée à 150 caractères.'
            );
        }

        if (mb_strlen($note) > 500) {
            throw new RuntimeException(
                'La note ne doit pas dépasser 500 caractères.'
            );
        }

        if (!is_string($date) || !revenu_date_valide($date)) {
            throw new RuntimeException(
                'Veuillez saisir une date valide.'
            );
        }

        // Vérifier que le compte appartient à l'utilisateur
        // et qu'il est actif.
        $requeteCompte = $pdo->prepare(
            "SELECT id
             FROM accounts
             WHERE id = :compte_id
               AND user_id = :user_id
               AND is_active = 1
             LIMIT 1"
        );

        $requeteCompte->execute([
            'compte_id' => $compteId,
            'user_id' => $userId
        ]);

        if (!$requeteCompte->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException(
                'Le compte sélectionné est invalide ou inactif.'
            );
        }

        // Vérifier que la catégorie est bien une catégorie
        // de revenu appartenant à l'utilisateur.
        $requeteCategorie = $pdo->prepare(
            "SELECT id
             FROM categories
             WHERE id = :categorie_id
               AND user_id = :user_id
               AND category_type = 'income'
             LIMIT 1"
        );

        $requeteCategorie->execute([
            'categorie_id' => $categorieId,
            'user_id' => $userId
        ]);

        if (!$requeteCategorie->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException(
                'La catégorie de revenu sélectionnée est invalide.'
            );
        }

        // Enregistrer le revenu dans la table transactions.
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
                'income',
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

        $_SESSION['revenus_message'] = [
            'type' => 'success',
            'texte' => 'Le revenu a été enregistré avec succès.'
        ];

    } catch (Throwable $e) {
        if (!($e instanceof RuntimeException)) {
            error_log('Erreur revenus.php : ' . $e->getMessage());
        }

        $_SESSION['revenus_message'] = [
            'type' => 'danger',
            'texte' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Une erreur est survenue. Vérifiez les données et réessayez.'
        ];
    }

    // Éviter de renvoyer le formulaire lors d'un rafraîchissement.
    header('Location: revenus.php');
    exit;
}

// ==================================================
// 5. MESSAGE FLASH
// ==================================================
$message = $_SESSION['revenus_message'] ?? null;
unset($_SESSION['revenus_message']);

// ==================================================
// 6. FILTRES
// ==================================================
$recherche = trim((string) ($_GET['recherche'] ?? ''));
$categorieFiltre = $_GET['categorie'] ?? '';
$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';

if (!is_string($categorieFiltre)) {
    $categorieFiltre = '';
}

if (
    !is_string($dateDebut)
    || !revenu_date_valide($dateDebut)
) {
    $dateDebut = '';
}

if (
    !is_string($dateFin)
    || !revenu_date_valide($dateFin)
) {
    $dateFin = '';
}

// ==================================================
// 7. CHARGER LES CATÉGORIES DE REVENUS
// ==================================================
$requeteCategories = $pdo->prepare(
    "SELECT id, name
     FROM categories
     WHERE user_id = :user_id
       AND category_type = 'income'
     ORDER BY name ASC"
);

$requeteCategories->execute(['user_id' => $userId]);
$categories = $requeteCategories->fetchAll(PDO::FETCH_ASSOC);

// ==================================================
// 8. CHARGER LES COMPTES ACTIFS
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
// 9. CONSTRUIRE LES FILTRES SQL
// ==================================================
$conditions = [
    "t.user_id = :user_id",
    "t.transaction_type = 'income'"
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
// 10. HISTORIQUE DES REVENUS
// ==================================================
$sqlRevenus = "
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

$requeteRevenus = $pdo->prepare($sqlRevenus);
$requeteRevenus->execute($parametres);
$revenus = $requeteRevenus->fetchAll(PDO::FETCH_ASSOC);

// ==================================================
// 11. STATISTIQUES
// ==================================================
$debutMois = date('Y-m-01');
$debutMoisSuivant = date(
    'Y-m-01',
    strtotime('first day of next month')
);

$requeteStats = $pdo->prepare(
    "SELECT
        COALESCE(SUM(amount), 0) AS total_revenus,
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
        ) AS revenus_du_mois,
        COUNT(*) AS nombre_revenus
     FROM transactions
     WHERE user_id = :user_id
       AND transaction_type = 'income'"
);

$requeteStats->execute([
    'debut_mois' => $debutMois . ' 00:00:00',
    'debut_mois_suivant' => $debutMoisSuivant . ' 00:00:00',
    'user_id' => $userId
]);

$stats = $requeteStats->fetch(PDO::FETCH_ASSOC);

$totalRevenus = (float) $stats['total_revenus'];
$revenusDuMois = (float) $stats['revenus_du_mois'];
$nombreRevenus = (int) $stats['nombre_revenus'];
$revenuMoyen = $nombreRevenus > 0
    ? $totalRevenus / $nombreRevenus
    : 0;
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mes revenus | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/revenus.css">
        <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="revenus-main">

    <!-- EN-TÊTE -->
    <header class="page-header">
        <div>
            <h1 class="page-title">Mes revenus</h1>
            <p class="page-subtitle">
                Enregistrez vos entrées d'argent et suivez leur évolution.
            </p>
        </div>

        <button type="button"
                class="btn-add"
                data-bs-toggle="modal"
                data-bs-target="#revenuModal">
            <i class="fas fa-plus"></i>
            Ajouter un revenu
        </button>
    </header>

    <!-- MESSAGE DE CONFIRMATION OU D'ERREUR -->
    <?php if ($message): ?>
        <div class="alert alert-<?= revenu_h($message['type']) ?> alert-dismissible fade show"
             role="alert">
            <?= revenu_h($message['texte']) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <!-- STATISTIQUES -->
    <section>
        <div class="row g-3">

            <div class="col-12 col-sm-6 col-xl-4">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Total des revenus</span>
                        <span class="summary-icon">
                            <i class="fas fa-wallet"></i>
                        </span>
                    </div>

                    <h2 class="summary-amount">
                        <?= number_format($totalRevenus, 0, ',', ' ') ?> Ar
                    </h2>

                    <p class="summary-note">Toutes les entrées d'argent</p>
                </article>
            </div>

            <div class="col-12 col-sm-6 col-xl-4">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Revenus du mois</span>
                        <span class="summary-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </span>
                    </div>

                    <h2 class="summary-amount">
                        <?= number_format($revenusDuMois, 0, ',', ' ') ?> Ar
                    </h2>

                    <p class="summary-note">Entrées d'argent ce mois-ci</p>
                </article>
            </div>

            <div class="col-12 col-sm-6 col-xl-4">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Nombre de revenus</span>
                        <span class="summary-icon">
                            <i class="fas fa-list-ul"></i>
                        </span>
                    </div>

                    <h2 class="summary-amount"><?= $nombreRevenus ?></h2>

                    <p class="summary-note">Opérations enregistrées</p>
                </article>
            </div>

        </div>
    </section>

    <!-- HISTORIQUE -->
    <section class="content-card">

        <div class="mb-4">
            <h2 class="content-title">Historique des revenus</h2>
            <p class="content-subtitle">
                Recherchez et consultez vos entrées d'argent.
            </p>
        </div>

        <!-- FILTRES -->
        <form method="GET" action="revenus.php">
            <div class="row g-3 align-items-end">

                <div class="col-12 col-lg-4">
                    <label for="recherche" class="filter-label">
                        Rechercher
                    </label>

                    <input type="search"
                           id="recherche"
                           name="recherche"
                           class="form-control"
                           placeholder="Description d'un revenu..."
                           value="<?= revenu_h($recherche) ?>">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="categorie" class="filter-label">
                        Catégorie
                    </label>

                    <select id="categorie"
                            name="categorie"
                            class="form-select">
                        <option value="">Toutes</option>

                        <?php foreach ($categories as $categorie): ?>
                            <option
                                value="<?= (int) $categorie['id'] ?>"
                                <?= $categorieFiltre === (string) $categorie['id']
                                    ? 'selected'
                                    : '' ?>>
                                <?= revenu_h($categorie['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="date_debut" class="filter-label">Du</label>

                    <input type="date"
                           id="date_debut"
                           name="date_debut"
                           class="form-control"
                           value="<?= revenu_h($dateDebut) ?>">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="date_fin" class="filter-label">Au</label>

                    <input type="date"
                           id="date_fin"
                           name="date_fin"
                           class="form-control"
                           value="<?= revenu_h($dateFin) ?>">
                </div>

                <div class="col-12 col-sm-6 col-lg-2 d-flex gap-2">
                    <button type="submit"
                            class="btn-filter flex-grow-1">
                        <i class="fas fa-search me-1"></i>
                        Filtrer
                    </button>

                    <a href="revenus.php"
                       class="btn-reset"
                       title="Réinitialiser les filtres"
                       aria-label="Réinitialiser les filtres">
                        <i class="fas fa-redo-alt"></i>
                    </a>
                </div>

            </div>
        </form>

        <!-- TABLEAU -->
        <div class="table-responsive mt-4">
            <table class="table revenus-table">

                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Catégorie</th>
                        <th>Compte</th>
                        <th>Date</th>
                        <th class="text-end">Montant</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($revenus)): ?>

                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <div class="empty-icon">
                                    <i class="fas fa-hand-holding-usd"></i>
                                </div>

                                <h4>Aucun revenu enregistré</h4>

                                <p>
                                    Ajoutez votre premier revenu pour commencer
                                    à suivre vos entrées d'argent.
                                </p>

                                <button type="button"
                                        class="btn-add"
                                        data-bs-toggle="modal"
                                        data-bs-target="#revenuModal">
                                    <i class="fas fa-plus"></i>
                                    Ajouter mon premier revenu
                                </button>
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($revenus as $revenu): ?>
                        <tr>
                            <td>
                                <span class="income-name">
                                    <?= revenu_h($revenu['description']) ?>
                                </span>

                                <?php if (!empty($revenu['note'])): ?>
                                    <span class="income-description">
                                        <?= revenu_h($revenu['note']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="income-category">
                                    <?= revenu_h($revenu['categorie'] ?? 'Sans catégorie') ?>
                                </span>
                            </td>

                            <td><?= revenu_h($revenu['compte']) ?></td>

                            <td><?= revenu_h($revenu['date']) ?></td>

                            <td class="text-end">
                                <span class="income-amount">
                                    + <?= number_format((float) $revenu['montant'], 0, ',', ' ') ?>
                                    <?= revenu_h($revenu['devise']) ?>
                                </span>
                            </td>

                            <!-- ACTIONS : CORBEILLE -->
                            <td class="text-center">
                                <form method="POST"
                                      action="revenus.php"
                                      class="d-inline"
                                      onsubmit="return confirm('Voulez-vous vraiment supprimer ce revenu ? Cette action est irréversible.');">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= revenu_h($csrfToken) ?>">

                                    <input type="hidden"
                                           name="action"
                                           value="supprimer">

                                    <input type="hidden"
                                           name="revenu_id"
                                           value="<?= (int) $revenu['id'] ?>">

                                    <button type="submit"
                                            class="btn btn-sm btn-outline-danger"
                                            title="Supprimer ce revenu"
                                            aria-label="Supprimer ce revenu">
                                        <i class="fas fa-trash-alt"></i>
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

<!-- MODALE : AJOUTER UN REVENU -->
<div class="modal fade"
     id="revenuModal"
     tabindex="-1"
     aria-labelledby="revenuModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">

            <form id="revenuForm" method="POST" action="revenus.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= revenu_h($csrfToken) ?>">

                <input type="hidden"
                       name="action"
                       value="ajouter">

                <div class="modal-header">
                    <div>
                        <h2 class="modal-title" id="revenuModalLabel">
                            Ajouter un revenu
                        </h2>

                        <p class="content-subtitle mb-0">
                            Renseignez les informations de votre revenu.
                        </p>
                    </div>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Fermer"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">

                        <div class="col-12 col-md-6">
                            <label for="montant" class="filter-label">
                                Montant (Ar) *
                            </label>

                            <input type="number"
                                   id="montant"
                                   name="montant"
                                   class="form-control"
                                   min="1"
                                   step="1"
                                   placeholder="Ex. : 300000"
                                   required>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="categorie_revenu" class="filter-label">
                                Catégorie *
                            </label>

                            <select id="categorie_revenu"
                                    name="categorie"
                                    class="form-select"
                                    required>
                                <option value="">Choisir une catégorie</option>

                                <?php foreach ($categories as $categorie): ?>
                                    <option value="<?= (int) $categorie['id'] ?>">
                                        <?= revenu_h($categorie['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label for="description" class="filter-label">
                                Description *
                            </label>

                            <input type="text"
                                   id="description"
                                   name="description"
                                   class="form-control"
                                   maxlength="150"
                                   placeholder="Ex. : Salaire du mois d'octobre"
                                   required>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="compte" class="filter-label">
                                Compte destinataire *
                            </label>

                            <select id="compte"
                                    name="compte"
                                    class="form-select"
                                    required>
                                <option value="">Choisir un compte</option>

                                <?php foreach ($comptes as $compte): ?>
                                    <option value="<?= (int) $compte['id'] ?>">
                                        <?= revenu_h($compte['name']) ?>
                                        (<?= revenu_h($compte['currency']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <?php if (empty($comptes)): ?>
                                <small class="text-danger">
                                    Aucun compte actif. Créez d'abord un compte.
                                </small>
                            <?php endif; ?>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="date_revenu" class="filter-label">
                                Date de réception *
                            </label>

                            <input type="date"
                                   id="date_revenu"
                                   name="date"
                                   class="form-control"
                                   value="<?= date('Y-m-d') ?>"
                                   required>
                        </div>

                        <div class="col-12">
                            <label for="note" class="filter-label">
                                Note (facultatif)
                            </label>

                            <textarea id="note"
                                      name="note"
                                      class="form-control"
                                      rows="3"
                                      maxlength="500"
                                      placeholder="Ajouter une précision..."></textarea>
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="btn-cancel"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit"
                            class="btn-save"
                            <?= empty($comptes) || empty($categories) ? 'disabled' : '' ?>>
                        <i class="fas fa-save me-1"></i>
                        Enregistrer le revenu
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
