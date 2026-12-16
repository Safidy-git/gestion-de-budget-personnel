
<?php

// Vérifier que la session est démarrée
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Charger la connexion à la base de données
require_once __DIR__ . '/../config/database.php';

// Thème clair par défaut
$themeUtilisateur = 'light';

// Récupérer le thème de l'utilisateur connecté
if (isset($_SESSION['user_id'])) {
    $stmtTheme = $pdo->prepare(
        "SELECT theme
         FROM user_settings
         WHERE user_id = :user_id
         LIMIT 1"
    );

    $stmtTheme->execute([
        'user_id' => $_SESSION['user_id']
    ]);

    $themeEnregistre = $stmtTheme->fetchColumn();

    if (in_array($themeEnregistre, ['light', 'dark'], true)) {
        $themeUtilisateur = $themeEnregistre;
    }
}
