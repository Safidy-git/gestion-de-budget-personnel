
<?php
// ======================================================
// 1. SESSION, BASE DE DONNEES ET SECURITE
// ======================================================
require_once __DIR__ . '/../includes/theme-init.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$pageActive = 'parametres';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$erreur = '';
$succes = '';

$sectionsAutorisees = [
    'profil',
    'securite',
    'notifications',
    'apparence',
    'preferences'
];

$sectionActive = $_GET['section'] ?? 'profil';

if (!in_array($sectionActive, $sectionsAutorisees, true)) {
    $sectionActive = 'profil';
}

// ======================================================
// 2. CREATION DE LA TABLE DES PREFERENCES
// ======================================================

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_settings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,

            notification_depenses TINYINT(1) NOT NULL DEFAULT 1,
            notification_echeances TINYINT(1) NOT NULL DEFAULT 1,
            notification_objectifs TINYINT(1) NOT NULL DEFAULT 1,
            notification_email TINYINT(1) NOT NULL DEFAULT 0,

            theme VARCHAR(10) NOT NULL DEFAULT 'light',
            currency VARCHAR(3) NOT NULL DEFAULT 'MGA',
            budget_period VARCHAR(10) NOT NULL DEFAULT 'monthly',
            date_format VARCHAR(10) NOT NULL DEFAULT 'd/m/Y',

            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,

            CONSTRAINT fk_user_settings_user
                FOREIGN KEY (user_id)
                REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Creer les preferences par defaut si elles n'existent pas.
    $requete = $pdo->prepare("
        INSERT IGNORE INTO user_settings (user_id)
        VALUES (:user_id)
    ");

    $requete->execute(['user_id' => $userId]);

} catch (PDOException $e) {
    error_log('Erreur initialisation parametres : ' . $e->getMessage());
    $erreur = "Impossible d'initialiser les paramètres. Vérifie la base de données.";
}

// ======================================================
// 3. FONCTION DE REDIRECTION APRES ENREGISTREMENT
// ======================================================

function redirigerParametres(string $section, string $message): void
{
    header(
        'Location: parametres.php?section='
        . urlencode($section)
        . '&message='
        . urlencode($message)
    );
    exit;
}

// ======================================================
// 4. TRAITEMENT DES FORMULAIRES
// ======================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erreur === '') {

    // Verification du jeton CSRF.
    $tokenRecu = $_POST['csrf_token'] ?? '';

    if (
        !is_string($tokenRecu)
        || !hash_equals($csrfToken, $tokenRecu)
    ) {
        $erreur = "La session du formulaire a expiré. Recharge la page et réessaie.";
    } else {

        $action = $_POST['action'] ?? '';

        // --------------------------------------------------
        // A. MODIFICATION DU PROFIL
        // --------------------------------------------------

        if ($action === 'modifier_profil') {

            $prenomNouveau = trim($_POST['prenom'] ?? '');
            $nomNouveau = trim($_POST['nom'] ?? '');
            $emailNouveau = trim($_POST['email'] ?? '');

            if ($prenomNouveau === '') {
                $erreur = 'Le prénom est obligatoire.';
            } elseif (
                strlen($prenomNouveau) > 100
                || strlen($nomNouveau) > 100
            ) {
                $erreur = 'Le prénom et le nom ne doivent pas dépasser 100 caractères.';
            } elseif (
                !filter_var($emailNouveau, FILTER_VALIDATE_EMAIL)
                || strlen($emailNouveau) > 190
            ) {
                $erreur = 'Adresse e-mail invalide.';
            } else {
                try {
                    $requete = $pdo->prepare("
                        UPDATE users
                        SET prenom = :prenom,
                            nom = :nom,
                            email = :email
                        WHERE id = :user_id
                    ");

                    $requete->execute([
                        'prenom' => $prenomNouveau,
                        'nom' => $nomNouveau,
                        'email' => $emailNouveau,
                        'user_id' => $userId
                    ]);

                    // Actualiser les informations de la session.
                    $_SESSION['prenom'] = $prenomNouveau;
                    $_SESSION['nom'] = $nomNouveau;
                    $_SESSION['email'] = $emailNouveau;

                    redirigerParametres(
                        'profil',
                        'profil_enregistre'
                    );

                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $erreur = "Cette adresse e-mail est déjà utilisée.";
                    } else {
                        error_log('Erreur modification profil : ' . $e->getMessage());
                        $erreur = "Impossible d'enregistrer le profil.";
                    }
                }
            }

            $sectionActive = 'profil';
        }

        // --------------------------------------------------
        // B. MODIFICATION DU MOT DE PASSE
        // --------------------------------------------------

        elseif ($action === 'modifier_mot_de_passe') {

            $motDePasseActuel = $_POST['currentPassword'] ?? '';
            $nouveauMotDePasse = $_POST['newPassword'] ?? '';
            $confirmation = $_POST['confirmPassword'] ?? '';

            if (
                !is_string($motDePasseActuel)
                || !is_string($nouveauMotDePasse)
                || !is_string($confirmation)
            ) {
                $erreur = 'Les données envoyées sont invalides.';
            } elseif (
                $motDePasseActuel === ''
                || $nouveauMotDePasse === ''
                || $confirmation === ''
            ) {
                $erreur = 'Tous les champs du mot de passe sont obligatoires.';
            } elseif (strlen($nouveauMotDePasse) < 8) {
                $erreur = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
            } elseif ($nouveauMotDePasse !== $confirmation) {
                $erreur = 'Les deux nouveaux mots de passe ne correspondent pas.';
            } elseif ($motDePasseActuel === $nouveauMotDePasse) {
                $erreur = 'Le nouveau mot de passe doit être différent de l’ancien.';
            } else {
                try {
                    $requete = $pdo->prepare("
                        SELECT password
                        FROM users
                        WHERE id = :user_id
                        LIMIT 1
                    ");

                    $requete->execute(['user_id' => $userId]);
                    $utilisateur = $requete->fetch(PDO::FETCH_ASSOC);

                    if (
                        !$utilisateur
                        || !password_verify(
                            $motDePasseActuel,
                            $utilisateur['password']
                        )
                    ) {
                        $erreur = 'Le mot de passe actuel est incorrect.';
                    } else {
                        $nouveauHash = password_hash(
                            $nouveauMotDePasse,
                            PASSWORD_DEFAULT
                        );

                        $requete = $pdo->prepare("
                            UPDATE users
                            SET password = :password
                            WHERE id = :user_id
                        ");

                        $requete->execute([
                            'password' => $nouveauHash,
                            'user_id' => $userId
                        ]);

                        redirigerParametres(
                            'securite',
                            'mot_de_passe_modifie'
                        );
                    }

                } catch (PDOException $e) {
                    error_log('Erreur modification mot de passe : ' . $e->getMessage());
                    $erreur = "Impossible de modifier le mot de passe.";
                }
            }

            $sectionActive = 'securite';
        }

        // --------------------------------------------------
        // C. PREFERENCES DE NOTIFICATIONS
        // --------------------------------------------------

        elseif ($action === 'modifier_notifications') {

            $depenses = isset($_POST['notification_depenses']) ? 1 : 0;
            $echeances = isset($_POST['notification_echeances']) ? 1 : 0;
            $objectifs = isset($_POST['notification_objectifs']) ? 1 : 0;
            $emailNotifications = isset($_POST['notification_email']) ? 1 : 0;

            try {
                $requete = $pdo->prepare("
                    UPDATE user_settings
                    SET notification_depenses = :depenses,
                        notification_echeances = :echeances,
                        notification_objectifs = :objectifs,
                        notification_email = :email
                    WHERE user_id = :user_id
                ");

                $requete->execute([
                    'depenses' => $depenses,
                    'echeances' => $echeances,
                    'objectifs' => $objectifs,
                    'email' => $emailNotifications,
                    'user_id' => $userId
                ]);

                redirigerParametres(
                    'notifications',
                    'notifications_enregistrees'
                );

            } catch (PDOException $e) {
                error_log('Erreur notifications : ' . $e->getMessage());
                $erreur = "Impossible d'enregistrer les notifications.";
            }

            $sectionActive = 'notifications';
        }

        // --------------------------------------------------
        // D. MODIFICATION DU THEME
        // --------------------------------------------------

        elseif ($action === 'modifier_theme') {

            $theme = $_POST['theme'] ?? '';

            if (!in_array($theme, ['light', 'dark'], true)) {
                $erreur = 'Le thème sélectionné est invalide.';
            } else {
                try {
                    $requete = $pdo->prepare("
                        UPDATE user_settings
                        SET theme = :theme
                        WHERE user_id = :user_id
                    ");

                    $requete->execute([
                        'theme' => $theme,
                        'user_id' => $userId
                    ]);

                    redirigerParametres(
                        'apparence',
                        'theme_enregistre'
                    );

                } catch (PDOException $e) {
                    error_log('Erreur theme : ' . $e->getMessage());
                    $erreur = "Impossible d'enregistrer le thème.";
                }
            }

            $sectionActive = 'apparence';
        }

        // --------------------------------------------------
        // E. PREFERENCES FINANCIERES
        // --------------------------------------------------

        elseif ($action === 'modifier_preferences') {

            $devise = $_POST['currency'] ?? '';
            $periode = $_POST['budget_period'] ?? '';
            $formatDate = $_POST['date_format'] ?? '';

            $devisesAutorisees = ['MGA', 'EUR', 'USD', 'CAD', 'GBP'];
            $periodesAutorisees = ['monthly', 'weekly', 'yearly'];
            $formatsAutorises = ['d/m/Y', 'Y-m-d', 'm/d/Y'];

            if (!in_array($devise, $devisesAutorisees, true)) {
                $erreur = 'La devise sélectionnée est invalide.';
            } elseif (!in_array($periode, $periodesAutorisees, true)) {
                $erreur = 'La période budgétaire est invalide.';
            } elseif (!in_array($formatDate, $formatsAutorises, true)) {
                $erreur = 'Le format de date est invalide.';
            } else {
                try {
                    $requete = $pdo->prepare("
                        UPDATE user_settings
                        SET currency = :currency,
                            budget_period = :budget_period,
                            date_format = :date_format
                        WHERE user_id = :user_id
                    ");

                    $requete->execute([
                        'currency' => $devise,
                        'budget_period' => $periode,
                        'date_format' => $formatDate,
                        'user_id' => $userId
                    ]);

                    redirigerParametres(
                        'preferences',
                        'preferences_enregistrees'
                    );

                } catch (PDOException $e) {
                    error_log('Erreur preferences : ' . $e->getMessage());
                    $erreur = "Impossible d'enregistrer les préférences financières.";
                }
            }

            $sectionActive = 'preferences';
        } else {
            $erreur = 'Action non reconnue.';
        }
    }
}

// ======================================================
// 5. CHARGEMENT DES DONNEES ENREGISTREES
// ======================================================

try {
    $requete = $pdo->prepare("
        SELECT id, prenom, nom, email
        FROM users
        WHERE id = :user_id
        LIMIT 1
    ");

    $requete->execute(['user_id' => $userId]);
    $utilisateur = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$utilisateur) {
        session_destroy();
        header('Location: ../login.php');
        exit;
    }

    $prenom = $utilisateur['prenom'];
    $nom = $utilisateur['nom'];
    $email = $utilisateur['email'];

    $_SESSION['prenom'] = $prenom;
    $_SESSION['nom'] = $nom;
    $_SESSION['email'] = $email;

    $requete = $pdo->prepare("
        SELECT *
        FROM user_settings
        WHERE user_id = :user_id
        LIMIT 1
    ");

    $requete->execute(['user_id' => $userId]);
    $parametres = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$parametres) {
        throw new RuntimeException('Préférences utilisateur introuvables.');
    }

} catch (Throwable $e) {
    error_log('Erreur chargement parametres : ' . $e->getMessage());

    if ($erreur === '') {
        $erreur = "Impossible de charger toutes les données de votre compte.";
    }

    $parametres = [
        'notification_depenses' => 1,
        'notification_echeances' => 1,
        'notification_objectifs' => 1,
        'notification_email' => 0,
        'theme' => 'light',
        'currency' => 'MGA',
        'budget_period' => 'monthly',
        'date_format' => 'd/m/Y'
    ];
}

// ======================================================
// 6. MESSAGES DE CONFIRMATION
// ======================================================

$messages = [
    'profil_enregistre' => 'Votre profil a été mis à jour.',
    'mot_de_passe_modifie' => 'Votre mot de passe a été modifié.',
    'notifications_enregistrees' => 'Vos préférences de notifications ont été enregistrées.',
    'theme_enregistre' => 'Votre thème a été enregistré.',
    'preferences_enregistrees' => 'Vos préférences financières ont été enregistrées.'
];

$messageGet = $_GET['message'] ?? '';

if (isset($messages[$messageGet])) {
    $succes = $messages[$messageGet];
}

// ======================================================
// 7. FONCTIONS D'AFFICHAGE
// ======================================================

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function sectionActive(string $section, string $active): string
{
    return $section === $active ? 'active' : '';
}

?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Paramètres | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/parametres.css">
    <link rel="stylesheet" href="../assets/css/theme.css">

</head>

<body class="<?= $parametres['theme'] === 'dark' ? 'settings-dark-preview' : '' ?>">

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="settings-main">
    <div class="settings-container">

        <!-- EN-TETE -->
        <header class="settings-header">
            <div>
                <span class="page-eyebrow">CONFIGURATION</span>
                <h1>Paramètres</h1>
                <p>Personnalisez votre espace et gérez vos préférences.</p>
            </div>

            <div class="settings-header-icon">
                <i class="fas fa-sliders-h"></i>
            </div>
        </header>

        <!-- MESSAGES -->
        <?php if ($erreur !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= e($erreur) ?>
            </div>
        <?php endif; ?>

        <?php if ($succes !== ''): ?>
            <div class="alert alert-success" role="status">
                <i class="fas fa-check-circle me-2"></i>
                <?= e($succes) ?>
            </div>
        <?php endif; ?>

        <!-- RESUME DU COMPTE -->
        <section class="account-summary">
            <div class="account-avatar">
                <?= e(mb_strtoupper(mb_substr($prenom, 0, 1, 'UTF-8'), 'UTF-8')) ?>
            </div>

            <div class="account-summary-info">
                <h2><?= e(trim($prenom . ' ' . $nom)) ?></h2>
                <p><?= e($email) ?></p>
            </div>

            <span class="account-status">
                <i class="fas fa-circle"></i>
                Mon compte
            </span>
        </section>

        <div class="settings-layout">

            <!-- NAVIGATION -->
            <nav class="settings-navigation"
                 aria-label="Navigation des paramètres">

                <a href="parametres.php?section=profil"
                   class="settings-nav-link <?= sectionActive('profil', $sectionActive) ?>">
                    <i class="fas fa-user"></i>
                    <span>Profil</span>
                    <i class="fas fa-chevron-right nav-chevron"></i>
                </a>

                <a href="parametres.php?section=securite"
                   class="settings-nav-link <?= sectionActive('securite', $sectionActive) ?>">
                    <i class="fas fa-shield-alt"></i>
                    <span>Sécurité</span>
                    <i class="fas fa-chevron-right nav-chevron"></i>
                </a>

                <a href="parametres.php?section=notifications"
                   class="settings-nav-link <?= sectionActive('notifications', $sectionActive) ?>">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
                    <i class="fas fa-chevron-right nav-chevron"></i>
                </a>

                <a href="parametres.php?section=apparence"
                   class="settings-nav-link <?= sectionActive('apparence', $sectionActive) ?>">
                    <i class="fas fa-palette"></i>
                    <span>Apparence</span>
                    <i class="fas fa-chevron-right nav-chevron"></i>
                </a>

                <a href="parametres.php?section=preferences"
                   class="settings-nav-link <?= sectionActive('preferences', $sectionActive) ?>">
                    <i class="fas fa-wallet"></i>
                    <span>Préférences financières</span>
                    <i class="fas fa-chevron-right nav-chevron"></i>
                </a>
            </nav>

            <!-- CONTENU -->
            <div class="settings-content">

                <!-- ==================================
                     PROFIL
                =================================== -->
                <?php if ($sectionActive === 'profil'): ?>
                <section class="settings-section active">
                    <div class="section-heading">
                        <div>
                            <h2>Informations personnelles</h2>
                            <p>Modifiez les informations de votre profil.</p>
                        </div>
                        <i class="fas fa-user-circle section-heading-icon"></i>
                    </div>

                    <form method="POST" action="parametres.php?section=profil">
                        <input type="hidden" name="csrf_token"
                               value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action"
                               value="modifier_profil">

                        <div class="profile-photo-area">
                            <div class="profile-photo">
                                <?= e(mb_strtoupper(mb_substr($prenom, 0, 1, 'UTF-8'), 'UTF-8')) ?>
                            </div>

                            <div>
                                <h3>Photo de profil</h3>
                                <p>La gestion de la photo pourra être ajoutée ultérieurement.</p>
                            </div>
                        </div>

                        <div class="settings-form-grid">
                            <div class="form-group">
                                <label for="prenom">Prénom</label>
                                <input type="text" id="prenom" name="prenom"
                                       value="<?= e($prenom) ?>"
                                       maxlength="100" required>
                            </div>

                            <div class="form-group">
                                <label for="nom">Nom</label>
                                <input type="text" id="nom" name="nom"
                                       value="<?= e($nom) ?>"
                                       maxlength="100">
                            </div>

                            <div class="form-group full-width">
                                <label for="email">Adresse e-mail</label>
                                <input type="email" id="email" name="email"
                                       value="<?= e($email) ?>"
                                       maxlength="190" required>
                            </div>
                        </div>

                        <div class="settings-actions">
                            <a href="parametres.php?section=profil"
                               class="btn-secondary-custom">Annuler</a>

                            <button type="submit" class="btn-primary-custom">
                                <i class="fas fa-save"></i>
                                Enregistrer
                            </button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>

                <!-- ==================================
                     SECURITE
                =================================== -->
                <?php if ($sectionActive === 'securite'): ?>
                <section class="settings-section active">
                    <div class="section-heading">
                        <div>
                            <h2>Sécurité du compte</h2>
                            <p>Gérez la sécurité de votre compte.</p>
                        </div>
                        <i class="fas fa-shield-alt section-heading-icon"></i>
                    </div>

                    <div class="settings-option">
                        <div class="option-icon">
                            <i class="fas fa-key"></i>
                        </div>

                        <div class="option-info">
                            <h3>Mot de passe</h3>
                            <p>Utilisez un mot de passe fort pour protéger votre compte.</p>
                        </div>
                    </div>

                    <form method="POST"
                          action="parametres.php?section=securite">

                        <input type="hidden" name="csrf_token"
                               value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action"
                               value="modifier_mot_de_passe">

                        <div class="form-group mb-3">
                            <label for="currentPassword">Mot de passe actuel</label>
                            <input type="password" id="currentPassword"
                                   name="currentPassword"
                                   autocomplete="current-password"
                                   required>
                        </div>

                        <div class="form-group mb-3">
                            <label for="newPassword">Nouveau mot de passe</label>
                            <input type="password" id="newPassword"
                                   name="newPassword"
                                   autocomplete="new-password"
                                   minlength="8" required>
                        </div>

                        <div class="form-group mb-3">
                            <label for="confirmPassword">
                                Confirmer le nouveau mot de passe
                            </label>
                            <input type="password" id="confirmPassword"
                                   name="confirmPassword"
                                   autocomplete="new-password"
                                   minlength="8" required>
                        </div>

                        <button type="submit" class="btn-primary-custom">
                            <i class="fas fa-lock"></i>
                            Modifier le mot de passe
                        </button>
                    </form>

                    <div class="settings-option mt-4">
                        <div class="option-icon">
                            <i class="fas fa-sign-out-alt"></i>
                        </div>

                        <div class="option-info">
                            <h3>Déconnexion</h3>
                            <p>Fermez votre session sur cet appareil.</p>
                        </div>

                        <a href="../logout.php" class="btn-outline-custom">
                            Se déconnecter
                        </a>
                    </div>
                </section>
                <?php endif; ?>

                <!-- ==================================
                     NOTIFICATIONS
                =================================== -->
                <?php if ($sectionActive === 'notifications'): ?>
                <section class="settings-section active">
                    <div class="section-heading">
                        <div>
                            <h2>Notifications</h2>
                            <p>Choisissez les notifications que vous souhaitez activer.</p>
                        </div>
                        <i class="fas fa-bell section-heading-icon"></i>
                    </div>

                    <form method="POST"
                          action="parametres.php?section=notifications">

                        <input type="hidden" name="csrf_token"
                               value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action"
                               value="modifier_notifications">

                        <?php
                        $optionsNotifications = [
                            [
                                'cle' => 'notification_depenses',
                                'titre' => 'Rappels de dépenses',
                                'description' => 'Recevoir des rappels pour suivre vos dépenses.',
                                'icone' => 'fa-money-bill-wave'
                            ],
                            [
                                'cle' => 'notification_echeances',
                                'titre' => 'Échéances à venir',
                                'description' => 'Être averti avant les dates de paiement.',
                                'icone' => 'fa-calendar-check'
                            ],
                            [
                                'cle' => 'notification_objectifs',
                                'titre' => 'Objectifs financiers',
                                'description' => 'Suivre la progression de vos objectifs.',
                                'icone' => 'fa-bullseye'
                            ],
                            [
                                'cle' => 'notification_email',
                                'titre' => 'Notifications par e-mail',
                                'description' => 'Autoriser les notifications par e-mail.',
                                'icone' => 'fa-envelope'
                            ]
                        ];
                        ?>

                        <?php foreach ($optionsNotifications as $option): ?>
                        <div class="settings-option">
                            <div class="option-icon">
                                <i class="fas <?= e($option['icone']) ?>"></i>
                            </div>

                            <div class="option-info">
                                <h3><?= e($option['titre']) ?></h3>
                                <p><?= e($option['description']) ?></p>
                            </div>

                            <label class="toggle-switch">
                                <input type="checkbox"
                                       name="<?= e($option['cle']) ?>"
                                       value="1"
                                       <?= (int) $parametres[$option['cle']] === 1 ? 'checked' : '' ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                        <?php endforeach; ?>

                        <div class="settings-actions">
                            <button type="submit" class="btn-primary-custom">
                                <i class="fas fa-save"></i>
                                Enregistrer les notifications
                            </button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>

                <!-- ==================================
                     APPARENCE
                =================================== -->
                <?php if ($sectionActive === 'apparence'): ?>
                <section class="settings-section active">
                    <div class="section-heading">
                        <div>
                            <h2>Apparence</h2>
                            <p>Choisissez votre thème d'affichage.</p>
                        </div>
                        <i class="fas fa-palette section-heading-icon"></i>
                    </div>

                    <form method="POST"
                          action="parametres.php?section=apparence">

                        <input type="hidden" name="csrf_token"
                               value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action"
                               value="modifier_theme">

                        <div class="theme-options">
                            <label class="theme-card <?= $parametres['theme'] === 'light' ? 'selected' : '' ?>">
                                <input type="radio" name="theme"
                                       value="light"
                                       <?= $parametres['theme'] === 'light' ? 'checked' : '' ?>>

                                <div class="theme-preview theme-preview-light">
                                    <div class="preview-sidebar"></div>
                                    <div class="preview-content">
                                        <span></span><span></span><span></span>
                                    </div>
                                </div>

                                <span class="theme-label">
                                    <i class="fas fa-sun"></i> Clair
                                </span>
                            </label>

                            <label class="theme-card <?= $parametres['theme'] === 'dark' ? 'selected' : '' ?>">
                                <input type="radio" name="theme"
                                       value="dark"
                                       <?= $parametres['theme'] === 'dark' ? 'checked' : '' ?>>

                                <div class="theme-preview theme-preview-dark">
                                    <div class="preview-sidebar"></div>
                                    <div class="preview-content">
                                        <span></span><span></span><span></span>
                                    </div>
                                </div>

                                <span class="theme-label">
                                    <i class="fas fa-moon"></i> Sombre
                                </span>
                            </label>
                        </div>

                        <div class="settings-actions">
                            <button type="submit" class="btn-primary-custom">
                                <i class="fas fa-save"></i>
                                Enregistrer le thème
                            </button>
                        </div>
                    </form>

                    <div class="security-info mt-3">
                        <i class="fas fa-info-circle"></i>
                        Le thème est enregistré dans votre compte. Pour l'appliquer
                        à toutes les pages, celles-ci devront également lire
                        cette préférence.
                    </div>
                </section>
                <?php endif; ?>

                <!-- ==================================
                     PREFERENCES FINANCIERES
                =================================== -->
                <?php if ($sectionActive === 'preferences'): ?>
                <section class="settings-section active">
                    <div class="section-heading">
                        <div>
                            <h2>Préférences financières</h2>
                            <p>Définissez les paramètres d'affichage de vos montants.</p>
                        </div>
                        <i class="fas fa-coins section-heading-icon"></i>
                    </div>

                    <form method="POST"
                          action="parametres.php?section=preferences">

                        <input type="hidden" name="csrf_token"
                               value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action"
                               value="modifier_preferences">

                        <div class="form-group mb-4">
                            <label for="currency">Devise principale</label>

                            <select id="currency" name="currency" required>
                                <option value="MGA" <?= $parametres['currency'] === 'MGA' ? 'selected' : '' ?>>
                                    Ariary malgache (MGA)
                                </option>
                                <option value="EUR" <?= $parametres['currency'] === 'EUR' ? 'selected' : '' ?>>
                                    Euro (EUR)
                                </option>
                                <option value="USD" <?= $parametres['currency'] === 'USD' ? 'selected' : '' ?>>
                                    Dollar américain (USD)
                                </option>
                                <option value="CAD" <?= $parametres['currency'] === 'CAD' ? 'selected' : '' ?>>
                                    Dollar canadien (CAD)
                                </option>
                                <option value="GBP" <?= $parametres['currency'] === 'GBP' ? 'selected' : '' ?>>
                                    Livre sterling (GBP)
                                </option>
                            </select>

                            <small>Ce choix est enregistré comme préférence de devise.</small>
                        </div>

                        <div class="form-group mb-4">
                            <label for="budget_period">
                                Période de suivi du budget
                            </label>

                            <select id="budget_period" name="budget_period" required>
                                <option value="monthly" <?= $parametres['budget_period'] === 'monthly' ? 'selected' : '' ?>>
                                    Mensuelle
                                </option>
                                <option value="weekly" <?= $parametres['budget_period'] === 'weekly' ? 'selected' : '' ?>>
                                    Hebdomadaire
                                </option>
                                <option value="yearly" <?= $parametres['budget_period'] === 'yearly' ? 'selected' : '' ?>>
                                    Annuelle
                                </option>
                            </select>
                        </div>

                        <div class="form-group mb-4">
                            <label for="date_format">Format des dates</label>

                            <select id="date_format" name="date_format" required>
                                <option value="d/m/Y" <?= $parametres['date_format'] === 'd/m/Y' ? 'selected' : '' ?>>
                                    JJ/MM/AAAA
                                </option>
                                <option value="Y-m-d" <?= $parametres['date_format'] === 'Y-m-d' ? 'selected' : '' ?>>
                                    AAAA-MM-JJ
                                </option>
                                <option value="m/d/Y" <?= $parametres['date_format'] === 'm/d/Y' ? 'selected' : '' ?>>
                                    MM/JJ/AAAA
                                </option>
                            </select>
                        </div>

                        <div class="settings-actions">
                            <a href="parametres.php?section=preferences"
                               class="btn-secondary-custom">
                                Annuler
                            </a>

                            <button type="submit" class="btn-primary-custom">
                                <i class="fas fa-save"></i>
                                Enregistrer
                            </button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>

            </div>
        </div>

        <footer class="settings-footer">
            <i class="fas fa-lock"></i>
            Vos préférences sont enregistrées pour votre compte personnel.
        </footer>

    </div>
</main>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
// ======================================================
// 8. CONFIRMATION DU NOUVEAU MOT DE PASSE
// ======================================================

const passwordForm = document.querySelector(
    'form input[name="action"][value="modifier_mot_de_passe"]'
)?.closest('form');

if (passwordForm) {
    passwordForm.addEventListener('submit', function (event) {
        const nouveau = document.getElementById('newPassword').value;
        const confirmation = document.getElementById('confirmPassword').value;

        if (nouveau !== confirmation) {
            event.preventDefault();
            alert('Les deux nouveaux mots de passe ne correspondent pas.');
        }
    });
}

// ======================================================
// 9. APERÇU DU THEME
// ======================================================

document.querySelectorAll('input[name="theme"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
        document.querySelectorAll('.theme-card').forEach(function (card) {
            card.classList.remove('selected');
        });

        this.closest('.theme-card').classList.add('selected');
    });
});
</script>

<style>
/* Les liens de navigation des paramètres gardent leur apparence de boutons. */
.settings-navigation a {
    text-decoration: none;
}

/* Aperçu sombre de la page des paramètres. */
body.settings-dark-preview {
    background-color: #101828;
    color: #eaecf0;
}

.settings-dark-preview .settings-container,
.settings-dark-preview .settings-content,
.settings-dark-preview .settings-section,
.settings-dark-preview .account-summary,
.settings-dark-preview .settings-navigation {
    color: #eaecf0;
}

.settings-dark-preview .settings-section,
.settings-dark-preview .account-summary,
.settings-dark-preview .settings-navigation {
    background-color: #1d2939;
    border-color: #344054;
}

.settings-dark-preview .settings-section h2,
.settings-dark-preview .settings-section h3,
.settings-dark-preview .account-summary h2,
.settings-dark-preview .settings-header h1,
.settings-dark-preview .settings-nav-link {
    color: #f2f4f7;
}

.settings-dark-preview .settings-section p,
.settings-dark-preview .settings-header p {
    color: #d0d5dd;
}

.settings-dark-preview .form-group input,
.settings-dark-preview .form-group select {
    background-color: #101828;
    color: #f2f4f7;
    border-color: #475467;
}

.settings-dark-preview .settings-nav-link.active {
    background-color: #344054;
}
</style>

</body>
</html>
