
<?php

require_once __DIR__ . '/../vendor/autoload.php';

$googleClient = new Google\Client();

$googleClient->setClientId('30920014400-11svu6spmb4kkdt0uq133tlveta3acit.apps.googleusercontent.com');
$googleClient->setClientSecret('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');

$googleClient->setRedirectUri(
    'http://localhost/Gestion%20de%20budget%20personnel/google-callback.php'
);

$googleClient->addScope('email');
$googleClient->addScope('profile');
