import sqlite3
import time
import pandas as pd
from sklearn.ensemble import IsolationForest
import warnings
warnings.filterwarnings('ignore') # Hides sklearn version warnings

db_path = r"C:\Users\91816\Desktop\guardrail_mcp\warehouse_system.db"

def run_watchdog():
    print("🐕 AI Watchdog started. Monitoring for new traffic every 5 seconds...\n")
    
    while True:
        try:
            conn = sqlite3.connect(db_path)
            
            # 1. Fetch ALL data so the ML model has historical context for its baseline
            df = pd.read_sql_query("SELECT * FROM system_audit_logs", conn)
            
            # 2. Check if there are any new rows that haven't been scored yet
            unscored_df = df[df['ai_anomaly_score'].isnull()]
            
            if not unscored_df.empty:
                print(f"[{time.strftime('%H:%M:%S')}] Found {len(unscored_df)} new records. Processing...")
                
                # Preprocess the numeric columns to handle any empty data
                df['query_duration_ms'] = df['query_duration_ms'].fillna(0.0)
                df['quantity_affected'] = df['quantity_affected'].fillna(0)
                features = ['query_duration_ms', 'quantity_affected']
                
                # 3. Train the tuned model on the entire dataset
                model = IsolationForest(contamination=0.01, random_state=42)
                model.fit(df[features])
                
                # 4. Generate scores (inverting so positive = anomaly)
                df['calculated_score'] = model.decision_function(df[features]) * -1
                
                # 5. Write the scores back to the database for ONLY the new rows
                cursor = conn.cursor()
                for index, row in unscored_df.iterrows():
                    # Find the newly calculated score for this specific log_id
                    new_score = df.loc[df['log_id'] == row['log_id'], 'calculated_score'].values[0]
                    
                    cursor.execute(
                        "UPDATE system_audit_logs SET ai_anomaly_score = ? WHERE log_id = ?",
                        (float(new_score), row['log_id'])
                    )
                
                conn.commit()
                print(f"[{time.strftime('%H:%M:%S')}] Successfully wrote {len(unscored_df)} scores to the database.")
            
            conn.close()
            
        except Exception as e:
            print(f"Watchdog error: {e}")
            
        # Go back to sleep for 5 seconds
        time.sleep(5)

if __name__ == "__main__":
    run_watchdog()