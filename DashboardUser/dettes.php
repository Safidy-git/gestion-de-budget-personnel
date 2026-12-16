
<?php
// declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../includes/theme-init.php';
require_once __DIR__ . '/../config/database.php';

$pageActive = 'dettes';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';
$userId = (int) $_SESSION['user_id'];

if (!isset($pdo) || !$pdo instanceof PDO) {
    exit('Erreur : la connexion PDO ($pdo) est introuvable dans config/database.php.');
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function montantAr($montant): string
{
    return number_format((float) $montant, 0, ',', ' ') . ' Ar';
}

function redirigerDettes(): never
{
    header('Location: dettes.php');
    exit;
}

if (empty($_SESSION['csrf_dettes'])) {
    $_SESSION['csrf_dettes'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_dettes'];
$erreurs = [];
$succes = $_SESSION['flash_dettes'] ?? '';
unset($_SESSION['flash_dettes']);

try {
    /*
    |--------------------------------------------------------------------------
    | Création des tables nécessaires
    |--------------------------------------------------------------------------
    */

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS dettes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            nom VARCHAR(190) NOT NULL,
            personne VARCHAR(190) NOT NULL,
            type ENUM('dette','credit') NOT NULL,
            montant_initial DECIMAL(15,2) NOT NULL,
            date_echeance DATE NOT NULL,
            description TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_dettes_user (user_id),
            INDEX idx_dettes_echeance (date_echeance)
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS dette_paiements (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            dette_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            compte_id INT UNSIGNED NOT NULL,
            transaction_id INT UNSIGNED NULL,
            montant DECIMAL(15,2) NOT NULL,
            date_paiement DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_paiements_dette (dette_id),
            INDEX idx_paiements_user (user_id),
            CONSTRAINT fk_paiements_dette
                FOREIGN KEY (dette_id)
                REFERENCES dettes(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci
    ");

    /*
    |--------------------------------------------------------------------------
    | Traitement des formulaires
    |--------------------------------------------------------------------------
    */

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!hash_equals(
            $csrf,
            (string) ($_POST['csrf_token'] ?? '')
        )) {
            throw new RuntimeException(
                'La session du formulaire a expiré. Rechargez la page puis réessayez.'
            );
        }

        $action = (string) ($_POST['action'] ?? '');

        /*
        |--------------------------------------------------------------------------
        | Ajouter ou modifier une dette / un crédit
        |--------------------------------------------------------------------------
        */

        if ($action === 'enregistrer') {

            $id = (int) ($_POST['id'] ?? 0);
            $nom = trim((string) ($_POST['nom'] ?? ''));
            $personne = trim((string) ($_POST['personne'] ?? ''));
            $type = (string) ($_POST['type'] ?? 'dette');

            $montantInitial = filter_var(
                $_POST['montant_initial'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            $dateEcheance = (string) ($_POST['date_echeance'] ?? '');
            $description = trim((string) ($_POST['description'] ?? ''));

            if ($nom === '' || mb_strlen($nom) > 190) {
                throw new RuntimeException(
                    'Le nom est obligatoire et doit contenir au maximum 190 caractères.'
                );
            }

            if ($personne === '' || mb_strlen($personne) > 190) {
                throw new RuntimeException(
                    'La personne ou l’organisme est obligatoire (190 caractères maximum).'
                );
            }

            if (!in_array($type, ['dette', 'credit'], true)) {
                throw new RuntimeException(
                    'Le type d’opération est invalide.'
                );
            }

            if ($montantInitial === false || $montantInitial <= 0) {
                throw new RuntimeException(
                    'Le montant initial doit être supérieur à zéro.'
                );
            }

            $date = DateTime::createFromFormat('Y-m-d', $dateEcheance);

            if (!$date || $date->format('Y-m-d') !== $dateEcheance) {
                throw new RuntimeException(
                    'Veuillez choisir une date d’échéance valide.'
                );
            }

            if ($id > 0) {

                // Vérifier que l'opération appartient à l'utilisateur connecté.
                $stmt = $pdo->prepare("
                    SELECT id, montant_initial
                    FROM dettes
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([$id, $userId]);
                $existante = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existante) {
                    throw new RuntimeException(
                        'Cette opération est introuvable.'
                    );
                }

                // Calculer le total des règlements déjà effectués.
                $stmt = $pdo->prepare("
                    SELECT COALESCE(SUM(montant), 0)
                    FROM dette_paiements
                    WHERE dette_id = ? AND user_id = ?
                ");

                $stmt->execute([$id, $userId]);
                $dejaPaye = (float) $stmt->fetchColumn();

                if ((float) $montantInitial < $dejaPaye) {
                    throw new RuntimeException(
                        'Le montant initial ne peut pas être inférieur aux règlements déjà enregistrés (' .
                        montantAr($dejaPaye) . ').'
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE dettes
                    SET nom = ?,
                        personne = ?,
                        type = ?,
                        montant_initial = ?,
                        date_echeance = ?,
                        description = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $nom,
                    $personne,
                    $type,
                    $montantInitial,
                    $dateEcheance,
                    $description ?: null,
                    $id,
                    $userId
                ]);

                $_SESSION['flash_dettes'] =
                    'Opération modifiée avec succès.';

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO dettes (
                        user_id,
                        nom,
                        personne,
                        type,
                        montant_initial,
                        date_echeance,
                        description
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $nom,
                    $personne,
                    $type,
                    $montantInitial,
                    $dateEcheance,
                    $description ?: null
                ]);

                $_SESSION['flash_dettes'] =
                    'Opération ajoutée avec succès.';
            }

            redirigerDettes();
        }

        /*
        |--------------------------------------------------------------------------
        | Enregistrer un remboursement ou une somme reçue
        |--------------------------------------------------------------------------
        */

        if ($action === 'paiement') {

            $detteId = (int) ($_POST['dette_id'] ?? 0);
            $compteId = (int) ($_POST['compte_id'] ?? 0);

            $montant = filter_var(
                $_POST['montant'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            $datePaiement = (string) (
                $_POST['date_paiement'] ?? date('Y-m-d')
            );

            if ($detteId <= 0 || $compteId <= 0) {
                throw new RuntimeException(
                    'Sélectionnez une opération et un compte valides.'
                );
            }

            if ($montant === false || $montant <= 0) {
                throw new RuntimeException(
                    'Le montant du règlement doit être supérieur à zéro.'
                );
            }

            $date = DateTime::createFromFormat('Y-m-d', $datePaiement);

            if (!$date || $date->format('Y-m-d') !== $datePaiement) {
                throw new RuntimeException(
                    'La date du règlement est invalide.'
                );
            }

            $pdo->beginTransaction();

            // Verrouiller l'opération pendant le règlement.
            $stmt = $pdo->prepare("
                SELECT *
                FROM dettes
                WHERE id = ? AND user_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$detteId, $userId]);
            $operation = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$operation) {
                throw new RuntimeException(
                    'Cette opération est introuvable.'
                );
            }

            // Montant déjà réglé.
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(montant), 0)
                FROM dette_paiements
                WHERE dette_id = ? AND user_id = ?
            ");

            $stmt->execute([$detteId, $userId]);
            $dejaPaye = (float) $stmt->fetchColumn();

            $reste = max(
                0,
                (float) $operation['montant_initial'] - $dejaPaye
            );

            if ((float) $montant > $reste) {
                throw new RuntimeException(
                    'Le règlement dépasse le montant restant (' .
                    montantAr($reste) . ').'
                );
            }

            // Vérifier le compte utilisé.
            $stmt = $pdo->prepare("
                SELECT id, name, initial_balance, is_active
                FROM accounts
                WHERE id = ? AND user_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$compteId, $userId]);
            $compte = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$compte || (int) $compte['is_active'] !== 1) {
                throw new RuntimeException(
                    'Le compte sélectionné est introuvable ou inactif.'
                );
            }

            /*
             * Calcul du solde :
             * solde initial + revenus - dépenses
             * + transferts entrants - transferts sortants.
             */

            $stmt = $pdo->prepare("
                SELECT COALESCE(
                    SUM(
                        CASE
                            WHEN transaction_type = 'income'
                                THEN amount

                            WHEN transaction_type = 'expense'
                                THEN -amount

                            WHEN transaction_type = 'transfer'
                                 AND destination_account_id = ?
                                THEN amount

                            WHEN transaction_type = 'transfer'
                                 AND account_id = ?
                                THEN -amount

                            ELSE 0
                        END
                    ),
                    0
                )
                FROM transactions
                WHERE user_id = ?
                  AND (
                      account_id = ?
                      OR destination_account_id = ?
                  )
            ");

            $stmt->execute([
                $compteId,
                $compteId,
                $userId,
                $compteId,
                $compteId
            ]);

            $solde = (float) $compte['initial_balance']
                + (float) $stmt->fetchColumn();

            // Un remboursement sort de l'argent du compte.
            if (
                $operation['type'] === 'dette'
                && (float) $montant > $solde
            ) {
                throw new RuntimeException(
                    'Solde insuffisant sur ce compte. Solde disponible : ' .
                    montantAr($solde) . '.'
                );
            }

            /*
             * Une dette remboursée produit une dépense.
             * Un crédit récupéré produit un revenu.
             */

            $typeTransaction = $operation['type'] === 'dette'
                ? 'expense'
                : 'income';

            $titreTransaction = (
                $operation['type'] === 'dette'
                    ? 'Remboursement : '
                    : 'Récupération : '
            ) . $operation['nom'];

            $descriptionTransaction =
                'Règlement lié à l’opération n°' . $detteId .
                ' (' . $operation['personne'] . ')';

            // Ajouter la transaction financière.
            $stmt = $pdo->prepare("
                INSERT INTO transactions (
                    user_id,
                    account_id,
                    destination_account_id,
                    category_id,
                    recurrence_id,
                    title,
                    transaction_type,
                    amount,
                    transaction_date,
                    description,
                    reference_number,
                    created_at,
                    updated_at
                )
                VALUES (
                    ?, ?, NULL, NULL, NULL, ?, ?, ?, ?, ?, NULL, NOW(), NOW()
                )
            ");

            $stmt->execute([
                $userId,
                $compteId,
                $titreTransaction,
                $typeTransaction,
                $montant,
                $datePaiement,
                $descriptionTransaction
            ]);

            $transactionId = (int) $pdo->lastInsertId();

            // Garder l'historique du règlement lié à l'opération.
            $stmt = $pdo->prepare("
                INSERT INTO dette_paiements (
                    dette_id,
                    user_id,
                    compte_id,
                    transaction_id,
                    montant,
                    date_paiement
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $detteId,
                $userId,
                $compteId,
                $transactionId,
                $montant,
                $datePaiement
            ]);

            $pdo->commit();

            $_SESSION['flash_dettes'] =
                $operation['type'] === 'dette'
                    ? 'Remboursement enregistré et dépense ajoutée aux transactions.'
                    : 'Montant reçu enregistré et revenu ajouté aux transactions.';

            redirigerDettes();
        }

        /*
        |--------------------------------------------------------------------------
        | Supprimer une opération
        |--------------------------------------------------------------------------
        */

        if ($action === 'supprimer') {

            $id = (int) ($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new RuntimeException('Opération invalide.');
            }

            $stmt = $pdo->prepare("
                SELECT id
                FROM dettes
                WHERE id = ? AND user_id = ?
            ");

            $stmt->execute([$id, $userId]);

            if (!$stmt->fetchColumn()) {
                throw new RuntimeException(
                    'Cette opération est introuvable.'
                );
            }

            // Préserver l'historique financier.
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM dette_paiements
                WHERE dette_id = ? AND user_id = ?
            ");

            $stmt->execute([$id, $userId]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new RuntimeException(
                    'Impossible de supprimer une opération ayant des règlements. Conservez son historique.'
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM dettes
                WHERE id = ? AND user_id = ?
            ");

            $stmt->execute([$id, $userId]);

            $_SESSION['flash_dettes'] = 'Opération supprimée.';
            redirigerDettes();
        }

        throw new RuntimeException('Action inconnue.');
    }

    /*
    |--------------------------------------------------------------------------
    | Récupérer les comptes actifs
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id, name, account_type, initial_balance
        FROM accounts
        WHERE user_id = ? AND is_active = 1
        ORDER BY name
    ");

    $stmt->execute([$userId]);
    $comptes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($comptes as &$compte) {

        $stmtSolde = $pdo->prepare("
            SELECT COALESCE(
                SUM(
                    CASE
                        WHEN transaction_type = 'income'
                            THEN amount

                        WHEN transaction_type = 'expense'
                            THEN -amount

                        WHEN transaction_type = 'transfer'
                             AND destination_account_id = ?
                            THEN amount

                        WHEN transaction_type = 'transfer'
                             AND account_id = ?
                            THEN -amount

                        ELSE 0
                    END
                ),
                0
            )
            FROM transactions
            WHERE user_id = ?
              AND (
                  account_id = ?
                  OR destination_account_id = ?
              )
        ");

        $stmtSolde->execute([
            $compte['id'],
            $compte['id'],
            $userId,
            $compte['id'],
            $compte['id']
        ]);

        $compte['solde'] = (float) $compte['initial_balance']
            + (float) $stmtSolde->fetchColumn();
    }

    unset($compte);

    /*
    |--------------------------------------------------------------------------
    | Récupérer les dettes, crédits et règlements
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            d.*,
            COALESCE(p.total_paye, 0) AS montant_paye
        FROM dettes d

        LEFT JOIN (
            SELECT
                dette_id,
                user_id,
                SUM(montant) AS total_paye
            FROM dette_paiements
            GROUP BY dette_id, user_id
        ) p
            ON p.dette_id = d.id
            AND p.user_id = d.user_id

        WHERE d.user_id = ?

        ORDER BY
            (
                d.date_echeance < CURDATE()
                AND d.montant_initial > COALESCE(p.total_paye, 0)
            ) DESC,
            d.date_echeance ASC,
            d.created_at DESC
    ");

    $stmt->execute([$userId]);
    $operations = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    if (
        isset($pdo)
        && $pdo instanceof PDO
        && $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    $erreurs[] = $e instanceof PDOException
        ? 'Une erreur de base de données est survenue. Vérifiez le schéma SQL.'
        : $e->getMessage();

    $comptes = $comptes ?? [];
    $operations = $operations ?? [];
}

/*
|--------------------------------------------------------------------------
| Calcul des indicateurs
|--------------------------------------------------------------------------
*/

$totalDettes = 0.0;
$totalCredits = 0.0;
$totalPayeDettes = 0.0;
$totalRecuCredits = 0.0;
$dettesEnCours = 0;
$creditsEnCours = 0;

foreach ($operations as &$operation) {

    $operation['montant_initial'] =
        (float) $operation['montant_initial'];

    $operation['montant_paye'] =
        (float) $operation['montant_paye'];

    $operation['reste'] = max(
        0,
        $operation['montant_initial'] - $operation['montant_paye']
    );

    $operation['progression'] =
        $operation['montant_initial'] > 0
            ? min(
                100,
                (int) round(
                    ($operation['montant_paye'] /
                    $operation['montant_initial']) * 100
                )
            )
            : 0;

    $operation['termine'] = $operation['reste'] <= 0;

    $operation['statut_filtre'] = $operation['termine']
        ? 'termine'
        : 'encours';

    if ($operation['type'] === 'dette') {

        $totalDettes += $operation['reste'];
        $totalPayeDettes += $operation['montant_paye'];

        if (!$operation['termine']) {
            $dettesEnCours++;
        }

    } else {

        $totalCredits += $operation['reste'];
        $totalRecuCredits += $operation['montant_paye'];

        if (!$operation['termine']) {
            $creditsEnCours++;
        }
    }
}

unset($operation);

$totalOperations = count($operations);
$totalRestant = $totalDettes + $totalCredits;
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dettes et crédits | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/dettes.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="main-content">

    <!-- En-tête -->
    <div class="page-header">
        <div>
            <p class="page-subtitle">SUIVI DES ENGAGEMENTS FINANCIERS</p>

            <h1>Dettes et crédits</h1>

            <p class="text-muted mb-0">
                Suivez vos remboursements et l'argent que vous devez recevoir.
            </p>
        </div>

        <button type="button"
                class="btn btn-primary btn-add"
                id="btnNouvelleOperation"
                data-bs-toggle="modal"
                data-bs-target="#modalOperation">

            <i class="fas fa-plus me-2"></i>
            Ajouter une opération
        </button>
    </div>

    <!-- Messages -->
    <?php if ($succes): ?>
        <div class="alert alert-success alert-dismissible fade show"
             role="alert">

            <?= h($succes) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <?php foreach ($erreurs as $erreur): ?>
        <div class="alert alert-danger" role="alert">
            <?= h($erreur) ?>
        </div>
    <?php endforeach; ?>

    <!-- Cartes de résumé -->
    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-red">
                    <i class="fas fa-arrow-up"></i>
                </div>

                <p class="summary-label">Dettes restantes</p>

                <h3><?= montantAr($totalDettes) ?></h3>

                <span class="summary-description">
                    <?= $dettesEnCours ?> dette(s) à rembourser
                </span>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-green">
                    <i class="fas fa-arrow-down"></i>
                </div>

                <p class="summary-label">Crédits à recevoir</p>

                <h3><?= montantAr($totalCredits) ?></h3>

                <span class="summary-description">
                    <?= $creditsEnCours ?> somme(s) à récupérer
                </span>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-blue">
                    <i class="fas fa-wallet"></i>
                </div>

                <p class="summary-label">Total restant</p>

                <h3><?= montantAr($totalRestant) ?></h3>

                <span class="summary-description">
                    Dettes et crédits encore ouverts
                </span>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-purple">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>

                <p class="summary-label">Opérations suivies</p>

                <h3><?= $totalOperations ?></h3>

                <span class="summary-description">
                    Dettes et crédits enregistrés
                </span>
            </div>
        </div>

    </div>

    <!-- Explication des types -->
    <div class="row g-3 mb-4">

        <div class="col-lg-6">
            <div class="type-info type-info-debt">
                <div class="type-info-icon">
                    <i class="fas fa-hand-holding-usd"></i>
                </div>

                <div>
                    <h3>Mes dettes</h3>

                    <p>
                        L'argent que vous devez rembourser à une personne
                        ou à un organisme.
                    </p>

                    <strong><?= montantAr($totalDettes) ?></strong>
                    <span> restant à payer</span>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="type-info type-info-credit">
                <div class="type-info-icon">
                    <i class="fas fa-coins"></i>
                </div>

                <div>
                    <h3>Mes crédits à recevoir</h3>

                    <p>
                        L'argent que d'autres personnes doivent vous
                        rembourser.
                    </p>

                    <strong><?= montantAr($totalCredits) ?></strong>
                    <span> restant à recevoir</span>
                </div>
            </div>
        </div>

    </div>

    <!-- Recherche et filtres -->
    <div class="filter-card">
        <div class="row g-3 align-items-center">

            <div class="col-lg-5">
                <div class="search-box">
                    <i class="fas fa-search"></i>

                    <input type="text"
                           id="rechercheOperation"
                           class="form-control"
                           placeholder="Rechercher par nom ou personne...">
                </div>
            </div>

            <div class="col-lg-3">
                <select id="filtreType" class="form-select">
                    <option value="">Toutes les opérations</option>
                    <option value="dette">Mes dettes</option>
                    <option value="credit">Crédits à recevoir</option>
                </select>
            </div>

            <div class="col-lg-4">
                <select id="filtreStatut" class="form-select">
                    <option value="">Tous les statuts</option>
                    <option value="encours">En cours</option>
                    <option value="termine">Terminées</option>
                </select>
            </div>

        </div>
    </div>

    <!-- Tableau des opérations -->
    <section class="operations-section">

        <div class="section-header">
            <div>
                <h2>Liste des dettes et crédits</h2>
                <p>Consultez les montants et les échéances.</p>
            </div>

            <span class="total-badge" id="nombreOperations">
                <?= $totalOperations ?> opération(s)
            </span>
        </div>

        <div class="table-responsive">
            <table class="table operations-table">

                <thead>
                    <tr>
                        <th>OPÉRATION</th>
                        <th>TYPE</th>
                        <th>MONTANT INITIAL</th>
                        <th>DÉJÀ RÉGLÉ</th>
                        <th>RESTE</th>
                        <th>ÉCHÉANCE</th>
                        <th>STATUT</th>
                        <th>ACTIONS</th>
                    </tr>
                </thead>

                <tbody id="listeOperations">

                <?php foreach ($operations as $operation): ?>

                    <tr
                        data-nom="<?= h(mb_strtolower(
                            $operation['nom'] . ' ' . $operation['personne']
                        )) ?>"
                        data-type="<?= h($operation['type']) ?>"
                        data-statut="<?= h($operation['statut_filtre']) ?>">

                        <td>
                            <div class="operation-cell">

                                <div class="operation-icon <?= $operation['type'] === 'dette'
                                    ? 'debt-icon'
                                    : 'credit-icon' ?>">

                                    <i class="fas <?= $operation['type'] === 'dette'
                                        ? 'fa-arrow-up'
                                        : 'fa-arrow-down' ?>"></i>
                                </div>

                                <div>
                                    <strong>
                                        <?= h($operation['nom']) ?>
                                    </strong>

                                    <small>
                                        <?= h($operation['personne']) ?>
                                    </small>

                                    <?php if (!empty($operation['description'])): ?>
                                        <small>
                                            <?= h($operation['description']) ?>
                                        </small>
                                    <?php endif; ?>
                                </div>

                            </div>
                        </td>

                        <td>
                            <span class="type-badge <?= $operation['type'] === 'dette'
                                ? 'badge-debt'
                                : 'badge-credit' ?>">

                                <?= $operation['type'] === 'dette'
                                    ? 'Dette'
                                    : 'À recevoir' ?>
                            </span>
                        </td>

                        <td>
                            <?= montantAr($operation['montant_initial']) ?>
                        </td>

                        <td>
                            <div class="paid-cell">

                                <strong>
                                    <?= montantAr($operation['montant_paye']) ?>
                                </strong>

                                <div class="progress mini-progress">
                                    <div class="progress-bar <?= $operation['type'] === 'dette'
                                        ? 'bar-debt'
                                        : 'bar-credit' ?>"
                                         style="width: <?= $operation['progression'] ?>%">
                                    </div>
                                </div>

                            </div>
                        </td>

                        <td class="remaining-amount <?= $operation['type'] === 'dette'
                            ? 'text-debt'
                            : 'text-credit' ?>">

                            <?= montantAr($operation['reste']) ?>
                        </td>

                        <td>
                            <?= date(
                                'd/m/Y',
                                strtotime($operation['date_echeance'])
                            ) ?>

                            <?php if (
                                !$operation['termine']
                                && $operation['date_echeance'] < date('Y-m-d')
                            ): ?>
                                <span class="badge bg-danger ms-1">
                                    En retard
                                </span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <span class="status-badge <?= $operation['termine']
                                ? 'status-done'
                                : 'status-pending' ?>">

                                <span class="status-dot"></span>

                                <?= $operation['termine']
                                    ? 'Terminé'
                                    : 'En cours' ?>
                            </span>
                        </td>

                        <td>
                            <div class="action-buttons">

                                <!-- Modifier -->
                                <button type="button"
                                        class="btn-action btn-edit"
                                        title="Modifier"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalOperation"
                                        data-id="<?= (int) $operation['id'] ?>"
                                        data-nom="<?= h($operation['nom']) ?>"
                                        data-personne="<?= h($operation['personne']) ?>"
                                        data-type="<?= h($operation['type']) ?>"
                                        data-initial="<?= h($operation['montant_initial']) ?>"
                                        data-date="<?= h($operation['date_echeance']) ?>"
                                        data-description="<?= h($operation['description'] ?? '') ?>">

                                    <i class="fas fa-pen"></i>
                                </button>

                                <!-- Remboursement / somme reçue -->
                                <?php if (!$operation['termine']): ?>

                                    <button type="button"
                                            class="btn-action btn-payment"
                                            title="<?= $operation['type'] === 'dette'
                                                ? 'Ajouter un remboursement'
                                                : 'Ajouter un montant reçu' ?>"
                                            data-id="<?= (int) $operation['id'] ?>"
                                            data-nom="<?= h($operation['nom']) ?>"
                                            data-type="<?= h($operation['type']) ?>"
                                            data-reste="<?= h($operation['reste']) ?>">

                                        <i class="fas fa-coins"></i>
                                    </button>

                                <?php endif; ?>

                                <!-- Suppression disponible sans règlement -->
                                <?php if ($operation['montant_paye'] <= 0): ?>

                                    <form method="post"
                                          class="form-suppression"
                                          onsubmit="return confirm('Voulez-vous vraiment supprimer cette opération ?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= h($csrf) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="supprimer">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int) $operation['id'] ?>">

                                        <button type="submit"
                                                class="btn-action btn-delete"
                                                title="Supprimer">

                                            <i class="fas fa-trash-alt"></i>
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

            <div id="aucunResultat"
                 class="empty-state <?= $totalOperations ? 'd-none' : '' ?>">

                <i class="fas fa-search"></i>
                <h5>Aucune opération trouvée</h5>
                <p>Ajoutez une dette ou un crédit pour commencer.</p>
            </div>

        </div>
    </section>

    <div class="info-note mt-4">
        <i class="fas fa-info-circle"></i>

        <p>
            Les remboursements et montants reçus sont enregistrés dans
            les transactions et modifient automatiquement le solde
            du compte sélectionné.
        </p>
    </div>

</main>

<!-- Modal : ajout et modification -->
<div class="modal fade"
     id="modalOperation"
     tabindex="-1"
     aria-labelledby="titreModalOperation"
     aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <form method="post" id="formOperation">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= h($csrf) ?>">

                <input type="hidden"
                       name="action"
                       value="enregistrer">

                <input type="hidden"
                       name="id"
                       id="operationId">

                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="titreModalOperation">
                            Ajouter une opération
                        </h5>

                        <p class="text-muted small mb-0">
                            Renseignez les informations de la dette ou du crédit.
                        </p>
                    </div>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Fermer"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">

                        <div class="col-md-6">
                            <label for="operationNom" class="form-label">
                                Nom de l'opération
                            </label>

                            <input type="text"
                                   name="nom"
                                   id="operationNom"
                                   class="form-control"
                                   maxlength="190"
                                   placeholder="Ex. : Prêt personnel"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label for="operationPersonne" class="form-label">
                                Personne ou organisme
                            </label>

                            <input type="text"
                                   name="personne"
                                   id="operationPersonne"
                                   class="form-control"
                                   maxlength="190"
                                   placeholder="Ex. : Jean"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label for="operationType" class="form-label">
                                Type d'opération
                            </label>

                            <select name="type"
                                    id="operationType"
                                    class="form-select"
                                    required>

                                <option value="dette">
                                    Dette à rembourser
                                </option>

                                <option value="credit">
                                    Crédit à recevoir
                                </option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="operationDate" class="form-label">
                                Date d'échéance
                            </label>

                            <input type="date"
                                   name="date_echeance"
                                   id="operationDate"
                                   class="form-control"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label for="operationMontant" class="form-label">
                                Montant initial (Ar)
                            </label>

                            <input type="number"
                                   name="montant_initial"
                                   id="operationMontant"
                                   class="form-control"
                                   min="1"
                                   step="1"
                                   required>
                        </div>

                        <div class="col-12">
                            <label for="operationDescription" class="form-label">
                                Description
                            </label>

                            <textarea name="description"
                                      id="operationDescription"
                                      class="form-control"
                                      rows="3"
                                      placeholder="Informations complémentaires..."></textarea>
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="btn btn-light"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>
                        Enregistrer
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<!-- Modal : remboursement ou somme reçue -->
<div class="modal fade"
     id="modalPaiement"
     tabindex="-1"
     aria-labelledby="titreModalPaiement"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form method="post" id="formPaiement">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= h($csrf) ?>">

                <input type="hidden"
                       name="action"
                       value="paiement">

                <input type="hidden"
                       name="dette_id"
                       id="paiementOperationId">

                <div class="modal-header">
                    <h5 class="modal-title" id="titreModalPaiement">
                        Enregistrer un règlement
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Fermer"></button>
                </div>

                <div class="modal-body">

                    <p id="paiementOperationNom" class="text-muted"></p>

                    <p class="remaining-info">
                        Montant restant :
                        <strong id="paiementReste"></strong>
                    </p>

                    <label for="paiementCompte" class="form-label">
                        Compte utilisé
                    </label>

                    <select name="compte_id"
                            id="paiementCompte"
                            class="form-select mb-3"
                            required>

                        <option value="">Choisir un compte</option>

                        <?php foreach ($comptes as $compte): ?>

                            <option value="<?= (int) $compte['id'] ?>"
                                    data-solde="<?= h($compte['solde']) ?>">

                                <?= h($compte['name']) ?>
                                — solde : <?= montantAr($compte['solde']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <label for="paiementMontant" class="form-label">
                        Montant du règlement (Ar)
                    </label>

                    <input type="number"
                           name="montant"
                           id="paiementMontant"
                           class="form-control"
                           min="1"
                           step="1"
                           required>

                    <label for="paiementDate" class="form-label mt-3">
                        Date du règlement
                    </label>

                    <input type="date"
                           name="date_paiement"
                           id="paiementDate"
                           class="form-control"
                           value="<?= date('Y-m-d') ?>"
                           required>

                    <?php if (!$comptes): ?>

                        <div class="alert alert-warning mt-3 mb-0">
                            Créez d'abord un compte actif dans la page Comptes.
                        </div>

                    <?php endif; ?>

                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="btn btn-light"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit"
                            class="btn btn-primary"
                            <?= !$comptes ? 'disabled' : '' ?>>

                        Confirmer le règlement
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
const modalOperation = document.getElementById('modalOperation');
const formOperation = document.getElementById('formOperation');

/*
|--------------------------------------------------------------------------
| Préparer le formulaire d'ajout
|--------------------------------------------------------------------------
*/

document.getElementById('btnNouvelleOperation')
    .addEventListener('click', () => {

        formOperation.reset();

        document.getElementById('operationId').value = '';

        document.getElementById('titreModalOperation').textContent =
            'Ajouter une opération';
    });

/*
|--------------------------------------------------------------------------
| Préremplir le formulaire de modification
|--------------------------------------------------------------------------
*/

document.querySelectorAll('.btn-edit').forEach((bouton) => {

    bouton.addEventListener('click', () => {

        document.getElementById('operationId').value =
            bouton.dataset.id;

        document.getElementById('operationNom').value =
            bouton.dataset.nom;

        document.getElementById('operationPersonne').value =
            bouton.dataset.personne;

        document.getElementById('operationType').value =
            bouton.dataset.type;

        document.getElementById('operationMontant').value =
            bouton.dataset.initial;

        document.getElementById('operationDate').value =
            bouton.dataset.date;

        document.getElementById('operationDescription').value =
            bouton.dataset.description;

        document.getElementById('titreModalOperation').textContent =
            'Modifier une opération';
    });
});

/*
|--------------------------------------------------------------------------
| Ouvrir le formulaire de règlement
|--------------------------------------------------------------------------
*/

const modalPaiement = bootstrap.Modal.getOrCreateInstance(
    document.getElementById('modalPaiement')
);

document.querySelectorAll('.btn-payment').forEach((bouton) => {

    bouton.addEventListener('click', () => {

        const estDette = bouton.dataset.type === 'dette';

        document.getElementById('paiementOperationId').value =
            bouton.dataset.id;

        document.getElementById('paiementOperationNom').textContent =
            bouton.dataset.nom;

        document.getElementById('paiementReste').textContent =
            Number(bouton.dataset.reste).toLocaleString('fr-FR') + ' Ar';

        const montant = document.getElementById('paiementMontant');

        montant.value = '';
        montant.max = bouton.dataset.reste;

        document.getElementById('titreModalPaiement').textContent =
            estDette
                ? 'Ajouter un remboursement'
                : 'Ajouter un montant reçu';

        modalPaiement.show();
    });
});

/*
|--------------------------------------------------------------------------
| Recherche et filtres
|--------------------------------------------------------------------------
*/

function filtrerOperations() {

    const recherche = document
        .getElementById('rechercheOperation')
        .value
        .trim()
        .toLowerCase();

    const type = document.getElementById('filtreType').value;
    const statut = document.getElementById('filtreStatut').value;

    let visibles = 0;

    document.querySelectorAll('#listeOperations tr').forEach((ligne) => {

        const correspondNom = ligne.dataset.nom.includes(recherche);

        const correspondType =
            !type || ligne.dataset.type === type;

        const correspondStatut =
            !statut || ligne.dataset.statut === statut;

        const visible =
            correspondNom && correspondType && correspondStatut;

        ligne.classList.toggle('d-none', !visible);

        if (visible) {
            visibles++;
        }
    });

    document.getElementById('nombreOperations').textContent =
        visibles + (visibles > 1 ? ' opérations' : ' opération');

    document.getElementById('aucunResultat')
        .classList.toggle('d-none', visibles !== 0);
}

document.getElementById('rechercheOperation')
    .addEventListener('input', filtrerOperations);

document.getElementById('filtreType')
    .addEventListener('change', filtrerOperations);

document.getElementById('filtreStatut')
    .addEventListener('change', filtrerOperations);
</script>

</body>
</html>
