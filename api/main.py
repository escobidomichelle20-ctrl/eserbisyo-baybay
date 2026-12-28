from datetime import datetime
from typing import List, Optional
from fastapi import Depends, FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from sqlalchemy import Column, DateTime, Float, Integer, String, Text, create_engine
from sqlalchemy.orm import Session, declarative_base, sessionmaker

# 1. DATABASE CONFIGURATION (SQLite file 'eserbisyo.db' - auto-created)
SQLALCHEMY_DATABASE_URL = "sqlite:///./eserbisyo.db"
engine = create_engine(
    SQLALCHEMY_DATABASE_URL, connect_args={"check_same_thread": False}
)
SessionLocal = sessionmaker(autocommit=False, autoflush=False, bind=engine)
Base = declarative_base()


# 2. DATABASE TABLES (MODELS)
class Resident(Base):
  __tablename__ = "residents"
  id = Column(Integer, primary_key=True, index=True)
  full_name = Column(String(100), nullable=False)
  purok = Column(String(50), nullable=False)
  age = Column(Integer, nullable=False)
  civil_status = Column(String(30), default="Single")
  is_voter = Column(String(10), default="Yes")
  status = Column(String(20), default="Active")
  created_at = Column(DateTime, default=datetime.now)


class DocumentRequest(Base):
  __tablename__ = "document_requests"
  id = Column(Integer, primary_key=True, index=True)
  ref_no = Column(String(30), unique=True, nullable=False)
  resident_name = Column(String(100), nullable=False)
  document_type = Column(String(100), nullable=False)
  fee = Column(Float, default=50.0)
  status = Column(String(30), default="Pending")  # Pending, Ready, Released
  filed_at = Column(DateTime, default=datetime.now)


class ActivityLog(Base):
  """Dito nase-save kung SINO, ANO, at KAILAN nangyari ang bawat galaw"""

  __tablename__ = "activity_logs"
  id = Column(Integer, primary_key=True, index=True)
  sino = Column(String(100), nullable=False)  # Admin Name / Email
  ano = Column(String(100), nullable=False)  # Action Type
  detalye = Column(Text, nullable=True)  # Full description
  kailan = Column(DateTime, default=datetime.now)  # Date & Time


# Create all tables automatically
Base.metadata.create_all(bind=engine)


# Dependency to get DB session
def get_db():
  db = SessionLocal()
  try:
    yield db
  finally:
    db.close()


# Seed initial sample data if database is empty
def seed_data(db: Session):
  if db.query(Resident).count() == 0:
    db.add_all([
        Resident(
            full_name="Juan D. Ramos",
            purok="Purok 1",
            age=34,
            civil_status="Married",
            is_voter="Yes",
        ),
        Resident(
            full_name="Maria L. Santos",
            purok="Purok 3",
            age=27,
            civil_status="Single",
            is_voter="Yes",
        ),
    ])
  if db.query(DocumentRequest).count() == 0:
    db.add_all([
        DocumentRequest(
            ref_no="REQ-2041",
            resident_name="Juan D. Ramos",
            document_type="Barangay Clearance",
            fee=50.0,
            status="Ready",
        ),
        DocumentRequest(
            ref_no="REQ-2040",
            resident_name="Maria L. Santos",
            document_type="Certificate of Indigency",
            fee=0.0,
            status="Pending",
        ),
    ])
  db.commit()


# 3. FASTAPI APP SETUP
app = FastAPI(title="E-Serbisyo Baybay Admin API")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.on_event("startup")
def on_startup():
  db = SessionLocal()
  seed_data(db)
  db.close()


# 4. PYDANTIC SCHEMAS
class LoginRequest(BaseModel):
  email: str
  password: str


class ResidentCreate(BaseModel):
  admin_user: str
  full_name: str
  purok: str
  age: int
  civil_status: str
  is_voter: str


class RequestCreate(BaseModel):
  admin_user: str
  resident_name: str
  document_type: str
  fee: float


class RequestStatusUpdate(BaseModel):
  admin_user: str
  status: str


# Helper function to record SINO, ANO, KAILAN
def log_action(db: Session, sino: str, ano: str, detalye: str):
  new_log = ActivityLog(
      sino=sino, ano=ano, detalye=detalye, kailan=datetime.now()
  )
  db.add(new_log)
  db.commit()


# 5. API ENDPOINTS


@app.post("/api/login")
def admin_login(data: LoginRequest, db: Session = Depends(get_db)):
  # Basic admin check (pwede mong dagdagan ng Admin table sa DB)
  if data.email == "admin@baybay.gov.ph" and data.password == "admin123":
    admin_name = "MAMA delasa (admin@baybay.gov.ph)"
    log_action(
        db,
        sino=admin_name,
        ano="ADMIN_SIGN_IN",
        detalye="Nag-sign in sa Admin Portal",
    )
    return {
        "status": "success",
        "admin_name": admin_name,
        "redirect": "dashboard",
    }
  raise HTTPException(
      status_code=401, detail="Maling email o password ng Admin."
  )


@app.get("/api/dashboard")
def get_dashboard_summary(db: Session = Depends(get_db)):
  pending_count = (
      db.query(DocumentRequest)
      .filter(DocumentRequest.status == "Pending")
      .count()
  )
  ready_count = (
      db.query(DocumentRequest)
      .filter(DocumentRequest.status == "Ready")
      .count()
  )
  total_residents = db.query(Resident).count()
  requests = (
      db.query(DocumentRequest)
      .order_by(DocumentRequest.id.desc())
      .limit(5)
      .all()
  )

  return {
      "pending_requests": pending_count,
      "for_release": ready_count,
      "total_residents": total_residents,
      "recent_requests": requests,
  }


@app.get("/api/residents")
def get_residents(db: Session = Depends(get_db)):
  return db.query(Resident).order_by(Resident.id.desc()).all()


@app.post("/api/residents")
def add_resident(res: ResidentCreate, db: Session = Depends(get_db)):
  new_res = Resident(
      full_name=res.full_name,
      purok=res.purok,
      age=res.age,
      civil_status=res.civil_status,
      is_voter=res.is_voter,
  )
  db.add(new_res)
  db.commit()
  db.refresh(new_res)

  # I-record sa database kung SINO, ANO, at KAILAN
  log_action(
      db,
      sino=res.admin_user,
      ano="ADD_RESIDENT",
      detalye=f"Nagdagdag ng residente: {res.full_name} ({res.purok})",
  )
  return new_res


@app.get("/api/requests")
def get_requests(db: Session = Depends(get_db)):
  return db.query(DocumentRequest).order_by(DocumentRequest.id.desc()).all()


@app.post("/api/requests")
def create_request(req: RequestCreate, db: Session = Depends(get_db)):
  count = db.query(DocumentRequest).count() + 2042
  ref_no = f"REQ-{count}"
  new_req = DocumentRequest(
      ref_no=ref_no,
      resident_name=req.resident_name,
      document_type=req.document_type,
      fee=req.fee,
      status="Pending",
  )
  db.add(new_req)
  db.commit()
  db.refresh(new_req)

  log_action(
      db,
      sino=req.admin_user,
      ano="CREATE_REQUEST",
      detalye=f"Gumawa ng request {ref_no} para kay {req.resident_name}",
  )
  return new_req


@app.put("/api/requests/{req_id}")
def update_request_status(
    req_id: int, update: RequestStatusUpdate, db: Session = Depends(get_db)
):
  req = db.query(DocumentRequest).filter(DocumentRequest.id == req_id).first()
  if not req:
    raise HTTPException(status_code=404, detail="Request not found")

  old_status = req.status
  req.status = update.status
  db.commit()

  # I-record sa database kung SINO, ANO, at KAILAN
  log_action(
      db,
      sino=update.admin_user,
      ano="UPDATE_DOCUMENT_STATUS",
      detalye=(
          f"Binago ang {req.ref_no} ({req.resident_name}) mula '{old_status}'"
          f" papuntang '{update.status}'"
      ),
  )
  return {"status": "updated", "ref_no": req.ref_no, "new_status": req.status}


@app.get("/api/logs")
def get_activity_logs(db: Session = Depends(get_db)):
  """Kinukuha ang lahat ng history kung SINO, ANO, at KAILAN mula sa database"""
  logs = db.query(ActivityLog).order_by(ActivityLog.id.desc()).all()
  return [
      {
          "id": log.id,
          "sino": log.sino,
          "ano": log.ano,
          "detalye": log.detalye,
          "kailan": log.kailan.strftime("%Y-%m-%d %I:%M:%S %p"),
      }
      for log in logs
  ]