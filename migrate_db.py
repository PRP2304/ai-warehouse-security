import sqlite3

db_path = r"C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db"

try:
    conn = sqlite3.connect(db_path)
    cursor = conn.cursor()
    
    # Add a new column to store the AI's math.
    # We use REAL because the anomaly score is a floating-point decimal.
    cursor.execute("ALTER TABLE system_audit_logs ADD COLUMN ai_anomaly_score REAL;")
    
    conn.commit()
    conn.close()
    print("✅ SUCCESS: ai_anomaly_score column added to the database!")
except Exception as e:
    print(f"Error: {e}")