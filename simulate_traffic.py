import sqlite3
import random
import time
from datetime import datetime

# Connect to the exact same database the PHP dashboard is reading
db_path = r"C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db"

def inject_traffic(num_events=50):
    print(f"Connecting to database at {db_path}...")
    try:
        conn = sqlite3.connect(db_path)
        cursor = conn.cursor()
        
        actions = ['ITEM_ADD', 'STOCK_CHECK', 'DB_BACKUP']
        roles = ['admin', 'worker', 'guest', 'api_service']
        
        print(f"Injecting {num_events} live events. Watch your dashboard! 🚀\n")
        
        for i in range(num_events):
            timestamp = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
            role = random.choice(roles)
            action = random.choice(actions)
            qty = random.randint(1, 500)
            
            # 10% chance of generating a slow query anomaly for the dashboard table
            is_anomaly = random.random() > 0.90 
            latency = random.uniform(2000.0, 5000.0) if is_anomaly else random.uniform(5.0, 80.0)
            ip = "103.45.22.10" if is_anomaly else f"192.168.1.{random.randint(10, 200)}"
            
            cursor.execute('''
                INSERT INTO system_audit_logs 
                (timestamp, user_role, action_type, item_category, quantity_affected, query_duration_ms, ip_address)
                VALUES (?, ?, ?, 'SIMULATION', ?, ?, ?)
            ''', (timestamp, role, action, qty, latency, ip))
            
            # Sleep for 0.2 seconds between inserts so you can see the dashboard update organically
            time.sleep(0.2)
            
            if (i + 1) % 10 == 0:
                print(f"Inserted {i + 1}/{num_events} records...")
                
        conn.commit()
        conn.close()
        
        print("\n✅ SUCCESS: Traffic injection complete!")
        
    except Exception as e:
        print(f"❌ Error simulating traffic: {str(e)}")

if __name__ == "__main__":
    inject_traffic(50)