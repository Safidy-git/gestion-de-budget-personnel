
<?php

session_start();

require_once __DIR__ . '/config/google.php';

// Générer un état aléatoire pour sécuriser la redirection OAuth
$_SESSION['google_oauth_state'] = bin2hex(random_bytes(32));

$googleClient->setState($_SESSION['google_oauth_state']);

$authUrl = $googleClient->createAuthUrl();

header('Location: ' . $authUrl);
exit;
