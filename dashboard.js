// js/dashboard.js
const API = 'api/api.php';
let timelineChart = null;
let attackTypeChart = null;
let refreshTimer   = null;

// ── Section navigation ──────────────────────────────────────
function showSection(name) {
    document.querySelectorAll('[id^="section-"]').forEach(el => el.style.display = 'none');
    document.getElementById('section-' + name).style.display = 'block';

    document.querySelectorAll('.sidebar .nav-link').forEach(a => {
        a.classList.remove('active', 'text-white');
        a.classList.add('text-secondary');
    });
    const active = document.querySelector(`.sidebar .nav-link[onclick*="'${name}'"]`);
    if (active) { active.classList.add('active', 'text-white'); active.classList.remove('text-secondary'); }

    // Load section data
    if (name === 'overview')  refreshAll();
    if (name === 'alerts')    loadAlerts();
    if (name === 'agents')    loadAgents();
    if (name === 'blocked')   loadBlockedIPs();
    if (name === 'slack')     loadSlackLog();
    if (name === 'settings')  loadSettings();
}

// ── Auto-refresh ──────────────────────────────────────────
function startAutoRefresh() {
    clearInterval(refreshTimer);
    refreshTimer = setInterval(refreshAll, 30000);
}

function refreshAll() {
    loadStats();
    loadRecentAlerts();
    loadTimeline();
    loadAttackTypes();
}

// ── Stats ─────────────────────────────────────────────────
async function loadStats() {
    const data = await apiFetch('stats');
    if (!data) return;
    setEl('stat-total-alerts', data.total_alerts);
    setEl('stat-unique-ips',   data.unique_ips);
    setEl('stat-agents-online',data.agents_online);
    setEl('stat-blocked-ips',  data.blocked_ips);
    setEl('alert-count-badge', data.total_alerts);
}

// ── Recent Alerts (overview table) ──────────────────────────
async function loadRecentAlerts() {
    const data = await apiFetch('alerts', {hours: 24});
    if (!data) return;
    const tbody = document.getElementById('alerts-tbody');
    if (!data.alerts.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted"><i class="fas fa-check-circle text-success me-2"></i>No brute force alerts in last 24h</td></tr>';
        return;
    }
    tbody.innerHTML = data.alerts.slice(0, 20).map(a => alertRow(a)).join('');
}

// ── Full Alerts ───────────────────────────────────────────
async function loadAlerts() {
    const hours = document.getElementById('alert-time-filter')?.value ?? 24;
    const data  = await apiFetch('alerts', {hours});
    if (!data) return;
    const tbody = document.getElementById('all-alerts-tbody');
    if (!data.alerts.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No alerts found</td></tr>';
        return;
    }
    tbody.innerHTML = data.alerts.map(a => alertRow(a, true)).join('');
}

function alertRow(a, full = false) {
    const level    = parseInt(a.rule_level) || 0;
    const cls      = level >= 12 ? 'level-critical' : level >= 10 ? 'level-high' : level >= 7 ? 'level-medium' : 'level-low';
    const lbl      = level >= 12 ? 'Critical' : level >= 10 ? 'High' : level >= 7 ? 'Medium' : 'Low';
    const ts       = a.timestamp ? new Date(a.timestamp).toLocaleString() : a.created_at;
    const actions  = full
        ? `<button class="btn btn-xs btn-danger me-1" onclick="blockIP('${a.src_ip}','${a.agent_name}')"><i class="fas fa-ban"></i></button>
           <button class="btn btn-xs btn-warning" onclick="sendToSlack(${a.id})"><i class="fab fa-slack"></i></button>`
        : `<button class="btn btn-xs btn-outline-danger" onclick="blockIP('${a.src_ip}','${a.agent_name}')"><i class="fas fa-ban"></i></button>`;
    return `<tr>
        <td class="small text-muted">${ts}</td>
        <td><i class="fas fa-server me-1 text-primary"></i>${esc(a.agent_name)}</td>
        <td><span class="ip-badge">${esc(a.src_ip)}</span></td>
        <td><code>${esc(a.rule_id)}</code></td>
        <td><span class="level-badge ${cls}">${lbl} ${level}</span></td>
        <td class="small">${esc(a.description)}</td>
        <td>${actions}</td>
    </tr>`;
}

// ── Timeline Chart ────────────────────────────────────────
async function loadTimeline() {
    const data = await apiFetch('timeline');
    if (!data || !data.timeline) return;

    const labels = data.timeline.map(r => r.hour_bucket.substring(11, 16));
    const counts = data.timeline.map(r => r.cnt);

    if (timelineChart) timelineChart.destroy();
    const ctx = document.getElementById('timelineChart').getContext('2d');
    timelineChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [{
                label: 'Alerts',
                data: counts,
                borderColor: '#dc2626',
                backgroundColor: 'rgba(220,38,38,0.1)',
                fill: true,
                tension: 0.4,
                pointRadius: 3,
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
}

// ── Attack Type Pie Chart ────────────────────────────────
async function loadAttackTypes() {
    const data = await apiFetch('attack_types');
    if (!data || !data.types) return;

    const labels = data.types.map(r => r.attack_type || 'Unknown');
    const counts = data.types.map(r => r.cnt);
    const colors = ['#dc2626','#ea580c','#d97706','#2563eb','#7c3aed','#0891b2'];

    if (attackTypeChart) attackTypeChart.destroy();
    const ctx = document.getElementById('attackTypeChart').getContext('2d');
    attackTypeChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels,
            datasets: [{ data: counts, backgroundColor: colors, borderWidth: 2 }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom', labels: { font: { size: 11 } } } }
        }
    });
}

// ── Agents ───────────────────────────────────────────────
async function loadAgents() {
    const data = await apiFetch('agents');
    const grid = document.getElementById('agents-grid');
    if (!data || !data.agents.length) {
        grid.innerHTML = '<div class="col-12 text-center text-muted py-5">No agents found</div>';
        return;
    }
    grid.innerHTML = data.agents.map(a => `
        <div class="col-md-4 col-lg-3">
            <div class="card agent-card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <span class="agent-status-dot status-${a.status}"></span>
                        <strong>${esc(a.name)}</strong>
                        <span class="badge bg-secondary ms-auto">${a.id}</span>
                    </div>
                    <div class="small text-muted">
                        <div><i class="fas fa-network-wired me-1"></i>${esc(a.ip || 'N/A')}</div>
                        <div><i class="fas fa-desktop me-1"></i>${esc(a.os?.name || 'Unknown OS')}</div>
                        <div><i class="fas fa-tag me-1"></i>v${esc(a.version || '?')}</div>
                    </div>
                    <div class="mt-2">
                        <span class="badge ${a.status === 'active' ? 'bg-success' : 'bg-danger'}">${a.status}</span>
                    </div>
                </div>
            </div>
        </div>
    `).join('');
}

// ── Blocked IPs ───────────────────────────────────────────
async function loadBlockedIPs() {
    const data  = await apiFetch('blocked_ips');
    const tbody = document.getElementById('blocked-ips-tbody');
    if (!data || !data.blocked.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">No blocked IPs</td></tr>';
        return;
    }
    tbody.innerHTML = data.blocked.map(b => `
        <tr>
            <td><span class="ip-badge">${esc(b.ip_address)}</span></td>
            <td class="small text-muted">${new Date(b.blocked_at).toLocaleString()}</td>
            <td class="small">${esc(b.reason)}</td>
            <td>${esc(b.agent_name)}</td>
            <td>
                <button class="btn btn-xs btn-outline-success" onclick="unblockIP('${b.ip_address}')">
                    <i class="fas fa-unlock me-1"></i>Unblock
                </button>
            </td>
        </tr>
    `).join('');
}

// ── Block / Unblock ───────────────────────────────────────
async function blockIP(ip, agentName = '') {
    if (!confirm(`Block IP ${ip}? This will add an iptables rule on the agent.`)) return;
    const data = await apiPost('block_ip', { ip, agent_id: agentName });
    if (data?.success) {
        toast('success', `IP ${ip} blocked successfully`);
        loadBlockedIPs();
        loadStats();
    } else {
        toast('danger', `Failed to block ${ip}`);
    }
}

async function unblockIP(ip) {
    if (!confirm(`Unblock IP ${ip}?`)) return;
    const data = await apiPost('unblock_ip', { ip });
    if (data?.success) {
        toast('success', `IP ${ip} unblocked`);
        loadBlockedIPs();
    }
}

// ── Slack ──────────────────────────────────────────────────
async function testSlack() {
    const data = await apiPost('slack_test', {});
    toast(data?.success ? 'success' : 'danger',
          data?.success ? 'Test message sent to Slack!' : 'Slack test failed. Check webhook URL.');
}

async function sendToSlack(alertId) {
    const data = await apiPost('slack_send', { alert_id: alertId });
    toast(data?.success ? 'success' : 'danger',
          data?.success ? 'Alert sent to Slack' : 'Failed to send to Slack');
}

async function loadSlackLog() {
    const data = await apiFetch('slack_log');
    const container = document.getElementById('slack-log');
    if (!data || !data.log.length) {
        container.innerHTML = '<p class="text-muted">No recent notifications</p>';
        return;
    }
    container.innerHTML = data.log.map(l => {
        const payload = JSON.parse(l.payload || '{}');
        const time    = new Date(l.created_at).toLocaleString();
        const cls     = l.success ? '' : 'failed';
        const icon    = l.success ? '✅' : '❌';
        return `<div class="slack-log-entry ${cls}">
            <strong>${icon} ${time}</strong><br>
            <small>${payload.text || (payload.attachments?.[0]?.pretext || 'Notification')}</small>
        </div>`;
    }).join('');
}

// ── Settings ───────────────────────────────────────────────
async function loadSettings() {
    // Settings are pre-filled from PHP session/DB; JS can reload if needed
}

async function saveWazuhConfig() {
    const payload = {
        action:      'save_settings',
        wazuh_ip:    document.getElementById('wazuh-ip').value,
        wazuh_port:  document.getElementById('wazuh-port').value,
        wazuh_user:  document.getElementById('wazuh-user').value,
        wazuh_pass:  document.getElementById('wazuh-pass').value,
    };
    const data = await apiPost('save_settings', payload);
    toast(data?.success ? 'success' : 'danger',
          data?.success ? 'Wazuh settings saved' : 'Save failed');
}

async function testWazuhConnection() {
    const data = await apiFetch('test_wazuh');
    toast(data?.connected ? 'success' : 'danger',
          data?.connected ? `Connected! Manager version: ${data.info?.data?.version || '?'}` : 'Connection failed. Check credentials.');
}

async function saveSlackConfig() {
    const payload = {
        slack_webhook: document.getElementById('slack-webhook').value,
        slack_channel: document.getElementById('slack-channel').value,
        slack_level:   document.getElementById('slack-level').value,
    };
    const data = await apiPost('save_settings', payload);
    toast(data?.success ? 'success' : 'danger',
          data?.success ? 'Slack config saved' : 'Save failed');
}

async function saveBlockSettings() {
    const payload = {
        block_threshold: document.getElementById('block-threshold').value,
        block_duration:  document.getElementById('block-duration').value,
        auto_block:      document.getElementById('auto-block-toggle').checked ? '1' : '0',
    };
    const data = await apiPost('save_settings', payload);
    toast(data?.success ? 'success' : 'danger',
          data?.success ? 'Block settings saved' : 'Save failed');
}

// ── Helpers ────────────────────────────────────────────────
async function apiFetch(action, params = {}) {
    try {
        const qs   = new URLSearchParams({ action, ...params }).toString();
        const resp = await fetch(`${API}?${qs}`);
        return resp.ok ? resp.json() : null;
    } catch (e) { console.error(e); return null; }
}

async function apiPost(action, params = {}) {
    try {
        const body = new FormData();
        body.append('action', action);
        Object.entries(params).forEach(([k, v]) => body.append(k, v));
        const resp = await fetch(API, { method: 'POST', body });
        return resp.ok ? resp.json() : null;
    } catch (e) { console.error(e); return null; }
}

function setEl(id, val) {
    const el = document.getElementById(id);
    if (el) el.textContent = val ?? '--';
}

function esc(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function toast(type, message) {
    const id = 'toast-' + Date.now();
    const icons = { success: 'check-circle', danger: 'exclamation-triangle', info: 'info-circle' };
    const container = document.getElementById('toast-container');
    container.insertAdjacentHTML('beforeend', `
        <div id="${id}" class="toast toast-notification show mb-2 bg-${type} text-white" role="alert">
            <div class="toast-body d-flex align-items-center">
                <i class="fas fa-${icons[type] || 'info-circle'} me-2"></i>
                <span>${message}</span>
                <button type="button" class="btn-close btn-close-white ms-auto" onclick="document.getElementById('${id}').remove()"></button>
            </div>
        </div>
    `);
    setTimeout(() => { const el = document.getElementById(id); if (el) el.remove(); }, 5000);
}

// ── Init ───────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    showSection('overview');
    startAutoRefresh();
});
