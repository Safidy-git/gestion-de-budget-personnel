<?php
session_start();

$pageActive = 'recurrences';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/connexion.php');
    exit;
}
require_once __DIR__ . '/../includes/theme-init.php';

require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$erreurs = [];
$succes = $_SESSION['flash_succes'] ?? '';
unset($_SESSION['flash_succes']);

function recurrenceH($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function afficherMontant($montant): string
{
    return number_format((float) $montant, 0, ',', ' ') . ' Ar';
}

function frequenceLibelle(string $frequence): string
{
    $libelles = [
        'daily' => 'Quotidienne',
        'weekly' => 'Hebdomadaire',
        'monthly' => 'Mensuelle',
        'yearly' => 'Annuelle',
    ];

    return $libelles[$frequence] ?? $frequence;
}

function dateAffichee(?string $date): string
{
    if (!$date) {
        return '—';
    }

    $timestamp = strtotime($date);
    return $timestamp ? date('d/m/Y', $timestamp) : '—';
}

// Jeton de sécurité pour les formulaires POST.
if (empty($_SESSION['csrf_recurrences'])) {
    $_SESSION['csrf_recurrences'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_recurrences'];

// Traitement des actions : ajout, modification, changement de statut et suppression.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenRecu = $_POST['csrf_token'] ?? '';

    if (!is_string($tokenRecu) || !hash_equals($csrfToken, $tokenRecu)) {
        $erreurs[] = 'La session du formulaire a expiré. Rechargez la page puis réessayez.';
    } else {
        $action = $_POST['action'] ?? '';

        try {
            if ($action === 'enregistrer') {
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
                $titre = trim((string) ($_POST['nom'] ?? ''));
                $type = (string) ($_POST['type'] ?? 'expense');
                $montant = filter_input(INPUT_POST, 'montant', FILTER_VALIDATE_FLOAT);
                $frequence = (string) ($_POST['frequence'] ?? 'monthly');
                $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
                $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
                $startDate = (string) ($_POST['start_date'] ?? '');
                $nextRunDate = (string) ($_POST['next_run_date'] ?? '');
                $endDate = trim((string) ($_POST['end_date'] ?? ''));
                $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

                if ($titre === '' || mb_strlen($titre) > 150) {
                    $erreurs[] = 'Le nom de l’opération est obligatoire et ne doit pas dépasser 150 caractères.';
                }
                if (!in_array($type, ['income', 'expense'], true)) {
                    $erreurs[] = 'Le type d’opération sélectionné est invalide.';
                }
                if ($montant === false || $montant === null || $montant <= 0) {
                    $erreurs[] = 'Le montant doit être supérieur à zéro.';
                }
                if (!in_array($frequence, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
                    $erreurs[] = 'La fréquence sélectionnée est invalide.';
                }
                if (!$accountId || !$categoryId) {
                    $erreurs[] = 'Sélectionnez un compte et une catégorie.';
                }
                $dateValide = static function (string $date): bool {
                    $d = DateTime::createFromFormat('Y-m-d', $date);
                    return $d && $d->format('Y-m-d') === $date;
                };
                if (!$dateValide($startDate)) {
                    $erreurs[] = 'La date de début est invalide.';
                }
                if (!$dateValide($nextRunDate)) {
                    $erreurs[] = 'La prochaine date est invalide.';
                }
                if ($endDate !== '' && !$dateValide($endDate)) {
                    $erreurs[] = 'La date de fin est invalide.';
                }
                if ($dateValide($startDate) && $dateValide($nextRunDate) && $nextRunDate < $startDate) {
                    $erreurs[] = 'La prochaine date ne peut pas être antérieure à la date de début.';
                }
                if ($endDate !== '' && $dateValide($nextRunDate) && $endDate < $nextRunDate) {
                    $erreurs[] = 'La date de fin ne peut pas être antérieure à la prochaine date.';
                }

                // Vérifier que le compte appartient à l'utilisateur.
                if ($accountId) {
                    $stmtCompte = $pdo->prepare(
                        'SELECT id FROM accounts WHERE id = :id AND user_id = :user_id AND is_active = 1 LIMIT 1'
                    );
                    $stmtCompte->execute(['id' => $accountId, 'user_id' => $userId]);
                    if (!$stmtCompte->fetchColumn()) {
                        $erreurs[] = 'Le compte choisi est introuvable ou inactif.';
                    }
                }

                // Vérifier que la catégorie appartient à l'utilisateur et correspond au type.
                if ($categoryId && in_array($type, ['income', 'expense'], true)) {
                    $stmtCategorie = $pdo->prepare(
                        'SELECT id FROM categories WHERE id = :id AND user_id = :user_id AND category_type = :type LIMIT 1'
                    );
                    $stmtCategorie->execute([
                        'id' => $categoryId,
                        'user_id' => $userId,
                        'type' => $type,
                    ]);
                    if (!$stmtCategorie->fetchColumn()) {
                        $erreurs[] = 'La catégorie choisie ne correspond pas au type d’opération.';
                    }
                }

                if (!$erreurs) {
                    $endDateValue = $endDate !== '' ? $endDate : null;

                    if ($id > 0) {
                        $stmtExiste = $pdo->prepare(
                            'SELECT id FROM recurrences WHERE id = :id AND user_id = :user_id LIMIT 1'
                        );
                        $stmtExiste->execute(['id' => $id, 'user_id' => $userId]);
                        if (!$stmtExiste->fetchColumn()) {
                            $erreurs[] = 'Cette récurrence est introuvable.';
                        } else {
                            $stmt = $pdo->prepare(
                                'UPDATE recurrences
                                 SET account_id = :account_id,
                                     category_id = :category_id,
                                     title = :title,
                                     transaction_type = :transaction_type,
                                     amount = :amount,
                                     frequency = :frequency,
                                     start_date = :start_date,
                                     end_date = :end_date,
                                     next_run_date = :next_run_date,
                                     is_active = :is_active
                                 WHERE id = :id AND user_id = :user_id'
                            );
                            $stmt->execute([
                                'account_id' => $accountId,
                                'category_id' => $categoryId,
                                'title' => $titre,
                                'transaction_type' => $type,
                                'amount' => $montant,
                                'frequency' => $frequence,
                                'start_date' => $startDate,
                                'end_date' => $endDateValue,
                                'next_run_date' => $nextRunDate,
                                'is_active' => $isActive,
                                'id' => $id,
                                'user_id' => $userId,
                            ]);
                            $_SESSION['flash_succes'] = 'La récurrence a été modifiée.';
                            header('Location: recurrences.php');
                            exit;
                        }
                    } else {
                        $stmt = $pdo->prepare(
                            'INSERT INTO recurrences
                                (user_id, account_id, category_id, title, transaction_type, amount,
                                 frequency, start_date, end_date, next_run_date, is_active)
                             VALUES
                                (:user_id, :account_id, :category_id, :title, :transaction_type, :amount,
                                 :frequency, :start_date, :end_date, :next_run_date, :is_active)'
                        );
                        $stmt->execute([
                            'user_id' => $userId,
                            'account_id' => $accountId,
                            'category_id' => $categoryId,
                            'title' => $titre,
                            'transaction_type' => $type,
                            'amount' => $montant,
                            'frequency' => $frequence,
                            'start_date' => $startDate,
                            'end_date' => $endDateValue,
                            'next_run_date' => $nextRunDate,
                            'is_active' => $isActive,
                        ]);
                        $_SESSION['flash_succes'] = 'La nouvelle récurrence a été ajoutée.';
                        header('Location: recurrences.php');
                        exit;
                    }
                }
            } elseif ($action === 'changer_statut') {
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                if (!$id) {
                    $erreurs[] = 'La récurrence sélectionnée est invalide.';
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE recurrences SET is_active = IF(is_active = 1, 0, 1)
                         WHERE id = :id AND user_id = :user_id'
                    );
                    $stmt->execute(['id' => $id, 'user_id' => $userId]);
                    if ($stmt->rowCount() === 0) {
                        $stmtCheck = $pdo->prepare('SELECT id FROM recurrences WHERE id = :id AND user_id = :user_id');
                        $stmtCheck->execute(['id' => $id, 'user_id' => $userId]);
                        if (!$stmtCheck->fetchColumn()) {
                            $erreurs[] = 'Cette récurrence est introuvable.';
                        }
                    }
                    if (!$erreurs) {
                        $_SESSION['flash_succes'] = 'Le statut de la récurrence a été modifié.';
                        header('Location: recurrences.php');
                        exit;
                    }
                }
            } elseif ($action === 'supprimer') {
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                if (!$id) {
                    $erreurs[] = 'La récurrence sélectionnée est invalide.';
                } else {
                    $stmt = $pdo->prepare('DELETE FROM recurrences WHERE id = :id AND user_id = :user_id');
                    $stmt->execute(['id' => $id, 'user_id' => $userId]);
                    if ($stmt->rowCount() > 0) {
                        $_SESSION['flash_succes'] = 'La récurrence a été supprimée.';
                        header('Location: recurrences.php');
                        exit;
                    }
                    $erreurs[] = 'Cette récurrence est introuvable ou a déjà été supprimée.';
                }
            }
        } catch (PDOException $e) {
            error_log('Erreur recurrences.php : ' . $e->getMessage());
            $erreurs[] = 'Une erreur est survenue lors de l’enregistrement. Vérifiez la structure de la base de données.';
        }
    }
}

// Charger les comptes actifs de l'utilisateur.
$stmtComptes = $pdo->prepare(
    'SELECT id, name, account_type, currency FROM accounts
     WHERE user_id = :user_id AND is_active = 1 ORDER BY name ASC'
);
$stmtComptes->execute(['user_id' => $userId]);
$comptes = $stmtComptes->fetchAll(PDO::FETCH_ASSOC);

// Charger les catégories de l'utilisateur.
$stmtCategories = $pdo->prepare(
    'SELECT id, name, category_type, icon, color FROM categories
     WHERE user_id = :user_id ORDER BY category_type ASC, name ASC'
);
$stmtCategories->execute(['user_id' => $userId]);
$categories = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);

// Charger les récurrences et les noms associés.
$stmtRecurrences = $pdo->prepare(
    'SELECT r.id, r.title, r.transaction_type, r.amount, r.frequency,
            r.start_date, r.end_date, r.next_run_date, r.is_active,
            r.account_id, r.category_id,
            a.name AS account_name,
            c.name AS category_name
     FROM recurrences r
     LEFT JOIN accounts a ON a.id = r.account_id AND a.user_id = r.user_id
     LEFT JOIN categories c ON c.id = r.category_id AND c.user_id = r.user_id
     WHERE r.user_id = :user_id
     ORDER BY r.is_active DESC, r.next_run_date ASC, r.id DESC'
);
$stmtRecurrences->execute(['user_id' => $userId]);
$recurrences = $stmtRecurrences->fetchAll(PDO::FETCH_ASSOC);

$totalRevenus = 0;
$totalDepenses = 0;
$nombreActives = 0;
foreach ($recurrences as $recurrence) {
    if ($recurrence['transaction_type'] === 'income') {
        $totalRevenus += (float) $recurrence['amount'];
    } else {
        $totalDepenses += (float) $recurrence['amount'];
    }
    if ((int) $recurrence['is_active'] === 1) {
        $nombreActives++;
    }
}
$nombreRecurrences = count($recurrences);
?>
<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Récurrences | BudgetApp</title>
    <link rel="stylesheet" href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboarduser/recurrences.css">
    <link rel="stylesheet" href="../assets/css/theme.css">

</head>
<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="main-content">
    <div class="page-header">
        <div>
            <p class="page-subtitle">ORGANISATION AUTOMATIQUE</p>
            <h1>Récurrences</h1>
            <p class="text-muted mb-0">Gérez les opérations qui se répètent régulièrement.</p>
        </div>
        <button class="btn btn-primary btn-add" type="button" data-bs-toggle="modal"
                data-bs-target="#modalRecurrence" id="btnNouvelleRecurrence">
            <i class="fas fa-plus me-2"></i>Nouvelle récurrence
        </button>
    </div>

    <?php if ($succes !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= recurrenceH($succes) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <?php if ($erreurs): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Impossible de traiter la demande :</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= recurrenceH($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl-3"><div class="summary-card">
            <div class="summary-icon icon-purple"><i class="fas fa-sync-alt"></i></div>
            <p class="summary-label">Total des récurrences</p>
            <h3><?= $nombreRecurrences ?></h3>
            <span class="summary-description">Opérations configurées</span>
        </div></div>
        <div class="col-md-6 col-xl-3"><div class="summary-card">
            <div class="summary-icon icon-green"><i class="fas fa-arrow-down"></i></div>
            <p class="summary-label">Revenus récurrents</p>
            <h3><?= afficherMontant($totalRevenus) ?></h3>
            <span class="summary-description">Somme des montants par occurrence</span>
        </div></div>
        <div class="col-md-6 col-xl-3"><div class="summary-card">
            <div class="summary-icon icon-red"><i class="fas fa-arrow-up"></i></div>
            <p class="summary-label">Dépenses récurrentes</p>
            <h3><?= afficherMontant($totalDepenses) ?></h3>
            <span class="summary-description">Somme des montants par occurrence</span>
        </div></div>
        <div class="col-md-6 col-xl-3"><div class="summary-card">
            <div class="summary-icon icon-blue"><i class="fas fa-check-circle"></i></div>
            <p class="summary-label">Récurrences actives</p>
            <h3><?= $nombreActives ?></h3>
            <span class="summary-description">Sur <?= $nombreRecurrences ?> opérations</span>
        </div></div>
    </div>

    <div class="filter-card">
        <div class="row g-3 align-items-center">
            <div class="col-lg-5"><div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="rechercheRecurrence" class="form-control" placeholder="Rechercher une récurrence...">
            </div></div>
            <div class="col-lg-3"><select id="filtreType" class="form-select">
                <option value="">Tous les types</option>
                <option value="income">Revenus</option>
                <option value="expense">Dépenses</option>
            </select></div>
            <div class="col-lg-4"><select id="filtreStatut" class="form-select">
                <option value="">Tous les statuts</option>
                <option value="active">Active</option>
                <option value="pause">En pause</option>
            </select></div>
        </div>
    </div>

    <div class="recurrence-section">
        <div class="section-header">
            <div><h2>Mes opérations récurrentes</h2><p>Consultez et gérez vos opérations programmées.</p></div>
            <span class="total-badge" id="nombreAffiche"><?= $nombreRecurrences ?> opération<?= $nombreRecurrences > 1 ? 's' : '' ?></span>
        </div>

        <div class="table-responsive">
            <table class="table recurrence-table">
                <thead><tr>
                    <th>OPÉRATION</th><th>TYPE</th><th>MONTANT</th><th>FRÉQUENCE</th>
                    <th>PROCHAINE DATE</th><th>STATUT</th><th>ACTIONS</th>
                </tr></thead>
                <tbody id="listeRecurrences">
                <?php foreach ($recurrences as $recurrence): ?>
                    <?php
                    $typeRevenu = $recurrence['transaction_type'] === 'income';
                    $statutActif = (int) $recurrence['is_active'] === 1;
                    ?>
                    <tr data-nom="<?= recurrenceH(mb_strtolower($recurrence['title'])) ?>"
                        data-type="<?= recurrenceH($recurrence['transaction_type']) ?>"
                        data-statut="<?= $statutActif ? 'active' : 'pause' ?>">
                        <td><div class="operation-cell">
                            <div class="operation-icon <?= $typeRevenu ? 'operation-income' : 'operation-expense' ?>">
                                <i class="fas <?= $typeRevenu ? 'fa-arrow-down' : 'fa-arrow-up' ?>"></i>
                            </div>
                            <div><strong><?= recurrenceH($recurrence['title']) ?></strong>
                                <small><?= recurrenceH($recurrence['category_name'] ?? 'Catégorie supprimée') ?> · <?= recurrenceH($recurrence['account_name'] ?? 'Compte supprimé') ?></small>
                            </div>
                        </div></td>
                        <td><span class="type-badge <?= $typeRevenu ? 'type-income' : 'type-expense' ?>"><?= $typeRevenu ? 'Revenu' : 'Dépense' ?></span></td>
                        <td class="amount-cell <?= $typeRevenu ? 'amount-income' : 'amount-expense' ?>">
                            <?= $typeRevenu ? '+' : '−' ?> <?= afficherMontant($recurrence['amount']) ?>
                        </td>
                        <td><span class="frequency"><i class="far fa-calendar-alt me-1"></i><?= recurrenceH(frequenceLibelle($recurrence['frequency'])) ?></span></td>
                        <td><?= recurrenceH(dateAffichee($recurrence['next_run_date'])) ?></td>
                        <td><span class="status-badge <?= $statutActif ? 'status-active' : 'status-pause' ?>">
                            <span class="status-dot"></span><?= $statutActif ? 'Active' : 'En pause' ?>
                        </span></td>
                        <td><div class="action-buttons">
                            <button type="button" class="btn-action btn-edit" title="Modifier" data-bs-toggle="modal" data-bs-target="#modalRecurrence"
                                data-id="<?= (int) $recurrence['id'] ?>"
                                data-nom="<?= recurrenceH($recurrence['title']) ?>"
                                data-category-id="<?= (int) $recurrence['category_id'] ?>"
                                data-account-id="<?= (int) $recurrence['account_id'] ?>"
                                data-type="<?= recurrenceH($recurrence['transaction_type']) ?>"
                                data-montant="<?= recurrenceH($recurrence['amount']) ?>"
                                data-frequence="<?= recurrenceH($recurrence['frequency']) ?>"
                                data-start-date="<?= recurrenceH($recurrence['start_date']) ?>"
                                data-date="<?= recurrenceH($recurrence['next_run_date']) ?>"
                                data-end-date="<?= recurrenceH($recurrence['end_date'] ?? '') ?>"
                                data-statut="<?= $statutActif ? '1' : '0' ?>">
                                <i class="fas fa-pen"></i>
                            </button>
                            <form method="post" class="d-inline form-action" onsubmit="return confirm('Voulez-vous changer le statut de cette récurrence ?');">
                                <input type="hidden" name="csrf_token" value="<?= recurrenceH($csrfToken) ?>">
                                <input type="hidden" name="action" value="changer_statut">
                                <input type="hidden" name="id" value="<?= (int) $recurrence['id'] ?>">
                                <button type="submit" class="btn-action btn-toggle" title="<?= $statutActif ? 'Mettre en pause' : 'Réactiver' ?>">
                                    <i class="fas <?= $statutActif ? 'fa-pause' : 'fa-play' ?>"></i>
                                </button>
                            </form>
                            <form method="post" class="d-inline form-action" onsubmit="return confirm('Voulez-vous vraiment supprimer cette récurrence ? Cette action est définitive.');">
                                <input type="hidden" name="csrf_token" value="<?= recurrenceH($csrfToken) ?>">
                                <input type="hidden" name="action" value="supprimer">
                                <input type="hidden" name="id" value="<?= (int) $recurrence['id'] ?>">
                                <button type="submit" class="btn-action btn-delete" title="Supprimer"><i class="fas fa-trash-alt"></i></button>
                            </form>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div id="aucunResultat" class="empty-state <?= $nombreRecurrences === 0 ? '' : 'd-none' ?>">
                <i class="fas fa-search"></i><h5>Aucune récurrence trouvée</h5>
                <p><?= $nombreRecurrences === 0 ? 'Ajoutez votre première récurrence pour commencer.' : 'Essayez de modifier vos filtres de recherche.' ?></p>
            </div>
        </div>
    </div>

    <div class="info-note">
        <i class="fas fa-info-circle"></i>
        <p>Les récurrences sont enregistrées dans la base de données. Elles ne génèrent pas encore automatiquement les transactions à leur échéance.</p>
    </div>
</main>

<!-- Modal d'ajout et de modification -->
<div class="modal fade" id="modalRecurrence" tabindex="-1" aria-labelledby="titreModal" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
        <form id="formRecurrence" method="post">
            <input type="hidden" name="csrf_token" value="<?= recurrenceH($csrfToken) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <div class="modal-header"><div>
                <h5 class="modal-title" id="titreModal">Nouvelle récurrence</h5>
                <p class="text-muted small mb-0">Configurez une opération répétitive.</p>
            </div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id" id="recurrenceId">
                <div class="row g-3">
                    <div class="col-md-6"><label for="nom" class="form-label">Nom de l'opération</label>
                        <input type="text" name="nom" id="nom" class="form-control" maxlength="150" placeholder="Ex. : Loyer mensuel" required></div>
                    <div class="col-md-6"><label for="type" class="form-label">Type</label>
                        <select name="type" id="type" class="form-select" required>
                            <option value="expense">Dépense</option><option value="income">Revenu</option>
                        </select></div>
                    <div class="col-md-6"><label for="category_id" class="form-label">Catégorie</label>
                        <select name="category_id" id="category_id" class="form-select" required>
                            <option value="">Sélectionner une catégorie</option>
                            <?php foreach ($categories as $categorie): ?>
                                <option value="<?= (int) $categorie['id'] ?>" data-type="<?= recurrenceH($categorie['category_type']) ?>">
                                    <?= recurrenceH($categorie['name']) ?><?= $categorie['category_type'] === 'income' ? ' (Revenu)' : ' (Dépense)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$categories): ?><small class="text-danger">Aucune catégorie trouvée. Créez d'abord une catégorie.</small><?php endif; ?>
                    </div>
                    <div class="col-md-6"><label for="account_id" class="form-label">Compte</label>
                        <select name="account_id" id="account_id" class="form-select" required>
                            <option value="">Sélectionner un compte</option>
                            <?php foreach ($comptes as $compte): ?>
                                <option value="<?= (int) $compte['id'] ?>"><?= recurrenceH($compte['name']) ?> (<?= recurrenceH($compte['currency']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$comptes): ?><small class="text-danger">Aucun compte actif. Créez ou activez d'abord un compte.</small><?php endif; ?>
                    </div>
                    <div class="col-md-6"><label for="montant" class="form-label">Montant (Ar)</label>
                        <input type="number" name="montant" id="montant" class="form-control" min="1" step="1" required></div>
                    <div class="col-md-6"><label for="frequence" class="form-label">Fréquence</label>
                        <select name="frequence" id="frequence" class="form-select" required>
                            <option value="daily">Quotidienne</option><option value="weekly">Hebdomadaire</option>
                            <option value="monthly" selected>Mensuelle</option><option value="yearly">Annuelle</option>
                        </select></div>
                    <div class="col-md-6"><label for="start_date" class="form-label">Date de début</label>
                        <input type="date" name="start_date" id="start_date" class="form-control" required></div>
                    <div class="col-md-6"><label for="next_run_date" class="form-label">Prochaine date</label>
                        <input type="date" name="next_run_date" id="next_run_date" class="form-control" required></div>
                    <div class="col-md-6"><label for="end_date" class="form-label">Date de fin (facultative)</label>
                        <input type="date" name="end_date" id="end_date" class="form-control"></div>
                    <div class="col-md-6"><label for="is_active" class="form-label">Statut</label>
                        <select name="is_active" id="is_active" class="form-select" required>
                            <option value="1">Active</option><option value="0">En pause</option>
                        </select></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Enregistrer</button></div>
        </form>
    </div></div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>
<script>
const modalRecurrence = document.getElementById('modalRecurrence');
const formRecurrence = document.getElementById('formRecurrence');
const titreModal = document.getElementById('titreModal');
const champs = {
    id: document.getElementById('recurrenceId'),
    nom: document.getElementById('nom'),
    categorie: document.getElementById('category_id'),
    compte: document.getElementById('account_id'),
    type: document.getElementById('type'),
    montant: document.getElementById('montant'),
    frequence: document.getElementById('frequence'),
    startDate: document.getElementById('start_date'),
    date: document.getElementById('next_run_date'),
    endDate: document.getElementById('end_date'),
    statut: document.getElementById('is_active')
};

function filtrerCategories() {
    const type = champs.type.value;
    let selectionValide = false;
    Array.from(champs.categorie.options).forEach((option) => {
        if (!option.value) {
            option.hidden = false;
            return;
        }
        const visible = option.dataset.type === type;
        option.hidden = !visible;
        if (visible && option.value === champs.categorie.value) selectionValide = true;
    });
    if (!selectionValide) champs.categorie.value = '';
}

// Ouvrir un formulaire vide pour créer une récurrence.
document.getElementById('btnNouvelleRecurrence').addEventListener('click', () => {
    formRecurrence.reset();
    champs.id.value = '';
    champs.type.value = 'expense';
    champs.frequence.value = 'monthly';
    champs.statut.value = '1';
    const aujourdHui = new Date();
    const dateLocale = new Date(aujourdHui.getTime() - aujourdHui.getTimezoneOffset() * 60000)
        .toISOString().slice(0, 10);
    champs.startDate.value = dateLocale;
    champs.date.value = dateLocale;
    champs.endDate.value = '';
    titreModal.textContent = 'Nouvelle récurrence';
    filtrerCategories();
});

// Préremplir les champs depuis la ligne sélectionnée.
document.querySelectorAll('.btn-edit').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        champs.id.value = bouton.dataset.id;
        champs.nom.value = bouton.dataset.nom;
        champs.type.value = bouton.dataset.type;
        champs.categorie.value = bouton.dataset.categoryId;
        champs.compte.value = bouton.dataset.accountId;
        champs.montant.value = bouton.dataset.montant;
        champs.frequence.value = bouton.dataset.frequence;
        champs.startDate.value = bouton.dataset.startDate;
        champs.date.value = bouton.dataset.date;
        champs.endDate.value = bouton.dataset.endDate;
        champs.statut.value = bouton.dataset.statut;
        titreModal.textContent = 'Modifier la récurrence';
        filtrerCategories();
        champs.categorie.value = bouton.dataset.categoryId;
    });
});

champs.type.addEventListener('change', filtrerCategories);

function filtrerRecurrences() {
    const recherche = document.getElementById('rechercheRecurrence').value.trim().toLowerCase();
    const type = document.getElementById('filtreType').value;
    const statut = document.getElementById('filtreStatut').value;
    let nombreVisible = 0;

    document.querySelectorAll('#listeRecurrences tr').forEach((ligne) => {
        const visible = ligne.dataset.nom.includes(recherche) &&
            (!type || ligne.dataset.type === type) &&
            (!statut || ligne.dataset.statut === statut);
        ligne.classList.toggle('d-none', !visible);
        if (visible) nombreVisible++;
    });

    document.getElementById('nombreAffiche').textContent =
        nombreVisible + (nombreVisible > 1 ? ' opérations' : ' opération');
    document.getElementById('aucunResultat').classList.toggle('d-none', nombreVisible !== 0);
}

document.getElementById('rechercheRecurrence').addEventListener('input', filtrerRecurrences);
document.getElementById('filtreType').addEventListener('change', filtrerRecurrences);
document.getElementById('filtreStatut').addEventListener('change', filtrerRecurrences);
</script>
</body>
</html>
