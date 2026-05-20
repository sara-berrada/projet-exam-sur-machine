<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/AlertMailer.php                        ║
 * ║  Email d'alerte organisateur (seuil 80%)                    ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * PARTIE 2.2 — Email organisateur avec rapport en pièce jointe
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';

/*
    Le rapport PDF est prévu en Partie 3.2.
    On charge report.php seulement s'il existe pour ne pas casser la Partie 2.1.
*/
$reportPath = __DIR__ . '/../pdf/report.php';
if (file_exists($reportPath)) {
    require_once $reportPath;
}

class AlertMailer
{
    /**
     * Envoie l'email d'alerte de capacité à l'organisateur.
     *
     * @param PDO   $pdo
     * @param array $event Données complètes de l'événement
     * @return bool
     */
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        $eventId = (int)($event['id'] ?? 0);
        $organizerEmail = trim($event['organizer_email'] ?? '');

        if ($eventId <= 0 || !filter_var($organizerEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        /*
            QUESTION DE CONCEPTION :
            Pour éviter d'envoyer plusieurs fois l'alerte 80% pour le même événement,
            j'utilise la colonne events.alert_sent.

            Stratégie :
            - alert_sent vaut 0 par défaut.
            - On fait un UPDATE atomique :
              UPDATE events SET alert_sent = 1 WHERE id = ? AND alert_sent = 0
            - Si rowCount() = 0, cela veut dire que l'alerte a déjà été envoyée.
            - Si l'envoi échoue, on remet alert_sent à 0 pour permettre un nouvel essai.

            Cette méthode évite les doublons même si plusieurs inscriptions arrivent rapidement.
        */
        $lockStmt = $pdo->prepare(
            'UPDATE events
             SET alert_sent = 1
             WHERE id = :id AND alert_sent = 0'
        );

        $lockStmt->execute([
            ':id' => $eventId
        ]);

        if ($lockStmt->rowCount() === 0) {
            return false;
        }

        $tempPdf = sys_get_temp_dir() . '/report_event_' . $eventId . '_' . time() . '.pdf';

        try {
            /*
                Partie 3.2 :
                Si generateReportPDF() existe, on l'utilise pour générer le vrai rapport.
                Sinon, on crée un rapport PDF minimal temporaire pour ne pas bloquer 2.2.
            */
            if (function_exists('generateReportPDF')) {
                generateReportPDF($pdo, $eventId, 'F', $tempPdf);
            } else {
                self::generateMinimalPdf($event, $tempPdf);
            }

            $registered = (int)($event['registered_count'] ?? 0);
            $capacity   = (int)($event['capacity'] ?? 1);
            $fillPct    = $capacity > 0 ? round(($registered / $capacity) * 100) : 0;

            $dashboardLink = defined('APP_URL')
                ? rtrim(APP_URL, '/') . '/index.php'
                : 'http://localhost/eventhub_mvp/index.php';

            $html = self::buildAlertHtml($event, $registered, $capacity, $fillPct, $dashboardLink);

            $mail = createMailer();

            $alertRecipient = (
                defined('MAIL_TO') &&
                filter_var(MAIL_TO, FILTER_VALIDATE_EMAIL)
            )
                ? MAIL_TO
                : $organizerEmail;

            $mail->addAddress($alertRecipient, defined('MAIL_TO_NAME') ? MAIL_TO_NAME : '');

            /*
                En test, les evenements de demo peuvent avoir un email organisateur
                fictif comme orga@ensa.ma. On garde l'envoi a l'organisateur, et on
                ajoute l'autre adresse en copie cachee si elle est differente.
            */
            if (
                filter_var($organizerEmail, FILTER_VALIDATE_EMAIL) &&
                strtolower($organizerEmail) !== strtolower($alertRecipient)
            ) {
                $mail->addBCC($organizerEmail);
            }
            $mail->Subject = '⚠️ Alerte capacité 80% — ' . $event['title'];

            $mail->msgHTML($html);

            $mail->AltBody =
                "Bonjour,\n\n" .
                "Votre événement \"" . $event['title'] . "\" a atteint " . $fillPct . "% de sa capacité.\n\n" .
                "Inscrits : " . $registered . " / " . $capacity . "\n" .
                "Dashboard : " . $dashboardLink . "\n\n" .
                "Le rapport PDF est joint à cet email.\n\n" .
                "EventHub Pro";

            if (file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'rapport_event_' . $eventId . '.pdf');
            }

            $mail->send();

            @unlink($tempPdf);

            return true;

        } catch (\PHPMailer\PHPMailer\Exception $e) {
            self::resetAlertFlag($pdo, $eventId);
            logMailError($pdo, 'capacity_alert', $organizerEmail, $e->getMessage(), $eventId);
            @unlink($tempPdf);
            return false;

        } catch (Exception $e) {
            self::resetAlertFlag($pdo, $eventId);
            logMailError($pdo, 'capacity_alert', $organizerEmail, $e->getMessage(), $eventId);
            @unlink($tempPdf);
            return false;
        }
    }

    private static function resetAlertFlag(PDO $pdo, int $eventId): void
    {
        try {
            $stmt = $pdo->prepare(
                'UPDATE events SET alert_sent = 0 WHERE id = :id'
            );

            $stmt->execute([
                ':id' => $eventId
            ]);
        } catch (Exception $e) {
            error_log('[EventHub] resetAlertFlag failed: ' . $e->getMessage());
        }
    }

    private static function buildAlertHtml(
        array $event,
        int $registered,
        int $capacity,
        int $fillPct,
        string $dashboardLink
    ): string {
        $templatePath = __DIR__ . '/templates/alert.html';

        if (file_exists($templatePath)) {
            $html = file_get_contents($templatePath);
        } else {
            $html = '
                <html>
                <body style="font-family: Arial, sans-serif; background:#f8fafc; padding:24px;">
                    <div style="max-width:600px; margin:auto; background:white; padding:24px; border-radius:12px;">
                        <h2 style="color:#0f1f3d;">⚠️ Alerte capacité EventHub Pro</h2>
                        <p>Bonjour,</p>
                        <p>
                            Votre événement <strong>{{EVENT_TITLE}}</strong>
                            a atteint <strong>{{FILL_PCT}}%</strong> de sa capacité.
                        </p>
                        <p><strong>Inscrits :</strong> {{REGISTERED}} / {{CAPACITY}}</p>
                        <p>
                            <a href="{{DASHBOARD_LINK}}" style="display:inline-block; padding:12px 20px; background:#2563eb; color:white; text-decoration:none; border-radius:8px;">
                                Ouvrir le dashboard
                            </a>
                        </p>
                        <p>Le rapport PDF de l’événement est joint à cet email.</p>
                        <hr>
                        <p style="font-size:12px; color:#64748b;">EventHub Pro — ENSA Marrakech</p>
                    </div>
                </body>
                </html>
            ';
        }

        $replacements = [
            '{{ORGANIZER_NAME}}' => 'Organisateur',
            '{{EVENT_TITLE}}'    => htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
            '{{FILL_PCT}}'       => $fillPct,
            '{{REGISTERED}}'     => $registered,
            '{{CAPACITY}}'       => $capacity,
            '{{DASHBOARD_LINK}}' => htmlspecialchars($dashboardLink, ENT_QUOTES, 'UTF-8')
        ];

        return str_replace(
            array_keys($replacements),
            array_values($replacements),
            $html
        );
    }

    /*
        PDF minimal temporaire.
        La vraie génération détaillée sera remplacée par generateReportPDF()
        dans la Partie 3.2.
    */
    private static function generateMinimalPdf(array $event, string $outputPath): void
    {
        $title = str_replace(['(', ')', '\\'], '', $event['title'] ?? 'Rapport événement');

        $content = "%PDF-1.4
1 0 obj
<< /Type /Catalog /Pages 2 0 R >>
endobj
2 0 obj
<< /Type /Pages /Kids [3 0 R] /Count 1 >>
endobj
3 0 obj
<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>
endobj
4 0 obj
<< /Length 180 >>
stream
BT
/F1 18 Tf
50 760 Td
(Rapport EventHub Pro) Tj
0 -40 Td
/F1 12 Tf
(Evenement : $title) Tj
0 -25 Td
(Alerte : capacite atteinte ou depassee a 80 pourcent.) Tj
0 -25 Td
(Ce PDF minimal sera remplace par le rapport dynamique de la Partie 3.2.) Tj
ET
endstream
endobj
5 0 obj
<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>
endobj
xref
0 6
0000000000 65535 f 
0000000009 00000 n 
0000000058 00000 n 
0000000115 00000 n 
0000000250 00000 n 
0000000480 00000 n 
trailer
<< /Size 6 /Root 1 0 R >>
startxref
550
%%EOF";

        file_put_contents($outputPath, $content);
    }
}
