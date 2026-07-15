<?php
// api.php
header('Content-Type: application/json');

$db_path = 'warehouse_system.db';
$pdo = new PDO("sqlite:" . $db_path);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$total_logs = $pdo->query("SELECT COUNT(*) FROM system_audit_logs")->fetchColumn();
$distinct_roles = $pdo->query("SELECT COUNT(DISTINCT user_role) FROM system_audit_logs")->fetchColumn();

$actions_stmt = $pdo->query("SELECT action_type as name, COUNT(*) as count FROM system_audit_logs GROUP BY action_type");
$actions = $actions_stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($actions as &$action) {
    if ($action['name'] === 'ITEM_ADD') $action['color'] = '#4fd1a5';
    elseif ($action['name'] === 'STOCK_CHECK') $action['color'] = '#5aa9ff';
    elseif ($action['name'] === 'DB_BACKUP') $action['color'] = '#ffb454';
    else {
        $action['color'] = '#ff6b6b';
        $action['flag'] = true;
    }
}

$anomalies_stmt = $pdo->query("
    SELECT timestamp as time, 
           CASE 
               WHEN action_type = 'ACCESS_REVOKED' THEN 'CRITICAL'
               WHEN ai_anomaly_score > 0.0 THEN 'AI_FLAGGED'
               ELSE 'WARNING' 
           END as severity,
           user_role as role, 
           action_type as action, 
           'Score: ' || ROUND(ai_anomaly_score, 3) || ' | Latency: ' || query_duration_ms || 'ms | IP: ' || ip_address as detail
    FROM system_audit_logs 
    WHERE ai_anomaly_score > 0.0 OR action_type = 'ACCESS_REVOKED'
    ORDER BY timestamp DESC
    LIMIT 10
");
$anomalies = $anomalies_stmt->fetchAll(PDO::FETCH_ASSOC);

$healthData = [
    "reportTime" => date('Y-m-d H:i:s'),
    "totalLogs" => (int)$total_logs,
    "distinctRoles" => (int)$distinct_roles,
    "actions" => $actions
];

// Output everything as a single JSON package
echo json_encode(['healthData' => $healthData, 'anomalies' => $anomalies]);
?>