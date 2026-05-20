<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — api/stats.php                               ║
 * ║  Endpoint AJAX — Statistiques temps réel (Dashboard)        ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * PARTIE 4.2 — Dashboard temps réel
 *
 * Retourne en JSON :
 *   - résumé global
 *   - top 3 des événements les plus remplis
 *   - statistiques par événement
 *   - inscriptions des 7 derniers jours
 *
 * Note sécurité :
 *   La vérification de session organisateur est prévue.
 *   Pour faciliter le test pendant l'examen, elle est commentée.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

// ─────────────────────────────────────────────────────────────
// Sécurité organisateur
// ─────────────────────────────────────────────────────────────
// Si ton système d'authentification est prêt, décommente ce bloc.
//
// session_start();
//
// if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') {
//     http_response_code(403);
//     echo json_encode([
//         'success' => false,
//         'error'   => 'Accès refusé. Organisateur requis.'
//     ]);
//     exit;
// }

try {
    $pdo = getDB();

    // ─────────────────────────────────────────────────────────
    // 1. Statistiques par événement
    // ─────────────────────────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT
            e.id,
            e.title,
            e.capacity,
            e.category,
            COUNT(r.id) AS registered,
            GREATEST(e.capacity - COUNT(r.id), 0) AS available_places,
            CASE
                WHEN e.capacity > 0 THEN ROUND((COUNT(r.id) / e.capacity) * 100)
                ELSE 0
            END AS fill_pct,
            CASE
                WHEN COUNT(r.id) >= e.capacity THEN 1
                ELSE 0
            END AS is_full
         FROM events e
         LEFT JOIN registrations r
            ON r.event_id = e.id
         GROUP BY
            e.id,
            e.title,
            e.capacity,
            e.category
         ORDER BY fill_pct DESC'
    );

    $stmt->execute();
    $perEvent = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($perEvent as &$event) {
        $event['id'] = (int) $event['id'];
        $event['capacity'] = (int) $event['capacity'];
        $event['registered'] = (int) $event['registered'];
        $event['available_places'] = (int) $event['available_places'];
        $event['fill_pct'] = (int) $event['fill_pct'];
        $event['is_full'] = (bool) $event['is_full'];

        /*
            Compatibilité avec dashboard.php/app.js si certains scripts
            attendent ces anciens noms.
        */
        $event['registered_count'] = $event['registered'];
        $event['fill_percentage'] = $event['fill_pct'];
    }
    unset($event);

    // ─────────────────────────────────────────────────────────
    // 2. Summary global
    // ─────────────────────────────────────────────────────────
    $totalEvents = count($perEvent);
    $totalRegistered = 0;
    $sumFillPct = 0;
    $alertCount = 0;

    foreach ($perEvent as $event) {
        $totalRegistered += $event['registered'];
        $sumFillPct += $event['fill_pct'];

        if ($event['fill_pct'] >= 80) {
            $alertCount++;
        }
    }

    $avgFillPct = $totalEvents > 0
        ? round($sumFillPct / $totalEvents)
        : 0;

    // ─────────────────────────────────────────────────────────
    // 3. Nouveaux inscrits dans les dernières 24h
    // ─────────────────────────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM registrations
         WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    );

    $stmt->execute();
    $newLast24h = (int) $stmt->fetchColumn();

    // ─────────────────────────────────────────────────────────
    // 4. Top 3 des événements les plus remplis
    // ─────────────────────────────────────────────────────────
    $top3 = array_slice($perEvent, 0, 3);

    /*
        Format demandé dans l'énoncé :
        { id, title, fill_pct, reg }
    */
    $top3Formatted = [];

    foreach ($top3 as $event) {
        $top3Formatted[] = [
            'id' => $event['id'],
            'title' => $event['title'],
            'fill_pct' => $event['fill_pct'],
            'reg' => $event['registered'],

            // compatibilité affichage
            'capacity' => $event['capacity'],
            'registered_count' => $event['registered'],
            'fill_percentage' => $event['fill_pct'],
            'available_places' => $event['available_places']
        ];
    }

    // ─────────────────────────────────────────────────────────
    // 5. Inscriptions par jour — 7 derniers jours
    // ─────────────────────────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT
            DATE(registered_at) AS day,
            COUNT(*) AS count
         FROM registrations
         WHERE registered_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC'
    );

    $stmt->execute();
    $rawDays = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $indexedDays = [];

    foreach ($rawDays as $row) {
        $indexedDays[$row['day']] = (int) $row['count'];
    }

    $registrationsByDay = [];

    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i days"));

        $registrationsByDay[] = [
            'day' => $day,
            'count' => $indexedDays[$day] ?? 0
        ];
    }

    // ─────────────────────────────────────────────────────────
    // Réponse JSON finale
    // ─────────────────────────────────────────────────────────
    echo json_encode([
        'success' => true,
        'generated_at' => date('Y-m-d H:i:s'),

        'summary' => [
            'total_events' => $totalEvents,
            'total_registered' => $totalRegistered,
            'new_last_24h' => $newLast24h,
            'avg_fill_pct' => $avgFillPct,
            'alert_count' => $alertCount
        ],

        'top3' => $top3Formatted,
        'per_event' => $perEvent,
        'events' => $perEvent, // compatibilité avec dashboard.php si besoin
        'registrations_by_day' => $registrationsByDay
    ]);

    exit;

} catch (PDOException $e) {
    error_log('[EventHub] api/stats.php PDO: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Erreur base de données.'
    ]);

    exit;

} catch (Exception $e) {
    error_log('[EventHub] api/stats.php: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error' => 'Erreur serveur.'
    ]);

    exit;
}