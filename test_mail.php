
<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';

$config = require __DIR__ . '/config/mail.php';

$mail = new PHPMailer(true);

try {
    // Configuration SMTP de Gmail
    $mail->isSMTP();
    $mail->Host       = $config['host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $config['username'];
    $mail->Password   = $config['password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $config['port'];
    $mail->CharSet    = 'UTF-8';

    
    $mail->setFrom(
        $config['from_email'],
        $config['from_name']
    );

    $mail->addAddress($config['username']);

    
    $mail->isHTML(false);
    $mail->Subject = 'Test e-mail - BudgetApp';
    $mail->Body = "Bonjour,\n\n"
        . "L'envoi d'e-mails de BudgetApp fonctionne correctement.\n\n"
        . "Ceci est un e-mail de test.";

    // Envoi
    $mail->send();

    echo "SUCCÈS : l'e-mail a été envoyé. Vérifie ta boîte Gmail.";

} catch (Exception $e) {
    http_response_code(500);

    echo "ÉCHEC : l'e-mail n'a pas pu être envoyé.<br>";
    echo "Erreur PHPMailer : " .
        htmlspecialchars($mail->ErrorInfo, ENT_QUOTES, 'UTF-8');
}
