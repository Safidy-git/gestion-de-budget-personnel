
<?php
// ============================================
// 1. CONNEXION À LA BASE DE DONNÉES
// ============================================

require_once __DIR__ . '/../config/database.php';

// Vérifie que database.php fournit bien une connexion PDO
$erreurs = [];
$prenom = '';
$nom = '';
$email = '';


// ============================================
// 2. TRAITEMENT DU FORMULAIRE
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Récupération des données
    $prenom = trim($_POST['prenom'] ?? '');
    $nom = trim($_POST['nom'] ?? '');
    $email = trim($_POST['email'] ?? '');

    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';
    $cgu = isset($_POST['cgu']);

    // Vérifier les champs obligatoires
    if (
        $prenom === '' ||
        $nom === '' ||
        $email === '' ||
        $password === '' ||
        $password2 === ''
    ) {
        $erreurs[] = 'Tous les champs sont obligatoires.';
    }

    // Vérifier la longueur du prénom et du nom
    if (
        mb_strlen($prenom) > 100 ||
        mb_strlen($nom) > 100
    ) {
        $erreurs[] = 'Le prénom et le nom ne doivent pas dépasser 100 caractères.';
    }

    // Vérifier l'adresse e-mail
    if (
        $email !== '' &&
        (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)
    ) {
        $erreurs[] = 'Veuillez saisir une adresse e-mail valide.';
    }

    // Vérifier la longueur du mot de passe
    if (strlen($password) < 8) {
        $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    }

    // Vérifier la confirmation
    if ($password !== $password2) {
        $erreurs[] = 'Les deux mots de passe ne correspondent pas.';
    }

    // Vérifier l'acceptation des conditions
    if (!$cgu) {
        $erreurs[] = 'Vous devez accepter les conditions d’utilisation.';
    }


    // ============================================
    // 3. ENREGISTREMENT DANS LA BASE DE DONNÉES
    // ============================================

    if (empty($erreurs)) {

        try {
            // Vérifier si l'e-mail est déjà utilisé
            $sql = 'SELECT id FROM users WHERE email = :email LIMIT 1';

            $requete = $pdo->prepare($sql);
            $requete->execute([
                'email' => $email
            ]);

            if ($requete->fetch(PDO::FETCH_ASSOC)) {

                $erreurs[] = 'Cette adresse e-mail est déjà utilisée.';

            } else {

                // Hacher le mot de passe avant de l'enregistrer
                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Préparer l'insertion
                $sql = 'INSERT INTO users (prenom, nom, email, password)
                        VALUES (:prenom, :nom, :email, :password)';

                $requete = $pdo->prepare($sql);

                // Exécuter la requête
                $requete->execute([
                    'prenom' => $prenom,
                    'nom' => $nom,
                    'email' => $email,
                    'password' => $passwordHash
                ]);

                // Inscription réussie
                header('Location: /Gestion%20de%20budget%20personnel/DashboardUser/dashboard.php');
                exit;
            }

        } catch (PDOException $e) {

           
            error_log('Erreur inscription BudgetApp : ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $erreurs[] = 'Cette adresse e-mail est déjà utilisée.';
            } else {
                $erreurs[] = 'Impossible d’enregistrer le compte. Vérifiez la connexion à la base de données et sa structure.';
            }
        }
    }
}
?>