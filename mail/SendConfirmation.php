<?php
/**
 * EventHub Pro — mail/SendConfirmation.php
 * Partie 2.1 — Email de confirmation d'inscription
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';

class SendConfirmation
{
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token): bool
    {
        try {
            if (
                empty($event['id']) ||
                empty($event['title']) ||
                empty($event['event_date']) ||
                empty($event['location']) ||
                empty($name) ||
                empty($email) ||
                empty($token)
            ) {
                throw new Exception("Données insuffisantes pour envoyer l'email de confirmation.");
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Adresse email invalide.");
            }

            $baseUrl = defined('APP_URL')
                ? rtrim(APP_URL, '/')
                : 'http://localhost/eventhub_mvp';

            $unsubscribeLink = $baseUrl . '/events/unsubscribe.php?token=' . urlencode($token);
            $ticketLink      = $baseUrl . '/pdf/ticket.php?token=' . urlencode($token);

            $formattedDate = date('d/m/Y à H:i', strtotime($event['event_date']));

            // Charger le template HTML
            $templatePath = __DIR__ . '/templates/confirmation.html';
            $html = '';

            if (file_exists($templatePath)) {
                $html = file_get_contents($templatePath);
            }

            // Sécurité : si le template est vide ou introuvable, on utilise un HTML simple.
            if ($html === false || trim($html) === '') {
                $html = '
                    <html>
                    <body style="font-family: Arial, sans-serif;">
                        <h2>Confirmation d\'inscription — EventHub Pro</h2>
                        <p>Bonjour {{PARTICIPANT_NAME}},</p>
                        <p>Votre inscription à l\'événement <strong>{{EVENT_TITLE}}</strong> est confirmée.</p>
                        <p><strong>Date :</strong> {{EVENT_DATE}}</p>
                        <p><strong>Lieu :</strong> {{EVENT_LOCATION}}</p>
                        <p>
                            <a href="{{TICKET_LINK}}">Télécharger mon ticket PDF</a>
                        </p>
                        <p>
                            <a href="{{UNSUBSCRIBE_LINK}}">Se désinscrire</a>
                        </p>
                        <p>© {{YEAR}} EventHub Pro — ENSA Marrakech</p>
                    </body>
                    </html>
                ';
            }

            // Remplacement dynamique des placeholders
            $replacements = [
                '{{PARTICIPANT_NAME}}' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
                '{{EVENT_TITLE}}'      => htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
                '{{EVENT_DATE}}'       => htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8'),
                '{{EVENT_LOCATION}}'   => htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8'),
                '{{UNSUBSCRIBE_LINK}}' => htmlspecialchars($unsubscribeLink, ENT_QUOTES, 'UTF-8'),
                '{{TICKET_LINK}}'      => htmlspecialchars($ticketLink, ENT_QUOTES, 'UTF-8'),
                '{{YEAR}}'             => date('Y')
            ];

            $html = str_replace(
                array_keys($replacements),
                array_values($replacements),
                $html
            );

            // Version texte brut
            $textBody =
                "Bonjour $name,\n\n" .
                "Votre inscription à l'événement \"" . $event['title'] . "\" est confirmée.\n\n" .
                "Date : $formattedDate\n" .
                "Lieu : " . $event['location'] . "\n\n" .
                "Ticket PDF : $ticketLink\n" .
                "Désinscription : $unsubscribeLink\n\n" .
                "EventHub Pro — ENSA Marrakech";

            $mail = createMailer();

            // Destinataire principal : l'inscrit
            $mail->addAddress($email, $name);

            // Copie cachée optionnelle, si tu as défini MAIL_TO dans mailer.php
            if (
                defined('MAIL_TO') &&
                filter_var(MAIL_TO, FILTER_VALIDATE_EMAIL)
            ) {
                $mail->addBCC(MAIL_TO, defined('MAIL_TO_NAME') ? MAIL_TO_NAME : '');
            }

            $mail->Subject = 'Confirmation d\'inscription — ' . $event['title'];

            /*
                IMPORTANT :
                msgHTML() est plus fiable que seulement $mail->Body = $html.
                Il force PHPMailer à construire correctement le corps HTML.
            */
            $mail->msgHTML($html);
            $mail->AltBody = $textBody;

            $mail->send();

            return true;

        } catch (\PHPMailer\PHPMailer\Exception $e) {
            self::logMailError($pdo, 'confirmation', $email, $event['id'] ?? null, $e->getMessage());
            return false;

        } catch (Exception $e) {
            self::logMailError($pdo, 'confirmation', $email, $event['id'] ?? null, $e->getMessage());
            return false;
        }
    }

    private static function logMailError(
        PDO $pdo,
        string $type,
        string $recipient,
        ?int $eventId,
        string $errorMessage
    ): void {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
                 VALUES (:type, :recipient, :event_id, :error_message, NOW())'
            );

            $stmt->execute([
                ':type'          => $type,
                ':recipient'     => $recipient,
                ':event_id'      => $eventId,
                ':error_message' => $errorMessage
            ]);

        } catch (Exception $e) {
            error_log('[EventHub] Erreur logMailError : ' . $e->getMessage());
        }
    }
}