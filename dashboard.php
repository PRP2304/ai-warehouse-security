<?php
// 1. Connect to the local SQLite database
$db_path = 'C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db';
$pdo = new PDO("sqlite:" . $db_path);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 2. Fetch High-Level Stats
$total_logs = $pdo->query("SELECT COUNT(*) FROM system_audit_logs")->fetchColumn();
$distinct_roles = $pdo->query("SELECT COUNT(DISTINCT user_role) FROM system_audit_logs")->fetchColumn();

// 3. Fetch Action Breakdown for the Bar Chart
$actions_stmt = $pdo->query("
    SELECT action_type as name, COUNT(*) as count 
    FROM system_audit_logs 
    GROUP BY action_type
");
$actions = $actions_stmt->fetchAll(PDO::FETCH_ASSOC);

// Assign colors based on action type
foreach ($actions as &$action) {
    if ($action['name'] === 'ITEM_ADD') $action['color'] = '#4fd1a5';
    elseif ($action['name'] === 'STOCK_CHECK') $action['color'] = '#5aa9ff';
    elseif ($action['name'] === 'DB_BACKUP') $action['color'] = '#ffb454';
    else {
        $action['color'] = '#ff6b6b';
        $action['flag'] = true;
    }
}

// 4. Fetch the Anomalies (using a basic SQL rule since the Python ML isn't running in the browser)
// We'll flag anything taking longer than 1000ms or any ACCESS_REVOKED events
$anomalies_stmt = $pdo->query("
    SELECT timestamp as time, 
           CASE WHEN action_type = 'ACCESS_REVOKED' THEN 'CRITICAL' ELSE 'WARNING' END as severity,
           user_role as role, 
           action_type as action, 
           'Latency: ' || query_duration_ms || 'ms | IP: ' || ip_address as detail
    FROM system_audit_logs 
    WHERE query_duration_ms > 1000 OR action_type = 'ACCESS_REVOKED'
    ORDER BY timestamp DESC
    LIMIT 10
");
$anomalies = $anomalies_stmt->fetchAll(PDO::FETCH_ASSOC);

// 5. Package it all up for JavaScript
$healthData = [
    "reportTime" => date('Y-m-d H:i:s'),
    "totalLogs" => (int)$total_logs,
    "distinctRoles" => (int)$distinct_roles,
    "actions" => $actions
];
?>

<!DOCTYPE html>
<html lang="en">
<!-- Paste ALL the HTML and CSS from Claude's previous output here -->
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Warehouse System Health — Live Live Console</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<style>
  :root{
    --bg: #0a0d0f;
    --panel: #12171a;
    --panel-border: #1f2a2e;
    --grid-line: #161c1f;
    --text-hi: #e8eef0;
    --text-mid: #8fa3a8;
    --text-low: #55676c;
    --amber: #ffb454;
    --green: #4fd1a5;
    --red: #ff6b6b;
    --mono: "SFMono-Regular", "IBM Plex Mono", Consolas, Menlo, monospace;
    --sans: "Inter", -apple-system, "Segoe UI", sans-serif;
  }
  *{box-sizing:border-box;}
  html,body{margin:0;padding:0;}
  body{
    background: radial-gradient(circle at 15% 0%, rgba(79,209,165,0.05), transparent 40%), var(--bg);
    color:var(--text-hi); font-family:var(--sans); min-height:100vh; padding:32px 24px 64px;
  }
  body::before{
    content:""; position:fixed; inset:0;
    background-image: linear-gradient(var(--grid-line) 1px, transparent 1px), linear-gradient(90deg, var(--grid-line) 1px, transparent 1px);
    background-size: 42px 42px; opacity:0.35; pointer-events:none; z-index:0;
  }
  .wrap{ position:relative; z-index:1; max-width:1180px; margin:0 auto; }
  header{ display:flex; justify-content:space-between; align-items:flex-end; border-bottom:1px solid var(--panel-border); padding-bottom:20px; margin-bottom:32px; }
  .brand{ display:flex; align-items:center; gap:12px; }
  .brand-mark{ width:34px; height:34px; border-radius:8px; background:linear-gradient(135deg, var(--green), #2b8f6f); display:flex; align-items:center; justify-content:center; font-family:var(--mono); font-weight:700; color:#06110d; font-size:15px; }
  .brand h1{ font-size:17px; margin:0; font-weight:600; }
  .brand p{ margin:2px 0 0; font-size:12px; color:var(--text-low); font-family:var(--mono); }
  .status-pill{ display:flex; align-items:center; gap:8px; font-family:var(--mono); font-size:12px; background:var(--panel); border:1px solid var(--panel-border); padding:7px 12px; border-radius:20px; }
  .dot{ width:7px; height:7px; border-radius:50%; background:var(--green); animation:pulse 2s infinite; }
  @keyframes pulse{ 0%,100%{opacity:1;} 50%{opacity:0.4;} }
  .stats{ display:grid; grid-template-columns:repeat(4, 1fr); gap:16px; margin-bottom:36px; }
  .card{ background:var(--panel); border:1px solid var(--panel-border); border-radius:10px; padding:18px 18px 16px; position:relative; }
  .card::after{ content:""; position:absolute; top:0; left:0; height:2px; width:100%; background:var(--card-accent, var(--green)); opacity:0.7; }
  .card .label{ font-family:var(--mono); font-size:11px; text-transform:uppercase; color:var(--text-low); margin-bottom:10px; }
  .card .value{ font-size:30px; font-weight:700; color:var(--text-hi); }
  .card .sub{ margin-top:8px; font-size:12px; color:var(--text-mid); }
  section{ margin-bottom:36px; }
  .section-head{ display:flex; justify-content:space-between; margin-bottom:14px; }
  .section-head h2{ font-size:14px; margin:0; }
  .section-head span{ font-family:var(--mono); font-size:11px; color:var(--text-low); }
  .bars{ background:var(--panel); border:1px solid var(--panel-border); border-radius:10px; padding:20px 22px; }
  .bar-row{ display:grid; grid-template-columns:150px 1fr 70px; align-items:center; gap:14px; padding:9px 0; border-bottom:1px solid var(--grid-line); }
  .bar-row .name{ font-family:var(--mono); font-size:12.5px; }
  .bar-track{ height:8px; background:#0d1315; border-radius:4px; }
  .bar-fill{ height:100%; border-radius:4px; }
  .bar-row .count{ font-family:var(--mono); font-size:12.5px; text-align:right; }
  .table-wrap{ background:var(--panel); border:1px solid var(--panel-border); border-radius:10px; overflow:hidden; }
  table{ width:100%; border-collapse:collapse; font-size:13px; }
  thead th{ text-align:left; font-family:var(--mono); font-size:10.5px; color:var(--text-low); padding:12px 18px; border-bottom:1px solid var(--panel-border); background:#0e1315; }
  tbody td{ padding:13px 18px; border-bottom:1px solid var(--grid-line); color:var(--text-mid); font-family:var(--mono); }
  .empty-state{ padding:48px 24px; text-align:center; display:none; }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand">
      <div class="brand-mark">WH</div>
      <div><h1>Warehouse System Health</h1><p>Live SQL Console</p></div>
    </div>
    <div class="status-pill"><span class="dot"></span><span id="report-time"></span></div>
  </header>

  <div class="stats" id="stat-cards"></div>

  <section>
    <div class="section-head"><h2>Action breakdown</h2><span id="breakdown-total"></span></div>
    <div class="bars" id="bars"></div>
  </section>
  <section>
    <div class="section-head"><h2>Global Threat Radar</h2><span>External IP Tracking</span></div>
    <div style="background:var(--panel); border:1px solid var(--panel-border); border-radius:10px; padding:6px;">
      <!-- This is where the map will render -->
      <div id="threat-map" style="height: 350px; width: 100%; border-radius: 6px; background: #0e1315;"></div>
    </div>
  </section>
  <section>
    <div class="section-head"><h2>Anomaly log</h2><span>Live Database Feed</span></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Timestamp</th><th>Severity</th><th>Actor role</th><th>Action</th><th>Detail</th></tr></thead>
        <tbody id="anomaly-body"></tbody>
      </table>
      <div class="empty-state" id="empty-state"><h3>No anomaly data found in database.</h3></div>
    </div>
  </section>
</div>

<script>
  // 1. Initialize the Dark Mode Map
  const map = L.map('threat-map').setView([20, 0], 2); // Start zoomed out on the world
  
  // Use CartoDB's dark theme tiles to match the dashboard
  L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
      attribution: '&copy; OpenStreetMap & CartoDB'
  }).addTo(map);

  // Create a layer group to hold our live threat markers
  const threatMarkers = L.layerGroup().addTo(map);
  
  // Cache to remember IP locations so we don't recalculate every 10 seconds
  const ipCache = {};

  async function updateDashboard() {
    try {
      const response = await fetch('api.php');
      const data = await response.json();
      
      const healthData = data.healthData;
      const anomalies = data.anomalies;

      document.getElementById('report-time').textContent = 'Report time ' + healthData.reportTime;

      // Update Stat cards
      const cardsEl = document.getElementById('stat-cards');
      const cardDefs = [
        { label: 'Total logs', value: healthData.totalLogs.toLocaleString(), sub: 'in database', accent: '#4fd1a5' },
        { label: 'Roles active', value: healthData.distinctRoles, sub: 'unique profiles', accent: '#5aa9ff' },
        { label: 'Anomalies flagged', value: anomalies.length, sub: 'requires review', accent: '#ff6b6b' },
        { label: 'Report generated', value: healthData.reportTime.split(' ')[1], sub: 'Live Sync', accent: '#ffb454' },
      ];
      cardsEl.innerHTML = cardDefs.map(c => `
        <div class="card" style="--card-accent:${c.accent}">
          <div class="label">${c.label}</div><div class="value">${c.value}</div><div class="sub">${c.sub}</div>
        </div>
      `).join('');

      // Update Bars
      const total = healthData.actions.reduce((s,a)=>s+a.count,0);
      document.getElementById('breakdown-total').textContent = total.toLocaleString() + ' events';
      const maxCount = Math.max(...healthData.actions.map(a=>a.count));
      document.getElementById('bars').innerHTML = healthData.actions.map(a => `
        <div class="bar-row">
          <div class="name">${a.name}</div>
          <div class="bar-track"><div class="bar-fill" style="width:${(a.count/maxCount*100).toFixed(1)}%; background:${a.color};"></div></div>
          <div class="count">${a.count.toLocaleString()}</div>
        </div>
      `).join('');

      // Update Table & Map
      const tbody = document.getElementById('anomaly-body');
      threatMarkers.clearLayers(); // Clear old markers before drawing new ones

      if (anomalies.length === 0) {
        document.querySelector('table').style.display = 'none';
        document.getElementById('empty-state').style.display = 'block';
      } else {
        document.querySelector('table').style.display = 'table';
        document.getElementById('empty-state').style.display = 'none';
        
        let tableRows = '';
        anomalies.forEach(r => {
          tableRows += `<tr><td>${r.time}</td><td style="color:${r.severity==='CRITICAL'?'#ff6b6b':'#ffb454'}">${r.severity}</td><td>${r.role}</td><td>${r.action}</td><td>${r.detail}</td></tr>`;
          
          // MAP LOGIC: Extract the IP address from the detail string
          const ipMatch = r.detail.match(/IP:\s*([\d\.]+)/);
          if (ipMatch && ipMatch[1]) {
            const ip = ipMatch[1];
            
            // Only plot external IPs (ignore local 192.168.x.x traffic)
            if (!ip.startsWith('192.168.')) {
              
              // Assign coordinates (Simulating a geolocation lookup for our test IP)
              if (!ipCache[ip]) {
                if (ip === '103.45.22.10') {
                  ipCache[ip] = [39.9042, 116.4074]; // Plotted near Beijing for the demo
                } else {
                  // Randomize coords for any other rogue IPs generated
                  ipCache[ip] = [(Math.random() * 100) - 50, (Math.random() * 360) - 180];
                }
              }
              
              // Draw the glowing red circle on the map
              L.circleMarker(ipCache[ip], {
                  color: r.severity === 'CRITICAL' ? '#ff6b6b' : '#ffb454',
                  radius: 8,
                  fillOpacity: 0.6,
                  weight: 2
              }).addTo(threatMarkers)
                .bindPopup(`<strong style="color:black;">Threat IP: ${ip}</strong><br><span style="color:black;">Action: ${r.action}</span>`);
            }
          }
        });
        tbody.innerHTML = tableRows;
      }
    } catch (error) {
      console.error("Failed to fetch live dashboard data:", error);
    }
  }

  // Fire instantly on page load, then every 10 seconds
  updateDashboard();
  setInterval(updateDashboard, 10000);
</script>

</body>
</html>