from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware
import pymysql

app = FastAPI(title="E-Serbisyo Baybay API")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)

def get_db_connection():
    return pymysql.connect(
        host="host.docker.internal",  # Kumokonekta sa XAMPP MySQL sa Windows
        user="root",
        password="",
        database="eserbisyo_db",
        cursorclass=pymysql.cursors.DictCursor
    )

@app.get("/")
def read_root():
    return {"status": "ok", "service": "E-Serbisyo Baybay FastAPI"}

@app.get("/api/health")
def health_check():
    try:
        conn = get_db_connection()
        conn.close()
        return {"api": "running", "database": "connected"}
    except Exception as e:
        return {"api": "running", "database": "error", "detail": str(e)}