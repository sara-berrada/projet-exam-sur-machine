<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — config/mailer.php                           ║
 * ║  Configuration PHPMailer                                    ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * PARTIE 2 — Configuration PHPMailer
 */

// ── Paramètres SMTP ───────────────────────────────────────────────────────
// Exemple Gmail :
// SMTP_HOST = smtp.gmail.com
// SMTP_PORT = 587
// SMTP_ENCRYPTION = tls
//
// Attention : pour Gmail, utilisez un mot de passe d'application,
// pas le mot de passe normal du compte.

define('SMTP_HOST',       'smtp.gmail.com');
define('SMTP_PORT',       587);
define('SMTP_USER',       'saraberradamnimene@gmail.com');
define('SMTP_PASS',       'sfatzoamxkuxzina');
define('SMTP_FROM_NAME',  'EventHub Pro — ENSA Marrakech');
define('SMTP_ENCRYPTION', 'tls');

// URL de base du projet utilisée dans les liens email.
// Adapte le nom du dossier selon ton projet dans htdocs.
define('APP_URL', 'http://localhost/eventhub_mvp');

// ── Adresse destinataire fixe (pour les tests) ────────────────────────────
define('MAIL_TO',      'sara.mnimene@gmail.com');
define('MAIL_TO_NAME', 'EventHub Recrutement');

// ── Chargement PHPMailer via Composer ─────────────────────────────────────
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Crée et retourne une instance PHPMailer préconfigurée.
 *
 * @return PHPMailer
 */
function createMailer(): PHPMailer
{
    $mail = new PHPMailer(true);

    // Configuration SMTP
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_ENCRYPTION;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';

    // Expéditeur
    $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);

    // Email HTML
    $mail->isHTML(true);

    return $mail;
}

/**
 * Enregistre une erreur d'email en base de données.
 *
 * @param PDO         $pdo
 * @param string      $type
 * @param string      $to
 * @param string      $error
 * @param int|null    $eventId
 */
function logMailError(PDO $pdo, string $type, string $to, string $error, ?int $eventId = null): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
             VALUES (:type, :to, :event_id, :error, NOW())'
        );

        $stmt->execute([
            ':type'     => $type,
            ':to'       => $to,
            ':event_id' => $eventId,
            ':error'    => $error,
        ]);

    } catch (PDOException $e) {
        error_log('[EventHub] logMailError DB failed: ' . $e->getMessage());
    }
}