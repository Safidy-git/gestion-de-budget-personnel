<?php
session_start();

$pageActive = 'objectifs';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';
$user_id = (int) ($_SESSION['user_id'] ?? 0);

if ($user_id <= 0) {
    header('Location: ../auth/connexion.php');
    exit;
}

require_once __DIR__ . '/../includes/theme-init.php';
require_once __DIR__ . '/../config/database.php';

$erreurs = [];
$succes = '';

/*
|--------------------------------------------------------------------------
| FONCTIONS UTILITAIRES
|--------------------------------------------------------------------------
*/

function e($valeur)
{
    return htmlspecialchars((string) ($valeur ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatMontant($montant)
{
    return number_format((float) $montant, 0, ',', ' ') . ' Ar';
}

function libelleStatut($statut)
{
    $libelles = [
        'active' => 'En cours',
        'completed' => 'Atteint',
        'paused' => 'En pause',
        'cancelled' => 'Annulé'
    ];

    return $libelles[$statut] ?? 'Inconnu';
}

function classeStatut($statut)
{
    $classes = [
        'active' => 'status-encours',
        'completed' => 'status-atteint',
        'paused' => 'status-pause',
        'cancelled' => 'status-annule'
    ];

    return $classes[$statut] ?? 'status-encours';
}

/*
|--------------------------------------------------------------------------
| PROTECTION CSRF
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_objectifs'])) {
    $_SESSION['csrf_objectifs'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_objectifs'];

/*
|--------------------------------------------------------------------------
| COMPTES ACTIFS ET SOLDES CALCULÉS
|--------------------------------------------------------------------------
| Le solde n'est pas stocké dans accounts : il est calculé à partir du
| solde initial et des transactions enregistrées.
*/
$comptes = [];
$erreurComptes = '';

try {
    $stmt = $pdo->prepare(
        "SELECT
            a.id,
            a.name,
            a.account_type,
            a.currency,
            a.initial_balance,
            a.initial_balance + COALESCE(SUM(
                CASE
                    WHEN t.account_id = a.id AND t.transaction_type = 'income' THEN t.amount
                    WHEN t.account_id = a.id AND t.transaction_type IN ('expense', 'transfer') THEN -t.amount
                    WHEN t.destination_account_id = a.id AND t.transaction_type = 'transfer' THEN t.amount
                    ELSE 0
                END
            ), 0) AS balance
         FROM accounts a
         LEFT JOIN transactions t
            ON t.user_id = a.user_id
           AND (t.account_id = a.id OR t.destination_account_id = a.id)
         WHERE a.user_id = :user_id
           AND a.is_active = 1
         GROUP BY a.id, a.name, a.account_type, a.currency, a.initial_balance
         ORDER BY a.name ASC"
    );
    $stmt->execute([':user_id' => $user_id]);
    $comptes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $erreurComptes = 'Impossible de charger les comptes. Vérifie les tables accounts et transactions.';
}

/*
|--------------------------------------------------------------------------
| TRAITEMENT DES FORMULAIRES
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenRecu = $_POST['csrf_token'] ?? '';

    if (!is_string($tokenRecu) || !hash_equals($csrfToken, $tokenRecu)) {
        $erreurs[] = 'Le formulaire a expiré. Recharge la page puis réessaie.';
    } else {
        $action = $_POST['action'] ?? '';

        try {
            /*
            |--------------------------------------------------------------------------
            | AJOUTER UN OBJECTIF
            |--------------------------------------------------------------------------
            */

            if ($action === 'ajouter') {
                $nom = trim($_POST['nom'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $categorie = trim($_POST['categorie'] ?? '');
                $cible = $_POST['cible'] ?? '';
                $dateLimite = trim($_POST['date_limite'] ?? '');

                if ($nom === '') {
                    $erreurs[] = 'Le nom de l’objectif est obligatoire.';
                }

                if (mb_strlen($nom) > 255) {
                    $erreurs[] = 'Le nom ne doit pas dépasser 255 caractères.';
                }

                if (!is_numeric($cible) || (float) $cible <= 0) {
                    $erreurs[] = 'Le montant cible doit être supérieur à zéro.';
                }

                if ($dateLimite !== '') {
                    $date = DateTime::createFromFormat('!Y-m-d', $dateLimite);

                    if (!$date || $date->format('Y-m-d') !== $dateLimite) {
                        $erreurs[] = 'La date limite est invalide.';
                    }
                }

                if (empty($erreurs)) {
                    $statut = 'active';

                    $sql = "INSERT INTO objectives
                            (
                                user_id,
                                name,
                                description,
                                category,
                                target_amount,
                                current_amount,
                                target_date,
                                status,
                                created_at,
                                updated_at
                            )
                            VALUES
                            (
                                :user_id,
                                :name,
                                :description,
                                :category,
                                :target_amount,
                                :current_amount,
                                :target_date,
                                :status,
                                NOW(),
                                NOW()
                            )";

                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':user_id' => $user_id,
                        ':name' => $nom,
                        ':description' => $description !== '' ? $description : null,
                        ':category' => $categorie !== '' ? $categorie : null,
                        ':target_amount' => (float) $cible,
                        ':current_amount' => 0,
                        ':target_date' => $dateLimite !== '' ? $dateLimite : null,
                        ':status' => $statut
                    ]);

                    header('Location: objectifs.php?message=ajoute');
                    exit;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | MODIFIER UN OBJECTIF
            |--------------------------------------------------------------------------
            */

            elseif ($action === 'modifier') {
                $id = (int) ($_POST['objectif_id'] ?? 0);
                $nom = trim($_POST['nom'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $categorie = trim($_POST['categorie'] ?? '');
                $cible = $_POST['cible'] ?? '';
                $dateLimite = trim($_POST['date_limite'] ?? '');

                if ($id <= 0) {
                    $erreurs[] = 'L’objectif sélectionné est invalide.';
                }

                if ($nom === '') {
                    $erreurs[] = 'Le nom de l’objectif est obligatoire.';
                }

                if (mb_strlen($nom) > 255) {
                    $erreurs[] = 'Le nom ne doit pas dépasser 255 caractères.';
                }

                if (!is_numeric($cible) || (float) $cible <= 0) {
                    $erreurs[] = 'Le montant cible doit être supérieur à zéro.';
                }

                if ($dateLimite !== '') {
                    $date = DateTime::createFromFormat('!Y-m-d', $dateLimite);

                    if (!$date || $date->format('Y-m-d') !== $dateLimite) {
                        $erreurs[] = 'La date limite est invalide.';
                    }
                }

                if (empty($erreurs)) {
                    // Vérifier que l'objectif appartient à l'utilisateur.
                    $stmt = $pdo->prepare(
                        "SELECT id, current_amount, status
                         FROM objectives
                         WHERE id = :id AND user_id = :user_id
                         LIMIT 1"
                    );

                    $stmt->execute([
                        ':id' => $id,
                        ':user_id' => $user_id
                    ]);

                    $objectifExistant = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$objectifExistant) {
                        $erreurs[] = 'Objectif introuvable.';
                    } else {
                        $epargneActuelle = (float) $objectifExistant['current_amount'];
                        $ancienStatut = $objectifExistant['status'];

                        if ($epargneActuelle >= (float) $cible) {
                            $nouveauStatut = 'completed';
                        } elseif ($ancienStatut === 'completed') {
                            $nouveauStatut = 'active';
                        } else {
                            $nouveauStatut = $ancienStatut;
                        }

                        $stmt = $pdo->prepare(
                            "UPDATE objectives
                             SET name = :name,
                                 description = :description,
                                 category = :category,
                                 target_amount = :target_amount,
                                 target_date = :target_date,
                                 status = :status,
                                 updated_at = NOW()
                             WHERE id = :id AND user_id = :user_id"
                        );

                        $stmt->execute([
                            ':name' => $nom,
                            ':description' => $description !== '' ? $description : null,
                            ':category' => $categorie !== '' ? $categorie : null,
                            ':target_amount' => (float) $cible,
                            ':target_date' => $dateLimite !== '' ? $dateLimite : null,
                            ':status' => $nouveauStatut,
                            ':id' => $id,
                            ':user_id' => $user_id
                        ]);

                        header('Location: objectifs.php?message=modifie');
                        exit;
                    }
                }
            }

            /*
            |--------------------------------------------------------------------------
            | AJOUTER UNE ÉPARGNE
            |--------------------------------------------------------------------------
            */

            elseif ($action === 'epargner') {
                $id = (int) ($_POST['objectif_id'] ?? 0);
                $compteSourceId = (int) ($_POST['compte_source_id'] ?? 0);
                $compteDestinationId = (int) ($_POST['compte_destination_id'] ?? 0);
                $montant = $_POST['montant'] ?? '';

                if ($id <= 0) {
                    $erreurs[] = 'L’objectif sélectionné est invalide.';
                }
                if ($compteSourceId <= 0 || $compteDestinationId <= 0) {
                    $erreurs[] = 'Sélectionne un compte source et un compte de destination.';
                } elseif ($compteSourceId === $compteDestinationId) {
                    $erreurs[] = 'Le compte source et le compte de destination doivent être différents.';
                }
                if (!is_numeric($montant) || (float) $montant <= 0) {
                    $erreurs[] = 'Le montant à épargner doit être supérieur à zéro.';
                }

                if (empty($erreurs)) {
                    $montant = round((float) $montant, 2);
                    $pdo->beginTransaction();

                    // Verrouiller les deux comptes et vérifier qu'ils appartiennent à l'utilisateur.
                    $stmt = $pdo->prepare(
                        "SELECT id, name, initial_balance
                         FROM accounts
                         WHERE user_id = :user_id
                           AND is_active = 1
                           AND id IN (:source_id, :destination_id)
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        ':user_id' => $user_id,
                        ':source_id' => $compteSourceId,
                        ':destination_id' => $compteDestinationId
                    ]);
                    $comptesVerrouilles = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    if (count($comptesVerrouilles) !== 2) {
                        throw new RuntimeException('Un des comptes sélectionnés est introuvable ou inactif.');
                    }

                    // Vérifier l'objectif et son montant restant.
                    $stmt = $pdo->prepare(
                        "SELECT id, name, target_amount, current_amount, status
                         FROM objectives
                         WHERE id = :id AND user_id = :user_id
                         FOR UPDATE"
                    );
                    $stmt->execute([':id' => $id, ':user_id' => $user_id]);
                    $objectif = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$objectif) {
                        throw new RuntimeException('Objectif introuvable.');
                    }
                    if (!in_array($objectif['status'], ['active', 'paused'], true)) {
                        throw new RuntimeException('Cet objectif ne peut plus recevoir d’épargne.');
                    }
                    $montantRestantObjectif = (float) $objectif['target_amount'] - (float) $objectif['current_amount'];
                    if ($montant > $montantRestantObjectif) {
                        throw new RuntimeException('Le montant dépasse le montant restant pour atteindre cet objectif (' . formatMontant(max(0, $montantRestantObjectif)) . ').');
                    }

                    // Recalculer le solde réel du compte source à partir de ses transactions.
                    $stmt = $pdo->prepare(
                        "SELECT
                            a.initial_balance + COALESCE(SUM(
                                CASE
                                    WHEN t.account_id = a.id AND t.transaction_type = 'income' THEN t.amount
                                    WHEN t.account_id = a.id AND t.transaction_type IN ('expense', 'transfer') THEN -t.amount
                                    WHEN t.destination_account_id = a.id AND t.transaction_type = 'transfer' THEN t.amount
                                    ELSE 0
                                END
                            ), 0) AS balance
                         FROM accounts a
                         LEFT JOIN transactions t
                            ON t.user_id = a.user_id
                           AND (t.account_id = a.id OR t.destination_account_id = a.id)
                         WHERE a.id = :account_id
                           AND a.user_id = :user_id
                         GROUP BY a.id, a.initial_balance"
                    );
                    $stmt->execute([':account_id' => $compteSourceId, ':user_id' => $user_id]);
                    $soldeSource = (float) $stmt->fetchColumn();

                    if ($soldeSource < $montant) {
                        throw new RuntimeException('Le solde du compte source est insuffisant. Solde disponible : ' . formatMontant($soldeSource) . '.');
                    }

                    // Enregistrer un vrai transfert : débit du compte source et crédit du compte de destination.
                    $descriptionTransaction = 'Épargne affectée à l’objectif : ' . $objectif['name'];
                    $stmt = $pdo->prepare(
                        "INSERT INTO transactions
                            (user_id, account_id, destination_account_id, category_id, recurrence_id,
                             title, transaction_type, amount, transaction_date, description,
                             reference_number, created_at, updated_at)
                         VALUES
                            (:user_id, :account_id, :destination_account_id, NULL, NULL,
                             :title, 'transfer', :amount, :transaction_date, :description,
                             NULL, NOW(), NOW())"
                    );
                    $stmt->execute([
                        ':user_id' => $user_id,
                        ':account_id' => $compteSourceId,
                        ':destination_account_id' => $compteDestinationId,
                        ':title' => 'Épargne - ' . $objectif['name'],
                        ':amount' => $montant,
                        ':transaction_date' => date('Y-m-d'),
                        ':description' => $descriptionTransaction
                    ]);

                    // Mettre à jour la progression de l'objectif dans la même transaction SQL.
                    $stmt = $pdo->prepare(
                        "UPDATE objectives
                         SET current_amount = current_amount + :montant,
                             status = CASE
                                 WHEN current_amount + :montant_statut >= target_amount THEN 'completed'
                                 ELSE status
                             END,
                             updated_at = NOW()
                         WHERE id = :id AND user_id = :user_id"
                    );
                    $stmt->execute([
                        ':montant' => $montant,
                        ':montant_statut' => $montant,
                        ':id' => $id,
                        ':user_id' => $user_id
                    ]);

                    $pdo->commit();
                    header('Location: objectifs.php?message=epargne');
                    exit;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | CHANGER LE STATUT
            |--------------------------------------------------------------------------
            */

            elseif ($action === 'statut') {
                $id = (int) ($_POST['objectif_id'] ?? 0);
                $nouveauStatut = $_POST['statut'] ?? '';

                $statutsAutorises = ['active', 'paused', 'cancelled'];

                if ($id <= 0) {
                    $erreurs[] = 'L’objectif sélectionné est invalide.';
                }

                if (!in_array($nouveauStatut, $statutsAutorises, true)) {
                    $erreurs[] = 'Le statut sélectionné est invalide.';
                }

                if (empty($erreurs)) {
                    $stmt = $pdo->prepare(
                        "UPDATE objectives
                         SET status = :status,
                             updated_at = NOW()
                         WHERE id = :id
                           AND user_id = :user_id
                           AND status <> 'completed'"
                    );

                    $stmt->execute([
                        ':status' => $nouveauStatut,
                        ':id' => $id,
                        ':user_id' => $user_id
                    ]);

                    header('Location: objectifs.php?message=statut');
                    exit;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | SUPPRIMER UN OBJECTIF
            |--------------------------------------------------------------------------
            */

            elseif ($action === 'supprimer') {
                $id = (int) ($_POST['objectif_id'] ?? 0);

                if ($id <= 0) {
                    $erreurs[] = 'L’objectif sélectionné est invalide.';
                } else {
                    $stmt = $pdo->prepare(
                        "DELETE FROM objectives
                         WHERE id = :id AND user_id = :user_id"
                    );

                    $stmt->execute([
                        ':id' => $id,
                        ':user_id' => $user_id
                    ]);

                    if ($stmt->rowCount() > 0) {
                        header('Location: objectifs.php?message=supprime');
                        exit;
                    }

                    $erreurs[] = 'Objectif introuvable ou déjà supprimé.';
                }
            }

            else {
                $erreurs[] = 'Action inconnue.';
            }

        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erreurs[] = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $erreurs[] = 'Une erreur de base de données est survenue. Vérifie les tables objectives, accounts et transactions.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| MESSAGES DE CONFIRMATION
|--------------------------------------------------------------------------
*/

$messages = [
    'ajoute' => 'Objectif créé avec succès.',
    'modifie' => 'Objectif modifié avec succès.',
    'epargne' => 'Épargne ajoutée avec succès.',
    'statut' => 'Statut mis à jour.',
    'supprime' => 'Objectif supprimé avec succès.'
];

$messageCode = $_GET['message'] ?? '';

if (isset($messages[$messageCode])) {
    $succes = $messages[$messageCode];
}

/*
|--------------------------------------------------------------------------
| RECHERCHE, FILTRES ET TRI
|--------------------------------------------------------------------------
*/

$recherche = trim($_GET['recherche'] ?? '');
$filtreStatut = $_GET['statut'] ?? '';
$filtreCategorie = trim($_GET['categorie'] ?? '');
$tri = $_GET['tri'] ?? 'nom';

$conditions = ['user_id = :user_id'];
$params = [':user_id' => $user_id];

if ($recherche !== '') {
    $conditions[] = '(name LIKE :recherche_nom OR description LIKE :recherche_description)';
    $params[':recherche_nom'] = '%' . $recherche . '%';
    $params[':recherche_description'] = '%' . $recherche . '%';
}

if (in_array($filtreStatut, ['active', 'completed', 'paused', 'cancelled'], true)) {
    $conditions[] = 'status = :filtre_statut';
    $params[':filtre_statut'] = $filtreStatut;
}

if ($filtreCategorie !== '') {
    $conditions[] = 'category = :filtre_categorie';
    $params[':filtre_categorie'] = $filtreCategorie;
}

$ordreAutorise = [
    'nom' => 'name ASC',
    'progression' => '(CASE WHEN target_amount > 0 THEN current_amount / target_amount ELSE 0 END) DESC',
    'montant' => 'target_amount DESC',
    'date' => 'target_date IS NULL ASC, target_date ASC'
];

$orderBy = $ordreAutorise[$tri] ?? $ordreAutorise['nom'];

try {
    /*
    |--------------------------------------------------------------------------
    | RÉCUPÉRER LES OBJECTIFS
    |--------------------------------------------------------------------------
    */

    $sql = "SELECT *
            FROM objectives
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY " . $orderBy;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $objectifs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | STATISTIQUES GÉNÉRALES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total,
            COALESCE(SUM(target_amount), 0) AS total_cible,
            COALESCE(SUM(current_amount), 0) AS total_epargne,
            COALESCE(SUM(status = 'completed'), 0) AS atteints,
            COALESCE(SUM(status = 'active'), 0) AS actifs,
            COALESCE(SUM(status = 'paused'), 0) AS en_pause,
            COALESCE(SUM(status = 'cancelled'), 0) AS annules
         FROM objectives
         WHERE user_id = :user_id"
    );

    $stmt->execute([':user_id' => $user_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | CATÉGORIES EXISTANTES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare(
        "SELECT DISTINCT category
         FROM objectives
         WHERE user_id = :user_id
           AND category IS NOT NULL
           AND category <> ''
         ORDER BY category ASC"
    );

    $stmt->execute([':user_id' => $user_id]);
    $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $exception) {
    error_log($exception->getMessage());

    $objectifs = [];
    $categories = [];
    $stats = [
        'total' => 0,
        'total_cible' => 0,
        'total_epargne' => 0,
        'atteints' => 0,
        'actifs' => 0,
        'en_pause' => 0,
        'annules' => 0
    ];

    $erreurs[] = 'Impossible de charger les objectifs depuis la base de données.';
}

/*
|--------------------------------------------------------------------------
| CALCULS DES STATISTIQUES
|--------------------------------------------------------------------------
*/

$totalCible = (float) $stats['total_cible'];
$totalEpargne = (float) $stats['total_epargne'];
$totalRestant = max(0, $totalCible - $totalEpargne);

$progressionGlobale = $totalCible > 0
    ? min(100, round(($totalEpargne / $totalCible) * 100))
    : 0;

$objectifsAtteints = (int) $stats['atteints'];
$totalObjectifs = (int) $stats['total'];
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Objectifs d'épargne | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/objectifs.css">
    <link rel="stylesheet" href="../assets/css/theme.css">

</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="main-content">

    <!-- EN-TÊTE -->
    <div class="page-header">
        <div>
            <p class="page-subtitle">PLANIFIER ET ÉCONOMISER</p>
            <h1>Mes objectifs</h1>
            <p class="text-muted mb-0">
                Donnez vie à vos projets en suivant votre épargne.
            </p>
        </div>

        <button type="button"
                class="btn btn-primary btn-add"
                id="btnNouvelObjectif"
                data-bs-toggle="modal"
                data-bs-target="#modalObjectif">
            <i class="fas fa-plus me-2"></i>
            Nouvel objectif
        </button>
    </div>

    <!-- MESSAGES -->
    <?php if ($erreurComptes !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= e($erreurComptes) ?></div>
    <?php endif; ?>

    <?php if ($succes !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= e($succes) ?>
            <button type="button" class="btn-close"
                    data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Une erreur est survenue :</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- RÉSUMÉ -->
    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-purple">
                    <i class="fas fa-bullseye"></i>
                </div>
                <p class="summary-label">Objectifs créés</p>
                <h3><?= $totalObjectifs ?></h3>
                <span class="summary-description">
                    Tous vos projets d'épargne
                </span>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-green">
                    <i class="fas fa-piggy-bank"></i>
                </div>
                <p class="summary-label">Montant économisé</p>
                <h3><?= formatMontant($totalEpargne) ?></h3>
                <span class="summary-description">
                    Épargne cumulée des objectifs
                </span>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-orange">
                    <i class="fas fa-flag-checkered"></i>
                </div>
                <p class="summary-label">Objectifs atteints</p>
                <h3><?= $objectifsAtteints ?></h3>
                <span class="summary-description">
                    Sur <?= $totalObjectifs ?> objectifs
                </span>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon icon-blue">
                    <i class="fas fa-chart-line"></i>
                </div>
                <p class="summary-label">Progression globale</p>
                <h3><?= $progressionGlobale ?> %</h3>
                <div class="progress summary-progress">
                    <div class="progress-bar"
                         role="progressbar"
                         style="width: <?= $progressionGlobale ?>%"
                         aria-valuenow="<?= $progressionGlobale ?>"
                         aria-valuemin="0"
                         aria-valuemax="100">
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- PROGRESSION GÉNÉRALE -->
    <section class="global-progress-card mb-4">
        <div class="global-progress-top">
            <div>
                <span class="global-label">VOTRE ÉPARGNE</span>
                <h2>Continuez à avancer vers vos projets</h2>
            </div>

            <div class="global-percentage">
                <?= $progressionGlobale ?>%
            </div>
        </div>

        <div class="progress global-progress">
            <div class="progress-bar"
                 role="progressbar"
                 style="width: <?= $progressionGlobale ?>%"
                 aria-valuenow="<?= $progressionGlobale ?>"
                 aria-valuemin="0"
                 aria-valuemax="100">
            </div>
        </div>

        <div class="global-progress-bottom">
            <span>
                <strong><?= formatMontant($totalEpargne) ?></strong>
                économisés
            </span>

            <span>
                Objectif total :
                <strong><?= formatMontant($totalCible) ?></strong>
            </span>
        </div>

        <div class="mt-2 text-muted small">
            Reste à épargner :
            <strong><?= formatMontant($totalRestant) ?></strong>
        </div>
    </section>

    <!-- RECHERCHE ET FILTRES -->
    <form method="GET" action="objectifs.php" class="filter-card">
        <div class="row g-3 align-items-center">

            <div class="col-lg-4">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="search"
                           name="recherche"
                           id="rechercheObjectif"
                           class="form-control"
                           value="<?= e($recherche) ?>"
                           placeholder="Rechercher un objectif...">
                </div>
            </div>

            <div class="col-lg-3">
                <select id="filtreStatut"
                        name="statut"
                        class="form-select">
                    <option value="">Tous les statuts</option>
                    <option value="active"
                        <?= $filtreStatut === 'active' ? 'selected' : '' ?>>
                        En cours
                    </option>
                    <option value="completed"
                        <?= $filtreStatut === 'completed' ? 'selected' : '' ?>>
                        Atteints
                    </option>
                    <option value="paused"
                        <?= $filtreStatut === 'paused' ? 'selected' : '' ?>>
                        En pause
                    </option>
                    <option value="cancelled"
                        <?= $filtreStatut === 'cancelled' ? 'selected' : '' ?>>
                        Annulés
                    </option>
                </select>
            </div>

            <div class="col-lg-2">
                <select id="filtreCategorie"
                        name="categorie"
                        class="form-select">
                    <option value="">Toutes catégories</option>

                    <?php foreach ($categories as $categorie): ?>
                        <option value="<?= e($categorie) ?>"
                            <?= $filtreCategorie === $categorie ? 'selected' : '' ?>>
                            <?= e($categorie) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-2">
                <select id="triObjectifs" name="tri" class="form-select">
                    <option value="nom" <?= $tri === 'nom' ? 'selected' : '' ?>>
                        Nom
                    </option>
                    <option value="progression"
                        <?= $tri === 'progression' ? 'selected' : '' ?>>
                        Progression
                    </option>
                    <option value="montant"
                        <?= $tri === 'montant' ? 'selected' : '' ?>>
                        Montant cible
                    </option>
                    <option value="date" <?= $tri === 'date' ? 'selected' : '' ?>>
                        Date limite
                    </option>
                </select>
            </div>

            <div class="col-lg-1 d-grid">
                <button type="submit" class="btn btn-primary" title="Appliquer">
                    <i class="fas fa-search"></i>
                </button>
            </div>

        </div>

        <?php if ($recherche !== '' || $filtreStatut !== '' || $filtreCategorie !== ''): ?>
            <div class="mt-3">
                <a href="objectifs.php" class="small text-decoration-none">
                    <i class="fas fa-times me-1"></i> Réinitialiser les filtres
                </a>
            </div>
        <?php endif; ?>
    </form>

    <!-- LISTE DES OBJECTIFS -->
    <div class="section-header">
        <div>
            <h2>Mes projets d'épargne</h2>
            <p>Suivez la progression de chaque objectif.</p>
        </div>

        <span class="total-badge">
            <?= count($objectifs) ?>
            <?= count($objectifs) > 1 ? 'objectifs' : 'objectif' ?>
        </span>
    </div>

    <div class="row g-4" id="listeObjectifs">

        <?php foreach ($objectifs as $objectif): ?>
            <?php
                $cible = (float) $objectif['target_amount'];
                $epargne = (float) $objectif['current_amount'];

                $pourcentage = $cible > 0
                    ? min(100, round(($epargne / $cible) * 100))
                    : 0;

                $reste = max(0, $cible - $epargne);

                $statut = $objectif['status'];
                $dateLimite = !empty($objectif['target_date'])
                    ? date('d/m/Y', strtotime($objectif['target_date']))
                    : 'Non définie';

                $nom = $objectif['name'];
                $description = $objectif['description'] ?? '';
                $categorie = $objectif['category'] ?? '';
                $atteint = $statut === 'completed';
            ?>

            <div class="col-md-6 col-xl-4 objectif-item">

                <div class="objectif-card">

                    <div class="objectif-card-top">
                        <div class="objectif-icon">
                            <i class="fas fa-bullseye"></i>
                        </div>

                        <div class="dropdown">
                            <button class="btn-more"
                                    type="button"
                                    data-bs-toggle="dropdown"
                                    aria-expanded="false"
                                    aria-label="Actions">
                                <i class="fas fa-ellipsis-h"></i>
                            </button>

                            <ul class="dropdown-menu dropdown-menu-end">

                                <li>
                                    <button class="dropdown-item btn-modifier"
                                            type="button"
                                            data-id="<?= (int) $objectif['id'] ?>"
                                            data-nom="<?= e($nom) ?>"
                                            data-description="<?= e($description) ?>"
                                            data-categorie="<?= e($categorie) ?>"
                                            data-cible="<?= e($cible) ?>"
                                            data-date="<?= e($objectif['target_date']) ?>">
                                        <i class="fas fa-pen me-2"></i>
                                        Modifier
                                    </button>
                                </li>

                                <?php if (in_array($statut, ['active', 'paused'], true)): ?>
                                    <li>
                                        <button class="dropdown-item btn-ajouter-epargne"
                                                type="button"
                                                data-id="<?= (int) $objectif['id'] ?>"
                                                data-nom="<?= e($nom) ?>">
                                            <i class="fas fa-plus-circle me-2"></i>
                                            Ajouter une épargne
                                        </button>
                                    </li>
                                <?php endif; ?>

                                <?php if ($statut !== 'completed'): ?>
                                    <li><hr class="dropdown-divider"></li>

                                    <?php if ($statut !== 'active'): ?>
                                        <li>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token"
                                                       value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="statut">
                                                <input type="hidden" name="objectif_id"
                                                       value="<?= (int) $objectif['id'] ?>">
                                                <input type="hidden" name="statut" value="active">

                                                <button type="submit" class="dropdown-item">
                                                    <i class="fas fa-play me-2"></i>
                                                    Reprendre
                                                </button>
                                            </form>
                                        </li>
                                    <?php endif; ?>

                                    <?php if ($statut !== 'paused'): ?>
                                        <li>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token"
                                                       value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="statut">
                                                <input type="hidden" name="objectif_id"
                                                       value="<?= (int) $objectif['id'] ?>">
                                                <input type="hidden" name="statut" value="paused">

                                                <button type="submit" class="dropdown-item">
                                                    <i class="fas fa-pause me-2"></i>
                                                    Mettre en pause
                                                </button>
                                            </form>
                                        </li>
                                    <?php endif; ?>

                                    <li>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token"
                                                   value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="statut">
                                            <input type="hidden" name="objectif_id"
                                                   value="<?= (int) $objectif['id'] ?>">
                                            <input type="hidden" name="statut" value="cancelled">

                                            <button type="submit"
                                                    class="dropdown-item text-danger"
                                                    onclick="return confirm('Annuler cet objectif ?');">
                                                <i class="fas fa-ban me-2"></i>
                                                Annuler l'objectif
                                            </button>
                                        </form>
                                    </li>
                                <?php endif; ?>

                                <li><hr class="dropdown-divider"></li>

                                <li>
                                    <form method="POST"
                                          onsubmit="return confirm('Supprimer définitivement cet objectif ?');">
                                        <input type="hidden" name="csrf_token"
                                               value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="objectif_id"
                                               value="<?= (int) $objectif['id'] ?>">

                                        <button type="submit" class="dropdown-item text-danger">
                                            <i class="fas fa-trash-alt me-2"></i>
                                            Supprimer
                                        </button>
                                    </form>
                                </li>

                            </ul>
                        </div>
                    </div>

                    <div class="objectif-title-row">
                        <div>
                            <h3><?= e($nom) ?></h3>

                            <p class="objectif-description">
                                <?= e($description !== '' ? $description : 'Aucune description.') ?>
                            </p>
                        </div>
                    </div>

                    <div class="objectif-meta">
                        <?php if ($categorie !== ''): ?>
                            <span class="category-badge">
                                <?= e($categorie) ?>
                            </span>
                        <?php endif; ?>

                        <span class="status-badge <?= e(classeStatut($statut)) ?>">
                            <span class="status-dot"></span>
                            <?= e(libelleStatut($statut)) ?>
                        </span>
                    </div>

                    <div class="montant-row">
                        <div>
                            <span class="montant-label">Épargné</span>
                            <strong class="montant-epargne">
                                <?= formatMontant($epargne) ?>
                            </strong>
                        </div>

                        <div class="text-end">
                            <span class="montant-label">Objectif</span>
                            <strong><?= formatMontant($cible) ?></strong>
                        </div>
                    </div>

                    <div class="progress objectif-progress">
                        <div class="progress-bar <?= $atteint ? 'progress-complete' : '' ?>"
                             role="progressbar"
                             style="width: <?= $pourcentage ?>%"
                             aria-valuenow="<?= $pourcentage ?>"
                             aria-valuemin="0"
                             aria-valuemax="100">
                        </div>
                    </div>

                    <div class="progression-info">
                        <strong><?= $pourcentage ?> %</strong>

                        <span>
                            <?php if ($atteint): ?>
                                Objectif atteint
                            <?php else: ?>
                                Reste <?= formatMontant($reste) ?>
                            <?php endif; ?>
                        </span>
                    </div>

                    <div class="objectif-footer">
                        <span>
                            <i class="far fa-calendar-alt me-1"></i>
                            Échéance : <?= e($dateLimite) ?>
                        </span>

                        <?php if (in_array($statut, ['active', 'paused'], true)): ?>
                            <button type="button"
                                    class="btn-epargner btn-ajouter-epargne"
                                    data-id="<?= (int) $objectif['id'] ?>"
                                    data-nom="<?= e($nom) ?>">
                                <i class="fas fa-plus me-1"></i>
                                Épargner
                            </button>
                        <?php endif; ?>
                    </div>

                </div>
            </div>

        <?php endforeach; ?>

    </div>

    <?php if (empty($objectifs)): ?>
        <div class="empty-state">
            <i class="fas fa-bullseye"></i>
            <h5>Aucun objectif trouvé</h5>
            <p>
                Créez un objectif ou modifiez les filtres de recherche.
            </p>

            <button type="button"
                    class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#modalObjectif">
                <i class="fas fa-plus me-2"></i>
                Créer un objectif
            </button>
        </div>
    <?php endif; ?>

</main>

<!-- MODALE : CRÉER / MODIFIER UN OBJECTIF -->
<div class="modal fade" id="modalObjectif" tabindex="-1"
     aria-labelledby="titreModalObjectif" aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <form method="POST" id="formObjectif">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="titreModalObjectif">
                            Nouvel objectif
                        </h5>

                        <p class="text-muted small mb-0">
                            Définissez votre projet et son montant cible.
                        </p>
                    </div>

                    <button type="button" class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Fermer"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden" name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <input type="hidden" name="action"
                           id="actionObjectif" value="ajouter">

                    <input type="hidden" name="objectif_id"
                           id="objectifId" value="">

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label for="objectifNom" class="form-label">
                                Nom de l'objectif
                            </label>

                            <input type="text"
                                   name="nom"
                                   id="objectifNom"
                                   class="form-control"
                                   maxlength="255"
                                   placeholder="Ex. : Acheter un ordinateur"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label for="objectifCategorie" class="form-label">
                                Catégorie
                            </label>

                            <input type="text"
                                   name="categorie"
                                   id="objectifCategorie"
                                   class="form-control"
                                   maxlength="100"
                                   list="listeCategories"
                                   placeholder="Ex. : Informatique">
                            <datalist id="listeCategories">
                                <?php foreach ($categories as $categorie): ?>
                                    <option value="<?= e($categorie) ?>">
                                <?php endforeach; ?>
                                <option value="Épargne">
                                <option value="Informatique">
                                <option value="Logement">
                                <option value="Voyage">
                                <option value="Technologie">
                                <option value="Études">
                                <option value="Autre">
                            </datalist>
                        </div>

                        <div class="col-12">
                            <label for="objectifDescription" class="form-label">
                                Description
                            </label>

                            <textarea name="description"
                                      id="objectifDescription"
                                      class="form-control"
                                      rows="3"
                                      placeholder="Décrivez votre projet..."></textarea>
                        </div>

                        <div class="col-md-6">
                            <label for="objectifCible" class="form-label">
                                Montant cible (Ar)
                            </label>

                            <input type="number"
                                   name="cible"
                                   id="objectifCible"
                                   class="form-control"
                                   min="1"
                                   step="0.01"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label for="objectifDate" class="form-label">
                                Date limite (facultative)
                            </label>

                            <input type="date"
                                   name="date_limite"
                                   id="objectifDate"
                                   class="form-control">
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light"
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

<!-- MODALE : AJOUTER UNE ÉPARGNE -->
<div class="modal fade" id="modalEpargne" tabindex="-1"
     aria-labelledby="titreModalEpargne" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <form method="POST" id="formEpargne">
                <div class="modal-header">
                    <h5 class="modal-title" id="titreModalEpargne">
                        Ajouter une épargne
                    </h5>

                    <button type="button" class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Fermer"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden" name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <input type="hidden" name="action" value="epargner">

                    <input type="hidden" name="objectif_id"
                           id="epargneObjectifId">

                    <p id="nomObjectifEpargne" class="text-muted"></p>

                    <div class="mb-3">
                        <label for="compteSourceEpargne" class="form-label">Compte source</label>
                        <select name="compte_source_id" id="compteSourceEpargne" class="form-select" required>
                            <option value="">Choisir le compte à débiter</option>
                            <?php foreach ($comptes as $compte): ?>
                                <option value="<?= (int) $compte['id'] ?>" data-balance="<?= e($compte['balance']) ?>">
                                    <?= e($compte['name']) ?> — solde : <?= formatMontant($compte['balance']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="compteDestinationEpargne" class="form-label">Compte de destination</label>
                        <select name="compte_destination_id" id="compteDestinationEpargne" class="form-select" required>
                            <option value="">Choisir le compte où placer l'épargne</option>
                            <?php foreach ($comptes as $compte): ?>
                                <option value="<?= (int) $compte['id'] ?>">
                                    <?= e($compte['name']) ?><?= $compte['account_type'] === 'savings' ? ' (Épargne)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="small text-muted mt-1 mb-0">Choisis un compte différent du compte source. Tu peux utiliser un compte de type « Épargne ».</p>
                    </div>

                    <div>
                        <label for="montantVerse" class="form-label">Montant à épargner (Ar)</label>
                        <input type="number" name="montant" id="montantVerse" class="form-control" min="0.01" step="0.01" required>
                    </div>

                    <p class="small text-muted mt-3 mb-0">
                        Un transfert sera enregistré dans Transactions et la progression de cet objectif sera mise à jour.
                    </p>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-piggy-bank me-2"></i>
                        Confirmer l'épargne
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
const modalObjectifElement = document.getElementById('modalObjectif');
const modalEpargneElement = document.getElementById('modalEpargne');

const modalObjectif = bootstrap.Modal.getOrCreateInstance(
    modalObjectifElement
);

const modalEpargne = bootstrap.Modal.getOrCreateInstance(
    modalEpargneElement
);

const formObjectif = document.getElementById('formObjectif');

/*
|--------------------------------------------------------------------------
| NOUVEL OBJECTIF
|--------------------------------------------------------------------------
*/

document.getElementById('btnNouvelObjectif').addEventListener('click', () => {
    formObjectif.reset();

    document.getElementById('actionObjectif').value = 'ajouter';
    document.getElementById('objectifId').value = '';

    document.getElementById('titreModalObjectif').textContent =
        'Nouvel objectif';

});

/*
|--------------------------------------------------------------------------
| MODIFIER UN OBJECTIF
|--------------------------------------------------------------------------
*/

document.querySelectorAll('.btn-modifier').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        formObjectif.reset();

        document.getElementById('actionObjectif').value = 'modifier';
        document.getElementById('objectifId').value = bouton.dataset.id;

        document.getElementById('objectifNom').value = bouton.dataset.nom;
        document.getElementById('objectifDescription').value =
            bouton.dataset.description;

        document.getElementById('objectifCategorie').value =
            bouton.dataset.categorie;

        document.getElementById('objectifCible').value =
            bouton.dataset.cible;

        document.getElementById('objectifDate').value =
            bouton.dataset.date || '';

        document.getElementById('titreModalObjectif').textContent =
            'Modifier un objectif';

        modalObjectif.show();
    });
});

/*
|--------------------------------------------------------------------------
| AJOUTER UNE ÉPARGNE
|--------------------------------------------------------------------------
*/

document.querySelectorAll('.btn-ajouter-epargne').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        document.getElementById('epargneObjectifId').value =
            bouton.dataset.id;

        document.getElementById('nomObjectifEpargne').textContent =
            'Objectif : ' + bouton.dataset.nom;

        document.getElementById('montantVerse').value = '';

        modalEpargne.show();
    });
});

/*
|--------------------------------------------------------------------------
| VALIDATION DU FORMULAIRE
|--------------------------------------------------------------------------
*/

formObjectif.addEventListener('submit', (event) => {
    const cible = Number(
        document.getElementById('objectifCible').value
    );

    if (cible <= 0) {
        event.preventDefault();
        alert('Le montant cible doit être supérieur à zéro.');
    }
});

document.getElementById('formEpargne').addEventListener('submit', (event) => {
    const montant = Number(document.getElementById('montantVerse').value);
    const source = document.getElementById('compteSourceEpargne').value;
    const destination = document.getElementById('compteDestinationEpargne').value;

    if (!source || !destination) {
        event.preventDefault();
        alert('Sélectionne le compte source et le compte de destination.');
        return;
    }
    if (source === destination) {
        event.preventDefault();
        alert('Les comptes source et destination doivent être différents.');
        return;
    }
    if (montant <= 0) {
        event.preventDefault();
        alert('Le montant doit être supérieur à zéro.');
    }
});
</script>

</body>
</html>
