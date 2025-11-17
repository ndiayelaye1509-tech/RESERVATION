<?php
// #######################################################
// #             CONFIGURATION DE LA BASE DE DONNÉES     #
// #######################################################
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'votre_utilisateur_db'); // **À REMPLACER**
define('DB_PASSWORD', 'votre_mot_de_passe_db'); // **À REMPLACER**
define('DB_NAME', 'votre_nom_de_base_de_donnees'); // **À REMPLACER**

define('MAX_RESERVATIONS_PAR_HEURE', 20);

// Connexion à la base de données
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    die("Erreur de connexion: " . $conn->connect_error);
}

// Calcul des dates
$today = date('Y-m-d');
$oneWeekLater = date('Y-m-d', strtotime('+7 days'));

// Heures de réservation (10h00, 12h00, ..., 00h00)
$availableHours = [];
for ($h = 10; $h <= 24; $h += 2) {
    $hour = $h % 24;
    $sqlTime = ($hour < 10 ? '0' : '') . $hour . ':00:00';
    $displayTime = ($hour === 0 ? '00' : ($hour < 10 ? '0' : '') . $hour) . ':00';
    $availableHours[$sqlTime] = $displayTime;
}

// -------------------------------------------------------
// Récupération des réservations confirmées pour la semaine
// -------------------------------------------------------
$sql = "SELECT date_reservation, heure_reservation, COUNT(id) as nb_reservations 
        FROM reservations 
        WHERE date_reservation BETWEEN ? AND ? 
        AND statut_paiement = 'confirme' 
        GROUP BY date_reservation, heure_reservation";
        
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $today, $oneWeekLater);
$stmt->execute();
$result = $stmt->get_result();

$reservations_confirmees = [];
while ($row = $result->fetch_assoc()) {
    $reservations_confirmees[$row['date_reservation']][$row['heure_reservation']] = $row['nb_reservations'];
}
$stmt->close();
$conn->close();

// -------------------------------------------------------
// Génération de l'affichage
// -------------------------------------------------------

$output = "
<!DOCTYPE html>
<html lang='fr'>
<head>
    <meta charset='UTF-8'>
    <title>Statut des Réservations</title>
    <style>
        body { font-family: sans-serif; }
        .container { max-width: 800px; margin: 0 auto; padding: 20px; }
        h1 { text-align: center; color: #333; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: center; }
        th { background-color: #f4f4f4; }
        .complet { background-color: #fdd; }
        .disponible { background-color: #dfd; }
    </style>
</head>
<body>
<div class='container'>
    <h1>📅 Disponibilités (Prochaine Semaine)</h1>
    <p>Maximum **" . MAX_RESERVATIONS_PAR_HEURE . "** réservations par heure.</p>
    <table>
        <thead>
            <tr>
                <th>Heure</th>
";

// Création des en-têtes de colonnes (les jours)
$currentDate = new DateTime($today);
$dates = [];
for ($i = 0; $i <= 7; $i++) {
    $dateString = $currentDate->format('Y-m-d');
    $displayDate = $currentDate->format('D d/m'); // Ex: Lun 17/11
    $dates[] = $dateString;
    $output .= "<th>" . $displayDate . "</th>";
    $currentDate->modify('+1 day');
}
$output .= "
            </tr>
        </thead>
        <tbody>
";

// Remplissage des lignes (les heures)
foreach ($availableHours as $sqlTime => $displayTime) {
    $output .= "<tr>";
    $output .= "<th>" . $displayTime . "</th>";

    foreach ($dates as $date) {
        $nbRes = $reservations_confirmees[$date][$sqlTime] ?? 0;
        $placesRestantes = MAX_RESERVATIONS_PAR_HEURE - $nbRes;
        
        $class = '';
        $message = '';

        if ($placesRestantes <= 0) {
            $class = 'complet';
            $message = 'COMPLET';
        } else if ($placesRestantes <= 5) {
            $class = 'attention';
            $message = $placesRestantes . ' places restantes (Urgent)';
        } else {
            $class = 'disponible';
            $message = $placesRestantes . ' places restantes';
        }

        $output .= "<td class='$class'>" . $message . "</td>";
    }
    $output .= "</tr>";
}

$output .= "
        </tbody>
    </table>
    <p style='text-align: center; margin-top: 20px;'><a href='index.html'>← Retour au formulaire de réservation</a></p>
</div>
</body>
</html>
";

echo $output;
?>