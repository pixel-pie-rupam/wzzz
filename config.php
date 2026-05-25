<?php
// includes/config.php
define('DB_HOST', 'localhost');
define('DB_NAME', 'wazuh_dashboard');
define('DB_USER', 'wazuh_user');
define('DB_PASS', 'WazuhDB@2024!');

// Wazuh API defaults (override in Settings page)
define('WAZUH_API_HOST', getenv('WAZUH_IP') ?: '127.0.0.1');
define('WAZUH_API_PORT', getenv('WAZUH_PORT') ?: '55000');
define('WAZUH_API_USER', getenv('WAZUH_USER') ?: 'wazuh');
define('WAZUH_API_PASS', getenv('WAZUH_PASS') ?: 'wazuh');

// Slack Webhook (set via Settings page or env)
define('SLACK_WEBHOOK_URL', getenv('SLACK_WEBHOOK') ?: '');
define('SLACK_CHANNEL',     getenv('SLACK_CHANNEL') ?: '#security-alerts');

// Dashboard refresh interval (seconds)
define('REFRESH_INTERVAL', 30);

// Auto-block threshold
define('BLOCK_THRESHOLD', 5);

// PDO connection
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }
    return $pdo;
}

// Load settings from DB into constants
function loadSettings(): array {
    try {
        $db = getDB();
        $rows = $db->query("SELECT setting_key, setting_value FROM dashboard_settings")->fetchAll();
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    } catch (Exception $e) {
        return [];
    }
}
