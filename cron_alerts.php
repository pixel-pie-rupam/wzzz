#!/usr/bin/env php
<?php
/**
 * cron_alerts.php — Run every 1 minute via cron
 * Fetches brute-force alerts from Wazuh API → saves to DB → sends Slack if threshold hit
 *
 * Crontab entry:
 *   * * * * * /usr/bin/php /var/www/html/wazuh-dashboard/scripts/cron_alerts.php >> /var/log/wazuh-cron.log 2>&1
 */

require_once __DIR__ . '/../dashboard/includes/config.php';
require_once __DIR__ . '/../dashboard/includes/wazuh_api.php';
require_once __DIR__ . '/../dashboard/includes/slack.php';

echo "[" . date('Y-m-d H:i:s') . "] Starting alert sync...\n";

$settings = loadSettings();
$wazuh    = new WazuhAPI($settings);
$slack    = new SlackNotifier($settings);
$db       = getDB();

// Brute-force related rule IDs in Wazuh
// 5710, 5711, 5712 = SSH auth failures
// 5720 = SSH login attempts
// 5760, 5763 = SSH multiple auth failures  
// 40101-40112 = Active response
$BRUTE_FORCE_RULES = ['5710','5711','5712','5716','5720','5760','5763','5764'];
$SLACK_LEVEL       = (int)($settings['slack_level'] ?? 10);

// Authenticate with Wazuh
if (!$wazuh->testConnection()) {
    echo "[ERROR] Cannot connect to Wazuh API\n";
    exit(1);
}

// Fetch alerts from wazuh manager logs (last 2 minutes to avoid gaps)
$alerts = $wazuh->getAlerts(hours: 1, limit: 500) ?? [];
echo "[INFO] Fetched " . count($alerts) . " potential alerts\n";

$newAlerts    = 0;
$slackSent    = 0;
$autoBlocked  = [];

$autoBlockEnabled   = ($settings['auto_block'] ?? '1') === '1';
$blockThreshold     = (int)($settings['block_threshold'] ?? 5);

foreach ($alerts as $alert) {
    $ruleId    = $alert['rule']['id']          ?? '';
    $ruleLevel = (int)($alert['rule']['level'] ?? 0);
    $srcIp     = $alert['data']['srcip']       ?? $alert['data']['src_ip'] ?? '';
    $agentId   = $alert['agent']['id']         ?? '000';
    $agentName = $alert['agent']['name']       ?? 'manager';
    $desc      = $alert['rule']['description'] ?? '';
    $ts        = $alert['timestamp']           ?? date('Y-m-d\TH:i:s\Z');

    // Filter: only brute-force rules or high level auth failures
    $isBruteForce = in_array($ruleId, $BRUTE_FORCE_RULES)
                 || ($ruleLevel >= 6 && stripos($desc, 'authentication') !== false)
                 || ($ruleLevel >= 6 && stripos($desc, 'brute') !== false);

    if (!$isBruteForce || empty($srcIp)) continue;

    // Determine attack type
    $attackType = 'SSH Brute Force';
    if (stripos($desc, 'ftp') !== false)  $attackType = 'FTP Brute Force';
    if (stripos($desc, 'rdp') !== false)  $attackType = 'RDP Brute Force';
    if (stripos($desc, 'smtp') !== false) $attackType = 'SMTP Brute Force';
    if (stripos($desc, 'web') !== false)  $attackType = 'Web Brute Force';

    // Save to DB (ignore duplicates based on timing + IP + rule)
    try {
        $stmt = $db->prepare("
            INSERT IGNORE INTO brute_force_alerts
                (agent_id, agent_name, src_ip, rule_id, rule_level, description, attack_type, raw_log, timestamp)
            VALUES (?,?,?,?,?,?,?,?,?)
        ");
        $inserted = $stmt->execute([
            $agentId, $agentName, $srcIp, $ruleId, $ruleLevel,
            $desc, $attackType, json_encode($alert),
            date('Y-m-d H:i:s', strtotime($ts))
        ]);
        if ($stmt->rowCount() > 0) $newAlerts++;
    } catch (Exception $e) {
        echo "[WARN] DB insert failed: " . $e->getMessage() . "\n";
        continue;
    }

    // Send Slack if level meets threshold
    if ($ruleLevel >= $SLACK_LEVEL) {
        $slackAlert = [
            'srcip'       => $srcIp,
            'agent_name'  => $agentName,
            'rule_id'     => $ruleId,
            'level'       => $ruleLevel,
            'description' => $desc,
            'timestamp'   => $ts,
        ];
        if ($slack->sendBruteForceAlert($slackAlert)) {
            $slackSent++;
        }
    }

    // Auto-block: count recent attempts from this IP
    if ($autoBlockEnabled && !in_array($srcIp, $autoBlocked)) {
        $count = $db->prepare("
            SELECT COUNT(*) FROM brute_force_alerts
            WHERE src_ip = ? AND created_at >= NOW() - INTERVAL 10 MINUTE
        ");
        $count->execute([$srcIp]);
        $attempts = (int)$count->fetchColumn();

        if ($attempts >= $blockThreshold) {
            // Check not already blocked
            $already = $db->prepare("SELECT id FROM blocked_ips WHERE ip_address = ? AND is_active = 1");
            $already->execute([$srcIp]);
            if (!$already->fetch()) {
                $blocked = $wazuh->blockIP($srcIp, $agentId);
                if ($blocked) {
                    $db->prepare("
                        INSERT INTO blocked_ips (ip_address, reason, agent_name, blocked_at, is_active)
                        VALUES (?,?,?,NOW(),1)
                        ON DUPLICATE KEY UPDATE is_active=1, blocked_at=NOW()
                    ")->execute([$srcIp, "Auto-blocked after {$attempts} attempts in 10min", $agentName]);

                    $autoBlocked[] = $srcIp;
                    echo "[BLOCK] Auto-blocked {$srcIp} ({$attempts} attempts)\n";

                    // Notify Slack about block
                    $slack->sendBruteForceAlert([
                        'srcip'       => $srcIp,
                        'agent_name'  => $agentName,
                        'rule_id'     => 'AUTO-BLOCK',
                        'level'       => 15,
                        'description' => "AUTO-BLOCKED: {$srcIp} had {$attempts} brute-force attempts in 10 minutes. Firewall rule applied.",
                        'timestamp'   => date('Y-m-d\TH:i:s\Z'),
                    ]);
                }
            }
        }
    }
}

echo "[DONE] New alerts: {$newAlerts} | Slack sent: {$slackSent} | Auto-blocked: " . count($autoBlocked) . "\n";
