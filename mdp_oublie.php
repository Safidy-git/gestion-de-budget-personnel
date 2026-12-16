
<?php

session_start();

require_once __DIR__ . '/config/database.php';

$erreurs = [];
$email = '';
$messageSucces = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailSaisi = $_POST['email'] ?? '';
    $email = is_string($emailSaisi) ? trim($emailSaisi) : '';

    // 1. Validation de l'adresse e-mail
    if ($email === '') {
        $erreurs[] = "Veuillez saisir votre adresse e-mail.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = "Veuillez saisir une adresse e-mail valide.";
    }

    // 2. Traitement de la demande
    if (empty($erreurs)) {
        try {
            // Recherche du compte
            $stmt = $pdo->prepare(
                "SELECT id, email, prenom
                 FROM users
                 WHERE email = :email
                 LIMIT 1"
            );

            $stmt->execute(['email' => $email]);
            $utilisateur = $stmt->fetch();

            // Message identique que le compte existe ou non
            $messageSucces =
                "Si un compte correspond à cette adresse, "
                . "un lien de réinitialisation sera envoyé. "
                . "Vérifiez votre boîte de réception et vos spams.";

            if ($utilisateur) {
                // Création d'un jeton aléatoire sécurisé
                $token = bin2hex(random_bytes(32));

                // Seul le hash du jeton sera stocké en base
                $tokenHash = hash('sha256', $token);

                // Suppression des anciennes demandes de cet utilisateur
                $stmt = $pdo->prepare(
                    "DELETE FROM password_resets
                     WHERE user_id = :user_id"
                );

                $stmt->execute([
                    'user_id' => $utilisateur['id']
                ]);

                // Enregistrement du jeton avec une expiration
                // calculée par MySQL : une heure après NOW().
                $stmt = $pdo->prepare(
                    "INSERT INTO password_resets
                        (user_id, token_hash, expires_at)
                     VALUES
                        (
                            :user_id,
                            :token_hash,
                            DATE_ADD(NOW(), INTERVAL 1 HOUR)
                        )"
                );

                $stmt->execute([
                    'user_id' => $utilisateur['id'],
                    'token_hash' => $tokenHash
                ]);

                // Envoi du lien par e-mail
                try {
                    require_once __DIR__ . '/vendor/autoload.php';

                    $configMail = require __DIR__ . '/config/mail.php';

                    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

                    $mail->isSMTP();
                    $mail->Host = $configMail['host'];
                    $mail->SMTPAuth = true;
                    $mail->Username = $configMail['username'];
                    $mail->Password = $configMail['password'];
                    $mail->SMTPSecure =
                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port = (int) $configMail['port'];
                    $mail->CharSet = 'UTF-8';

                    $mail->setFrom(
                        $configMail['from_email'],
                        $configMail['from_name']
                    );

                    $mail->addAddress(
                        $utilisateur['email'],
                        $utilisateur['prenom'] ?? ''
                    );

                    // URL de réinitialisation
                    $url = 'http://localhost/Gestion%20de%20budget%20personnel/'
                         . 'reinitialiser_mdp.php?token='
                         . urlencode($token);

                    $urlHtml = htmlspecialchars(
                        $url,
                        ENT_QUOTES,
                        'UTF-8'
                    );

                    $prenomHtml = htmlspecialchars(
                        $utilisateur['prenom'] ?? '',
                        ENT_QUOTES,
                        'UTF-8'
                    );

                    $mail->isHTML(true);

                    $mail->Subject =
                        'Réinitialisation de votre mot de passe - BudgetApp';

                    $mail->Body = '
                        <h2>Réinitialisation du mot de passe</h2>

                        <p>Bonjour ' . $prenomHtml . ',</p>

                        <p>
                            Vous avez demandé à réinitialiser
                            votre mot de passe BudgetApp.
                        </p>

                        <p>
                            <a href="' . $urlHtml . '">
                                Réinitialiser mon mot de passe
                            </a>
                        </p>

                        <p>
                            Ce lien expire dans une heure.
                            Si vous n\'êtes pas à l\'origine
                            de cette demande, ignorez cet e-mail.
                        </p>
                    ';

                    $mail->AltBody =
                        "Bonjour "
                        . ($utilisateur['prenom'] ?? '')
                        . ",\n\n"
                        . "Pour réinitialiser votre mot de passe BudgetApp, "
                        . "ouvrez ce lien :\n"
                        . $url
                        . "\n\nCe lien expire dans une heure.";

                    // Envoi effectif de l'e-mail
                    $mail->send();

                } catch (\Throwable $e) {
                    // Enregistrer les détails techniques dans les logs
                    error_log(
                        'Erreur envoi e-mail de réinitialisation : '
                        . $e->getMessage()
                    );

                    // Supprimer le jeton si l'envoi échoue
                    $stmt = $pdo->prepare(
                        "DELETE FROM password_resets
                         WHERE user_id = :user_id
                           AND token_hash = :token_hash"
                    );

                    $stmt->execute([
                        'user_id' => $utilisateur['id'],
                        'token_hash' => $tokenHash
                    ]);
                }
            }

        } catch (\Throwable $e) {
            error_log(
                'Erreur mdp_oublie.php : ' . $e->getMessage()
            );

            $erreurs[] =
                "Une erreur technique est survenue. "
                . "Veuillez réessayer plus tard.";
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

        <h1>Mot de passe oublié ?</h1>

        <p class="forgot-description">
            Pas de panique ! Saisissez l'adresse e-mail
            associée à votre compte. Nous vous aiderons
            à réinitialiser votre mot de passe.
        </p>

        <?php if (!empty($erreurs)): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    <?php foreach ($erreurs as $erreur): ?>
                        <li>
                            <?= htmlspecialchars(
                                $erreur,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($messageSucces !== ''): ?>
            <div class="alert alert-info" role="status">
                <?= htmlspecialchars(
                    $messageSucces,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-4">
                <label for="email" class="form-label">
                    Adresse e-mail
                </label>

                <div class="input-group forgot-input">
                    <span class="input-group-text">
                        <i class="fa-regular fa-envelope"></i>
                    </span>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="exemple@email.com"
                        value="<?= htmlspecialchars(
                            $email,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                        autocomplete="email"
                        required
                    >
                </div>
            </div>

            <button
                type="submit"
                class="btn forgot-submit w-100"
            >
                Envoyer le lien de réinitialisation
                <i class="fa-solid fa-arrow-right ms-2"></i>
            </button>
        </form>

        <div class="forgot-back">
            <a href="auth/connexion.php">
                <i class="fa-solid fa-arrow-left me-2"></i>
                Retour à la connexion
            </a>
        </div>

    </div>
</main>

<?php require_once __DIR__ . '/includes/Footer.php'; ?>
