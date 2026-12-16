
<?php

session_start();

require_once __DIR__ . '/config/database.php';

// Initialisation
$erreurs = [];
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$tokenValide = false;
$messageSucces = false;

// Protection CSRF
if (empty($_SESSION['csrf_reset'])) {
    $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
}

// Vérification du jeton
if ($token !== '' && ctype_xdigit($token) && strlen($token) === 64) {
    try {
        $tokenHash = hash('sha256', $token);

        $stmt = $pdo->prepare(
            "SELECT id, user_id
             FROM password_resets
             WHERE token_hash = :token_hash
               AND expires_at > NOW()
               AND used_at IS NULL
             LIMIT 1"
        );

        $stmt->execute(['token_hash' => $tokenHash]);
        $reset = $stmt->fetch();

        if ($reset) {
            $tokenValide = true;
        }
    } catch (PDOException $e) {
        error_log('Erreur de vérification du jeton : ' . $e->getMessage());
        $erreurs[] = "Une erreur technique est survenue. Réessayez plus tard.";
    }
} elseif ($token !== '') {
    $erreurs[] = "Le lien de réinitialisation est invalide.";
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValide) {

    // Vérification CSRF
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION['csrf_reset'], $csrf)
    ) {
        $erreurs[] = "La demande a expiré. Rechargez la page et réessayez.";
    }

    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if (!is_string($password) || strlen($password) < 8) {
        $erreurs[] = "Le mot de passe doit contenir au moins 8 caractères.";
    }

    if (!is_string($password2) || $password !== $password2) {
        $erreurs[] = "Les deux mots de passe ne correspondent pas.";
    }

    if (empty($erreurs)) {
        try {
            // Transaction pour modifier le mot de passe et consommer le jeton
            $pdo->beginTransaction();

            // Verrouillage du jeton pour éviter une double utilisation
            $stmt = $pdo->prepare(
                "SELECT id, user_id
                 FROM password_resets
                 WHERE id = :id
                   AND token_hash = :token_hash
                   AND expires_at > NOW()
                   AND used_at IS NULL
                 FOR UPDATE"
            );

            $stmt->execute([
                'id' => $reset['id'],
                'token_hash' => $tokenHash
            ]);

            $resetVerifie = $stmt->fetch();

            if (!$resetVerifie) {
                throw new RuntimeException(
                    "Ce lien a expiré ou a déjà été utilisé."
                );
            }

            // Hachage sécurisé du nouveau mot de passe
            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Mise à jour du compte
            $stmt = $pdo->prepare(
                "UPDATE users
                 SET password = :password
                 WHERE id = :user_id"
            );

            $stmt->execute([
                'password' => $passwordHash,
                'user_id' => $resetVerifie['user_id']
            ]);

            // Invalidation de tous les jetons de cet utilisateur
            $stmt = $pdo->prepare(
                "UPDATE password_resets
                 SET used_at = NOW()
                 WHERE user_id = :user_id
                   AND used_at IS NULL"
            );

            $stmt->execute([
                'user_id' => $resetVerifie['user_id']
            ]);

            $pdo->commit();

            $messageSucces = true;
            $tokenValide = false;

            // Suppression du jeton de l'URL après réussite
            $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));

        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreurs[] = $e->getMessage();
            $tokenValide = false;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erreur de réinitialisation : ' . $e->getMessage());
            $erreurs[] =
                "Une erreur technique est survenue. Réessayez plus tard.";
            $tokenValide = false;
        }
    }
}

require_once __DIR__ . '/includes/Navbar.php';
?>

<link rel="stylesheet" href="assets/css/mdp_oublie.css">

<main class="forgot-page">
    <div class="forgot-card">

        <div class="forgot-icon">
            <i class="fa-solid fa-lock"></i>
        </div>

        <?php if ($messageSucces): ?>

            <h1>Mot de passe modifié</h1>

            <div class="alert alert-success" role="status">
                Votre mot de passe a été réinitialisé avec succès.
                Vous pouvez maintenant vous connecter.
            </div>

            <a
                href="login.php"
                class="btn forgot-submit w-100"
            >
                Se connecter
            </a>

        <?php elseif ($tokenValide): ?>

            <h1>Nouveau mot de passe</h1>

            <p class="forgot-description">
                Choisissez un nouveau mot de passe sécurisé
                pour votre compte BudgetApp.
            </p>

            <?php if (!empty($erreurs)): ?>
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= htmlspecialchars(
                                $erreur,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input
                    type="hidden"
                    name="token"
                    value="<?= htmlspecialchars(
                        $token,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_reset'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="mb-3 text-start">
                    <label for="password" class="form-label">
                        Nouveau mot de passe
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="mb-4 text-start">
                    <label for="password2" class="form-label">
                        Confirmer le nouveau mot de passe
                    </label>

                    <input
                        type="password"
                        id="password2"
                        name="password2"
                        class="form-control"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <button
                    type="submit"
                    class="btn forgot-submit w-100"
                >
                    Réinitialiser mon mot de passe
                </button>
            </form>

        <?php else: ?>

            <h1>Lien invalide ou expiré</h1>

            <?php if (!empty($erreurs)): ?>
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= htmlspecialchars(
                                $erreur,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else: ?>
                <p class="forgot-description">
                    Ce lien est invalide, a expiré ou a déjà été utilisé.
                    Demandez un nouveau lien pour continuer.
                </p>
            <?php endif; ?>

            <a
                href="mdp_oublie.php"
                class="btn forgot-submit w-100"
            >
                Demander un nouveau lien
            </a>

        <?php endif; ?>

        <div class="forgot-back mt-4">
            <a href="login.php">
                <i class="fa-solid fa-arrow-left me-2"></i>
                Retour à la connexion
            </a>
        </div>

    </div>
</main>

<?php require_once __DIR__ . '/includes/Footer.php'; ?>
