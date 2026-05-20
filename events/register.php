<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/register.php                         ║
 * ║  Inscription d'un participant à un événement                ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * Parties :
 *   ✅ 2.1 — Inscription + email de confirmation
 *   ✅ 2.2 — Détection seuil 80% + email organisateur
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'error'   => 'Méthode non autorisée.'
    ]);

    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'error'   => 'Données JSON invalides.'
    ]);

    exit;
}

// ── Validation basique ────────────────────────────────────────────────────
$eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
$name    = isset($data['name']) ? trim($data['name']) : '';
$email   = isset($data['email']) ? trim($data['email']) : '';

if (
    !$eventId ||
    $name === '' ||
    $email === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'error'   => 'Données manquantes ou invalides.'
    ]);

    exit;
}

try {
    $pdo = getDB();

    // ── Récupérer l'événement ─────────────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT 
            e.*,
            COUNT(r.id) AS registered_count
         FROM events e
         LEFT JOIN registrations r 
            ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );

    $stmt->execute([
        ':id' => $eventId
    ]);

    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        http_response_code(404);

        echo json_encode([
            'success' => false,
            'error'   => 'Événement introuvable.'
        ]);

        exit;
    }

    // ── Vérifier capacité ─────────────────────────────────────────────────
    if ((int)$event['registered_count'] >= (int)$event['capacity']) {
        echo json_encode([
            'success' => false,
            'error'   => 'Événement complet.',
            'full'    => true
        ]);

        exit;
    }

    // ── Vérifier doublon ──────────────────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT id
         FROM registrations
         WHERE event_id = :event_id
         AND email = :email
         LIMIT 1'
    );

    $stmt->execute([
        ':event_id' => $eventId,
        ':email'    => $email
    ]);

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        echo json_encode([
            'success' => false,
            'error'   => 'Vous êtes déjà inscrit(e) à cet événement.'
        ]);

        exit;
    }

    // ════════════════════════════════════════════════════════════════════
    // PARTIE 2.1 — Insérer l'inscription avec token unique
    // ════════════════════════════════════════════════════════════════════

    $token = bin2hex(random_bytes(32));

    $stmt = $pdo->prepare(
        'INSERT INTO registrations (
            event_id,
            name,
            email,
            token,
            registered_at
        ) VALUES (
            :event_id,
            :name,
            :email,
            :token,
            NOW()
        )'
    );

    $stmt->execute([
        ':event_id' => $eventId,
        ':name'     => $name,
        ':email'    => $email,
        ':token'    => $token
    ]);

    $registrationId = (int)$pdo->lastInsertId();

    // ════════════════════════════════════════════════════════════════════
    // PARTIE 2.1 — Email de confirmation participant
    // ════════════════════════════════════════════════════════════════════

    $emailSent = SendConfirmation::send(
        $pdo,
        $event,
        $name,
        $email,
        $token
    );

    // ── Calcul de capacité après inscription ──────────────────────────────
    $newCount = (int)$event['registered_count'] + 1;
    $capacity = (int)$event['capacity'];

    $capacityPct = $capacity > 0
        ? round(($newCount / $capacity) * 100)
        : 0;

    $isFull = $newCount >= $capacity;

    // ════════════════════════════════════════════════════════════════════
    // PARTIE 2.2 — Détection seuil 80% + email organisateur
    // ════════════════════════════════════════════════════════════════════

    $alertSent = false;

    /*
        Si le taux atteint 80%, on appelle AlertMailer.
        AlertMailer vérifie lui-même events.alert_sent pour éviter les doublons.
    */
    if ($capacityPct >= 80) {
        $eventForAlert = $event;
        $eventForAlert['registered_count'] = $newCount;

        $alertSent = AlertMailer::sendCapacityAlert($pdo, $eventForAlert);
    }

    // ── Réponse JSON ──────────────────────────────────────────────────────
    echo json_encode([
        'success'         => true,
        'message'         => $emailSent
            ? 'Inscription confirmée. Email envoyé avec succès.'
            : 'Inscription confirmée, mais l’email n’a pas pu être envoyé.',
        'registration_id' => $registrationId,
        'token'           => $token,
        'email_sent'      => $emailSent,
        'capacity_pct'    => $capacityPct,
        'is_full'         => $isFull,
        'alert_sent'      => $alertSent
    ]);

    exit;

} catch (PDOException $e) {
    error_log('[EventHub] register.php PDO: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error'   => 'Erreur base de données.'
    ]);

    exit;

} catch (Exception $e) {
    error_log('[EventHub] register.php: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error'   => 'Erreur serveur.'
    ]);

    exit;
}