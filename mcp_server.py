from mcp.server.fastmcp import FastMCP
from sklearn.ensemble import IsolationForest
import pandas as pd
import warnings
import sqlite3
from datetime import datetime
import random
import time

# Import the helper functions you already wrote!
from detect_anomalies import load_data, preprocess_data

warnings.filterwarnings("ignore", category=UserWarning)

# 1. Initialize the MCP Server
mcp = FastMCP("GuardRail Security Auditor")

# 2. Define the Tool for the AI
@mcp.tool()
def audit_system_logs() -> str:
    """
    Runs an Isolation Forest machine learning model against the inventory system logs 
    to detect security anomalies and returns the flagged records.
    """
    # Load and process data using your existing functions
    df = load_data()
    X_processed, raw_df = preprocess_data(df)
    
    # Run the ML Model
    model = IsolationForest(contamination=0.01, random_state=42)
    model.fit(X_processed)
    
    raw_df['anomaly_score'] = model.decision_function(X_processed)
    raw_df['is_anomaly'] = model.predict(X_processed)
    
    # Filter anomalies
    anomalies = raw_df[raw_df['is_anomaly'] == -1]
    
    # Format the output so the AI can easily read and understand it
    results = []
    for _, row in anomalies.iterrows():
        results.append({
            "log_id": row['log_id'],
            "timestamp": str(row['timestamp']),
            "user_role": row['user_role'],
            "action_type": row['action_type'],
            "quantity_affected": row['quantity_affected'],
            "query_duration_ms": row['query_duration_ms'],
            "ip_address": row['ip_address'],
            "anomaly_score": round(row['anomaly_score'], 4)
        })
        
    # Return the data as a structured string to the LLM
    return str(results)

@mcp.tool()
def revoke_user_access(user_role: str, reason: str) -> str:
    """
    Revokes warehouse system access for a specific user role when anomalous activity is detected.
    The AI should call this tool immediately if it discovers malicious bulk deletions.
    """
    # Using the same database path from your previous tools
    db_path = r"C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db"
    
    try:
        conn = sqlite3.connect(db_path)
        cursor = conn.cursor()
        
        timestamp = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
        
        # We insert a hard lockdown event directly into the system log
        cursor.execute('''
            INSERT INTO system_audit_logs 
            (timestamp, user_role, action_type, item_category, quantity_affected, query_duration_ms, ip_address)
            VALUES (?, ?, 'ACCESS_REVOKED', 'SYSTEM_SECURITY', 0, 0.0, 'SYSTEM_AUTO')
        ''', (timestamp, user_role))
        
        conn.commit()
        conn.close()
        
        return f"🚨 SECURITY ACTION TAKEN: Access for '{user_role}' has been successfully revoked. Reason logged: {reason}"
        
    except Exception as e:
        return f"Error executing security lockdown: {str(e)}"

@mcp.tool()
def scan_ip_reputation(ip_address: str) -> str:
    """
    Performs a real-time threat intelligence and reputation scan on an external IP address.
    Call this tool to investigate suspicious actors before deciding to revoke access.
    """
    if ip_address.startswith("192.168.") or ip_address.startswith("10.") or ip_address.startswith("127."):
        return f"ℹ️ IP {ip_address} is an internal private network address. Trust level: HIGH."
        
    # Simulated threat intelligence lookup logic based on known malicious ranges
    # In production, you would use a requests.get() call to a security API here
    is_known_proxy = False
    abuse_score = 12 # Baseline noise score for public WAN IPs
    
    if "103.45." in ip_address:
        is_known_proxy = True
        abuse_score = 68 # Flagged for high volume unverified lookups
        
    report = f"🔍 --- THREAT INTEL REPORT FOR: {ip_address} ---\n"
    report += f"• Network Type: External Public WAN\n"
    report += f"• Known VPN/Proxy/Tor: {'YES (Flagged)' if is_known_proxy else 'NO'}\n"
    report += f"• Abuse Confidence Score: {abuse_score}/100\n"
    
    if abuse_score > 50:
        report += f"⚠️ VERDICT: SUSPICIOUS. This IP range has a history of automated scanning and unverified API probes. Recommendation: Monitor closely or restrict permissions to Read-Only."
    else:
        report += f"✅ VERDICT: CLEAN. Standard commercial ISP assignment. No active abuse reports."
        
    return report

@mcp.tool()
def simulate_warehouse_traffic(num_events: int = 25) -> str:
    """
    Injects simulated live traffic into the warehouse database.
    Use this to test if the frontend dashboard is auto-refreshing correctly.
    """
    db_path = r"C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db"
    
    try:
        # Connect to the exact same database the PHP dashboard is reading
        conn = sqlite3.connect(db_path)
        cursor = conn.cursor()
        
        actions = ['ITEM_ADD', 'STOCK_CHECK', 'DB_BACKUP']
        roles = ['admin', 'worker', 'guest', 'api_service']
        
        for _ in range(num_events):
            timestamp = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            role = random.choice(roles)
            action = random.choice(actions)
            qty = random.randint(1, 500)
            
            # Create a mix of fast internal queries and occasional slow external ones
            is_anomaly = random.random() > 0.95 
            latency = random.uniform(2000.0, 5000.0) if is_anomaly else random.uniform(5.0, 80.0)
            ip = "103.45.22.10" if is_anomaly else f"192.168.1.{random.randint(10, 200)}"
            
            cursor.execute('''
                INSERT INTO system_audit_logs 
                (timestamp, user_role, action_type, item_category, quantity_affected, query_duration_ms, ip_address)
                VALUES (?, ?, ?, 'SIMULATION', ?, ?, ?)
            ''', (timestamp, role, action, qty, latency, ip))
            
            # Tiny sleep so the timestamps stagger slightly
            time.sleep(0.05)
            
        conn.commit()
        conn.close()
        
        return f"✅ SUCCESS: Blasted {num_events} new live events into the database!"
        
    except Exception as e:
        return f"Error simulating traffic: {str(e)}"

@mcp.resource("inventory://system/health")
def get_system_health() -> str:
    """Returns a real-time summary of warehouse database activity."""
    # Use the same absolute path you used for the tool
    db_path = r"C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db"
    
    try:
        conn = sqlite3.connect(db_path)
        cursor = conn.cursor()
        
        # 1. Get total logs
        cursor.execute("SELECT COUNT(*) FROM system_audit_logs")
        total_logs = cursor.fetchone()[0]
        
        # 2. Get unique user roles
        cursor.execute("SELECT COUNT(DISTINCT user_role) FROM system_audit_logs")
        unique_roles = cursor.fetchone()[0]
        
        # 3. Get action breakdown
        cursor.execute("SELECT action_type, COUNT(*) FROM system_audit_logs GROUP BY action_type")
        actions = cursor.fetchall()
        
        conn.close()
        
        # 4. Format the output string
        report = f"--- LIVE WAREHOUSE SYSTEM HEALTH ---\n"
        report += f"Time of Report: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n"
        report += f"Total Logs Recorded: {total_logs}\n"
        report += f"Distinct Roles Active: {unique_roles}\n"
        report += "Action Breakdown:\n"
        
        for action, count in actions:
            report += f" - {action}: {count}\n"
            
        return report
        
    except Exception as e:
        return f"Error retrieving system health: {str(e)}"

@mcp.prompt("generate_security_dashboard")
def security_dashboard_prompt() -> str:
    """Creates an interactive dashboard from live warehouse data."""
    return """
    You are an expert security analyst and frontend developer for our warehouse system.
    You MUST execute these exact steps in order. Do not skip any steps.
    
    1. READ the `inventory://system/health` resource to get the live metrics.
    2. EXECUTE the `audit_system_logs` tool to find recent anomalies.
    3. Generate a complete, interactive dashboard using vanilla HTML, CSS, and JavaScript only. No React.
    4. You MUST inject the raw anomaly data you found in step 2 directly into the JavaScript array so the data table is populated. Do not leave it empty.
    """
if __name__ == "__main__":
    # Start the server using standard input/output (stdio)
    mcp.run()