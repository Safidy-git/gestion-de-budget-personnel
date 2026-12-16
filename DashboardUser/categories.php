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

$userId = (int) $_SESSION['user_id'];
$pageActive = 'categories';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

// Protection CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Messages
$message = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);

$erreur = '';

// ============================================
// 2. FONCTIONS UTILITAIRES
// ============================================

function h($valeur)
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

function redirigerCategories()
{
    header('Location: categories.php');
    exit;
}

// Types utilisés dans le formulaire
$typesCategories = [
    'depense' => 'expense',
    'revenu' => 'income'
];

// Icônes autorisées
$iconesAutorisees = [
    'fa-tag',
    'fa-utensils',
    'fa-car',
    'fa-house',
    'fa-heart-pulse',
    'fa-gamepad',
    'fa-book',
    'fa-money-bill-wave',
    'fa-laptop-code',
    'fa-cart-shopping',
    'fa-coins'
];

// ============================================
// 3. TRAITEMENT DES FORMULAIRES
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $_SESSION['flash_message'] =
            'Formulaire expiré. Veuillez réessayer.';

        redirigerCategories();
    }

    $action = $_POST['action'] ?? '';

    try {

        // ====================================
        // AJOUT OU MODIFICATION
        // ====================================

        if ($action === 'save') {

            $idBrut = trim((string) ($_POST['id'] ?? ''));
            $id = null;

            if ($idBrut !== '') {
                $id = filter_var(
                    $idBrut,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if ($id === false) {
                    throw new Exception(
                        'Identifiant de catégorie invalide.'
                    );
                }
            }

            $nom = trim($_POST['nom'] ?? '');
            $typeFormulaire = $_POST['type'] ?? '';
            $icone = $_POST['icone'] ?? 'fa-tag';
            $couleur = $_POST['couleur'] ?? '#635bdb';
            $description = trim($_POST['description'] ?? '');

            // Vérifier le nom
            if ($nom === '') {
                throw new Exception(
                    'Le nom de la catégorie est obligatoire.'
                );
            }

            if (mb_strlen($nom) > 100) {
                throw new Exception(
                    'Le nom ne doit pas dépasser 100 caractères.'
                );
            }

            // Convertir depense/revenu en expense/income
            if (!isset($typesCategories[$typeFormulaire])) {
                throw new Exception(
                    'Le type de catégorie est invalide.'
                );
            }

            $typeBDD = $typesCategories[$typeFormulaire];

            // Vérifier l'icône
            if (!in_array($icone, $iconesAutorisees, true)) {
                throw new Exception(
                    'L’icône sélectionnée est invalide.'
                );
            }

            // Vérifier la couleur hexadécimale
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $couleur)) {
                throw new Exception(
                    'La couleur sélectionnée est invalide.'
                );
            }

            if (mb_strlen($description) > 255) {
                throw new Exception(
                    'La description ne doit pas dépasser 255 caractères.'
                );
            }

            // --------------------------------
            // MODIFICATION
            // --------------------------------

            if ($id !== null) {

                // Vérifier que la catégorie appartient à l'utilisateur
                $verification = $pdo->prepare(
                    "SELECT id
                     FROM categories
                     WHERE id = :id
                       AND user_id = :user_id"
                );

                $verification->execute([
                    'id' => $id,
                    'user_id' => $userId
                ]);

                if (!$verification->fetch()) {
                    throw new Exception(
                        'Catégorie introuvable ou inaccessible.'
                    );
                }

                $sql = "UPDATE categories
                        SET name = :name,
                            category_type = :type,
                            icon = :icon,
                            color = :color,
                            description = :description
                        WHERE id = :id
                          AND user_id = :user_id";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'name' => $nom,
                    'type' => $typeBDD,
                    'icon' => $icone,
                    'color' => $couleur,
                    'description' => $description !== ''
                        ? $description
                        : null,
                    'id' => $id,
                    'user_id' => $userId
                ]);

                $_SESSION['flash_message'] =
                    'Catégorie modifiée avec succès.';

            } else {

                // --------------------------------
                // AJOUT
                // --------------------------------

                $sql = "INSERT INTO categories (
                            user_id,
                            name,
                            category_type,
                            icon,
                            color,
                            description,
                            is_default
                        )
                        VALUES (
                            :user_id,
                            :name,
                            :type,
                            :icon,
                            :color,
                            :description,
                            0
                        )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    'user_id' => $userId,
                    'name' => $nom,
                    'type' => $typeBDD,
                    'icon' => $icone,
                    'color' => $couleur,
                    'description' => $description !== ''
                        ? $description
                        : null
                ]);

                $_SESSION['flash_message'] =
                    'Catégorie ajoutée avec succès.';
            }

            redirigerCategories();
        }

        // ====================================
        // SUPPRESSION
        // ====================================

        if ($action === 'delete') {

            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($id === false || $id === null) {
                throw new Exception(
                    'Identifiant de catégorie invalide.'
                );
            }

            // Vérifier la propriété de la catégorie
            $verification = $pdo->prepare(
                "SELECT id, is_default
                 FROM categories
                 WHERE id = :id
                   AND user_id = :user_id"
            );

            $verification->execute([
                'id' => $id,
                'user_id' => $userId
            ]);

            $categorie = $verification->fetch(PDO::FETCH_ASSOC);

            if (!$categorie) {
                throw new Exception(
                    'Catégorie introuvable ou inaccessible.'
                );
            }

            if ((int) $categorie['is_default'] === 1) {
                throw new Exception(
                    'Cette catégorie par défaut ne peut pas être supprimée.'
                );
            }

            // La suppression échouera si des transactions
            // ou des budgets utilisent encore cette catégorie.
            try {

                $suppression = $pdo->prepare(
                    "DELETE FROM categories
                     WHERE id = :id
                       AND user_id = :user_id
                       AND is_default = 0"
                );

                $suppression->execute([
                    'id' => $id,
                    'user_id' => $userId
                ]);

                if ($suppression->rowCount() === 0) {
                    throw new Exception(
                        'La catégorie n’a pas pu être supprimée.'
                    );
                }

                $_SESSION['flash_message'] =
                    'Catégorie supprimée avec succès.';

            } catch (PDOException $e) {

                error_log($e->getMessage());

                $_SESSION['flash_message'] =
                    'Impossible de supprimer cette catégorie : '
                    . 'elle est peut-être utilisée par des transactions '
                    . 'ou des budgets.';
            }

            redirigerCategories();
        }

        throw new Exception('Action inconnue.');

    } catch (PDOException $e) {

        error_log($e->getMessage());

        if ($e->getCode() === '23000') {
            $erreur =
                'Une catégorie portant ce nom existe déjà '
                . 'pour ce type.';
        } else {
            $erreur =
                'Une erreur de base de données est survenue.';
        }

    } catch (Exception $e) {

        $erreur = $e->getMessage();
    }
}

// ============================================
// 4. FILTRES ET RECHERCHE
// ============================================

$recherche = trim($_GET['recherche'] ?? '');
$typeFiltre = $_GET['type'] ?? 'tous';

if (!in_array($typeFiltre, ['tous', 'depense', 'revenu'], true)) {
    $typeFiltre = 'tous';
}

// ============================================
// 5. RECUPERATION DES CATEGORIES
// ============================================

$sql = "SELECT
            c.id,
            c.name,
            c.category_type,
            c.icon,
            c.color,
            c.description,
            c.is_default,
            c.created_at,

            COUNT(DISTINCT t.id) AS nombre_transactions

        FROM categories c

        LEFT JOIN transactions t
            ON t.category_id = c.id
           AND t.user_id = c.user_id

        WHERE c.user_id = :user_id";

$params = [
    'user_id' => $userId
];

// Recherche par nom ou description
if ($recherche !== '') {

    $sql .= " AND (
                c.name LIKE :recherche_nom
                OR c.description LIKE :recherche_description
              )";

    $params['recherche_nom'] = '%' . $recherche . '%';
    $params['recherche_description'] = '%' . $recherche . '%';
}

// Filtre par type
if ($typeFiltre === 'depense') {
    $sql .= " AND c.category_type = 'expense'";
} elseif ($typeFiltre === 'revenu') {
    $sql .= " AND c.category_type = 'income'";
}

$sql .= " GROUP BY
            c.id,
            c.name,
            c.category_type,
            c.icon,
            c.color,
            c.description,
            c.is_default,
            c.created_at

          ORDER BY c.created_at DESC, c.name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$lignesCategories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$categories = [];

foreach ($lignesCategories as $ligne) {

    $categories[] = [
        'id' => (int) $ligne['id'],
        'nom' => $ligne['name'],
        'type' => $ligne['category_type'] === 'income'
            ? 'revenu'
            : 'depense',
        'icone' => $ligne['icon'] ?: 'fa-tag',
        'couleur' => $ligne['color'] ?: '#635bdb',
        'description' => $ligne['description'] ?? '',
        'nombre_transactions' => (int) $ligne['nombre_transactions'],
        'is_default' => (int) $ligne['is_default']
    ];
}

// ============================================
// 6. STATISTIQUES
// ============================================

$nombreTotal = count($categories);

$nombreDepenses = count(array_filter(
    $categories,
    fn($categorie) => $categorie['type'] === 'depense'
));

$nombreRevenus = count(array_filter(
    $categories,
    fn($categorie) => $categorie['type'] === 'revenu'
));

$categoriesFiltrees = $categories;

?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Catégories | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/categories.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php
require_once __DIR__ . '/../includes/Sidebar.php';
?>

<main class="categories-main">

    <!-- MESSAGES -->
    <?php if ($message !== ''): ?>
        <div class="alert alert-success" role="alert">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($erreur !== ''): ?>
        <div class="alert alert-danger" role="alert">
            <?= h($erreur) ?>
        </div>
    <?php endif; ?>

    <!-- EN-TETE -->
    <section class="page-header">

        <div>
            <span class="page-eyebrow">
                ORGANISATION FINANCIÈRE
            </span>

            <h1>Mes catégories</h1>

            <p>
                Organisez vos revenus et vos dépenses pour mieux comprendre
                où va votre argent.
            </p>
        </div>

        <button type="button"
                class="btn-primary-category"
                data-bs-toggle="modal"
                data-bs-target="#modalCategorie">

            <i class="fas fa-plus"></i>
            Nouvelle catégorie
        </button>

    </section>

    <!-- STATISTIQUES -->
    <section class="row g-4 category-stats">

        <div class="col-12 col-md-4">
            <div class="stat-card">

                <div class="stat-icon purple">
                    <i class="fas fa-layer-group"></i>
                </div>

                <div class="stat-label">
                    Toutes les catégories
                </div>

                <div class="stat-value">
                    <?= $nombreTotal ?>
                </div>

                <div class="stat-description">
                    Catégories disponibles
                </div>

            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="fas fa-arrow-trend-down"></i>
                </div>

                <div class="stat-label">
                    Catégories de dépenses
                </div>

                <div class="stat-value">
                    <?= $nombreDepenses ?>
                </div>

                <div class="stat-description">
                    Pour classer vos dépenses
                </div>

            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="stat-card">

                <div class="stat-icon green">
                    <i class="fas fa-arrow-trend-up"></i>
                </div>

                <div class="stat-label">
                    Catégories de revenus
                </div>

                <div class="stat-value">
                    <?= $nombreRevenus ?>
                </div>

                <div class="stat-description">
                    Pour classer vos revenus
                </div>

            </div>
        </div>

    </section>

    <!-- LISTE ET FILTRES -->
    <section class="categories-panel">

        <div class="panel-header">

            <div>
                <h2>Liste des catégories</h2>
                <p>Personnalisez les catégories selon vos besoins.</p>
            </div>

            <span class="category-count">
                <?= count($categoriesFiltrees) ?> résultat(s)
            </span>

        </div>

        <form method="GET"
              action="categories.php"
              class="filters-form">

            <div class="search-field">

                <i class="fas fa-search"></i>

                <input
                    type="search"
                    name="recherche"
                    value="<?= h($recherche) ?>"
                    placeholder="Rechercher une catégorie...">

            </div>

            <div class="type-field">

                <select name="type"
                        class="form-select"
                        aria-label="Type de catégorie">

                    <option value="tous"
                        <?= $typeFiltre === 'tous' ? 'selected' : '' ?>>
                        Tous les types
                    </option>

                    <option value="depense"
                        <?= $typeFiltre === 'depense' ? 'selected' : '' ?>>
                        Dépenses
                    </option>

                    <option value="revenu"
                        <?= $typeFiltre === 'revenu' ? 'selected' : '' ?>>
                        Revenus
                    </option>

                </select>

            </div>

            <button type="submit" class="btn-filter">
                <i class="fas fa-filter"></i>
                Filtrer
            </button>

            <a href="categories.php" class="btn-reset">
                Réinitialiser
            </a>

        </form>

        <!-- CARTES CATEGORIES -->
        <div class="row g-4 categories-grid">

            <?php if (empty($categoriesFiltrees)): ?>

                <div class="col-12">

                    <div class="empty-state">

                        <div class="empty-icon">
                            <i class="fas fa-folder-open"></i>
                        </div>

                        <h3>Aucune catégorie trouvée</h3>

                        <p>
                            Modifiez votre recherche ou créez une nouvelle
                            catégorie.
                        </p>

                        <button type="button"
                                class="btn-primary-category"
                                data-bs-toggle="modal"
                                data-bs-target="#modalCategorie">

                            <i class="fas fa-plus"></i>
                            Créer une catégorie
                        </button>

                    </div>

                </div>

            <?php else: ?>

                <?php foreach ($categoriesFiltrees as $categorie): ?>

                    <div class="col-12 col-md-6 col-xl-4">

                        <article class="category-card">

                            <div class="category-card-header">

                                <div class="category-symbol"
                                     style="--category-color: <?= h($categorie['couleur']) ?>">

                                    <i class="fas <?= h($categorie['icone']) ?>"></i>

                                </div>

                                <div class="category-actions">

                                    <!-- MODIFIER -->
                                    <button
                                        type="button"
                                        class="btn-icon-action btn-edit"
                                        title="Modifier"
                                        data-id="<?= $categorie['id'] ?>"
                                        data-nom="<?= h($categorie['nom']) ?>"
                                        data-type="<?= h($categorie['type']) ?>"
                                        data-icone="<?= h($categorie['icone']) ?>"
                                        data-couleur="<?= h($categorie['couleur']) ?>"
                                        data-description="<?= h($categorie['description']) ?>"
                                        data-default="<?= $categorie['is_default'] ?>">

                                        <i class="fas fa-pen"></i>

                                    </button>

                                    <!-- SUPPRIMER -->
                                    <button
                                        type="button"
                                        class="btn-icon-action btn-delete"
                                        title="Supprimer"
                                        data-id="<?= $categorie['id'] ?>"
                                        data-nom="<?= h($categorie['nom']) ?>"
                                        data-default="<?= $categorie['is_default'] ?>">

                                        <i class="fas fa-trash"></i>

                                    </button>

                                </div>

                            </div>

                            <h3><?= h($categorie['nom']) ?></h3>

                            <p class="category-description">
                                <?= h($categorie['description']) ?>
                            </p>

                            <div class="category-card-footer">

                                <span class="type-badge <?= h($categorie['type']) ?>">
                                    <?= $categorie['type'] === 'revenu'
                                        ? 'Revenu'
                                        : 'Dépense' ?>
                                </span>

                                <span class="transaction-number">
                                    <i class="fas fa-receipt"></i>

                                    <?= $categorie['nombre_transactions'] ?>
                                    transaction(s)
                                </span>

                            </div>

                        </article>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </section>

    <!-- INFORMATION -->
    <section class="category-info">

        <div class="info-icon">
            <i class="fas fa-circle-info"></i>
        </div>

        <div>
            <h3>Pourquoi utiliser des catégories ?</h3>

            <p>
                Les catégories permettent de classer chaque opération.
                Elles faciliteront ensuite les statistiques, les rapports
                et le suivi de vos budgets.
            </p>
        </div>

    </section>

</main>

<!-- ==========================================
     MODALE AJOUT / MODIFICATION
=========================================== -->

<div class="modal fade"
     id="modalCategorie"
     tabindex="-1"
     aria-labelledby="modalCategorieLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content category-modal">

            <div class="modal-header">

                <div>
                    <h2 class="modal-title" id="modalCategorieLabel">
                        Nouvelle catégorie
                    </h2>

                    <p>Personnalisez votre catégorie.</p>
                </div>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Fermer">
                </button>

            </div>

            <form id="formCategorie"
                  method="POST"
                  action="categories.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= h($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="action"
                       value="save">

                <div class="modal-body">

                    <input type="hidden"
                           id="categorie_id"
                           name="id">

                    <div class="mb-3">

                        <label for="nom_categorie" class="form-label">
                            Nom de la catégorie *
                        </label>

                        <input type="text"
                               class="form-control"
                               id="nom_categorie"
                               name="nom"
                               maxlength="100"
                               placeholder="Ex. : Shopping"
                               required>

                    </div>

                    <div class="mb-3">

                        <label for="type_categorie" class="form-label">
                            Type *
                        </label>

                        <select class="form-select"
                                id="type_categorie"
                                name="type"
                                required>

                            <option value="depense">Dépense</option>
                            <option value="revenu">Revenu</option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label for="icone_categorie" class="form-label">
                            Icône *
                        </label>

                        <select class="form-select"
                                id="icone_categorie"
                                name="icone"
                                required>

                            <option value="fa-tag">Étiquette</option>
                            <option value="fa-utensils">Alimentation</option>
                            <option value="fa-car">Transport</option>
                            <option value="fa-house">Logement</option>
                            <option value="fa-heart-pulse">Santé</option>
                            <option value="fa-gamepad">Loisirs</option>
                            <option value="fa-book">Éducation</option>
                            <option value="fa-money-bill-wave">Salaire</option>
                            <option value="fa-laptop-code">Freelance</option>
                            <option value="fa-cart-shopping">Achats</option>
                            <option value="fa-coins">Argent</option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label for="couleur_categorie" class="form-label">
                            Couleur *
                        </label>

                        <input type="color"
                               class="form-control form-control-color"
                               id="couleur_categorie"
                               name="couleur"
                               value="#635bdb"
                               required>

                    </div>

                    <div class="mb-3">

                        <label for="description_categorie" class="form-label">
                            Description
                        </label>

                        <textarea class="form-control"
                                  id="description_categorie"
                                  name="description"
                                  rows="3"
                                  maxlength="255"
                                  placeholder="Description de la catégorie..."></textarea>

                    </div>

                    <div class="form-notice">
                        <i class="fas fa-info-circle"></i>
                        Les catégories enregistrées seront conservées
                        dans votre compte.
                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn-cancel"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit" class="btn-primary-category">
                        <i class="fas fa-save"></i>
                        Enregistrer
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
      action="categories.php"
      hidden>

    <input type="hidden"
           name="csrf_token"
           value="<?= h($_SESSION['csrf_token']) ?>">

    <input type="hidden"
           name="action"
           value="delete">

    <input type="hidden"
           name="id"
           id="suppression_categorie_id">

</form>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
// ============================================
// MODIFIER UNE CATEGORIE
// ============================================

document.querySelectorAll('.btn-edit').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        if (this.dataset.default === '1') {
            alert(
                'Cette catégorie par défaut ne peut pas être modifiée.'
            );
            return;
        }

        const formulaire = document.getElementById('formCategorie');

        formulaire.reset();

        document.getElementById('categorie_id').value = this.dataset.id;
        document.getElementById('nom_categorie').value = this.dataset.nom;
        document.getElementById('type_categorie').value = this.dataset.type;
        document.getElementById('icone_categorie').value = this.dataset.icone;
        document.getElementById('couleur_categorie').value = this.dataset.couleur;
        document.getElementById('description_categorie').value =
            this.dataset.description;

        document.getElementById('modalCategorieLabel').textContent =
            'Modifier la catégorie';

        bootstrap.Modal.getOrCreateInstance(
            document.getElementById('modalCategorie')
        ).show();

    });

});

// ============================================
// PREPARER UNE NOUVELLE CATEGORIE
// ============================================

document.querySelectorAll('[data-bs-target="#modalCategorie"]').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        const formulaire = document.getElementById('formCategorie');

        formulaire.reset();

        document.getElementById('categorie_id').value = '';

        document.getElementById('couleur_categorie').value = '#635bdb';

        document.getElementById('modalCategorieLabel').textContent =
            'Nouvelle catégorie';

    });

});

// ============================================
// SUPPRIMER UNE CATEGORIE
// ============================================

document.querySelectorAll('.btn-delete').forEach(function (bouton) {

    bouton.addEventListener('click', function () {

        if (this.dataset.default === '1') {
            alert(
                'Cette catégorie par défaut ne peut pas être supprimée.'
            );
            return;
        }

        const nom = this.dataset.nom;
        const id = this.dataset.id;

        if (confirm(
            'Voulez-vous vraiment supprimer la catégorie « ' +
            nom + ' » ?'
        )) {

            document.getElementById('suppression_categorie_id').value = id;

            document.getElementById('formSuppression').submit();

        }

    });

});
</script>

</body>
</html>