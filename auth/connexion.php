<?php
// ============================================
// 1. CONNEXION À LA BASE DE DONNÉES
// ============================================

require_once __DIR__ . '/../config/database.php';

// Démarrer la session si elle n'est pas déjà démarrée
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Variables utilisées dans le formulaire
$erreurs = [];
$email = '';


// ============================================
// 2. TRAITEMENT DU FORMULAIRE
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Récupérer les données envoyées
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Vérifier les champs obligatoires
    if ($email === '' || $password === '') {
        $erreurs[] = 'Veuillez remplir tous les champs.';
    }

    // Vérifier le format de l'adresse e-mail
    if (
        $email !== '' &&
        (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)
    ) {
        $erreurs[] = 'Veuillez saisir une adresse e-mail valide.';
    }


    // ============================================
    // 3. VÉRIFICATION DES IDENTIFIANTS
    // ============================================

    if (empty($erreurs)) {

        try {

            // Rechercher l'utilisateur par son adresse e-mail
            $sql = 'SELECT id, prenom, nom, email, password
                    FROM users
                    WHERE email = :email
                    LIMIT 1';

            $requete = $pdo->prepare($sql);

            $requete->execute([
                'email' => $email
            ]);

            // Récupérer l'utilisateur
            $utilisateur = $requete->fetch(PDO::FETCH_ASSOC);


            // Vérifier si le compte existe et si le mot de passe est correct
            if (
                $utilisateur &&
                password_verify($password, $utilisateur['password'])
            ) {

                // Régénérer l'identifiant de session
                session_regenerate_id(true);

                // Enregistrer les informations de l'utilisateur
                $_SESSION['user_id'] = $utilisateur['id'];
                $_SESSION['prenom'] = $utilisateur['prenom'];
                $_SESSION['nom'] = $utilisateur['nom'];
                $_SESSION['email'] = $utilisateur['email'];

                // Rediriger vers le tableau de bord
                header(
                    'Location: /Gestion%20de%20budget%20personnel/DashboardUser/dashboard.php'
                );
                exit;

            } else {

                // Message générique pour ne pas révéler si le compte existe
                $erreurs[] = 'Adresse e-mail ou mot de passe incorrect.';
            }

        } catch (PDOException $e) {

            // Enregistrer les détails techniques dans les logs
            error_log('Erreur connexion BudgetApp : ' . $e->getMessage());

            // Message affiché à l'utilisateur
            $erreurs[] = 'Une erreur est survenue. Veuillez réessayer.';
        }
    }
}


 // ============================================
 // 4. RETOURNER À LA PAGE DE CONNEXION EN CAS D'ERREUR
 // ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($erreurs)) {
    $_SESSION['login_erreurs'] = $erreurs;
    $_SESSION['login_email'] = $email;

    header('Location: ../login.php');
    exit;
}

?>
