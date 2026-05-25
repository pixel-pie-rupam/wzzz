-- ============================================================
-- Wazuh Brute Force Detection Dashboard — Database Schema
-- Run: mysql -u root -p < schema.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS wazuh_dashboard CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE wazuh_dashboard;

-- Dashboard users (for login)
CREATE TABLE IF NOT EXISTS dashboard_users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    email         VARCHAR(100),
    is_active     TINYINT(1) DEFAULT 1,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_login    DATETIME
) ENGINE=InnoDB;

-- Default admin user (password: Admin@2024!)
INSERT IGNORE INTO dashboard_users (username, password_hash, email)
VALUES ('admin', '$2y$12$YXbQNUTRiXf3v5tGqFm9aOE5CqrJvJPrgRMfHCizpG9sIqjUhPgWG', 'admin@example.com');

-- Brute force alerts (populated by cron + Wazuh webhook)
CREATE TABLE IF NOT EXISTS brute_force_alerts (
    id          BIGINT AUTO_INCREMENT PRIMARY KEY,
    agent_id    VARCHAR(10),
    agent_name  VARCHAR(100),
    src_ip      VARCHAR(45),
    rule_id     VARCHAR(20),
    rule_level  TINYINT,
    description TEXT,
    attack_type VARCHAR(50) DEFAULT 'SSH Brute Force',
    raw_log     MEDIUMTEXT,
    timestamp   DATETIME,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_src_ip    (src_ip),
    INDEX idx_created   (created_at),
    INDEX idx_rule_level(rule_level)
) ENGINE=InnoDB;

-- Blocked IPs tracker
CREATE TABLE IF NOT EXISTS blocked_ips (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    ip_address  VARCHAR(45) UNIQUE NOT NULL,
    reason      VARCHAR(255),
    agent_name  VARCHAR(100),
    blocked_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    unblocked_at DATETIME,
    is_active   TINYINT(1) DEFAULT 1,
    INDEX idx_ip     (ip_address),
    INDEX idx_active (is_active)
) ENGINE=InnoDB;

-- Dashboard settings key-value store
CREATE TABLE IF NOT EXISTS dashboard_settings (
    setting_key   VARCHAR(100) PRIMARY KEY,
    setting_value TEXT,
    updated_at    DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Default settings
INSERT IGNORE INTO dashboard_settings (setting_key, setting_value) VALUES
('wazuh_ip',        '127.0.0.1'),
('wazuh_port',      '55000'),
('wazuh_user',      'wazuh'),
('slack_channel',   '#security-alerts'),
('slack_level',     '10'),
('block_threshold', '5'),
('block_duration',  '60'),
('auto_block',      '1');

-- Slack notification log
CREATE TABLE IF NOT EXISTS slack_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    payload    TEXT,
    response   VARCHAR(255),
    success    TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at)
) ENGINE=InnoDB;
