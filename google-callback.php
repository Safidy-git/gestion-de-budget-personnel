
<?php

session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/google.php';

// 1. Vérifier le retour OAuth pour éviter les requêtes falsifiées
if (
    empty($_GET['state']) ||
    empty($_SESSION['google_oauth_state']) ||
    !hash_equals($_SESSION['google_oauth_state'], $_GET['state'])
) {
    unset($_SESSION['google_oauth_state']);
    http_response_code(403);
    exit('Erreur de sécurité : état OAuth invalide.');
}

unset($_SESSION['google_oauth_state']);

// 2. Vérifier que Google a bien renvoyé un code
if (empty($_GET['code'])) {
    header('Location: auth/inscription.php?erreur=google');
    exit;
}

try {
    // 3. Échanger le code contre un jeton d'accès
    $token = $googleClient->fetchAccessTokenWithAuthCode($_GET['code']);

    if (isset($token['error'])) {
        throw new RuntimeException(
            'Échec de l’authentification Google.'
        );
    }

    $googleClient->setAccessToken($token);

    // 4. Récupérer les informations du compte Google
    $googleService = new Google\Service\Oauth2($googleClient);
    $googleUser = $googleService->userinfo->get();

    $email = strtolower(trim($googleUser->email ?? ''));

    if (
        $email === '' ||
        empty($googleUser->verifiedEmail) ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        throw new RuntimeException(
            'Adresse e-mail Google invalide ou non vérifiée.'
        );
    }

    $prenom = trim($googleUser->givenName ?? '');
    $nom = trim($googleUser->familyName ?? '');

    // Les colonnes nom et prenom sont obligatoires dans ta table.
    if ($prenom === '') {
        $prenom = 'Utilisateur';
    }

    if ($nom === '') {
        $nom = 'Google';
    }

    // 5. Rechercher un compte existant
    $sql = 'SELECT id, nom, prenom, email
            FROM users
            WHERE email = :email
            LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['email' => $email]);

    $user = $stmt->fetch();

    if (!$user) {
        // 6. Créer un mot de passe aléatoire inutilisable
        // comme mot de passe connu par l'utilisateur.
        $randomPassword = bin2hex(random_bytes(32));
        $hashedPassword = password_hash(
            $randomPassword,
            PASSWORD_DEFAULT
        );

        // 7. Créer le compte dans la base de données
        $sql = 'INSERT INTO users
                (nom, prenom, email, password, pdp)
                VALUES
                (:nom, :prenom, :email, :password, :pdp)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'nom'      => $nom,
            'prenom'   => $prenom,
            'email'    => $email,
            'password' => $hashedPassword,
            'pdp'      => 'default.png'
        ]);

        $userId = (int) $pdo->lastInsertId();

    } else {
        // 8. Le compte existe déjà
        $userId = (int) $user['id'];
    }

    // 9. Ouvrir une session PHP sécurisée
    session_regenerate_id(true);

    $_SESSION['user_id'] = $userId;

    // 10. Rediriger vers la page après connexion
    header('Location: /Gestion%20de%20budget%20personnel/DashboardUser/dashboard.php');
    exit;

} catch (Throwable $e) {
    error_log('Erreur connexion Google : ' . $e->getMessage());

    http_response_code(500);
    exit(
        'La connexion avec Google a échoué. '
        . 'Vérifie la configuration et réessaie.'
    );
}
