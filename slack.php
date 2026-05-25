<?php
// includes/slack.php
class SlackNotifier {
    private string $webhookUrl;
    private string $channel;

    public function __construct(?array $settings = null) {
        if ($settings) {
            $this->webhookUrl = $settings['slack_webhook'] ?? SLACK_WEBHOOK_URL;
            $this->channel    = $settings['slack_channel'] ?? SLACK_CHANNEL;
        } else {
            $this->webhookUrl = SLACK_WEBHOOK_URL;
            $this->channel    = SLACK_CHANNEL;
        }
    }

    public function sendBruteForceAlert(array $alert): bool {
        $ip       = $alert['srcip']       ?? 'Unknown';
        $agent    = $alert['agent_name']  ?? 'Unknown';
        $rule     = $alert['rule_id']     ?? 'Unknown';
        $desc     = $alert['description'] ?? 'Brute force detected';
        $level    = $alert['level']       ?? '?';
        $time     = $alert['timestamp']   ?? date('Y-m-d H:i:s');

        $color = $level >= 12 ? '#FF0000' : ($level >= 10 ? '#FF6600' : '#FFCC00');
        $emoji = $level >= 12 ? ':rotating_light:' : ':warning:';

        $payload = [
            'channel'     => $this->channel,
            'username'    => 'Wazuh Security Bot',
            'icon_emoji'  => ':shield:',
            'attachments' => [[
                'color'    => $color,
                'pretext'  => "{$emoji} *BRUTE FORCE ATTACK DETECTED*",
                'fields'   => [
                    ['title' => 'Source IP',   'value' => "`{$ip}`",    'short' => true],
                    ['title' => 'Agent',       'value' => $agent,       'short' => true],
                    ['title' => 'Rule',        'value' => $rule,        'short' => true],
                    ['title' => 'Alert Level', 'value' => "Level {$level}", 'short' => true],
                    ['title' => 'Description', 'value' => $desc,        'short' => false],
                    ['title' => 'Time',        'value' => $time,        'short' => false],
                ],
                'footer' => 'Wazuh Dashboard | ' . gethostname(),
                'ts'     => time(),
            ]],
        ];

        return $this->send($payload);
    }

    public function sendTest(): bool {
        $payload = [
            'channel'    => $this->channel,
            'username'   => 'Wazuh Security Bot',
            'icon_emoji' => ':shield:',
            'text'       => ':white_check_mark: *Wazuh Dashboard test message* — Slack notifications are working correctly!',
        ];
        return $this->send($payload);
    }

    private function send(array $payload): bool {
        if (empty($this->webhookUrl)) return false;

        $ch = curl_init($this->webhookUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $success = ($httpCode === 200 && $response === 'ok');

        // Log to DB
        try {
            $db = getDB();
            $db->prepare("INSERT INTO slack_log (payload, response, success, created_at) VALUES (?,?,?,NOW())")
               ->execute([json_encode($payload), $response, (int)$success]);
        } catch (Exception $e) { /* silent */ }

        return $success;
    }
}
