CREATE DATABASE IF NOT EXISTS simple_analytics
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE simple_analytics;

CREATE TABLE IF NOT EXISTS clients (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    domain VARCHAR(255) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    token VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    createdAt DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updatedAt DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uq_clients_token (token),
    UNIQUE KEY uq_clients_domain (domain)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    eventType VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    visitorUuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    pageUrl TEXT NOT NULL,
    pagePath VARCHAR(2048) NOT NULL,
    referrer TEXT NULL,
    receivedAt DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_events_client_received (client_id, receivedAt),
    KEY idx_events_client_visitor_received (client_id, visitorUuid, receivedAt),
    CONSTRAINT fk_events_client
        FOREIGN KEY (client_id) REFERENCES clients (id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,
    CONSTRAINT chk_events_type CHECK (eventType = 'page_view')
) ENGINE=InnoDB;
