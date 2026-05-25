<?php
// api/api.php — JSON API consumed by dashboard.js
session_start();
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/wazuh_api.php';
require_once '../includes/slack.php';

header('Content-Type: application/json');

// Auth check
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$settings = loadSettings();

function respond(array $data): void {
    echo json_encode($data);
    exit();
}

function error(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit();
}

// ── Route ─────────────────────────────────────────────────────
switch ($action) {

    // Dashboard stats summary
    case 'stats':
        $wazuh  = new WazuhAPI($settings);
        $agents = $wazuh->getAgents() ?? [];
        $online = count(array_filter($agents, fn($a) => $a['status'] === 'active'));

        // Pull alert stats from local DB (populated by cron)
        try {
            $db = getDB();
            $totalAlerts  = $db->query("SELECT COUNT(*) FROM brute_force_alerts WHERE created_at >= NOW() - INTERVAL 24 HOUR")->fetchColumn();
            $uniqueIPs    = $db->query("SELECT COUNT(DISTINCT src_ip) FROM brute_force_alerts WHERE created_at >= NOW() - INTERVAL 24 HOUR")->fetchColumn();
            $blockedCount = $db->query("SELECT COUNT(*) FROM blocked_ips WHERE is_active = 1")->fetchColumn();
        } catch (Exception $e) {
            $totalAlerts = $uniqueIPs = $blockedCount = 0;
        }

        respond([
            'total_alerts'  => (int)$totalAlerts,
            'unique_ips'    => (int)$uniqueIPs,
            'agents_online' => $online,
            'blocked_ips'   => (int)$blockedCount,
        ]);

    // Recent alerts from local DB
    case 'alerts':
        $hours = (int)($_GET['hours'] ?? 24);
        $hours = min($hours, 168); // cap at 7 days
        try {
            $db   = getDB();
            $stmt = $db->prepare("
                SELECT id, agent_name, src_ip, rule_id, rule_level, description, timestamp, created_at
                FROM brute_force_alerts
                WHERE created_at >= NOW() - INTERVAL ? HOUR
                ORDER BY created_at DESC
                LIMIT 200
            ");
            $stmt->execute([$hours]);
            $alerts = $stmt->fetchAll();
        } catch (Exception $e) {
            $alerts = [];
        }
        respond(['alerts' => $alerts, 'count' => count($alerts)]);

    // Timeline chart data
    case 'timeline':
        try {
            $db   = getDB();
            $rows = $db->query("
                SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hour_bucket,
                       COUNT(*) AS cnt
                FROM brute_force_alerts
                WHERE created_at >= NOW() - INTERVAL 24 HOUR
                GROUP BY hour_bucket
                ORDER BY hour_bucket
            ")->fetchAll();
        } catch (Exception $e) {
            $rows = [];
        }
        respond(['timeline' => $rows]);

    // Attack type breakdown
    case 'attack_types':
        try {
            $db   = getDB();
            $rows = $db->query("
                SELECT attack_type, COUNT(*) AS cnt
                FROM brute_force_alerts
                WHERE created_at >= NOW() - INTERVAL 24 HOUR
                GROUP BY attack_type
                ORDER BY cnt DESC
            ")->fetchAll();
        } catch (Exception $e) {
            $rows = [];
        }
        respond(['types' => $rows]);

    // Agents list
    case 'agents':
        $wazuh  = new WazuhAPI($settings);
        $agents = $wazuh->getAgents();
        respond(['agents' => $agents ?? []]);

    // Blocked IPs
    case 'blocked_ips':
        try {
            $db   = getDB();
            $rows = $db->query("
                SELECT ip_address, blocked_at, reason, agent_name
                FROM blocked_ips
                WHERE is_active = 1
                ORDER BY blocked_at DESC
                LIMIT 100
            ")->fetchAll();
        } catch (Exception $e) {
            $rows = [];
        }
        respond(['blocked' => $rows]);

    // Block an IP manually
    case 'block_ip':
        $ip      = filter_var($_POST['ip'] ?? '', FILTER_VALIDATE_IP);
        $agentId = $_POST['agent_id'] ?? '000';
        if (!$ip) error('Invalid IP address');

        $wazuh   = new WazuhAPI($settings);
        $success = $wazuh->blockIP($ip, $agentId);

        if ($success) {
            try {
                $db = getDB();
                $db->prepare("
                    INSERT INTO blocked_ips (ip_address, reason, agent_name, blocked_at, is_active)
                    VALUES (?, 'Manual block via dashboard', ?, NOW(), 1)
                    ON DUPLICATE KEY UPDATE is_active = 1, blocked_at = NOW()
                ")->execute([$ip, $agentId]);
            } catch (Exception $e) { /* silent */ }
        }
        respond(['success' => $success, 'ip' => $ip]);

    // Unblock IP
    case 'unblock_ip':
        $ip = filter_var($_POST['ip'] ?? '', FILTER_VALIDATE_IP);
        if (!$ip) error('Invalid IP address');
        try {
            $db = getDB();
            $db->prepare("UPDATE blocked_ips SET is_active = 0 WHERE ip_address = ?")->execute([$ip]);
        } catch (Exception $e) { error('DB error'); }
        respond(['success' => true, 'ip' => $ip]);

    // Send Slack test
    case 'slack_test':
        $slack   = new SlackNotifier($settings);
        $success = $slack->sendTest();
        respond(['success' => $success]);

    // Send specific alert to Slack
    case 'slack_send':
        $alertId = (int)($_POST['alert_id'] ?? 0);
        try {
            $db    = getDB();
            $alert = $db->prepare("SELECT * FROM brute_force_alerts WHERE id = ?")->execute([$alertId])->fetch();
        } catch (Exception $e) {
            $alert = null;
        }
        if (!$alert) error('Alert not found', 404);
        $slack   = new SlackNotifier($settings);
        $success = $slack->sendBruteForceAlert($alert);
        respond(['success' => $success]);

    // Save settings
    case 'save_settings':
        $allowed = ['wazuh_ip','wazuh_port','wazuh_user','wazuh_pass',
                    'slack_webhook','slack_channel','slack_level',
                    'block_threshold','block_duration','auto_block'];
        try {
            $db = getDB();
            foreach ($_POST as $key => $value) {
                if (!in_array($key, $allowed)) continue;
                $db->prepare("
                    INSERT INTO dashboard_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ")->execute([$key, $value]);
            }
        } catch (Exception $e) {
            error('Failed to save settings: ' . $e->getMessage());
        }
        respond(['success' => true]);

    // Test Wazuh connection
    case 'test_wazuh':
        $wazuh = new WazuhAPI($settings);
        $ok    = $wazuh->testConnection();
        $info  = $ok ? $wazuh->getManagerInfo() : null;
        respond(['connected' => $ok, 'info' => $info]);

    // Get Slack notification log
    case 'slack_log':
        try {
            $db   = getDB();
            $rows = $db->query("
                SELECT payload, response, success, created_at
                FROM slack_log
                ORDER BY created_at DESC
                LIMIT 20
            ")->fetchAll();
        } catch (Exception $e) {
            $rows = [];
        }
        respond(['log' => $rows]);

    default:
        error('Unknown action', 404);
}
