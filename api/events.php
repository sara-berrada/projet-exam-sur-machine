<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — api/events.php                              ║
 * ║  Endpoint AJAX — Liste et recherche des événements          ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * PARTIE 1.3 + PARTIE 4.1
 *
 * Objectif :
 *   - Charger les événements via AJAX/fetch
 *   - Appliquer des filtres dynamiques combinables
 *   - Retourner un JSON propre pour assets/js/app.js
 *
 * Stratégie de conception :
 *   J’utilise deux tableaux : $conditions et $bindings.
 *   Chaque filtre actif ajoute une condition SQL et une valeur liée.
 *   Cela permet de construire une requête dynamique sans concaténer
 *   directement les valeurs utilisateur dans le SQL.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── Lecture des paramètres : POST JSON ou GET ─────────────────────────────
$params = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = file_get_contents('php://input');
    $decoded = json_decode($body, true);

    $params = is_array($decoded) ? $decoded : [];
} else {
    $params = $_GET;
}

$keyword   = isset($params['keyword']) ? trim((string) $params['keyword']) : '';
$category  = isset($params['category']) ? trim((string) $params['category']) : '';
$dateFrom  = isset($params['date_from']) ? trim((string) $params['date_from']) : '';
$dateTo    = isset($params['date_to']) ? trim((string) $params['date_to']) : '';
$hasPlaces = isset($params['has_places'])
    ? filter_var($params['has_places'], FILTER_VALIDATE_BOOLEAN)
    : false;

$page    = isset($params['page']) ? max(1, (int) $params['page']) : 1;
$perPage = isset($params['per_page']) ? max(1, min(30, (int) $params['per_page'])) : 6;

try {
    $pdo = getDB();

    $result = searchEvents(
        $pdo,
        $keyword,
        $category,
        $dateFrom,
        $dateTo,
        $hasPlaces,
        $page,
        $perPage
    );

    echo json_encode([
        'success' => true,
        'data'    => $result['events'],
        'meta'    => [
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => (int) ceil($result['total'] / $perPage),
        ]
    ]);

    exit;

} catch (PDOException $e) {
    error_log('[EventHub] api/events.php PDO: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error'   => 'Erreur base de données.'
    ]);

    exit;

} catch (Exception $e) {
    error_log('[EventHub] api/events.php: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'error'   => 'Erreur serveur.'
    ]);

    exit;
}

/**
 * Recherche des événements avec filtres dynamiques combinables.
 *
 * @param PDO    $pdo
 * @param string $keyword
 * @param string $category
 * @param string $dateFrom
 * @param string $dateTo
 * @param bool   $hasPlaces
 * @param int    $page
 * @param int    $perPage
 * @return array
 */
function searchEvents(
    PDO $pdo,
    string $keyword = '',
    string $category = '',
    string $dateFrom = '',
    string $dateTo = '',
    bool $hasPlaces = false,
    int $page = 1,
    int $perPage = 6
): array {
    $conditions = [];
    $bindings = [];

    // Recherche mot-clé dans titre, description et lieu.
    if ($keyword !== '') {
        $conditions[] = '(e.title LIKE :keyword OR e.description LIKE :keyword OR e.location LIKE :keyword)';
        $bindings[':keyword'] = '%' . $keyword . '%';
    }

    // Filtre catégorie.
    if ($category !== '') {
        $conditions[] = 'e.category = :category';
        $bindings[':category'] = $category;
    }

    // Filtre date minimum.
    if ($dateFrom !== '') {
        $conditions[] = 'e.event_date >= :date_from';
        $bindings[':date_from'] = $dateFrom . ' 00:00:00';
    }

    // Filtre date maximum.
    if ($dateTo !== '') {
        $conditions[] = 'e.event_date <= :date_to';
        $bindings[':date_to'] = $dateTo . ' 23:59:59';
    }

    $whereSql = '';

    if (!empty($conditions)) {
        $whereSql = ' WHERE ' . implode(' AND ', $conditions);
    }

    /*
        available_places et fill_percentage utilisent COUNT().
        Donc le filtre "places disponibles" doit être dans HAVING,
        car HAVING s’applique après GROUP BY.
    */
    $havingSql = $hasPlaces ? ' HAVING available_places > 0' : '';

    $offset = ($page - 1) * $perPage;

    $sql = "
        SELECT
            e.id,
            e.title,
            e.description,
            e.event_date,
            e.location,
            e.capacity,
            e.category,
            e.organizer_email,
            e.alert_sent,
            COUNT(r.id) AS registered_count,
            GREATEST(e.capacity - COUNT(r.id), 0) AS available_places,
            CASE
                WHEN e.capacity > 0 THEN ROUND((COUNT(r.id) / e.capacity) * 100)
                ELSE 0
            END AS fill_percentage
        FROM events e
        LEFT JOIN registrations r
            ON r.event_id = e.id
        $whereSql
        GROUP BY
            e.id,
            e.title,
            e.description,
            e.event_date,
            e.location,
            e.capacity,
            e.category,
            e.organizer_email,
            e.alert_sent
        $havingSql
        ORDER BY e.event_date ASC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($bindings as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Conversion propre des nombres pour JavaScript.
    foreach ($events as &$event) {
        $event['id'] = (int) $event['id'];
        $event['capacity'] = (int) $event['capacity'];
        $event['registered_count'] = (int) $event['registered_count'];
        $event['available_places'] = (int) $event['available_places'];
        $event['fill_percentage'] = (int) $event['fill_percentage'];
        $event['alert_sent'] = (int) $event['alert_sent'];
    }

    unset($event);

    /*
        Total pour pagination.
        Si hasPlaces = false : COUNT simple.
        Si hasPlaces = true : il faut recompter après GROUP BY + HAVING.
    */
    if ($hasPlaces) {
        $countSql = "
            SELECT COUNT(*) AS total
            FROM (
                SELECT
                    e.id,
                    GREATEST(e.capacity - COUNT(r.id), 0) AS available_places
                FROM events e
                LEFT JOIN registrations r
                    ON r.event_id = e.id
                $whereSql
                GROUP BY e.id, e.capacity
                HAVING available_places > 0
            ) AS filtered_events
        ";
    } else {
        $countSql = "
            SELECT COUNT(DISTINCT e.id) AS total
            FROM events e
            LEFT JOIN registrations r
                ON r.event_id = e.id
            $whereSql
        ";
    }

    $countStmt = $pdo->prepare($countSql);

    foreach ($bindings as $key => $value) {
        $countStmt->bindValue($key, $value);
    }

    $countStmt->execute();

    $total = (int) $countStmt->fetchColumn();

    return [
        'events' => $events,
        'total'  => $total
    ];
}