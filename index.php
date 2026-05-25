<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wazuh Brute Force Detection Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.21/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="css/dashboard.css">
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="#">
            <i class="fas fa-shield-alt text-danger me-2"></i>Wazuh Security Dashboard
        </a>
        <div class="d-flex align-items-center">
            <span class="badge bg-success me-3" id="connection-status">
                <i class="fas fa-circle me-1"></i>Live
            </span>
            <span class="text-light me-3"><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($_SESSION['username']); ?></span>
            <a href="logout.php" class="btn btn-outline-danger btn-sm">
                <i class="fas fa-sign-out-alt me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>

<!-- Sidebar + Main Content -->
<div class="container-fluid" style="margin-top:70px;">
    <div class="row">
        <!-- Sidebar -->
        <nav class="col-md-2 d-none d-md-block sidebar bg-dark vh-100 position-fixed" style="top:56px;left:0;overflow-y:auto;">
            <div class="pt-3">
                <ul class="nav flex-column">
                    <li class="nav-item">
                        <a class="nav-link active text-white" href="#" onclick="showSection('overview')">
                            <i class="fas fa-tachometer-alt me-2"></i>Overview
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-secondary" href="#" onclick="showSection('alerts')">
                            <i class="fas fa-exclamation-triangle me-2"></i>Brute Force Alerts
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-secondary" href="#" onclick="showSection('agents')">
                            <i class="fas fa-server me-2"></i>Agents
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-secondary" href="#" onclick="showSection('blocked')">
                            <i class="fas fa-ban me-2"></i>Blocked IPs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-secondary" href="#" onclick="showSection('slack')">
                            <i class="fab fa-slack me-2"></i>Slack Config
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-secondary" href="#" onclick="showSection('settings')">
                            <i class="fas fa-cog me-2"></i>Settings
                        </a>
                    </li>
                </ul>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="col-md-10 ms-sm-auto px-4" style="margin-left:16.666%;">

            <!-- OVERVIEW SECTION -->
            <div id="section-overview">
                <div class="d-flex justify-content-between align-items-center py-3 border-bottom mb-4">
                    <h4 class="fw-bold"><i class="fas fa-tachometer-alt me-2 text-primary"></i>Security Overview</h4>
                    <button class="btn btn-sm btn-outline-primary" onclick="refreshAll()">
                        <i class="fas fa-sync-alt me-1"></i>Refresh
                    </button>
                </div>

                <!-- Stats Cards -->
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <div class="card border-0 shadow-sm stat-card bg-danger text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <p class="mb-1 small opacity-75">Total Brute Force Alerts</p>
                                        <h2 class="fw-bold mb-0" id="stat-total-alerts">--</h2>
                                    </div>
                                    <i class="fas fa-fire fa-2x opacity-50"></i>
                                </div>
                                <small class="opacity-75">Last 24 hours</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-0 shadow-sm stat-card bg-warning text-dark">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <p class="mb-1 small opacity-75">Unique Attacker IPs</p>
                                        <h2 class="fw-bold mb-0" id="stat-unique-ips">--</h2>
                                    </div>
                                    <i class="fas fa-globe fa-2x opacity-50"></i>
                                </div>
                                <small class="opacity-75">Active threats</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-0 shadow-sm stat-card bg-success text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <p class="mb-1 small opacity-75">Agents Online</p>
                                        <h2 class="fw-bold mb-0" id="stat-agents-online">--</h2>
                                    </div>
                                    <i class="fas fa-server fa-2x opacity-50"></i>
                                </div>
                                <small class="opacity-75">Monitored systems</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-0 shadow-sm stat-card bg-dark text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <p class="mb-1 small opacity-75">Blocked IPs</p>
                                        <h2 class="fw-bold mb-0" id="stat-blocked-ips">--</h2>
                                    </div>
                                    <i class="fas fa-ban fa-2x opacity-50"></i>
                                </div>
                                <small class="opacity-75">Auto-blocked by rules</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts Row -->
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-0 fw-semibold">
                                <i class="fas fa-chart-line me-2 text-primary"></i>Brute Force Attempts Over Time (24h)
                            </div>
                            <div class="card-body">
                                <canvas id="timelineChart" height="100"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-0 fw-semibold">
                                <i class="fas fa-chart-pie me-2 text-warning"></i>Attack Types
                            </div>
                            <div class="card-body">
                                <canvas id="attackTypeChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Alerts Table -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white border-0 fw-semibold d-flex justify-content-between">
                        <span><i class="fas fa-list me-2 text-danger"></i>Recent Brute Force Alerts</span>
                        <span class="badge bg-danger" id="alert-count-badge">0</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0" id="recent-alerts-table">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Time</th>
                                        <th>Agent</th>
                                        <th>Source IP</th>
                                        <th>Rule</th>
                                        <th>Level</th>
                                        <th>Description</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="alerts-tbody">
                                    <tr><td colspan="7" class="text-center py-4 text-muted">Loading alerts...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ALERTS SECTION -->
            <div id="section-alerts" style="display:none;">
                <div class="d-flex justify-content-between align-items-center py-3 border-bottom mb-4">
                    <h4 class="fw-bold"><i class="fas fa-exclamation-triangle me-2 text-danger"></i>Brute Force Alerts</h4>
                    <div>
                        <select class="form-select form-select-sm d-inline-block w-auto me-2" id="alert-time-filter">
                            <option value="1">Last 1 Hour</option>
                            <option value="24" selected>Last 24 Hours</option>
                            <option value="168">Last 7 Days</option>
                        </select>
                        <button class="btn btn-sm btn-danger" onclick="loadAlerts()">
                            <i class="fas fa-sync-alt me-1"></i>Refresh
                        </button>
                    </div>
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0" id="all-alerts-table">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Timestamp</th>
                                        <th>Agent</th>
                                        <th>Source IP</th>
                                        <th>Rule ID</th>
                                        <th>Level</th>
                                        <th>Description</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="all-alerts-tbody">
                                    <tr><td colspan="7" class="text-center py-4 text-muted">Loading...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AGENTS SECTION -->
            <div id="section-agents" style="display:none;">
                <div class="py-3 border-bottom mb-4">
                    <h4 class="fw-bold"><i class="fas fa-server me-2 text-success"></i>Wazuh Agents</h4>
                </div>
                <div class="row g-3" id="agents-grid">
                    <div class="col-12 text-center py-5 text-muted">Loading agents...</div>
                </div>
            </div>

            <!-- BLOCKED IPs SECTION -->
            <div id="section-blocked" style="display:none;">
                <div class="d-flex justify-content-between align-items-center py-3 border-bottom mb-4">
                    <h4 class="fw-bold"><i class="fas fa-ban me-2 text-dark"></i>Blocked IP Addresses</h4>
                    <button class="btn btn-sm btn-outline-success" onclick="loadBlockedIPs()">
                        <i class="fas fa-sync-alt me-1"></i>Refresh
                    </button>
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <table class="table table-hover mb-0" id="blocked-ips-table">
                            <thead class="table-dark">
                                <tr>
                                    <th>IP Address</th>
                                    <th>Blocked At</th>
                                    <th>Reason</th>
                                    <th>Agent</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="blocked-ips-tbody">
                                <tr><td colspan="5" class="text-center py-4 text-muted">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- SLACK CONFIG SECTION -->
            <div id="section-slack" style="display:none;">
                <div class="py-3 border-bottom mb-4">
                    <h4 class="fw-bold"><i class="fab fa-slack me-2 text-purple"></i>Slack Notification Configuration</h4>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-semibold">Slack Webhook Settings</div>
                            <div class="card-body">
                                <form id="slack-config-form">
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Webhook URL</label>
                                        <input type="url" class="form-control" id="slack-webhook" placeholder="https://hooks.slack.com/services/...">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Channel</label>
                                        <input type="text" class="form-control" id="slack-channel" placeholder="#security-alerts">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Alert Level Threshold</label>
                                        <select class="form-select" id="slack-level">
                                            <option value="5">Level 5+ (Low)</option>
                                            <option value="7">Level 7+ (Medium)</option>
                                            <option value="10" selected>Level 10+ (High)</option>
                                            <option value="12">Level 12+ (Critical)</option>
                                        </select>
                                    </div>
                                    <button type="button" class="btn btn-primary me-2" onclick="saveSlackConfig()">
                                        <i class="fas fa-save me-1"></i>Save Config
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary" onclick="testSlack()">
                                        <i class="fas fa-paper-plane me-1"></i>Test Message
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-semibold">Recent Slack Notifications</div>
                            <div class="card-body p-0">
                                <div id="slack-log" class="p-3" style="max-height:350px;overflow-y:auto;font-size:0.85rem;">
                                    <p class="text-muted">No recent notifications</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SETTINGS SECTION -->
            <div id="section-settings" style="display:none;">
                <div class="py-3 border-bottom mb-4">
                    <h4 class="fw-bold"><i class="fas fa-cog me-2 text-secondary"></i>Dashboard Settings</h4>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-header bg-white fw-semibold">Wazuh API Connection</div>
                            <div class="card-body">
                                <form id="wazuh-config-form">
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Wazuh Manager IP</label>
                                        <input type="text" class="form-control" id="wazuh-ip" placeholder="10.0.0.10">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">API Port</label>
                                        <input type="number" class="form-control" id="wazuh-port" value="55000">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">API Username</label>
                                        <input type="text" class="form-control" id="wazuh-user" value="wazuh">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">API Password</label>
                                        <input type="password" class="form-control" id="wazuh-pass" placeholder="••••••••">
                                    </div>
                                    <button type="button" class="btn btn-primary me-2" onclick="saveWazuhConfig()">
                                        <i class="fas fa-save me-1"></i>Save
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary" onclick="testWazuhConnection()">
                                        <i class="fas fa-plug me-1"></i>Test Connection
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-semibold">Auto-Block Settings</div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Block Threshold (attempts)</label>
                                    <input type="number" class="form-control" id="block-threshold" value="5">
                                    <small class="text-muted">Block IP after this many failed attempts</small>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Block Duration (minutes)</label>
                                    <input type="number" class="form-control" id="block-duration" value="60">
                                </div>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="auto-block-toggle" checked>
                                    <label class="form-check-label fw-semibold" for="auto-block-toggle">Enable Auto-Block</label>
                                </div>
                                <button type="button" class="btn btn-primary" onclick="saveBlockSettings()">
                                    <i class="fas fa-save me-1"></i>Save Settings
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Alert Detail Modal -->
<div class="modal fade" id="alertModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Alert Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="alert-modal-body">Loading...</div>
            <div class="modal-footer">
                <button class="btn btn-danger" id="modal-block-btn">
                    <i class="fas fa-ban me-1"></i>Block IP
                </button>
                <button class="btn btn-warning" id="modal-slack-btn">
                    <i class="fab fa-slack me-1"></i>Send to Slack
                </button>
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Toast Notifications -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index:9999">
    <div id="toast-container"></div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.3.0/chart.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.0/jquery.min.js"></script>
<script src="js/dashboard.js"></script>
</body>
</html>
