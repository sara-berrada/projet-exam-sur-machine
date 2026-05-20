<?php
/**
 * EventHub Pro - pdf/report.php
 * Partie 3.2 - Rapport de gestion multi-pages pour l'organisateur.
 *
 * Exigences :
 * - Page 1 : resume executif
 * - Page 2 : liste des inscrits triee par nom, tableau pagine
 * - Page 3 : statistiques visuelles, graphique en barres sans JavaScript
 * - Numerotation des pages et pied de page avec date de generation
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Genere le rapport PDF complet pour un evenement.
 *
 * @param PDO    $pdo
 * @param int    $eventId
 * @param string $output   D = download, I = inline, F = fichier, S = string
 * @param string $filePath chemin si output = F
 * @return string|null
 */
function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    $event = fetchReportEvent($pdo, $eventId);

    if (!$event) {
        die('Evenement introuvable.');
    }

    $registrations = fetchReportRegistrations($pdo, $eventId);
    $statsByDay = fetchReportStatsByDay($pdo, $eventId);

    $generatedAt = date('d/m/Y a H:i');
    $html = renderReportHTML($event, $registrations, $statsByDay, $generatedAt);

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    addReportPageNumbers($dompdf);

    $filename = 'rapport_event_' . $eventId . '.pdf';

    if ($output === 'F') {
        if ($filePath === '') {
            $filePath = sys_get_temp_dir() . '/' . $filename;
        }

        file_put_contents($filePath, $dompdf->output());
        return $filePath;
    }

    if ($output === 'S') {
        return $dompdf->output();
    }

    if ($output === 'I') {
        $dompdf->stream($filename, ['Attachment' => false]);
        return null;
    }

    $dompdf->stream($filename, ['Attachment' => true]);
    return null;
}

function fetchReportEvent(PDO $pdo, int $eventId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT
            e.*,
            COUNT(r.id) AS registered_count,
            GREATEST(e.capacity - COUNT(r.id), 0) AS available_places,
            CASE
                WHEN e.capacity > 0 THEN ROUND((COUNT(r.id) / e.capacity) * 100)
                ELSE 0
            END AS fill_pct
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );

    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    return $event ?: null;
}

function fetchReportRegistrations(PDO $pdo, int $eventId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, name, email, registered_at
         FROM registrations
         WHERE event_id = :id
         ORDER BY name ASC'
    );

    $stmt->execute([':id' => $eventId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fetchReportStatsByDay(PDO $pdo, int $eventId): array
{
    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day, COUNT(*) AS count
         FROM registrations
         WHERE event_id = :id
           AND registered_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC'
    );

    $stmt->execute([':id' => $eventId]);
    return buildSevenDaySeries($stmt->fetchAll(PDO::FETCH_ASSOC));
}

function buildSevenDaySeries(array $rawStats): array
{
    $indexed = [];

    foreach ($rawStats as $row) {
        $indexed[$row['day']] = (int) $row['count'];
    }

    $days = [];

    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i days"));
        $days[] = [
            'day' => $day,
            'count' => $indexed[$day] ?? 0
        ];
    }

    return $days;
}

function addReportPageNumbers(Dompdf $dompdf): void
{
    $canvas = $dompdf->getCanvas();
    $fontMetrics = $dompdf->getFontMetrics();
    $font = $fontMetrics->getFont('DejaVu Sans', 'normal');

    $canvas->page_text(
        485,
        812,
        'Page {PAGE_NUM} / {PAGE_COUNT}',
        $font,
        9,
        [0.39, 0.45, 0.55]
    );
}

function renderReportHTML(array $event, array $registrations, array $statsByDay, string $generatedAt): string
{
    $title = e($event['title']);
    $description = e($event['description'] ?? '');
    $eventDate = date('d/m/Y a H:i', strtotime($event['event_date']));
    $location = e($event['location']);
    $category = e($event['category']);
    $organizerEmail = e($event['organizer_email']);

    $capacity = (int) $event['capacity'];
    $registeredCount = (int) $event['registered_count'];
    $availablePlaces = (int) $event['available_places'];
    $fillPct = (int) $event['fill_pct'];

    $price = isset($event['price']) ? (float) $event['price'] : 0;
    $revenue = $price > 0 ? $price * $registeredCount : 0;
    $revenueLabel = $price > 0
        ? 'Evenement payant'
        : 'Evenement gratuit ou prix non renseigne';

    return '<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page {
        margin: 34px 34px 58px 34px;
    }

    body {
        font-family: DejaVu Sans, Arial, sans-serif;
        color: #172033;
        font-size: 11px;
        line-height: 1.45;
    }

    .footer {
        position: fixed;
        left: 0;
        right: 0;
        bottom: -38px;
        border-top: 1px solid #d9e2ef;
        padding-top: 7px;
        color: #64748b;
        font-size: 9px;
    }

    .page {
        page-break-after: always;
    }

    .page:last-child {
        page-break-after: auto;
    }

    .header {
        border-bottom: 3px solid #2563eb;
        padding-bottom: 12px;
        margin-bottom: 22px;
    }

    .brand {
        font-size: 17px;
        font-weight: bold;
        color: #0f1f3d;
    }

    .section-label {
        color: #2563eb;
        font-size: 10px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 4px;
    }

    h1 {
        margin: 0 0 8px 0;
        font-size: 24px;
        color: #111827;
    }

    h2 {
        margin: 0 0 14px 0;
        font-size: 18px;
        color: #0f1f3d;
    }

    .muted {
        color: #64748b;
    }

    .summary-box {
        border-left: 5px solid #2563eb;
        background: #eff6ff;
        padding: 12px 14px;
        margin: 18px 0;
    }

    .kpi-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 18px;
    }

    .kpi-table td {
        width: 25%;
        border: 1px solid #d9e2ef;
        background: #f8fafc;
        padding: 12px;
        vertical-align: top;
    }

    .kpi-label {
        color: #64748b;
        font-size: 9px;
        font-weight: bold;
        text-transform: uppercase;
    }

    .kpi-value {
        margin-top: 6px;
        color: #2563eb;
        font-size: 22px;
        font-weight: bold;
    }

    .revenue {
        margin-top: 20px;
        border: 1px solid #d9e2ef;
        padding: 12px;
        background: #ffffff;
    }

    .registrations {
        width: 100%;
        border-collapse: collapse;
        font-size: 10px;
    }

    .registrations thead {
        display: table-header-group;
    }

    .registrations tr {
        page-break-inside: avoid;
    }

    .registrations th {
        background: #0f1f3d;
        color: #ffffff;
        padding: 8px;
        text-align: left;
    }

    .registrations td {
        border-bottom: 1px solid #d9e2ef;
        padding: 7px 8px;
    }

    .registrations tbody tr:nth-child(even) td {
        background: #f8fafc;
    }

    .chart-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 16px;
    }

    .chart-table td {
        padding: 8px 6px;
        vertical-align: middle;
    }

    .chart-label {
        width: 70px;
        color: #334155;
        font-weight: bold;
    }

    .chart-track {
        width: 390px;
        height: 18px;
        background: #e2e8f0;
    }

    .chart-fill {
        height: 18px;
        background: #2563eb;
    }

    .chart-value {
        width: 40px;
        text-align: right;
        font-weight: bold;
    }
</style>
</head>
<body>

<div class="footer">Genere le ' . e($generatedAt) . ' - EventHub Pro</div>

<div class="page">
    ' . reportHeader('Page 1 - Resume executif') . '

    <div class="section-label">' . $category . '</div>
    <h1>' . $title . '</h1>
    <p class="muted">' . $description . '</p>

    <div class="summary-box">
        <strong>Date :</strong> ' . e($eventDate) . '<br>
        <strong>Lieu :</strong> ' . $location . '<br>
        <strong>Organisateur :</strong> ' . $organizerEmail . '
    </div>

    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Capacite</div>
                <div class="kpi-value">' . $capacity . '</div>
            </td>
            <td>
                <div class="kpi-label">Inscrits</div>
                <div class="kpi-value">' . $registeredCount . '</div>
            </td>
            <td>
                <div class="kpi-label">Places libres</div>
                <div class="kpi-value">' . $availablePlaces . '</div>
            </td>
            <td>
                <div class="kpi-label">Remplissage</div>
                <div class="kpi-value">' . $fillPct . '%</div>
            </td>
        </tr>
    </table>

    <div class="revenue">
        <h2>Revenus</h2>
        <p><strong>Statut :</strong> ' . e($revenueLabel) . '</p>
        <p><strong>Prix du ticket :</strong> ' . formatMoney($price) . '</p>
        <p><strong>Revenus estimes :</strong> ' . formatMoney($revenue) . '</p>
    </div>
</div>

<div class="page">
    ' . reportHeader('Page 2 - Liste des inscrits') . '

    <h2>Participants inscrits</h2>
    <p class="muted">Tableau trie alphabetiquement par nom. Si la liste est longue, Dompdf repete automatiquement l entete sur les pages suivantes.</p>

    <table class="registrations">
        <thead>
            <tr>
                <th style="width:8%;">N</th>
                <th style="width:30%;">Nom</th>
                <th style="width:36%;">Email</th>
                <th style="width:26%;">Date inscription</th>
            </tr>
        </thead>
        <tbody>
            ' . renderRegistrationRows($registrations) . '
        </tbody>
    </table>
</div>

<div class="page">
    ' . reportHeader('Page 3 - Statistiques visuelles') . '

    <h2>Inscriptions par jour</h2>
    <p class="muted">Graphique en barres genere en PHP pur avec HTML/CSS compatible Dompdf. Aucun JavaScript n est utilise.</p>

    ' . renderBarChart($statsByDay) . '
</div>

</body>
</html>';
}

function reportHeader(string $label): string
{
    return '<div class="header">
        <div class="brand">EventHub Pro</div>
        <div class="section-label">' . e($label) . '</div>
    </div>';
}

function renderRegistrationRows(array $registrations): string
{
    if (empty($registrations)) {
        return '<tr><td colspan="4">Aucun inscrit pour cet evenement.</td></tr>';
    }

    $rows = '';
    $index = 1;

    foreach ($registrations as $registration) {
        $rows .= '<tr>
            <td>' . $index . '</td>
            <td>' . e($registration['name']) . '</td>
            <td>' . e($registration['email']) . '</td>
            <td>' . e(date('d/m/Y a H:i', strtotime($registration['registered_at']))) . '</td>
        </tr>';

        $index++;
    }

    return $rows;
}

function renderBarChart(array $statsByDay): string
{
    $max = 0;

    foreach ($statsByDay as $row) {
        $max = max($max, (int) $row['count']);
    }

    $rows = '';

    foreach ($statsByDay as $row) {
        $count = (int) $row['count'];
        $width = $max > 0 ? max(4, (int) round(($count / $max) * 100)) : 0;
        $day = date('d/m', strtotime($row['day']));

        $rows .= '<tr>
            <td class="chart-label">' . e($day) . '</td>
            <td>
                <div class="chart-track">
                    <div class="chart-fill" style="width:' . $width . '%;"></div>
                </div>
            </td>
            <td class="chart-value">' . $count . '</td>
        </tr>';
    }

    return '<table class="chart-table">' . $rows . '</table>';
}

function formatMoney(float $amount): string
{
    return number_format($amount, 0, ',', ' ') . ' DH';
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    $pdo = getDB();
    generateReportPDF($pdo, (int) $_GET['event_id'], 'D');
    exit;
}
