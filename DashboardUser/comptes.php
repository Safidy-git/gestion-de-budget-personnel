<?php
require_once __DIR__ . '/../includes/theme-init.php';
// ============================================
// 1. INITIALISATION ET SECURITE
// ============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérifier que l'utilisateur est connecté
if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/connexion.php');
    exit;
}

// Connexion à la base de données
require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$pageActive = 'comptes';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

// Jeton de sécurité pour les formulaires
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Messages
$message = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);

$erreur = '';

// ============================================
// 2. TYPES DE COMPTES
// ============================================

$typesComptes = [
    'cash' => [
        'label' => 'Espèces',
        'icone' => 'fa-wallet',
        'couleur' => '#635bdb'
    ],
    'bank' => [
        'label' => 'Compte bancaire',
        'icone' => 'fa-building-columns',
        'couleur' => '#2563eb'
    ],
    'mobile_money' => [
        'label' => 'Mobile Money',
        'icone' => 'fa-mobile-screen-button',
        'couleur' => '#059669'
    ],
    'savings' => [
        'label' => 'Épargne',
        'icone' => 'fa-piggy-bank',
        'couleur' => '#d97706'
    ],
    'investment' => [
        'label' => 'Investissement',
        'icone' => 'fa-chart-line',
        'couleur' => '#7c3aed'
    ],
    'other' => [
        'label' => 'Autre',
        'icone' => 'fa-wallet',
        'couleur' => '#6c757d'
    ]
];

// ============================================
// 3. FONCTIONS UTILITAIRES
// ============================================

function afficherMontant($montant)
{
    return number_format((float) $montant, 0, ',', ' ') . ' Ar';
}

function redirigerComptes()
{
    header('Location: comptes.php');
    exit;
}

// ============================================
// 4. TRAITEMENT DES FORMULAIRES
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Vérifier le jeton de sécurité
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $_SESSION['flash_message'] =
            'Le formulaire a expiré. Veuillez réessayer.';

        redirigerComptes();
    }

    $action = $_POST['action'] ?? '';

    try {

        // ------------------------------------
        // AJOUTER OU MODIFIER UN COMPTE
        // ------------------------------------

        if ($action === 'save') {

            $id = filter_input(
                INPUT_POST,
                'id',
                FILTER_VALIDATE_INT
            );

            $nom = trim($_POST['nom'] ?? '');
            $type = $_POST['type'] ?? '';
            $description = trim($_POST['numero'] ?? '');

            $solde = filter_var(
                $_POST['solde'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            // Vérifier le nom
            if ($nom === '') {
                throw new Exception(
                    'Le nom du compte est obligatoire.'
                );
            }

            if (mb_strlen($nom) > 100) {
                throw new Exception(
                    'Le nom du compte ne doit pas dépasser 100 caractères.'
                );
            }

            // Vérifier le type
            if (!isset($typesComptes[$type])) {
                throw new Exception(
                    'Le type de compte sélectionné est invalide.'
                );
            }

            // Vérifier le solde initial
            if (
                $solde === false ||
                $solde === null ||
                $solde < 0
            ) {
                throw new Exception(
                    'Le solde initial doit être un nombre positif ou nul.'
                );
            }

            // Vérifier la description
            if (mb_strlen($description) > 150) {
                throw new Exception(
                    'La description ne doit pas dépasser 150 caractères.'
                );
            }

            if (!empty($_POST['id']) && !$id) {
                throw new Exception(
                    'Identifiant du compte invalide.'
                );
            }

            // --------------------------------
            // MODIFICATION
            // --------------------------------

            if ($id) {

                $sql = "UPDATE accounts
                        SET name = :name,
                            account_type = :type,
                            description = :description,
                            initial_balance = :balance
                        WHERE id = :id
                          AND user_id = :user_id
                          AND is_active = 1";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'name' => $nom,
                    'type' => $type,
                    'description' => $description !== ''
                        ? $description
                        : null,
                    'balance' => $solde,
                    'id' => $id,
                    'user_id' => $userId
                ]);

                // Vérifier que le compte appartient à l'utilisateur
                $verification = $pdo->prepare(
                    "SELECT id
                     FROM accounts
                     WHERE id = ?
                       AND user_id = ?
                       AND is_active = 1"
                );

                $verification->execute([$id, $userId]);

                if (!$verification->fetch()) {
                    throw new Exception(
                        'Compte introuvable ou inaccessible.'
                    );
                }

                $_SESSION['flash_message'] =
                    'Compte modifié avec succès.';

            } else {

                // --------------------------------
                // AJOUT
                // --------------------------------

                $sql = "INSERT INTO accounts (
                            user_id,
                            name,
                            account_type,
                            initial_balance,
                            currency,
                            description,
                            is_active
                        )
                        VALUES (
                            :user_id,
                            :name,
                            :type,
                            :balance,
                            'MGA',
                            :description,
                            1
                        )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'user_id' => $userId,
                    'name' => $nom,
                    'type' => $type,
                    'balance' => $solde,
                    'description' => $description !== ''
                        ? $description
                        : null
                ]);

                $_SESSION['flash_message'] =
                    'Compte ajouté avec succès.';
            }

            redirigerComptes();
        }

        // ------------------------------------
        // SUPPRESSION D'UN COMPTE
        // ------------------------------------

        if ($action === 'delete') {

            $id = filter_input(
                INPUT_POST,
                'id',
                FILTER_VALIDATE_INT
            );

            if (!$id) {
                throw new Exception(
                    'Identifiant du compte invalide.'
                );
            }

            // Vérifier que le compte appartient à l'utilisateur
            $verification = $pdo->prepare(
                "SELECT id
                 FROM accounts
                 WHERE id = ?
                   AND user_id = ?
                   AND is_active = 1"
            );

            $verification->execute([$id, $userId]);

            if (!$verification->fetch()) {
                throw new Exception(
                    'Compte introuvable ou déjà supprimé.'
                );
            }

            try {

                // Suppression physique si aucune opération ne bloque
                $suppression = $pdo->prepare(
                    "DELETE FROM accounts
                     WHERE id = ?
                       AND user_id = ?"
                );

                $suppression->execute([$id, $userId]);

                $_SESSION['flash_message'] =
                    'Compte supprimé avec succès.';

            } catch (PDOException $e) {

                // Conserver l'historique financier
                error_log($e->getMessage());

                $desactivation = $pdo->prepare(
                    "UPDATE accounts
                     SET is_active = 0
                     WHERE id = ?
                       AND user_id = ?"
                );

                $desactivation->execute([$id, $userId]);

                $_SESSION['flash_message'] =
                    'Ce compte est lié à des opérations financières. '
                    . 'Il a été désactivé afin de conserver l’historique.';
            }

            redirigerComptes();
        }

    } catch (PDOException $e) {

        error_log($e->getMessage());

        $erreur =
            'Une erreur de base de données est survenue. '
            . 'Vérifiez la structure des tables.';

    } catch (Exception $e) {

        $erreur = $e->getMessage();
    }
}

// ============================================
// 5. RECUPERATION DES COMPTES ET SOLDES
// ============================================

$sql = "SELECT
            a.id,
            a.name,
            a.account_type,
            a.description,
            a.initial_balance,
            a.currency,

            (
                a.initial_balance

                + COALESCE((
                    SELECT SUM(t.amount)
                    FROM transactions t
                    WHERE t.account_id = a.id
                      AND t.user_id = a.user_id
                      AND t.transaction_type = 'income'
                ), 0)

                - COALESCE((
                    SELECT SUM(t.amount)
                    FROM transactions t
                    WHERE t.account_id = a.id
                      AND t.user_id = a.user_id
                      AND t.transaction_type = 'expense'
                ), 0)

                - COALESCE((
                    SELECT SUM(t.amount)
                    FROM transactions t
                    WHERE t.account_id = a.id
                      AND t.user_id = a.user_id
                      AND t.transaction_type = 'transfer'
                ), 0)

                + COALESCE((
                    SELECT SUM(t.amount)
                    FROM transactions t
                    WHERE t.destination_account_id = a.id
                      AND t.user_id = a.user_id
                      AND t.transaction_type = 'transfer'
                ), 0)

            ) AS current_balance

        FROM accounts a

        WHERE a.user_id = :user_id
          AND a.is_active = 1

        ORDER BY a.created_at DESC";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'user_id' => $userId
]);

$lignesComptes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$comptes = [];

foreach ($lignesComptes as $ligne) {

    $type = $ligne['account_type'];

    $apparence = $typesComptes[$type]
        ?? $typesComptes['other'];

    $comptes[] = [
        'id' => (int) $ligne['id'],
        'nom' => $ligne['name'],
        'type' => $apparence['label'],
        'type_db' => $type,
        'numero' => $ligne['description'] ?? '',
        'solde' => (float) $ligne['current_balance'],
        'solde_initial' => (float) $ligne['initial_balance'],
        'icone' => $apparence['icone'],
        'couleur' => $apparence['couleur'],
        'currency' => $ligne['currency']
    ];
}

// Calcul du solde total
$totalSolde = 0;

foreach ($comptes as $compte) {
    $totalSolde += $compte['solde'];
}

$nombreComptes = count($comptes);

// ============================================
// 6. RECUPERATION DES DERNIERS MOUVEMENTS
// ============================================

$sqlMouvements = "SELECT
                      t.id,
                      t.title,
                      t.transaction_type,
                      t.amount,
                      t.transaction_date,
                      a.name AS account_name,
                      da.name AS destination_account_name

                  FROM transactions t

                  INNER JOIN accounts a
                      ON a.id = t.account_id

                  LEFT JOIN accounts da
                      ON da.id = t.destination_account_id

                  WHERE t.user_id = :user_id

                  ORDER BY t.transaction_date DESC, t.id DESC

                  LIMIT 5";

$stmtMouvements = $pdo->prepare($sqlMouvements);

$stmtMouvements->execute([
    'user_id' => $userId
]);

$mouvements = $stmtMouvements->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Comptes | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/comptes.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php
// Réutilisation de la sidebar commune
require_once __DIR__ . '/../includes/Sidebar.php';
?>

<main class="accounts-main">

    <!-- MESSAGES -->
    <?php if ($message !== ''): ?>
        <div class="alert alert-success" role="alert">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($erreur !== ''): ?>
        <div class="alert alert-danger" role="alert">
            <?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <!-- EN-TETE -->
    <section class="page-header">
        <div>
            <span class="page-eyebrow">GESTION FINANCIÈRE</span>

            <h1>Mes comptes</h1>

            <p>
                Retrouvez vos soldes et gérez les comptes utilisés
                pour vos revenus et vos dépenses.
            </p>
        </div>

        <button type="button"
                class="btn-primary-account"
                data-bs-toggle="modal"
                data-bs-target="#modalCompte">

            <i class="fas fa-plus"></i>
            Ajouter un compte
        </button>
    </section>

    <!-- RESUME -->
    <section class="row g-4 account-stats">

        <div class="col-12 col-md-6 col-xl-4">
            <div class="stat-card">

                <div class="stat-icon purple">
                    <i class="fas fa-wallet"></i>
                </div>

                <div class="stat-label">Solde total</div>

                <div class="stat-value">
                    <?= htmlspecialchars(afficherMontant($totalSolde), ENT_QUOTES, 'UTF-8') ?>
                </div>

                <div class="stat-description">
                    Argent disponible sur vos comptes
                </div>

            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="stat-card">

                <div class="stat-icon blue">
                    <i class="fas fa-building-columns"></i>
                </div>

                <div class="stat-label">Nombre de comptes</div>

                <div class="stat-value">
                    <?= $nombreComptes ?>
                </div>

                <div class="stat-description">
                    Comptes enregistrés
                </div>

            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="stat-card">

                <div class="stat-icon green">
                    <i class="fas fa-chart-pie"></i>
                </div>

                <div class="stat-label">Solde moyen</div>

                <div class="stat-value">
                    <?= htmlspecialchars(
                        afficherMontant(
                            $nombreComptes > 0
                                ? $totalSolde / $nombreComptes
                                : 0
                        ),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

                <div class="stat-description">
                    Moyenne par compte
                </div>

            </div>
        </div>

    </section>

    <!-- LISTE DES COMPTES -->
    <section class="accounts-panel">

        <div class="panel-header">

            <div>
                <h2>Tous mes comptes</h2>
                <p>Consultez le solde de chaque compte.</p>
            </div>

            <span class="account-count">
                <?= $nombreComptes ?> compte(s)
            </span>

        </div>

        <div class="row g-4 accounts-grid">

            <?php if (empty($comptes)): ?>

                <div class="col-12">
                    <div class="empty-state">

                        <div class="empty-icon">
                            <i class="fas fa-wallet"></i>
                        </div>

                        <h3>Aucun compte enregistré</h3>

                        <p>
                            Ajoutez votre premier compte pour commencer
                            à suivre votre argent.
                        </p>

                        <button type="button"
                                class="btn-primary-account"
                                data-bs-toggle="modal"
                                data-bs-target="#modalCompte">

                            <i class="fas fa-plus"></i>
                            Ajouter un compte
                        </button>

                    </div>
                </div>

            <?php else: ?>

                <?php foreach ($comptes as $compte): ?>

                    <div class="col-12 col-md-6 col-xl-4">

                        <article class="account-card">

                            <div class="account-card-header">

                                <div class="account-icon"
                                     style="--account-color: <?= htmlspecialchars($compte['couleur'], ENT_QUOTES, 'UTF-8') ?>">

                                    <i class="fas <?= htmlspecialchars($compte['icone'], ENT_QUOTES, 'UTF-8') ?>"></i>
                                </div>

                                <div class="dropdown">

                                    <button
                                        class="btn-account-menu"
                                        type="button"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false"
                                        aria-label="Actions du compte">

                                        <i class="fas fa-ellipsis"></i>
                                    </button>

                                    <ul class="dropdown-menu dropdown-menu-end">

                                        <!-- MODIFIER -->
                                        <li>
                                            <button
                                                class="dropdown-item btn-edit-account"
                                                type="button"
                                                data-id="<?= (int) $compte['id'] ?>"
                                                data-nom="<?= htmlspecialchars($compte['nom'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-type="<?= htmlspecialchars($compte['type_db'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-numero="<?= htmlspecialchars($compte['numero'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-solde="<?= htmlspecialchars((string) $compte['solde_initial'], ENT_QUOTES, 'UTF-8') ?>">

                                                <i class="fas fa-pen me-2"></i>
                                                Modifier
                                            </button>
                                        </li>

                                        <!-- SUPPRIMER -->
                                        <li>
                                            <button
                                                class="dropdown-item text-danger btn-delete-account"
                                                type="button"
                                                data-id="<?= (int) $compte['id'] ?>"
                                                data-nom="<?= htmlspecialchars($compte['nom'], ENT_QUOTES, 'UTF-8') ?>">

                                                <i class="fas fa-trash me-2"></i>
                                                Supprimer
                                            </button>
                                        </li>

                                    </ul>
                                </div>

                            </div>

                            <div class="account-type">
                                <?= htmlspecialchars($compte['type'], ENT_QUOTES, 'UTF-8') ?>
                            </div>

                            <h3>
                                <?= htmlspecialchars($compte['nom'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>

                            <p class="account-description">
                                <?= htmlspecialchars($compte['numero'], ENT_QUOTES, 'UTF-8') ?>
                            </p>

                            <div class="account-balance-label">
                                Solde actuel
                            </div>

                            <div class="account-balance">
                                <?= htmlspecialchars(afficherMontant($compte['solde']), ENT_QUOTES, 'UTF-8') ?>
                            </div>

                            <div class="account-card-footer">

                                <span>
                                    <i class="fas fa-circle-check"></i>
                                    Compte personnel
                                </span>

                                <button
                                    type="button"
                                    class="btn-view-account"
                                    data-nom="<?= htmlspecialchars($compte['nom'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-type="<?= htmlspecialchars($compte['type'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-solde="<?= htmlspecialchars(afficherMontant($compte['solde']), ENT_QUOTES, 'UTF-8') ?>"
                                    data-description="<?= htmlspecialchars($compte['numero'], ENT_QUOTES, 'UTF-8') ?>">

                                    Détails
                                    <i class="fas fa-arrow-right"></i>
                                </button>

                            </div>

                        </article>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>
    </section>

    <!-- HISTORIQUE DES MOUVEMENTS -->
    <section class="movements-panel">

        <div class="panel-header">

            <div>
                <h2>Derniers mouvements</h2>
                <p>Les dernières opérations sur vos comptes.</p>
            </div>

            <a href="transactions.php" class="btn-see-all">
                Voir les transactions
                <i class="fas fa-arrow-right"></i>
            </a>

        </div>

        <?php if (empty($mouvements)): ?>

            <div class="empty-movements">
                <i class="fas fa-receipt"></i>

                <p>
                    Aucune transaction enregistrée pour le moment.
                </p>
            </div>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>Opération</th>
                            <th>Compte</th>
                            <th>Date</th>
                            <th class="text-end">Montant</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($mouvements as $mouvement): ?>

                            <?php
                            $typeMouvement = $mouvement['transaction_type'];

                            $signe = $typeMouvement === 'income'
                                ? '+'
                                : ($typeMouvement === 'expense' ? '-' : '');

                            $nomTypeMouvement = $typeMouvement === 'income'
                                ? 'Revenu'
                                : ($typeMouvement === 'expense'
                                    ? 'Dépense'
                                    : 'Transfert');
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars(
                                            $mouvement['title'] ?: $nomTypeMouvement,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </strong>

                                    <div class="small text-muted">
                                        <?= htmlspecialchars($nomTypeMouvement, ENT_QUOTES, 'UTF-8') ?>
                                    </div>

                                    <?php if (
                                        $typeMouvement === 'transfer' &&
                                        !empty($mouvement['destination_account_name'])
                                    ): ?>
                                        <div class="small text-muted">
                                            Vers
                                            <?= htmlspecialchars(
                                                $mouvement['destination_account_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($mouvement['account_name'], ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        date(
                                            'd/m/Y H:i',
                                            strtotime($mouvement['transaction_date'])
                                        ),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </td>

                                <td class="text-end">
                                    <strong>
                                        <?= htmlspecialchars(
                                            $signe . afficherMontant($mouvement['amount']),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </strong>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>
                </table>

            </div>

        <?php endif; ?>

    </section>

</main>

<!-- ==========================================
     MODALE AJOUT / MODIFICATION
=========================================== -->

<div class="modal fade"
     id="modalCompte"
     tabindex="-1"
     aria-labelledby="modalCompteLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content account-modal">

            <div class="modal-header">

                <div>
                    <h2 class="modal-title" id="modalCompteLabel">
                        Ajouter un compte
                    </h2>

                    <p>Renseignez les informations du compte.</p>
                </div>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Fermer">
                </button>

            </div>

            <form id="formCompte"
                  method="POST"
                  action="comptes.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                <input type="hidden" name="action" value="save">

                <div class="modal-body">

                    <input type="hidden" name="id" id="compte_id">

                    <div class="mb-3">

                        <label for="nom_compte" class="form-label">
                            Nom du compte *
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="nom_compte"
                            name="nom"
                            maxlength="100"
                            placeholder="Ex. : Mon compte principal"
                            required>

                    </div>

                    <div class="mb-3">

                        <label for="type_compte" class="form-label">
                            Type de compte *
                        </label>

                        <select
                            class="form-select"
                            id="type_compte"
                            name="type"
                            required>

                            <option value="cash">Espèces</option>
                            <option value="bank">Compte bancaire</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="savings">Épargne</option>
                            <option value="investment">Investissement</option>
                            <option value="other">Autre</option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label for="numero_compte" class="form-label">
                            Description du compte
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="numero_compte"
                            name="numero"
                            maxlength="150"
                            placeholder="Ex. : Portefeuille quotidien">

                    </div>

                    <div class="mb-3">

                        <label for="solde_initial" class="form-label">
                            Solde initial (Ar) *
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="solde_initial"
                            name="solde"
                            min="0"
                            step="1"
                            placeholder="Ex. : 100000"
                            required>

                    </div>

                    <div class="form-notice">
                        <i class="fas fa-info-circle"></i>
                        Le solde initial sert de point de départ au calcul
                        du solde actuel.
                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn-cancel"
                        data-bs-dismiss="modal">

                        Annuler
                    </button>

                    <button type="submit" class="btn-primary-account">
                        <i class="fas fa-save"></i>
                        Enregistrer le compte
                    </button>

                </div>

            </form>

        </div>
    </div>
</div>

<!-- ==========================================
     FORMULAIRE DE SUPPRESSION
=========================================== -->

<form id="formSuppression"
      method="POST"
      action="comptes.php"
      hidden>

    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

    <input type="hidden" name="action" value="delete">

    <input type="hidden" name="id" id="suppression_compte_id">

</form>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
// ============================================
// MODIFIER UN COMPTE
// ============================================

document.querySelectorAll('.btn-edit-account').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        const formulaire = document.getElementById('formCompte');

        formulaire.reset();

        document.getElementById('compte_id').value = this.dataset.id;
        document.getElementById('nom_compte').value = this.dataset.nom;
        document.getElementById('type_compte').value = this.dataset.type;
        document.getElementById('numero_compte').value = this.dataset.numero;
        document.getElementById('solde_initial').value = this.dataset.solde;

        document.getElementById('modalCompteLabel').textContent =
            'Modifier le compte';

        bootstrap.Modal.getOrCreateInstance(
            document.getElementById('modalCompte')
        ).show();

    });

});

// ============================================
// PREPARER UN NOUVEAU COMPTE
// ============================================

document.querySelectorAll('[data-bs-target="#modalCompte"]').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        document.getElementById('formCompte').reset();

        document.getElementById('compte_id').value = '';

        document.getElementById('modalCompteLabel').textContent =
            'Ajouter un compte';

    });

});

// ============================================
// SUPPRIMER UN COMPTE
// ============================================

document.querySelectorAll('.btn-delete-account').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        const nom = this.dataset.nom;
        const id = this.dataset.id;

        if (confirm('Voulez-vous supprimer le compte « ' + nom + ' » ?')) {

            document.getElementById('suppression_compte_id').value = id;

            document.getElementById('formSuppression').submit();

        }

    });

});

// ============================================
// AFFICHER LES DETAILS D'UN COMPTE
// ============================================

document.querySelectorAll('.btn-view-account').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        alert(
            'Compte : ' + this.dataset.nom +
            '\nType : ' + this.dataset.type +
            '\nDescription : ' + (this.dataset.description || 'Aucune') +
            '\nSolde actuel : ' + this.dataset.solde
        );

    });

});
</script>

</body>
</html>