<?php
// Inclure la librairie PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

require 'phpmailer/Exception.php'; // **VÉRIFIER LE CHEMIN**
require 'phpmailer/PHPMailer.php'; // **VÉRIFIER LE CHEMIN**
require 'phpmailer/SMTP.php';       // **VÉRIFIER LE CHEMIN**

// #######################################################
// #             CONFIGURATION DE LA BASE DE DONNÉES     #
// #######################################################
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'votre_utilisateur_db'); // **À REMPLACER**
define('DB_PASSWORD', 'votre_mot_de_passe_db'); // **À REMPLACER**
define('DB_NAME', 'votre_nom_de_base_de_donnees'); // **À REMPLACER**

// #######################################################
// #             CONFIGURATION DES E-MAILS               #
// #######################################################
define('GERANT_EMAIL', 'gerant.restaurant@votre-domaine.com'); // **À REMPLACER**
define('EXPEDITEUR_EMAIL', 'noreply@votre-domaine.com');        // **À REMPLACER**
define('EXPEDITEUR_NOM', 'Restaurant XYZ');

// Configuration SMTP (Gmail, etc. - si vous utilisez un serveur mail dédié, changez ces valeurs)
define('SMTP_HOST', 'smtp.gmail.com');      // Ex: 'ssl0.ovh.net' ou 'smtp.gmail.com'
define('SMTP_USER', 'votre_adresse_smtp@example.com'); // **À REMPLACER**
define('SMTP_PASS', 'votre_mot_de_passe_smtp');     // **À REMPLACER**
define('SMTP_PORT', 587); // ou 465 (TLS/SSL)
// #######################################################

// -------------------------------------------------------
// 1. Récupération de l'ID de réservation depuis l'URL de redirection
// -------------------------------------------------------
// Cet ID doit être renvoyé par votre boutique en ligne après le paiement.
$reservation_id = (int)($_GET['reservation_id'] ?? 0); 
if ($reservation_id <= 0) {
    exit("Erreur : ID de réservation manquant ou invalide.");
}

// Connexion à la base de données
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    die("Erreur de connexion à la base de données.");
}

// -------------------------------------------------------
// 2. Récupération des données de la réservation
// -------------------------------------------------------
$sql_select = "SELECT * FROM reservations WHERE id = ? AND statut_paiement = 'en_attente'";
$stmt_select = $conn->prepare($sql_select);
$stmt_select->bind_param("i", $reservation_id);
$stmt_select->execute();
$result = $stmt_select->get_result();
$reservation = $result->fetch_assoc();
$stmt_select->close();

if (!$reservation) {
    // Soit l'ID est faux, soit la réservation est déjà confirmée
    echo "Réservation déjà confirmée ou introuvable.";
    $conn->close();
    exit();
}

// -------------------------------------------------------
// 3. Mise à jour du statut (CONFIRMÉ)
// -------------------------------------------------------
$sql_update = "UPDATE reservations SET statut_paiement = 'confirme' WHERE id = ?";
$stmt_update = $conn->prepare($sql_update);
$stmt_update->bind_param("i", $reservation_id);
$stmt_update->execute();
$stmt_update->close();

// La réservation est maintenant CONFIRMÉE et compte dans la limite des 20 places.
$conn->close();

// -------------------------------------------------------
// 4. Envoi des e-mails (Client et Gérant)
// -------------------------------------------------------

function envoyerEmail($destinataire, $sujet, $corpsHTML) {
    $mail = new PHPMailer(true);
    try {
        // Configuration du Serveur (SMTP)
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // ou PHPMailer::ENCRYPTION_SMTPS
        $mail->Port       = SMTP_PORT;
        
        // Expéditeur
        $mail->setFrom(EXPEDITEUR_EMAIL, EXPEDITEUR_NOM);
        
        // Destinataire
        $mail->addAddress($destinataire);
        
        // Contenu
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $sujet;
        $mail->Body    = $corpsHTML;
        $mail->AltBody = strip_tags($corpsHTML);

        $mail->send();
        return true;
    } catch (Exception $e) {
        // Loggez l'erreur pour la débugger, mais n'affichez pas au client
        error_log("Erreur d'envoi d'email à $destinataire: {$mail->ErrorInfo}");
        return false;
    }
}

// Détails de la réservation formatés
$details = "
    <p><strong>Nom et Prénom :</strong> {$reservation['prenom']} {$reservation['nom']}</p>
    <p><strong>Téléphone :</strong> <a href='tel:{$reservation['telephone']}'>{$reservation['telephone']}</a></p>
    <p><strong>Email :</strong> {$reservation['email']}</p>
    <p><strong>Nombre de personnes :</strong> {$reservation['nb_personnes']}</p>
    <p><strong>Date de réservation :</strong> " . date('d/m/Y', strtotime($reservation['date_reservation'])) . "</p>
    <p><strong>Heure de réservation :</strong> " . date('H:i', strtotime($reservation['heure_reservation'])) . "</p>
";

// E-mail au Client (Utilisateur)
$sujet_client = "✅ Confirmation de votre réservation et paiement au " . EXPEDITEUR_NOM;
$corps_client = "
    <h2>Bonjour {$reservation['prenom']},</h2>
    <p>Votre réservation a été **confirmée avec succès** suite à la validation de votre paiement !</p>
    <p>Nous vous attendons avec plaisir. Voici le récapitulatif de votre réservation :</p>
    <hr>
    $details
    <hr>
    <p>N'oubliez pas que vous devez réserver au moins 5 heures à l'avance et au maximum une semaine en avance.</p>
    <p>À très bientôt !</p>
";
envoyerEmail($reservation['email'], $sujet_client, $corps_client);

// E-mail au Gérant (avec lien cliquable pour le téléphone)
$sujet_gerant = "🔔 NOUVELLE RÉSERVATION CONFIRMÉE #{$reservation_id}";
$corps_gerant = "
    <h2>Nouvelle Réservation Confirmée :</h2>
    <p>Un nouveau client vient de faire une réservation et le paiement a été validé.</p>
    <hr>
    $details
    <hr>
    <p style='color: green;'>Statut : Confirmé (Paiement OK)</p>
";
envoyerEmail(GERANT_EMAIL, $sujet_gerant, $corps_gerant);


// -------------------------------------------------------
// 5. Message final pour l'utilisateur
// -------------------------------------------------------
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Paiement et Réservation Réussis</title>
</head>
<body>
    <div style="text-align: center; padding: 50px;">
        <h1>🎉 Réservation Confirmée !</h1>
        <p>Votre paiement a été validé et votre réservation est maintenant confirmée.</p>
        <p>Un e-mail de confirmation vous a été envoyé à l'adresse **<?php echo htmlspecialchars($reservation['email']); ?>**.</p>
        <p>Merci pour votre confiance. Vous pouvez maintenant fermer cette page.</p>
        <a href="index.html">Retour à la page d'accueil</a>
    </div>
</body>
</html>