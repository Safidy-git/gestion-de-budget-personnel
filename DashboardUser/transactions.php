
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

$pageActive = 'transactions';
$userId = (int) $_SESSION['user_id'];
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

// ==================================================
// 2. FONCTIONS ET SÉCURITÉ
// ==================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

function tx_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function tx_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

function tx_rediriger(): void
{
    header('Location: transactions.php');
    exit;
}

function tx_date_valide(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    [$annee, $mois, $jour] = array_map('intval', explode('-', $date));

    return checkdate($mois, $jour, $annee);
}

function tx_montant(float $montant): string
{
    return number_format($montant, 2, ',', ' ');
}

$message = $_SESSION['flash_message'] ?? '';
$typeMessage = $_SESSION['flash_type'] ?? 'success';

unset($_SESSION['flash_message'], $_SESSION['flash_type']);

$erreurs = [];

$form = [
    'type' => 'depense',
    'montant' => '',
    'description' => '',
    'categorie' => '',
    'compte' => '',
    'date' => date('Y-m-d'),
    'note' => ''
];

// ==================================================
// 3. FILTRES
// ==================================================
$recherche = trim($_GET['recherche'] ?? '');
$typeFiltre = $_GET['type_filtre'] ?? '';
$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';
$typeInitial = $_GET['type'] ?? '';

if (!in_array($typeFiltre, ['', 'revenu', 'depense'], true)) {
    $typeFiltre = '';
}

if (!in_array($typeInitial, ['revenu', 'depense'], true)) {
    $typeInitial = '';
}

if ($dateDebut !== '' && !tx_date_valide($dateDebut)) {
    $dateDebut = '';
}

if ($dateFin !== '' && !tx_date_valide($dateFin)) {
    $dateFin = '';
}

if ($dateDebut !== '' && $dateFin !== '' && $dateDebut > $dateFin) {
    $erreurs[] = 'La date de début doit précéder la date de fin.';
}

// ==================================================
// 4. TRAITEMENT DES FORMULAIRES
// ==================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenRecu = $_POST['csrf_token'] ?? '';

    if (
        !is_string($tokenRecu) ||
        !hash_equals($csrfToken, $tokenRecu)
    ) {
        tx_flash('Le formulaire a expiré. Veuillez réessayer.', 'danger');
        tx_rediriger();
    }

    $action = $_POST['action'] ?? '';

    // --------------------------------------------------
    // A. AJOUTER UNE TRANSACTION
    // --------------------------------------------------
    if ($action === 'ajouter') {
        $form['type'] = $_POST['type'] ?? 'depense';
        $form['montant'] = $_POST['montant'] ?? '';
        $form['description'] = trim($_POST['description'] ?? '');
        $form['categorie'] = $_POST['categorie'] ?? '';
        $form['compte'] = $_POST['compte'] ?? '';
        $form['date'] = $_POST['date'] ?? '';
        $form['note'] = trim($_POST['note'] ?? '');

        $type = $form['type'];
        $titre = $form['description'];
        $note = $form['note'];
        $date = $form['date'];

        $montant = filter_var(
            $form['montant'],
            FILTER_VALIDATE_FLOAT
        );

        $categoryId = filter_var(
            $form['categorie'],
            FILTER_VALIDATE_INT
        );

        $accountId = filter_var(
            $form['compte'],
            FILTER_VALIDATE_INT
        );

        if (!in_array($type, ['revenu', 'depense'], true)) {
            $erreurs[] = 'Le type de transaction est invalide.';
        }

        if ($montant === false || $montant <= 0) {
            $erreurs[] = 'Le montant doit être supérieur à zéro.';
        }

        if ($titre === '' || mb_strlen($titre) > 150) {
            $erreurs[] = 'La description est obligatoire (150 caractères maximum).';
        }

        if (mb_strlen($note) > 500) {
            $erreurs[] = 'La note ne doit pas dépasser 500 caractères.';
        }

        if ($categoryId === false || $categoryId <= 0) {
            $erreurs[] = 'Veuillez choisir une catégorie valide.';
        }

        if ($accountId === false || $accountId <= 0) {
            $erreurs[] = 'Veuillez choisir un compte valide.';
        }

        if (!tx_date_valide($date)) {
            $erreurs[] = 'Veuillez choisir une date valide.';
        }

        if (empty($erreurs)) {
            try {
                /*
                 * On ouvre une transaction SQL.
                 * Le verrouillage du compte permet de limiter les risques
                 * de deux dépenses simultanées utilisant le même solde.
                 */
                $pdo->beginTransaction();

                // 1. Vérifier et verrouiller le compte sélectionné.
                $requete = $pdo->prepare(
                    'SELECT id, name, currency, initial_balance
                     FROM accounts
                     WHERE id = :id
                       AND user_id = :user_id
                       AND is_active = 1
                     FOR UPDATE'
                );

                $requete->execute([
                    'id' => $accountId,
                    'user_id' => $userId
                ]);

                $compteSelectionne = $requete->fetch(PDO::FETCH_ASSOC);

                if (!$compteSelectionne) {
                    $erreurs[] = 'Le compte sélectionné est introuvable ou inactif.';
                }

                // 2. Vérifier que la catégorie appartient à l'utilisateur
                //    et correspond au type de transaction.
                $typeSQL = $type === 'revenu' ? 'income' : 'expense';

                if (empty($erreurs)) {
                    $requete = $pdo->prepare(
                        'SELECT id
                         FROM categories
                         WHERE id = :id
                           AND user_id = :user_id
                           AND category_type = :category_type'
                    );

                    $requete->execute([
                        'id' => $categoryId,
                        'user_id' => $userId,
                        'category_type' => $typeSQL
                    ]);

                    if (!$requete->fetch(PDO::FETCH_ASSOC)) {
                        $erreurs[] = 'La catégorie sélectionnée ne correspond pas au type choisi.';
                    }
                }

                // 3. Calculer le solde actuel du compte.
                //    Revenus : ajoutent de l'argent.
                //    Dépenses : retirent de l'argent.
                //    Transferts sortants : retirent de l'argent.
                //    Transferts entrants : ajoutent de l'argent.
                if (empty($erreurs)) {
                    $requete = $pdo->prepare(
                        'SELECT
                            a.initial_balance
                            + COALESCE(
                                SUM(
                                    CASE
                                        WHEN t.transaction_type = "income"
                                             AND t.account_id = a.id
                                            THEN t.amount

                                        WHEN t.transaction_type = "expense"
                                             AND t.account_id = a.id
                                            THEN -t.amount

                                        WHEN t.transaction_type = "transfer"
                                             AND t.account_id = a.id
                                            THEN -t.amount

                                        WHEN t.transaction_type = "transfer"
                                             AND t.destination_account_id = a.id
                                            THEN t.amount

                                        ELSE 0
                                    END
                                ),
                                0
                            ) AS solde_disponible
                         FROM accounts a
                         LEFT JOIN transactions t
                            ON t.user_id = a.user_id
                           AND (
                                t.account_id = a.id
                                OR t.destination_account_id = a.id
                           )
                         WHERE a.id = :account_id
                           AND a.user_id = :user_id
                         GROUP BY a.id, a.initial_balance'
                    );

                    $requete->execute([
                        'account_id' => $accountId,
                        'user_id' => $userId
                    ]);

                    $resultatSolde = $requete->fetch(PDO::FETCH_ASSOC);

                    if (!$resultatSolde) {
                        $erreurs[] = 'Impossible de calculer le solde du compte.';
                    } else {
                        $soldeDisponible = (float) $resultatSolde['solde_disponible'];
                        $devise = $compteSelectionne['currency'] ?: 'Ar';

                        // 4. Bloquer une dépense supérieure au solde.
                        if (
                            $type === 'depense' &&
                            (float) $montant > $soldeDisponible
                        ) {
                            $erreurs[] =
                                'Solde insuffisant sur le compte « ' .
                                $compteSelectionne['name'] .
                                ' ». Solde disponible : ' .
                                tx_montant($soldeDisponible) . ' ' . $devise .
                                ' ; montant demandé : ' .
                                tx_montant((float) $montant) . ' ' . $devise . '.';
                        }
                    }
                }

                // 5. Insérer la transaction uniquement si tout est valide.
                if (empty($erreurs)) {
                    $requete = $pdo->prepare(
                        'INSERT INTO transactions (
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
                            :transaction_type,
                            :amount,
                            :transaction_date,
                            :description
                        )'
                    );

                    $requete->execute([
                        'user_id' => $userId,
                        'account_id' => $accountId,
                        'category_id' => $categoryId,
                        'title' => $titre,
                        'transaction_type' => $typeSQL,
                        'amount' => $montant,
                        'transaction_date' => $date . ' 12:00:00',
                        'description' => $note !== '' ? $note : null
                    ]);

                    // Confirmer l'enregistrement.
                    $pdo->commit();

                    tx_flash('Transaction enregistrée avec succès.');
                    tx_rediriger();
                } else {
                    // Annuler toute opération SQL si une validation échoue.
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('Erreur ajout transaction : ' . $e->getMessage());

                $erreurs[] =
                    'Une erreur est survenue pendant l’enregistrement. Vérifiez les informations et réessayez.';
            }
        }
    }

    // --------------------------------------------------
    // B. SUPPRIMER UNE TRANSACTION
    // --------------------------------------------------
    elseif ($action === 'supprimer') {
        $transactionId = filter_var(
            $_POST['transaction_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($transactionId === false || $transactionId <= 0) {
            tx_flash('Identifiant de transaction invalide.', 'danger');
            tx_rediriger();
        }

        try {
            $requete = $pdo->prepare(
                'DELETE FROM transactions
                 WHERE id = :id
                   AND user_id = :user_id
                   AND transaction_type IN ("income", "expense")'
            );

            $requete->execute([
                'id' => $transactionId,
                'user_id' => $userId
            ]);

            if ($requete->rowCount() > 0) {
                tx_flash('Transaction supprimée avec succès.');
            } else {
                tx_flash('Transaction introuvable.', 'warning');
            }
        } catch (PDOException $e) {
            error_log('Erreur suppression transaction : ' . $e->getMessage());

            tx_flash(
                'Impossible de supprimer cette transaction car elle est liée à une autre opération.',
                'danger'
            );
        }

        tx_rediriger();
    } else {
        tx_flash('Action inconnue.', 'danger');
        tx_rediriger();
    }
}

// ==================================================
// 5. CHARGER LES COMPTES
// ==================================================
$comptes = [];

try {
    $requete = $pdo->prepare(
        'SELECT id, name, currency
         FROM accounts
         WHERE user_id = :user_id
           AND is_active = 1
         ORDER BY name ASC'
    );

    $requete->execute(['user_id' => $userId]);
    $comptes = $requete->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Erreur chargement comptes : ' . $e->getMessage());
    $erreurs[] = 'Impossible de charger les comptes.';
}

// ==================================================
// 6. CHARGER LES CATÉGORIES
// ==================================================
$categories = [];

try {
    $requete = $pdo->prepare(
        'SELECT id, name, category_type, icon, color
         FROM categories
         WHERE user_id = :user_id
         ORDER BY name ASC'
    );

    $requete->execute(['user_id' => $userId]);
    $categories = $requete->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Erreur chargement catégories : ' . $e->getMessage());
    $erreurs[] = 'Impossible de charger les catégories.';
}

// ==================================================
// 7. CHARGER ET FILTRER LES TRANSACTIONS
// ==================================================
$transactions = [];
$totalRevenus = 0;
$totalDepenses = 0;
$soldeNet = 0;

try {
    $sql = '
        SELECT
            t.id,
            t.title AS description,
            t.description AS note,
            c.name AS categorie,
            a.name AS compte,
            a.currency AS devise,
            t.transaction_date AS date,
            t.transaction_type,
            t.amount AS montant
        FROM transactions t
        INNER JOIN accounts a
            ON a.id = t.account_id
           AND a.user_id = t.user_id
        LEFT JOIN categories c
            ON c.id = t.category_id
           AND c.user_id = t.user_id
        WHERE t.user_id = :user_id
          AND t.transaction_type IN ("income", "expense")
    ';

    $parametres = ['user_id' => $userId];

    if ($recherche !== '') {
        $sql .= '
            AND (
                t.title LIKE :recherche1
                OR t.description LIKE :recherche2
                OR c.name LIKE :recherche3
                OR a.name LIKE :recherche4
            )
        ';

        $motCle = '%' . $recherche . '%';

        $parametres['recherche1'] = $motCle;
        $parametres['recherche2'] = $motCle;
        $parametres['recherche3'] = $motCle;
        $parametres['recherche4'] = $motCle;
    }

    if ($typeFiltre !== '') {
        $sql .= ' AND t.transaction_type = :type_filtre';

        $parametres['type_filtre'] =
            $typeFiltre === 'revenu' ? 'income' : 'expense';
    }

    if ($dateDebut !== '') {
        $sql .= ' AND t.transaction_date >= :date_debut';
        $parametres['date_debut'] = $dateDebut . ' 00:00:00';
    }

    if ($dateFin !== '') {
        $dateFinExclusive = (new DateTimeImmutable($dateFin))
            ->modify('+1 day')
            ->format('Y-m-d');

        $sql .= ' AND t.transaction_date < :date_fin';
        $parametres['date_fin'] = $dateFinExclusive . ' 00:00:00';
    }

    $sql .= ' ORDER BY t.transaction_date DESC, t.id DESC';

    $requete = $pdo->prepare($sql);
    $requete->execute($parametres);

    $lignes = $requete->fetchAll(PDO::FETCH_ASSOC);

    foreach ($lignes as $ligne) {
        $ligne['type'] = $ligne['transaction_type'] === 'income'
            ? 'revenu'
            : 'depense';

        $ligne['date'] = date('d/m/Y', strtotime($ligne['date']));

        $transactions[] = $ligne;

        if ($ligne['type'] === 'revenu') {
            $totalRevenus += (float) $ligne['montant'];
        } else {
            $totalDepenses += (float) $ligne['montant'];
        }
    }

    $soldeNet = $totalRevenus - $totalDepenses;
} catch (PDOException $e) {
    error_log('Erreur chargement transactions : ' . $e->getMessage());
    $erreurs[] = 'Impossible de charger les transactions.';
}
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Transactions | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/transaction.css">
        <link rel="stylesheet" href="../assets/css/theme.css">

</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="transactions-main">

    <!-- Messages -->
    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= tx_h($typeMessage) ?> alert-dismissible fade show">
            <?= tx_h($message) ?>
            <button type="button" class="btn-close"
                    data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger">
            <strong>Une erreur est survenue :</strong>
            <ul class="mb-0">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= tx_h($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- En-tête -->
    <header class="page-header">
        <div>
            <h1 class="page-title">Transactions</h1>
            <p class="page-subtitle">
                Gérez et suivez toutes vos opérations financières.
            </p>
        </div>

        <button type="button"
                class="btn-add-transaction"
                data-bs-toggle="modal"
                data-bs-target="#transactionModal">
            <i class="fas fa-plus"></i>
            Ajouter une transaction
        </button>
    </header>

    <!-- Résumé financier -->
    <section>
        <div class="row g-3">

            <div class="col-12 col-sm-6 col-xl-3">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Nombre d'opérations</span>
                        <span class="summary-icon icon-all">
                            <i class="fas fa-receipt"></i>
                        </span>
                    </div>
                    <h2 class="summary-amount"><?= count($transactions) ?></h2>
                    <p class="summary-note">Transactions affichées</p>
                </article>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Total des revenus</span>
                        <span class="summary-icon icon-income">
                            <i class="fas fa-arrow-down"></i>
                        </span>
                    </div>
                    <h2 class="summary-amount">
                        <?= number_format($totalRevenus, 0, ',', ' ') ?> Ar
                    </h2>
                    <p class="summary-note">Entrées d'argent affichées</p>
                </article>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Total des dépenses</span>
                        <span class="summary-icon icon-expense">
                            <i class="fas fa-arrow-up"></i>
                        </span>
                    </div>
                    <h2 class="summary-amount">
                        <?= number_format($totalDepenses, 0, ',', ' ') ?> Ar
                    </h2>
                    <p class="summary-note">Sorties d'argent affichées</p>
                </article>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <article class="summary-card">
                    <div class="summary-top">
                        <span class="summary-label">Solde net</span>
                        <span class="summary-icon icon-net">
                            <i class="fas fa-chart-line"></i>
                        </span>
                    </div>
                    <h2 class="summary-amount">
                        <?= number_format($soldeNet, 0, ',', ' ') ?> Ar
                    </h2>
                    <p class="summary-note">Revenus moins dépenses affichés</p>
                </article>
            </div>

        </div>
    </section>

    <!-- Historique et filtres -->
    <section class="content-card">
        <div class="mb-4">
            <h2 class="content-title">Historique des transactions</h2>
            <p class="content-subtitle">
                Recherchez et filtrez vos opérations financières.
            </p>
        </div>

        <form method="GET" action="transactions.php">
            <div class="row g-3 align-items-end">

                <div class="col-12 col-lg-4">
                    <label for="recherche" class="filter-label">Rechercher</label>
                    <input type="search"
                           id="recherche"
                           name="recherche"
                           class="form-control"
                           placeholder="Nom, note, catégorie ou compte..."
                           value="<?= tx_h($recherche) ?>">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="type_filtre" class="filter-label">Type</label>
                    <select name="type_filtre" id="type_filtre" class="form-select">
                        <option value="">Tous</option>
                        <option value="revenu"
                            <?= $typeFiltre === 'revenu' ? 'selected' : '' ?>>
                            Revenus
                        </option>
                        <option value="depense"
                            <?= $typeFiltre === 'depense' ? 'selected' : '' ?>>
                            Dépenses
                        </option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="date_debut" class="filter-label">Du</label>
                    <input type="date"
                           id="date_debut"
                           name="date_debut"
                           class="form-control"
                           value="<?= tx_h($dateDebut) ?>">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="date_fin" class="filter-label">Au</label>
                    <input type="date"
                           id="date_fin"
                           name="date_fin"
                           class="form-control"
                           value="<?= tx_h($dateFin) ?>">
                </div>

                <div class="col-12 col-sm-6 col-lg-2 d-flex gap-2">
                    <button type="submit" class="btn-filter flex-grow-1">
                        <i class="fas fa-search me-1"></i> Filtrer
                    </button>
                    <a href="transactions.php"
                       class="btn-reset"
                       title="Réinitialiser les filtres"
                       aria-label="Réinitialiser les filtres">
                        <i class="fas fa-redo-alt"></i>
                    </a>
                </div>

            </div>
        </form>

        <!-- Tableau des transactions -->
        <div class="table-responsive mt-4">
            <table class="table transactions-table">
                <thead>
                    <tr>
                        <th>Transaction</th>
                        <th>Catégorie</th>
                        <th>Compte</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th class="text-end">Montant</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <div class="empty-icon">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <h4>Aucune transaction pour le moment</h4>
                                <p>
                                    Les revenus et les dépenses correspondant
                                    à vos filtres apparaîtront ici.
                                </p>
                                <button type="button"
                                        class="btn-add-transaction"
                                        data-bs-toggle="modal"
                                        data-bs-target="#transactionModal">
                                    <i class="fas fa-plus"></i>
                                    Ajouter une transaction
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td>
                                <span class="transaction-name">
                                    <?= tx_h($transaction['description']) ?>
                                </span>

                                <?php if (!empty($transaction['note'])): ?>
                                    <div class="small text-secondary">
                                        <?= tx_h($transaction['note']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="transaction-category">
                                    <?= tx_h($transaction['categorie'] ?? 'Sans catégorie') ?>
                                </span>
                            </td>

                            <td><?= tx_h($transaction['compte']) ?></td>
                            <td><?= tx_h($transaction['date']) ?></td>

                            <td>
                                <?php if ($transaction['type'] === 'revenu'): ?>
                                    <span class="badge-income">Revenu</span>
                                <?php else: ?>
                                    <span class="badge-expense">Dépense</span>
                                <?php endif; ?>
                            </td>

                            <td class="text-end">
                                <span class="<?= $transaction['type'] === 'revenu' ? 'amount-income' : 'amount-expense' ?>">
                                    <?= number_format((float) $transaction['montant'], 0, ',', ' ') ?>
                                    <?= tx_h($transaction['devise'] ?: 'Ar') ?>
                                </span>
                            </td>

                            <td class="text-center">
                                <form method="POST"
                                      action="transactions.php"
                                      onsubmit="return confirm('Voulez-vous vraiment supprimer cette transaction ?');">
                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= tx_h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden"
                                           name="transaction_id"
                                           value="<?= (int) $transaction['id'] ?>">

                                    <button type="submit"
                                            class="btn btn-sm btn-outline-danger"
                                            title="Supprimer">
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

<!-- Modal : ajouter une transaction -->
<div class="modal fade"
     id="transactionModal"
     tabindex="-1"
     aria-labelledby="transactionModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">

            <form id="transactionForm" method="POST" action="transactions.php">
                <input type="hidden"
                       name="csrf_token"
                       value="<?= tx_h($csrfToken) ?>">
                <input type="hidden" name="action" value="ajouter">

                <div class="modal-header">
                    <div>
                        <h2 class="modal-title" id="transactionModalLabel">
                            Ajouter une transaction
                        </h2>
                        <p class="content-subtitle mb-0">
                            Renseignez les informations de votre opération.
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
                            <label for="type" class="filter-label">
                                Type de transaction *
                            </label>
                            <select id="type" name="type" class="form-select" required>
                                <option value="depense"
                                    <?= $form['type'] === 'depense' ? 'selected' : '' ?>>
                                    Dépense
                                </option>
                                <option value="revenu"
                                    <?= $form['type'] === 'revenu' ? 'selected' : '' ?>>
                                    Revenu
                                </option>
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="montant" class="filter-label">
                                Montant *
                            </label>
                            <input type="number"
                                   id="montant"
                                   name="montant"
                                   class="form-control"
                                   min="0.01"
                                   step="0.01"
                                   placeholder="Ex. : 50000"
                                   value="<?= tx_h($form['montant']) ?>"
                                   required>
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
                                   placeholder="Ex. : Achat de fournitures"
                                   value="<?= tx_h($form['description']) ?>"
                                   required>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="categorie" class="filter-label">
                                Catégorie *
                            </label>
                            <select id="categorie"
                                    name="categorie"
                                    class="form-select"
                                    required>
                                <option value="">Choisir une catégorie</option>

                                <?php foreach ($categories as $categorie): ?>
                                    <?php
                                    $typeCategorie =
                                        $categorie['category_type'] === 'income'
                                            ? 'revenu'
                                            : 'depense';
                                    ?>

                                    <option value="<?= (int) $categorie['id'] ?>"
                                            data-type="<?= tx_h($typeCategorie) ?>"
                                        <?= (string) $form['categorie'] === (string) $categorie['id'] ? 'selected' : '' ?>>
                                        <?= tx_h($categorie['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="compte" class="filter-label">
                                Compte utilisé *
                            </label>
                            <select id="compte" name="compte" class="form-select" required>
                                <option value="">Choisir un compte</option>

                                <?php foreach ($comptes as $compte): ?>
                                    <option value="<?= (int) $compte['id'] ?>"
                                        <?= (string) $form['compte'] === (string) $compte['id'] ? 'selected' : '' ?>>
                                        <?= tx_h($compte['name']) ?>
                                        (<?= tx_h($compte['currency']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <?php if (empty($comptes)): ?>
                                <small class="text-danger">
                                    Créez d'abord un compte actif dans la page Comptes.
                                </small>
                            <?php endif; ?>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="date_transaction" class="filter-label">
                                Date *
                            </label>
                            <input type="date"
                                   id="date_transaction"
                                   name="date"
                                   class="form-control"
                                   value="<?= tx_h($form['date']) ?>"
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
                                      placeholder="Ajouter une précision..."><?= tx_h($form['note']) ?></textarea>
                        </div>

                    </div>

                    <?php if (empty($categories)): ?>
                        <div class="alert alert-warning mt-4 mb-0">
                            Créez d'abord une catégorie dans la page Catégories.
                        </div>
                    <?php endif; ?>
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
                        Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Présélection du type depuis le tableau de bord.
    const typeInitial = <?= json_encode(
        $typeInitial,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const typeSelect = document.getElementById('type');
    const categorieSelect = document.getElementById('categorie');
    const transactionModalElement = document.getElementById('transactionModal');

    // Afficher uniquement les catégories correspondant au type choisi.
    function filtrerCategories() {
        const typeChoisi = typeSelect.value;
        let categorieSelectionneeDisponible = false;

        Array.from(categorieSelect.options).forEach(function(option) {
            if (option.value === '') {
                option.hidden = false;
                return;
            }

            const correspond = option.dataset.type === typeChoisi;
            option.hidden = !correspond;

            if (correspond && option.selected) {
                categorieSelectionneeDisponible = true;
            }
        });

        if (!categorieSelectionneeDisponible) {
            categorieSelect.value = '';
        }
    }

    typeSelect.addEventListener('change', filtrerCategories);
    filtrerCategories();

    // Rouvrir le formulaire après une erreur de validation.
    <?php if (!empty($erreurs) && ($_POST['action'] ?? '') === 'ajouter'): ?>
        new bootstrap.Modal(transactionModalElement).show();
    <?php elseif ($typeInitial !== ''): ?>
        typeSelect.value = typeInitial;
        filtrerCategories();
        new bootstrap.Modal(transactionModalElement).show();
    <?php endif; ?>
</script>

</body>
</html>
