<?php
/**
 * EventHub Pro - Ticket PDF d'inscription.
 * Version stable Dompdf : une page A4, mise en page simple et non deformee.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function generateTicketPDF(PDO $pdo, int $registrationId, string $token, string $output = 'D', string $filePath = '')
{
    $stmt = $pdo->prepare(
        'SELECT
            r.id AS registration_id,
            r.event_id,
            r.name,
            r.email,
            r.token,
            r.registered_at,
            e.title,
            e.description,
            e.event_date,
            e.location,
            e.category,
            e.capacity,
            e.organizer_email,
            COUNT(reg2.id) AS registered_count
         FROM registrations r
         JOIN events e ON e.id = r.event_id
         LEFT JOIN registrations reg2 ON reg2.event_id = e.id
         WHERE r.id = :rid
           AND r.token = :token
         GROUP BY
            r.id, r.event_id, r.name, r.email, r.token, r.registered_at,
            e.title, e.description, e.event_date, e.location,
            e.category, e.capacity, e.organizer_email'
    );

    $stmt->execute([
        ':rid' => $registrationId,
        ':token' => $token
    ]);

    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        http_response_code(404);
        die('Inscription introuvable ou token invalide.');
    }

    $colors = ticketCategoryColors($data['category'] ?? '');
    $qrData = $data['event_id'] . '|' . $data['registration_id'] . '|' . $token;
    $qrImgSrc = buildTicketQr($qrData, $registrationId);

    $baseUrl = defined('APP_URL') ? rtrim(APP_URL, '/') : 'http://localhost/eventhub_mvp';
    $unsubscribeLink = $baseUrl . '/events/unsubscribe.php?token=' . urlencode($token);

    $html = renderTicketHTML($data, $colors, $qrImgSrc, $unsubscribeLink);

    $options = new Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $filename = 'ticket_eventhub_' . $registrationId . '.pdf';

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

function renderTicketHTML(array $data, array $colors, string $qrImgSrc, string $unsubscribeLink): string
{
    $ticketNumber = str_pad((string) $data['registration_id'], 5, '0', STR_PAD_LEFT);
    $eventDate = date('d/m/Y a H:i', strtotime($data['event_date']));
    $registeredAt = date('d/m/Y a H:i', strtotime($data['registered_at']));

    $primary = $colors['primary'];
    $light = $colors['light'];

    return '<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 32px; }

    body {
        font-family: DejaVu Sans, Arial, sans-serif;
        color: #111827;
        font-size: 12px;
        line-height: 1.45;
    }

    .ticket {
        border: 1px solid #d9e2ef;
        border-top: 10px solid ' . $primary . ';
        padding: 24px;
    }

    .top {
        border-bottom: 1px solid #d9e2ef;
        padding-bottom: 14px;
        margin-bottom: 22px;
    }

    .brand {
        font-size: 24px;
        font-weight: bold;
        color: #0f1f3d;
    }

    .brand span {
        color: #f59e0b;
    }

    .ticket-no {
        float: right;
        text-align: right;
        color: #64748b;
        font-size: 11px;
    }

    .ticket-no strong {
        display: block;
        color: ' . $primary . ';
        font-size: 20px;
    }

    .layout {
        width: 100%;
        border-collapse: collapse;
    }

    .layout td {
        vertical-align: top;
    }

    .main {
        width: 68%;
        padding-right: 24px;
    }

    .side {
        width: 32%;
        text-align: center;
        border-left: 1px solid #d9e2ef;
        padding-left: 20px;
    }

    .category {
        display: inline-block;
        padding: 5px 10px;
        background: ' . $light . ';
        color: ' . $primary . ';
        font-size: 10px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    h1 {
        font-size: 26px;
        line-height: 1.25;
        margin: 14px 0;
    }

    .info-box {
        background: ' . $light . ';
        border-left: 5px solid ' . $primary . ';
        padding: 14px;
        margin-top: 16px;
    }

    .info {
        margin: 7px 0;
        color: #334155;
    }

    .participant {
        margin-top: 18px;
        padding: 14px;
        border: 1px solid #d9e2ef;
        background: #f8fafc;
    }

    .participant-title {
        font-size: 10px;
        color: #64748b;
        font-weight: bold;
        text-transform: uppercase;
        margin-bottom: 8px;
    }

    .name {
        font-size: 18px;
        font-weight: bold;
    }

    .mail {
        color: #475569;
        margin-top: 4px;
    }

    .qr {
        width: 135px;
        height: 135px;
        border: 1px solid #d9e2ef;
        padding: 6px;
    }

    .qr-label {
        margin-top: 8px;
        color: #64748b;
        font-size: 10px;
    }

    .footer {
        margin-top: 24px;
        border-top: 1px dashed #cbd5e1;
        padding-top: 10px;
        color: #64748b;
        font-size: 9px;
        line-height: 1.6;
    }

    .token {
        font-family: monospace;
        color: #334155;
        word-break: break-all;
    }
</style>
</head>
<body>
    <div class="ticket">
        <div class="top">
            <div class="ticket-no">Ticket N<br><strong>#' . e($ticketNumber) . '</strong></div>
            <div class="brand">EventHub <span>Pro</span></div>
        </div>

        <table class="layout">
            <tr>
                <td class="main">
                    <span class="category">' . e($data['category']) . '</span>
                    <h1>' . e($data['title']) . '</h1>

                    <div class="info-box">
                        <div class="info"><strong>Date :</strong> ' . e($eventDate) . '</div>
                        <div class="info"><strong>Lieu :</strong> ' . e($data['location']) . '</div>
                        <div class="info"><strong>Inscription :</strong> ' . e($registeredAt) . '</div>
                    </div>

                    <div class="participant">
                        <div class="participant-title">Participant</div>
                        <div class="name">' . e($data['name']) . '</div>
                        <div class="mail">' . e($data['email']) . '</div>
                    </div>
                </td>

                <td class="side">
                    <img src="' . e($qrImgSrc) . '" class="qr" alt="QR Code">
                    <div class="qr-label">QR Code de validation</div>
                </td>
            </tr>
        </table>

        <div class="footer">
            <div><strong>Desinscription :</strong> ' . e($unsubscribeLink) . '</div>
            <div><strong>Token :</strong> <span class="token">' . e($data['token']) . '</span></div>
            <div>Ce ticket est personnel. Presentez-le a l entree de l evenement.</div>
        </div>
    </div>
</body>
</html>';
}

function buildTicketQr(string $qrData, int $registrationId): string
{
    $qrTempFile = sys_get_temp_dir() . '/eventhub_qr_' . $registrationId . '_' . time() . '.png';
    $qrLibPath = __DIR__ . '/../lib/phpqrcode/qrlib.php';

    if (file_exists($qrLibPath)) {
        require_once $qrLibPath;

        if (class_exists('QRcode')) {
            QRcode::png($qrData, $qrTempFile, 1, 4, 2);

            if (file_exists($qrTempFile)) {
                $src = fileToBase64Image($qrTempFile, 'image/png');
                @unlink($qrTempFile);
                return $src;
            }
        }
    }

    return 'https://quickchart.io/qr?text=' . urlencode($qrData) . '&size=180';
}

function ticketCategoryColors(string $category): array
{
    $colors = [
        'tech' => ['primary' => '#2563EB', 'light' => '#DBEAFE'],
        'design' => ['primary' => '#7C3AED', 'light' => '#EDE9FE'],
        'business' => ['primary' => '#EA580C', 'light' => '#FEF3C7'],
        'science' => ['primary' => '#16A34A', 'light' => '#DCFCE7'],
    ];

    return $colors[$category] ?? ['primary' => '#0F1F3D', 'light' => '#F8FAFC'];
}

function fileToBase64Image(string $path, string $mime): string
{
    if (!file_exists($path)) {
        return '';
    }

    return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (php_sapi_name() !== 'cli') {
    $pdo = getDB();

    if (isset($_GET['registration_id'], $_GET['token'])) {
        generateTicketPDF($pdo, (int) $_GET['registration_id'], trim($_GET['token']), 'D');
        exit;
    }

    if (isset($_GET['token'])) {
        $token = trim($_GET['token']);
        $stmt = $pdo->prepare('SELECT id FROM registrations WHERE token = :token LIMIT 1');
        $stmt->execute([':token' => $token]);
        $registrationId = $stmt->fetchColumn();

        if (!$registrationId) {
            http_response_code(404);
            die('Inscription introuvable ou token invalide.');
        }

        generateTicketPDF($pdo, (int) $registrationId, $token, 'D');
        exit;
    }

    http_response_code(400);
    echo 'Parametres manquants. Utilisez ?registration_id=ID&token=TOKEN ou ?token=TOKEN.';
}
