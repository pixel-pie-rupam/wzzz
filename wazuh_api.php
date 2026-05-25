<?php
// includes/wazuh_api.php
class WazuhAPI {
    private string $host;
    private int    $port;
    private string $user;
    private string $pass;
    private string $token = '';

    public function __construct(?array $settings = null) {
        if ($settings) {
            $this->host = $settings['wazuh_ip']   ?? WAZUH_API_HOST;
            $this->port = (int)($settings['wazuh_port'] ?? WAZUH_API_PORT);
            $this->user = $settings['wazuh_user'] ?? WAZUH_API_USER;
            $this->pass = $settings['wazuh_pass'] ?? WAZUH_API_PASS;
        } else {
            $this->host = WAZUH_API_HOST;
            $this->port = (int)WAZUH_API_PORT;
            $this->user = WAZUH_API_USER;
            $this->pass = WAZUH_API_PASS;
        }
    }

    private function authenticate(): bool {
        $url = "https://{$this->host}:{$this->port}/security/user/authenticate";
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERPWD        => "{$this->user}:{$this->pass}",
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => '',
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200) {
            $data = json_decode($response, true);
            $this->token = $data['data']['token'] ?? '';
            return !empty($this->token);
        }
        return false;
    }

    private function request(string $endpoint, string $method = 'GET', array $params = []): ?array {
        if (empty($this->token)) {
            if (!$this->authenticate()) return null;
        }

        $url = "https://{$this->host}:{$this->port}{$endpoint}";
        if (!empty($params) && $method === 'GET') {
            $url .= '?' . http_build_query($params);
        }

        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$this->token}", "Content-Type: application/json"],
            CURLOPT_TIMEOUT        => 15,
        ];
        if ($method === 'PUT') {
            $opts[CURLOPT_CUSTOMREQUEST] = 'PUT';
            $opts[CURLOPT_POSTFIELDS]    = json_encode($params);
        }
        curl_setopt_array($ch, $opts);

        $response = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 401) {
            $this->token = '';
            if ($this->authenticate()) return $this->request($endpoint, $method, $params);
            return null;
        }
        return json_decode($response, true);
    }

    // ── Agents ──────────────────────────────────────────────
    public function getAgents(): ?array {
        $result = $this->request('/agents', 'GET', ['limit' => 100]);
        return $result['data']['affected_items'] ?? null;
    }

    public function getAgentSummary(): ?array {
        return $this->request('/agents/summary/status');
    }

    // ── Alerts (via wazuh-indexer proxy endpoint) ────────────
    public function getAlerts(int $hours = 24, int $limit = 100): ?array {
        $from = date('Y-m-d\TH:i:s\Z', strtotime("-{$hours} hours"));
        $result = $this->request('/manager/logs', 'GET', [
            'limit'   => $limit,
            'sort'    => '-timestamp',
            'q'       => 'level>9',  // rule level > 9 = brute force range
        ]);
        return $result['data']['affected_items'] ?? null;
    }

    // ── Rules ─────────────────────────────────────────────────
    public function getBruteForceRules(): ?array {
        $result = $this->request('/rules', 'GET', [
            'limit' => 500,
            'q'     => 'groups=authentication_failures',
        ]);
        return $result['data']['affected_items'] ?? null;
    }

    // ── Active response (block IP) ────────────────────────────
    public function blockIP(string $ip, string $agentId = '000'): bool {
        $result = $this->request('/active-response', 'PUT', [
            'command'   => 'firewall-drop',
            'arguments' => ["-", "null", "1.1", $ip],
            'alert'     => ["data" => ["srcip" => $ip]],
        ]);
        return ($result['error'] ?? 1) === 0;
    }

    // ── Manager info ─────────────────────────────────────────
    public function getManagerInfo(): ?array {
        return $this->request('/manager/info');
    }

    public function testConnection(): bool {
        return $this->authenticate();
    }
}
