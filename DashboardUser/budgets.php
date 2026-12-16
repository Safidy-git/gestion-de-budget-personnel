<?php
require_once __DIR__ . '/../includes/theme-init.php';
// ============================================
// 1. INITIALISATION ET SECURITE
// ============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/connexion.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$pageActive = 'budgets';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';
$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function budget_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function montantAr($montant): string
{
    return number_format((float) $montant, 0, ',', ' ') . ' Ar';
}

function pourcentageBudget($depense, $limite): int
{
    if ((float) $limite <= 0) {
        return 0;
    }
    return (int) round(((float) $depense / (float) $limite) * 100);
}

function dateBudgetValide(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function dateFinBudget(string $debut, string $periode): string
{
    $date = new DateTimeImmutable($debut);

    switch ($periode) {
        case 'semaine':
            return $date->modify('+6 days')->format('Y-m-d');
        case 'mois':
            return $date->modify('first day of next month')->modify('-1 day')->format('Y-m-d');
        case 'annee':
            return $date->modify('first day of January next year')->modify('-1 day')->format('Y-m-d');
        default:
            throw new InvalidArgumentException('Période invalide.');
    }
}

function redirigerBudgets(string $query = ''): void
{
    header('Location: budgets.php' . $query);
    exit;
}

$messageSucces = $_SESSION['budget_succes'] ?? '';
$messageErreur = $_SESSION['budget_erreur'] ?? '';
unset($_SESSION['budget_succes'], $_SESSION['budget_erreur']);

// ============================================
// 2. TRAITEMENT DES FORMULAIRES
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($csrfToken, $_POST['csrf_token'])
        ) {
            throw new RuntimeException('La session du formulaire a expiré. Rechargez la page.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'supprimer') {
            $budgetId = filter_var($_POST['budget_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$budgetId || $budgetId < 1) {
                throw new RuntimeException('Budget invalide.');
            }

            $stmt = $pdo->prepare('DELETE FROM budgets WHERE id = :id AND user_id = :user_id');
            $stmt->execute(['id' => $budgetId, 'user_id' => $userId]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Budget introuvable ou déjà supprimé.');
            }

            $_SESSION['budget_succes'] = 'Budget supprimé avec succès.';
            redirigerBudgets();
        }

        if ($action === 'enregistrer') {
            $budgetId = filter_var($_POST['budget_id'] ?? 0, FILTER_VALIDATE_INT);
            $budgetId = $budgetId === false ? 0 : (int) $budgetId;
            $nom = trim((string) ($_POST['nom'] ?? ''));
            $categorieId = filter_var($_POST['categorie_id'] ?? null, FILTER_VALIDATE_INT);
            $montantBrut = trim((string) ($_POST['montant_limite'] ?? ''));
            $dateDebut = trim((string) ($_POST['date_debut'] ?? ''));
            $periode = $_POST['periode'] ?? '';
            $seuilBrut = trim((string) ($_POST['alert_threshold'] ?? '80'));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($nom === '' || mb_strlen($nom) > 100) {
                throw new RuntimeException('Le nom est obligatoire et ne doit pas dépasser 100 caractères.');
            }
            if (!$categorieId || $categorieId < 1) {
                throw new RuntimeException('Choisissez une catégorie valide.');
            }
            if ($montantBrut === '' || !is_numeric($montantBrut) || !is_finite((float) $montantBrut) || (float) $montantBrut <= 0) {
                throw new RuntimeException('Le montant doit être un nombre positif.');
            }
            if (!is_string($periode) || !in_array($periode, ['semaine', 'mois', 'annee'], true)) {
                throw new RuntimeException('Choisissez une période valide.');
            }
            if (!dateBudgetValide($dateDebut)) {
                throw new RuntimeException('La date de début est invalide.');
            }
            if ($seuilBrut === '' || !is_numeric($seuilBrut) || (float) $seuilBrut < 1 || (float) $seuilBrut > 100) {
                throw new RuntimeException('Le seuil d’alerte doit être compris entre 1 et 100 %.');
            }
            if (mb_strlen($notes) > 1000) {
                throw new RuntimeException('Les notes ne doivent pas dépasser 1 000 caractères.');
            }

            $dateFin = dateFinBudget($dateDebut, $periode);

            $stmt = $pdo->prepare("SELECT id FROM categories WHERE id = :id AND user_id = :user_id AND category_type = 'expense' LIMIT 1");
            $stmt->execute(['id' => $categorieId, 'user_id' => $userId]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Cette catégorie de dépenses est introuvable.');
            }

            if ($budgetId > 0) {
                $stmt = $pdo->prepare('SELECT id FROM budgets WHERE id = :id AND user_id = :user_id');
                $stmt->execute(['id' => $budgetId, 'user_id' => $userId]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Budget introuvable.');
                }

                $stmt = $pdo->prepare('UPDATE budgets SET category_id = :category_id, name = :name, amount = :amount, start_date = :start_date, end_date = :end_date, alert_threshold = :alert_threshold, notes = :notes WHERE id = :id AND user_id = :user_id');
                $stmt->execute([
                    'category_id' => $categorieId,
                    'name' => $nom,
                    'amount' => $montantBrut,
                    'start_date' => $dateDebut,
                    'end_date' => $dateFin,
                    'alert_threshold' => $seuilBrut,
                    'notes' => $notes !== '' ? $notes : null,
                    'id' => $budgetId,
                    'user_id' => $userId
                ]);
                $_SESSION['budget_succes'] = 'Budget modifié avec succès.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO budgets (user_id, category_id, name, amount, start_date, end_date, alert_threshold, notes) VALUES (:user_id, :category_id, :name, :amount, :start_date, :end_date, :alert_threshold, :notes)');
                $stmt->execute([
                    'user_id' => $userId,
                    'category_id' => $categorieId,
                    'name' => $nom,
                    'amount' => $montantBrut,
                    'start_date' => $dateDebut,
                    'end_date' => $dateFin,
                    'alert_threshold' => $seuilBrut,
                    'notes' => $notes !== '' ? $notes : null
                ]);
                $_SESSION['budget_succes'] = 'Budget créé avec succès.';
            }
            redirigerBudgets();
        }

        throw new RuntimeException('Action inconnue.');
    } catch (Throwable $e) {
        if ($e instanceof RuntimeException || $e instanceof InvalidArgumentException) {
            $_SESSION['budget_erreur'] = $e->getMessage();
        } else {
            error_log('Erreur budgets.php : ' . $e->getMessage());
            $_SESSION['budget_erreur'] = 'Une erreur est survenue. Vérifiez la base de données.';
        }
        redirigerBudgets();
    }
}

// ============================================
// 3. PERIODE ET BUDGET SELECTIONNE
// ============================================
$periodeFiltre = $_GET['periode'] ?? 'mois';
if (!in_array($periodeFiltre, ['semaine', 'mois', 'annee'], true)) {
    $periodeFiltre = 'mois';
}

$budgetSelectionneId = filter_input(INPUT_GET, 'budget', FILTER_VALIDATE_INT);
if (!$budgetSelectionneId || $budgetSelectionneId < 1) {
    $budgetSelectionneId = null;
}

$aujourdHui = new DateTimeImmutable('today');
if ($periodeFiltre === 'semaine') {
    $debutFiltre = $aujourdHui->modify('monday this week');
    $finFiltre = $debutFiltre->modify('+6 days');
} elseif ($periodeFiltre === 'annee') {
    $debutFiltre = $aujourdHui->setDate((int) $aujourdHui->format('Y'), 1, 1);
    $finFiltre = $aujourdHui->setDate((int) $aujourdHui->format('Y'), 12, 31);
} else {
    $debutFiltre = $aujourdHui->modify('first day of this month');
    $finFiltre = $aujourdHui->modify('last day of this month');
}
$debutSql = $debutFiltre->format('Y-m-d');
$finSql = $finFiltre->format('Y-m-d');

// ============================================
// 4. CATEGORIES DE DEPENSES
// ============================================
$stmt = $pdo->prepare("SELECT id, name, icon, color FROM categories WHERE user_id = :user_id AND category_type = 'expense' ORDER BY name ASC");
$stmt->execute(['user_id' => $userId]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// 5. CHARGER LES BUDGETS DE LA PERIODE
// ============================================
$sqlBudgets = "SELECT
    b.id, b.category_id, b.name, b.amount, b.start_date, b.end_date,
    b.alert_threshold, b.notes,
    c.name AS categorie, c.icon AS categorie_icon, c.color AS categorie_color,
    COALESCE((
        SELECT SUM(t.amount)
        FROM transactions t
        WHERE t.user_id = b.user_id
          AND t.category_id = b.category_id
          AND t.transaction_type = 'expense'
          AND t.transaction_date >= b.start_date
          AND t.transaction_date < DATE_ADD(b.end_date, INTERVAL 1 DAY)
    ), 0) AS montant_depense
FROM budgets b
INNER JOIN categories c ON c.id = b.category_id
WHERE b.user_id = :user_id
  AND b.start_date <= :date_fin
  AND b.end_date >= :date_debut
ORDER BY b.start_date DESC, b.created_at DESC";

$stmt = $pdo->prepare($sqlBudgets);
$stmt->execute([
    'user_id' => $userId,
    'date_fin' => $finSql,
    'date_debut' => $debutSql
]);
$budgets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculer les valeurs de chaque budget pour les cartes.
foreach ($budgets as &$budget) {
    $limite = (float) $budget['amount'];
    $depense = (float) $budget['montant_depense'];
    $budget['montant_limite'] = $limite;
    $budget['montant_depense'] = $depense;
    $budget['reste'] = $limite - $depense;
    $budget['pourcentage'] = pourcentageBudget($depense, $limite);
}
unset($budget);

// ============================================
// 6. CHARGER LE BUDGET SELECTIONNE
// La sélection est vérifiée séparément pour éviter
// qu'un filtre de période masque le budget choisi.
// ============================================
$budgetSelectionne = null;
if ($budgetSelectionneId !== null) {
    $stmt = $pdo->prepare("SELECT
        b.id, b.category_id, b.name, b.amount, b.start_date, b.end_date,
        b.alert_threshold, b.notes,
        c.name AS categorie, c.icon AS categorie_icon, c.color AS categorie_color,
        COALESCE((
            SELECT SUM(t.amount)
            FROM transactions t
            WHERE t.user_id = b.user_id
              AND t.category_id = b.category_id
              AND t.transaction_type = 'expense'
              AND t.transaction_date >= b.start_date
              AND t.transaction_date < DATE_ADD(b.end_date, INTERVAL 1 DAY)
        ), 0) AS montant_depense
        FROM budgets b
        INNER JOIN categories c ON c.id = b.category_id
        WHERE b.id = :budget_id AND b.user_id = :user_id
        LIMIT 1");
    $stmt->execute(['budget_id' => $budgetSelectionneId, 'user_id' => $userId]);
    $budgetSelectionne = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($budgetSelectionne) {
        $budgetSelectionne['montant_limite'] = (float) $budgetSelectionne['amount'];
        $budgetSelectionne['montant_depense'] = (float) $budgetSelectionne['montant_depense'];
        $budgetSelectionne['reste'] = $budgetSelectionne['montant_limite'] - $budgetSelectionne['montant_depense'];
        $budgetSelectionne['pourcentage'] = pourcentageBudget(
            $budgetSelectionne['montant_depense'],
            $budgetSelectionne['montant_limite']
        );
    } else {
        $budgetSelectionneId = null;
        $messageErreur = $messageErreur ?: 'Le budget sélectionné est introuvable.';
    }
}

// Les statistiques affichent uniquement le budget sélectionné.
$totalBudget = $budgetSelectionne ? $budgetSelectionne['montant_limite'] : 0;
$totalDepenses = $budgetSelectionne ? $budgetSelectionne['montant_depense'] : 0;
$resteGlobal = $budgetSelectionne ? $budgetSelectionne['reste'] : 0;
$budgetsDepasses = ($budgetSelectionne && $totalDepenses > $totalBudget) ? 1 : 0;
$budgetsEnAlerte = 0;
if ($budgetSelectionne && !$budgetsDepasses && $totalBudget > 0 && ($totalDepenses / $totalBudget) * 100 >= (float) $budgetSelectionne['alert_threshold']) {
    $budgetsEnAlerte = 1;
}
$nombreBudgets = count($budgets);

// ============================================
// 7. BUDGET A MODIFIER
// ============================================
$budgetAModifier = null;
$modifierId = filter_input(INPUT_GET, 'modifier', FILTER_VALIDATE_INT);
if ($modifierId && $modifierId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM budgets WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $modifierId, 'user_id' => $userId]);
    $budgetAModifier = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$budgetAModifier) {
        $messageErreur = 'Le budget demandé est introuvable.';
    }
}
$modalOuverte = $budgetAModifier !== null;
?>
<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Budgets | BudgetApp</title>
    <link rel="stylesheet" href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboarduser/budgets.css">
    <link rel="stylesheet" href="../assets/css/theme.css">

    <style>
        .btn-select-budget{display:inline-flex;align-items:center;gap:8px;margin-top:16px;padding:9px 14px;border-radius:8px;background:#f1edff;color:#6c4ce0;text-decoration:none;font-weight:600;font-size:14px;transition:background .2s ease}
        .btn-select-budget:hover{background:#e4dcff;color:#5032bd}
        .budget-card.is-selected{outline:2px solid #6c4ce0;outline-offset:3px}

        /* Garde les boutons Modifier/Supprimer à l'intérieur de chaque carte. */
        .budget-card{box-sizing:border-box;min-width:0;overflow:hidden}
        .budget-card-top{display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;min-width:0}
        .budget-actions{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex:0 0 auto;max-width:100%;margin-left:auto}
        .budget-actions form{display:flex;margin:0;padding:0;flex:0 0 auto}
        .budget-actions .btn-budget-action{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;min-width:36px;padding:0;margin:0;border:1px solid #e5e7eb;border-radius:8px;background:#fff;color:#4b5563;text-decoration:none;line-height:1;flex:0 0 36px}
        .budget-actions .btn-budget-action:hover{background:#f3f4f6;color:#111827}
        .budget-actions .btn-budget-action i{margin:0;line-height:1}
        .budget-card-top .category-icon{flex:0 0 auto}
        @media (max-width: 400px){.budget-actions{gap:5px}.budget-actions .btn-budget-action{width:32px;height:32px;min-width:32px;flex-basis:32px}}
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>
<main class="budgets-main">
    <section class="page-header">
        <div>
            <span class="page-eyebrow">PLANIFICATION FINANCIÈRE</span>
            <h1>Mes budgets</h1>
            <p>Définissez vos limites et maîtrisez vos dépenses.</p>
        </div>
        <button type="button" class="btn-primary-budget" data-bs-toggle="modal" data-bs-target="#modalBudget">
            <i class="fas fa-plus"></i> Créer un budget
        </button>
    </section>

    <?php if ($messageSucces !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= budget_h($messageSucces) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endif; ?>
    <?php if ($messageErreur !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= budget_h($messageErreur) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <section class="row g-4 summary-section">
        <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon purple"><i class="fas fa-wallet"></i></div>
                <div class="summary-label">Budget</div>
                <div class="summary-value"><?= budget_h(montantAr($totalBudget)) ?></div>
                <div class="summary-description"><?= $budgetSelectionne ? budget_h($budgetSelectionne['name']) : 'Sélectionnez un budget ci-dessous' ?></div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon red"><i class="fas fa-chart-line"></i></div>
                <div class="summary-label">Dépenses réalisées</div>
                <div class="summary-value"><?= budget_h(montantAr($totalDepenses)) ?></div>
                <div class="summary-description">Dépenses du budget sélectionné</div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon green"><i class="fas fa-piggy-bank"></i></div>
                <div class="summary-label">Reste disponible</div>
                <div class="summary-value <?= $resteGlobal < 0 ? 'text-danger' : '' ?>"><?= budget_h(montantAr($resteGlobal)) ?></div>
                <div class="summary-description"><?= !$budgetSelectionne ? 'Sélectionnez un budget' : ($resteGlobal < 0 ? 'Montant dépassant la limite' : 'Montant encore disponible') ?></div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <div class="summary-card">
                <div class="summary-icon orange"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="summary-label">Budgets dépassés</div>
                <div class="summary-value"><?= (int) $budgetsDepasses ?></div>
                <div class="summary-description">
                    <?php if (!$budgetSelectionne): ?>Sélectionnez un budget
                    <?php elseif ($budgetsDepasses === 1): ?>Ce budget a dépassé sa limite
                    <?php elseif ($budgetsEnAlerte === 1): ?>Seuil d'alerte atteint
                    <?php else: ?>Ce budget n'est pas dépassé<?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="period-panel">
        <div>
            <h2>Suivi de mes budgets</h2>
            <p>Consultez les budgets actifs pendant une période.</p>
        </div>
        <form method="GET" action="budgets.php" class="period-form">
            <label for="periode">Période</label>
            <select name="periode" id="periode" class="form-select">
                <option value="semaine" <?= $periodeFiltre === 'semaine' ? 'selected' : '' ?>>Cette semaine</option>
                <option value="mois" <?= $periodeFiltre === 'mois' ? 'selected' : '' ?>>Ce mois-ci</option>
                <option value="annee" <?= $periodeFiltre === 'annee' ? 'selected' : '' ?>>Cette année</option>
            </select>
            <button type="submit" class="btn-period">Appliquer</button>
        </form>
    </section>

    <section class="budgets-panel">
        <div class="panel-header">
            <div><h2>Budgets par catégorie</h2><p>Cliquez sur un budget pour actualiser les quatre statistiques.</p></div>
            <span class="budget-count"><?= (int) $nombreBudgets ?> budget(s)</span>
        </div>

        <?php if (empty($budgets)): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fas fa-chart-pie"></i></div>
                <h3>Aucun budget pour cette période</h3>
                <p>Créez un budget pour commencer à suivre vos dépenses.</p>
                <button type="button" class="btn-primary-budget" data-bs-toggle="modal" data-bs-target="#modalBudget"><i class="fas fa-plus"></i> Créer mon premier budget</button>
            </div>
        <?php else: ?>
            <div class="row g-4 budget-grid">
                <?php foreach ($budgets as $budget): ?>
                    <?php
                    $limite = (float) $budget['montant_limite'];
                    $depense = (float) $budget['montant_depense'];
                    $reste = (float) $budget['reste'];
                    $pourcentage = (int) $budget['pourcentage'];
                    $largeurBarre = min($pourcentage, 100);
                    if ($pourcentage >= 100) {
                        $couleur = 'danger';
                        $statut = 'Budget dépassé';
                    } elseif ($pourcentage >= (float) $budget['alert_threshold']) {
                        $couleur = 'warning';
                        $statut = 'Seuil d’alerte atteint';
                    } else {
                        $couleur = 'success';
                        $statut = 'Budget sous contrôle';
                    }
                    $dateDebutAffichee = date('d/m/Y', strtotime($budget['start_date']));
                    $dateFinAffichee = date('d/m/Y', strtotime($budget['end_date']));
                    $estSelectionne = $budgetSelectionneId === (int) $budget['id'];
                    ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <article class="budget-card <?= $estSelectionne ? 'is-selected' : '' ?>">
                            <div class="budget-card-top">
                                <div class="category-icon"><i class="fas fa-tag"></i></div>
                                <div class="budget-actions">
                                    <a class="btn-budget-action" href="budgets.php?periode=<?= budget_h($periodeFiltre) ?>&modifier=<?= (int) $budget['id'] ?>" title="Modifier" aria-label="Modifier le budget"><i class="fas fa-pen"></i></a>
                                    <form method="POST" action="budgets.php" onsubmit="return confirm('Voulez-vous vraiment supprimer ce budget ?');">
                                        <input type="hidden" name="csrf_token" value="<?= budget_h($csrfToken) ?>">
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="budget_id" value="<?= (int) $budget['id'] ?>">
                                        <button type="submit" class="btn-budget-action" title="Supprimer" aria-label="Supprimer le budget"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                            <h3><?= budget_h($budget['name']) ?></h3>
                            <div class="budget-period"><?= budget_h($budget['categorie']) ?> · <?= budget_h($dateDebutAffichee) ?> au <?= budget_h($dateFinAffichee) ?></div>
                            <div class="budget-amounts">
                                <div><span class="amount-label">Dépensé</span><strong><?= budget_h(montantAr($depense)) ?></strong></div>
                                <div class="text-end"><span class="amount-label">Limite</span><strong><?= budget_h(montantAr($limite)) ?></strong></div>
                            </div>
                            <div class="progress budget-progress" role="progressbar" aria-valuenow="<?= min($pourcentage, 100) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Consommation du budget">
                                <div class="progress-bar bg-<?= budget_h($couleur) ?>" style="width: <?= $largeurBarre ?>%"></div>
                            </div>
                            <div class="budget-progress-info">
                                <span><?= $pourcentage ?> % utilisé</span>
                                <span class="<?= $reste < 0 ? 'text-danger' : '' ?>"><?= budget_h(montantAr(abs($reste))) ?> <?= $reste < 0 ? 'de dépassement' : 'restants' ?></span>
                            </div>
                            <div class="budget-status <?= budget_h($couleur) ?>">
                                <i class="fas <?= $couleur === 'danger' ? 'fa-exclamation-circle' : ($couleur === 'warning' ? 'fa-exclamation-triangle' : 'fa-check-circle') ?>"></i>
                                <?= budget_h($statut) ?>
                            </div>
                            <a href="budgets.php?periode=<?= budget_h($periodeFiltre) ?>&budget=<?= (int) $budget['id'] ?>" class="btn-select-budget" <?= $estSelectionne ? 'aria-current="true"' : '' ?>>
                                <i class="fas fa-chart-pie"></i> <?= $estSelectionne ? 'Budget sélectionné' : 'Voir les statistiques' ?>
                            </a>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="budget-tip">
        <div class="tip-icon"><i class="fas fa-lightbulb"></i></div>
        <div><h3>Conseil pour mieux gérer votre budget</h3><p>Prévoyez une limite réaliste et consultez régulièrement les dépenses enregistrées.</p></div>
    </section>
</main>

<!-- MODALE CREATION / MODIFICATION -->
<div class="modal fade" id="modalBudget" tabindex="-1" aria-labelledby="modalBudgetLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content budget-modal">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title" id="modalBudgetLabel"><?= $budgetAModifier ? 'Modifier le budget' : 'Créer un budget' ?></h2>
                    <p>Définissez votre limite de dépenses.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <form method="POST" action="budgets.php">
                <input type="hidden" name="csrf_token" value="<?= budget_h($csrfToken) ?>">
                <input type="hidden" name="action" value="enregistrer">
                <input type="hidden" name="budget_id" value="<?= (int) ($budgetAModifier['id'] ?? 0) ?>">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="nom_budget" class="form-label">Nom du budget *</label>
                        <input type="text" class="form-control" id="nom_budget" name="nom" maxlength="100" placeholder="Ex. : Budget alimentation" value="<?= budget_h($budgetAModifier['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="categorie_budget" class="form-label">Catégorie de dépenses *</label>
                        <select class="form-select" id="categorie_budget" name="categorie_id" required>
                            <option value="">Choisir une catégorie</option>
                            <?php foreach ($categories as $categorie): ?>
                                <option value="<?= (int) $categorie['id'] ?>" <?= (int) ($budgetAModifier['category_id'] ?? 0) === (int) $categorie['id'] ? 'selected' : '' ?>><?= budget_h($categorie['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($categories)): ?><small class="text-danger">Créez d'abord une catégorie de type dépense dans la page Catégories.</small><?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label for="montant_limite" class="form-label">Montant maximal (Ar) *</label>
                        <input type="number" class="form-control" id="montant_limite" name="montant_limite" min="1" step="1" placeholder="Ex. : 200000" value="<?= budget_h($budgetAModifier['amount'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="periode_budget" class="form-label">Période *</label>
                        <?php
                        $periodeExistante = 'mois';
                        if ($budgetAModifier) {
                            $debutExistant = new DateTimeImmutable($budgetAModifier['start_date']);
                            $finExistante = new DateTimeImmutable($budgetAModifier['end_date']);
                            $jours = (int) $debutExistant->diff($finExistante)->days + 1;
                            if ($jours === 7) {
                                $periodeExistante = 'semaine';
                            } elseif ($debutExistant->format('m-d') === '01-01' && $finExistante->format('m-d') === '12-31') {
                                $periodeExistante = 'annee';
                            }
                        }
                        ?>
                        <select class="form-select" id="periode_budget" name="periode" required>
                            <option value="semaine" <?= $periodeExistante === 'semaine' ? 'selected' : '' ?>>Hebdomadaire</option>
                            <option value="mois" <?= $periodeExistante === 'mois' ? 'selected' : '' ?>>Mensuel</option>
                            <option value="annee" <?= $periodeExistante === 'annee' ? 'selected' : '' ?>>Annuel</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="date_debut" class="form-label">Date de début *</label>
                        <input type="date" class="form-control" id="date_debut" name="date_debut" value="<?= budget_h($budgetAModifier['start_date'] ?? date('Y-m-01')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="alert_threshold" class="form-label">Seuil d'alerte (%)</label>
                        <input type="number" class="form-control" id="alert_threshold" name="alert_threshold" min="1" max="100" step="1" value="<?= budget_h($budgetAModifier['alert_threshold'] ?? 80) ?>" required>
                        <small class="text-muted">Exemple : 80 signifie une alerte à 80 % du budget.</small>
                    </div>
                    <div class="mb-3">
                        <label for="notes_budget" class="form-label">Notes (facultatif)</label>
                        <textarea class="form-control" id="notes_budget" name="notes" rows="3" maxlength="1000" placeholder="Informations complémentaires..."><?= budget_h($budgetAModifier['notes'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="budgets.php?periode=<?= budget_h($periodeFiltre) ?>" class="btn-cancel">Annuler</a>
                    <button type="submit" class="btn-primary-budget" <?= empty($categories) ? 'disabled' : '' ?>><i class="fas fa-save"></i> <?= $budgetAModifier ? 'Enregistrer les modifications' : 'Enregistrer le budget' ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>
<?php if ($modalOuverte): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalElement = document.getElementById('modalBudget');
    bootstrap.Modal.getOrCreateInstance(modalElement).show();
});
</script>
<?php endif; ?>
</body>
</html>
