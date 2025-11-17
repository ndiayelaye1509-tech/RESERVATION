<?php
// #######################################################
// #             CONFIGURATION DE LA BASE DE DONNÉES     #
// #######################################################
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'votre_utilisateur_db'); // **À REMPLACER**
define('DB_PASSWORD', 'votre_mot_de_passe_db'); // **À REMPLACER**
define('DB_NAME', 'votre_nom_de_base_de_donnees'); // **À REMPLACER**

// Limite de réservations CONFIRMÉES simultanées
define('MAX_RESERVATIONS_PAR_HEURE', 20);

// Lien de redirection de paiement (URL de votre boutique)
define('PAYMENT_LINK', 'https://jsiqqqln.mychariow.shop/prd_cugh47/checkout');

// La page vers laquelle votre boutique redirigera après un paiement réussi
define('SUCCESS_URL', 'https://votre-site.com/paiement_reussi.php'); // **À REMPLACER par l'URL de votre site**
// #######################################################


// Connexion à la base de données
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    die("Erreur de connexion à la base de données: " . $conn->connect_error);
}

// -------------------------------------------------------
// 1. Récupération et validation des données POST
// -------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    exit("Méthode non autorisée.");
}

$prenom = $conn->real_escape_string($_POST['prenom'] ?? '');
$nom = $conn->real_escape_string($_POST['nom'] ?? '');
$telephone = $conn->real_escape_string($_POST['telephone'] ?? '');
$email = $conn->real_escape_string($_POST['email'] ?? '');
$nb_personnes = (int)($_POST['nb_personnes'] ?? 0);
$date_reservation = $conn->real_escape_string($_POST['date_reservation'] ?? '');
$heure_reservation = $conn->real_escape_string($_POST['heure_reservation'] ?? '');

if (empty($prenom) || empty($nom) || empty($telephone) || empty($email) || $nb_personnes < 1 || $nb_personnes > 10 || empty($date_reservation) || empty($heure_reservation)) {
    // Rediriger vers l'index avec un message d'erreur si nécessaire
    header("Location: index.html?error=Champs_manquants");
    exit();
}

// -------------------------------------------------------
// 2. Vérification de la disponibilité (règle des 20)
// -------------------------------------------------------
// On compte uniquement les réservations déjà CONFIRMÉES
$sql_check = "SELECT COUNT(*) AS total_reservations 
              FROM reservations 
              WHERE date_reservation = ? AND heure_reservation = ? AND statut_paiement = 'confirme'";
$stmt_check = $conn->prepare($sql_check);
$stmt_check->bind_param("ss", $date_reservation, $heure_reservation);
$stmt_check->execute();
$result_check = $stmt_check->get_result();
$row = $result_check->fetch_assoc();
$stmt_check->close();

if ($row['total_reservations'] >= MAX_RESERVATIONS_PAR_HEURE) {
    // Rediriger vers l'index avec un message d'indisponibilité
    header("Location: index.html?error=Complet");
    exit();
}

// -------------------------------------------------------
// 3. Enregistrement de la réservation en attente de paiement
// -------------------------------------------------------
$sql_insert = "INSERT INTO reservations (prenom, nom, telephone, email, nb_personnes, date_reservation, heure_reservation, statut_paiement) 
               VALUES (?, ?, ?, ?, ?, ?, ?, 'en_attente')";
$stmt_insert = $conn->prepare($sql_insert);
$stmt_insert->bind_param("ssssiss", $prenom, $nom, $telephone, $email, $nb_personnes, $date_reservation, $heure_reservation);

if ($stmt_insert->execute()) {
    $reservation_id = $stmt_insert->insert_id;
    $stmt_insert->close();
    $conn->close();

    // -------------------------------------------------------
    // 4. Redirection vers la page de paiement
    // -------------------------------------------------------
    
    // Ajout des données de réservation à l'URL de retour (URL de redirection) de la boutique.
    // L'URL finale de redirection sera : SUCCESS_URL?reservation_id=XXX&email=XXX
    $redirect_params = [
        'reservation_id' => $reservation_id,
        'email' => $email // L'email est inclus pour une vérification rapide
    ];
    
    // IMPORTANT : Vous devez configurer votre boutique en ligne pour qu'après le succès du paiement,
    // elle redirige vers l'URL SUCCESS_URL en y ajoutant, si possible, ces paramètres.
    // Si votre boutique permet de définir une "URL de redirection", vous devez y mettre:
    // https://votre-site.com/paiement_reussi.php?reservation_id={votre_id_de_commande}
    
    // On redirige d'abord le client vers la page de paiement
    header("Location: " . PAYMENT_LINK);
    exit();

} else {
    $error_msg = $conn->error;
    $conn->close();
    // Gérer l'erreur d'insertion
    header("Location: index.html?error=Erreur_sauvegarde");
    exit();
}
?>