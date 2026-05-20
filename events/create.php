<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/create.php                           ║
 * ║  Création d'un événement                                    ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * PARTIE 1.2 — PDO & Gestion des données
 *
 * Corrections réalisées :
 *   ✅ Requête préparée PDO
 *   ✅ Validation des données JSON
 *   ✅ Nettoyage des données
 *   ✅ Gestion des erreurs
 *   ✅ Réponse JSON success/error
 *   ✅ Retour du vrai id de l'événement créé
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/db.php';

// ── Point d'entrée ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error'   => 'Méthode non autorisée.'
    ]);
    exit;
}

// Lecture du body JSON envoyé par fetch()
$body = file_get_contents('php://input');
$data = json_decode($body, true);

// Vérification du JSON
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'Données JSON invalides.'
    ]);
    exit;
}

// Validation des champs obligatoires
$required = [
    'title',
    'description',
    'date',
    'location',
    'capacity',
    'category',
    'organizer_email'
];

foreach ($required as $field) {
    if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => "Le champ '$field' est obligatoire."
        ]);
        exit;
    }
}

// Validation de la capacité
if (!is_numeric($data['capacity']) || (int)$data['capacity'] <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'La capacité doit être un nombre positif.'
    ]);
    exit;
}

// Validation de l'email organisateur
if (!filter_var($data['organizer_email'], FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'Email organisateur invalide.'
    ]);
    exit;
}

// Validation simple de la date
$eventDate = strtotime($data['date']);
if ($eventDate === false) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'Date invalide.'
    ]);
    exit;
}

try {
    $pdo = getDB();

    $eventId = createEvent($pdo, $data);

    echo json_encode([
        'success'  => true,
        'event_id' => $eventId,
        'message'  => 'Événement créé avec succès.'
    ]);
} catch (PDOException $e) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error'   => 'Erreur base de données lors de la création de l’événement.'
    ]);
} catch (Exception $e) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}

// ═════════════════════════════════════════════════════════════════════════
// FONCTION PRINCIPALE — VERSION CORRIGÉE
// ═════════════════════════════════════════════════════════════════════════

/**
 * Insère un nouvel événement en base de données.
 *
 * @param  PDO   $pdo
 * @param  array $data Données issues du formulaire JSON
 * @return int         ID de l'événement créé
 */
function createEvent(PDO $pdo, array $data): int
{
    /*
        Correction 1 :
        On précise les colonnes dans INSERT au lieu d'utiliser INSERT INTO events VALUES.
        Cela évite les erreurs si l'ordre des colonnes change dans la table.
    */
    $sql = "
        INSERT INTO events (
            title,
            description,
            event_date,
            location,
            capacity,
            category,
            organizer_email,
            organizer_id,
            alert_sent,
            created_at
        ) VALUES (
            :title,
            :description,
            :event_date,
            :location,
            :capacity,
            :category,
            :organizer_email,
            :organizer_id,
            0,
            NOW()
        )
    ";

    /*
        Correction 2 :
        prepare() protège contre les injections SQL.
        Les données utilisateur ne sont jamais concaténées directement dans la requête.
    */
    $stmt = $pdo->prepare($sql);

    /*
        Correction 3 :
        On nettoie les chaînes avec trim().
        On force capacity en entier.
        organizer_id est optionnel, donc on met null s'il n'existe pas.
    */
    $success = $stmt->execute([
        ':title'           => trim($data['title']),
        ':description'     => trim($data['description']),
        ':event_date'      => date('Y-m-d H:i:s', strtotime($data['date'])),
        ':location'        => trim($data['location']),
        ':capacity'        => (int)$data['capacity'],
        ':category'        => trim($data['category']),
        ':organizer_email' => trim($data['organizer_email']),
        ':organizer_id'    => isset($data['organizer_id']) && $data['organizer_id'] !== ''
                                ? (int)$data['organizer_id']
                                : null
    ]);

    /*
        Correction 4 :
        Avant, la fonction retournait toujours true.
        Maintenant, si execute() échoue, on lève une exception.
    */
    if (!$success) {
        throw new Exception("Impossible de créer l'événement.");
    }

    /*
        Correction 5 :
        On retourne le vrai ID de l'événement créé.
        C'est plus utile pour le front-end ou pour générer un lien après création.
    */
    return (int)$pdo->lastInsertId();
}