<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — config/db.php                               ║
 * ║  Connexion à la base de données via PDO                     ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * Configuration adaptée à XAMPP avec MySQL sur le port 3307.
 */

// ── Configuration ─────────────────────────────────────────────────────────
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3307');
define('DB_NAME', 'eventhub_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Retourne une instance PDO configurée et prête à l'emploi.
 *
 * @return PDO
 * @throws PDOException si la connexion échoue
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('[EventHub] DB Connection failed: ' . $e->getMessage());

            http_response_code(500);

            die(json_encode([
                'success' => false,
                'error'   => 'Erreur de connexion à la base de données.'
            ]));
        }
    }

    return $pdo;
}