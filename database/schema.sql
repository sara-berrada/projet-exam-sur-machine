-- ╔══════════════════════════════════════════════════════════════╗
-- ║  EventHub Pro — database/schema.sql                         ║
-- ║  Schéma de la base de données                               ║
-- ║  ENSA Marrakech — Examen PHP Avancé                         ║
-- ╚══════════════════════════════════════════════════════════════╝
--
-- PARTIE 1.1 — Schéma & migration
-- Objectifs réalisés :
--   ✅ Table registrations
--   ✅ Contraintes d'intégrité référentielle
--   ✅ Index sur event_date + category
--   ✅ Colonne alert_sent dans events
--   ✅ Données de test : catégories, utilisateurs, événements, inscriptions

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ── Base de données ────────────────────────────────────────────────────────
CREATE DATABASE IF NOT EXISTS eventhub_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE eventhub_db;

-- ══════════════════════════════════════════════════════════════════════════
-- SUPPRESSION DES TABLES
-- ══════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS mail_logs;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : users
-- ══════════════════════════════════════════════════════════════════════════
CREATE TABLE users (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(150)  NOT NULL,
    email        VARCHAR(255)  NOT NULL UNIQUE,
    password     VARCHAR(255)  NOT NULL,
    role         ENUM('organizer', 'participant') NOT NULL DEFAULT 'participant',
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : categories
-- ══════════════════════════════════════════════════════════════════════════
CREATE TABLE categories (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug            VARCHAR(50)   NOT NULL UNIQUE,
    label           VARCHAR(100)  NOT NULL,
    color_primary   VARCHAR(7)    NOT NULL DEFAULT '#2563EB',
    color_light     VARCHAR(7)    NOT NULL DEFAULT '#DBEAFE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : events
-- ══════════════════════════════════════════════════════════════════════════
CREATE TABLE events (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title            VARCHAR(255)  NOT NULL,
    description      TEXT          NOT NULL,
    event_date       DATETIME      NOT NULL,
    location         VARCHAR(255)  NOT NULL,
    capacity         SMALLINT UNSIGNED NOT NULL CHECK (capacity > 0),
    category         VARCHAR(50)   NOT NULL,
    organizer_email  VARCHAR(255)  NOT NULL,
    organizer_id     INT UNSIGNED  NULL,

    -- Colonne demandée pour éviter d'envoyer plusieurs fois une alerte email.
    alert_sent       TINYINT(1) NOT NULL DEFAULT 0,

    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Un événement appartient à un organisateur.
    CONSTRAINT fk_events_organizer
        FOREIGN KEY (organizer_id)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    -- Le champ events.category contient le slug de la catégorie : tech, design...
    CONSTRAINT fk_events_category
        FOREIGN KEY (category)
        REFERENCES categories(slug)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- Index demandé par le professeur.
    -- Il optimise les recherches filtrées par date et catégorie dans api/events.php.
    INDEX idx_events_date_category (event_date, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : registrations
-- ══════════════════════════════════════════════════════════════════════════
CREATE TABLE registrations (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id        INT UNSIGNED NOT NULL,
    name            VARCHAR(150) NOT NULL,
    email           VARCHAR(255) NOT NULL,
    token           VARCHAR(64)  NOT NULL UNIQUE,
    registered_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Si un événement est supprimé, ses inscriptions sont supprimées aussi.
    CONSTRAINT fk_registrations_event
        FOREIGN KEY (event_id)
        REFERENCES events(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    -- Empêche le même email de s'inscrire deux fois au même événement.
    CONSTRAINT unique_registration_event_email
        UNIQUE (event_id, email),

    -- Index utile pour chercher rapidement les inscriptions d'un événement.
    INDEX idx_registrations_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : mail_logs
-- ══════════════════════════════════════════════════════════════════════════
CREATE TABLE mail_logs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type          ENUM('confirmation', 'capacity_alert', 'ticket', 'other') NOT NULL,
    recipient     VARCHAR(255) NOT NULL,
    event_id      INT UNSIGNED NULL,
    error_message TEXT         NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Un log email peut être lié à un événement.
    CONSTRAINT fk_mail_logs_event
        FOREIGN KEY (event_id)
        REFERENCES events(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    INDEX idx_mail_logs_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST : categories
-- ══════════════════════════════════════════════════════════════════════════
INSERT INTO categories (slug, label, color_primary, color_light) VALUES
    ('tech',     'Tech',     '#2563EB', '#DBEAFE'),
    ('design',   'Design',   '#7C3AED', '#EDE9FE'),
    ('business', 'Business', '#EA580C', '#FEF3C7'),
    ('science',  'Science',  '#16A34A', '#DCFCE7');

-- ══════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST : users
-- Mot de passe : "password123" hashé avec bcrypt
-- ══════════════════════════════════════════════════════════════════════════
INSERT INTO users (name, email, password, role) VALUES
    (
        'Organisateur ENSA',
        'orga@ensa.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'organizer'
    ),
    (
        'Yassine El Fassi',
        'yassine@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    ),
    (
        'Salma Benali',
        'salma@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    ),
    (
        'Mehdi Khalil',
        'mehdi@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    ),
    (
        'Zineb Moussaoui',
        'zineb@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    );

-- ══════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST : events
-- Au moins 3 événements demandés
-- ══════════════════════════════════════════════════════════════════════════
INSERT INTO events (
    title,
    description,
    event_date,
    location,
    capacity,
    category,
    organizer_email,
    organizer_id,
    alert_sent
) VALUES
    (
        'DevFest Marrakech 2025',
        'La grande conférence tech de Marrakech. Talks, ateliers pratiques et networking avec les professionnels du secteur.',
        '2025-09-20 09:00:00',
        'ENSA Marrakech — Grand Amphi',
        200,
        'tech',
        'orga@ensa.ma',
        1,
        0
    ),
    (
        'UX Design Workshop',
        'Atelier intensif de design UX : prototypage Figma, tests utilisateurs, design systems. Places très limitées.',
        '2025-07-28 14:00:00',
        'École Nationale des Arts, Marrakech',
        30,
        'design',
        'orga@ensa.ma',
        1,
        0
    ),
    (
        'PHP & MVC Day',
        'Journée dédiée à PHP 8.x, architecture MVC native, bonnes pratiques PDO et sécurité des applications web.',
        '2025-11-08 09:30:00',
        'ENSA Marrakech — Salle TP Informatique',
        5,
        'tech',
        'orga@ensa.ma',
        1,
        0
    );

-- ══════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST : registrations
-- Au moins 5 inscrits demandés
-- ══════════════════════════════════════════════════════════════════════════
INSERT INTO registrations (event_id, name, email, token) VALUES
    (
        1,
        'Yassine El Fassi',
        'yassine@example.ma',
        'token_yassine_devfest_001'
    ),
    (
        1,
        'Salma Benali',
        'salma@example.ma',
        'token_salma_devfest_002'
    ),
    (
        2,
        'Mehdi Khalil',
        'mehdi@example.ma',
        'token_mehdi_ux_003'
    ),
    (
        3,
        'Zineb Moussaoui',
        'zineb@example.ma',
        'token_zineb_php_004'
    ),
    (
        3,
        'Yassine El Fassi',
        'yassine@example.ma',
        'token_yassine_php_005'
    );

-- ══════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST : mail_logs
-- Facultatif mais utile pour tester la partie email
-- ══════════════════════════════════════════════════════════════════════════
INSERT INTO mail_logs (type, recipient, event_id, error_message) VALUES
    ('confirmation', 'yassine@example.ma', 1, NULL),
    ('confirmation', 'salma@example.ma', 1, NULL),
    ('confirmation', 'mehdi@example.ma', 2, NULL);

SET FOREIGN_KEY_CHECKS = 1;