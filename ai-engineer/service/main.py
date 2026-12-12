"""Layanan FastAPI klasifikasi intent 33HomeStay. Kontrak mengikuti Project Plan A26-CS026 dan repo Laravel."""
import json, os, secrets, sys, time
from collections import defaultdict, deque
from contextlib import asynccontextmanager
from pathlib import Path
from typing import Any, Optional

from fastapi import Depends, FastAPI, Header, HTTPException, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from pydantic import BaseModel, ConfigDict
from starlette.exceptions import HTTPException as StarletteHTTPException

RAIZ = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(RAIZ / 'model'))
import intent_classifier as IC

BATAS_PER_MENIT = int(os.getenv('AI_RATE_LIMIT_PER_MENIT', '120'))
JALUR_MODEL = os.getenv('AI_MODEL_PATH', str(RAIZ / 'model' / 'model_produksi.joblib'))
STATE = {'artefak': None, 'versi': None}
JEJAK = defaultdict(deque)


@asynccontextmanager
async def lifespan(app):
    try:
        STATE['artefak'] = IC.muat(JALUR_MODEL)
        konfigurasi = RAIZ / 'model' / 'konfigurasi_produksi.json'
        STATE['versi'] = json.load(open(konfigurasi, encoding='utf-8')).get('versi_model') if konfigurasi.exists() else None
    except Exception:
        STATE['artefak'] = None
    yield


app = FastAPI(title='33HomeStay Intent API', version='1.0.0', lifespan=lifespan,
              description='Klasifikasi intent pesan pelanggan. Pesan meragukan atau urusan admin ditandai escalate=true; aplikasi memakai escalate, bukan confidence, untuk mengalihkan ke admin.')


class Masukan(BaseModel):
    text: Any   # tipe dan panjang diperiksa classify() agar kode galat 422 seragam
    model_config = ConfigDict(json_schema_extra={'example': {'text': 'Mau booking kamar AC tanggal 12-14 Januari'}})


class Hasil(BaseModel):
    ok: bool
    intent: str
    confidence: Optional[float] = None
    escalate: bool
    alasan_dialih: Optional[Any] = None
    margin: Optional[float] = None
    skor: Optional[Any] = None
    peringatan: Optional[Any] = None
    extracted_entities: Optional[Any] = None
    entities: Optional[Any] = None   # nama yang dibaca ChatbotService Laravel; sama dengan extracted_entities
    versi_model: Optional[str] = None


def periksa_kunci(x_api_key: Optional[str] = Header(default=None)) -> str:
    kunci = os.getenv('AI_API_KEY', '')
    if not kunci:
        raise HTTPException(503, 'layanan belum dikonfigurasi (AI_API_KEY)')
    if not x_api_key or not secrets.compare_digest(x_api_key, kunci):
        raise HTTPException(401, 'kunci API salah atau tidak ada')
    return x_api_key


def batasi(kunci: str = Depends(periksa_kunci)) -> None:
    sekarang, antrean = time.monotonic(), JEJAK[kunci]
    while antrean and sekarang - antrean[0] > 60:
        antrean.popleft()
    if len(antrean) >= BATAS_PER_MENIT:
        raise HTTPException(429, 'terlalu banyak permintaan, coba lagi sebentar')
    antrean.append(sekarang)


def badan_galat(kode: int, pesan: Any) -> JSONResponse:
    return JSONResponse(status_code=kode, content={'ok': False, 'kode_galat': kode, 'pesan': pesan})


@app.exception_handler(StarletteHTTPException)
async def galat_http(request: Request, exc: StarletteHTTPException):
    return badan_galat(exc.status_code, exc.detail)


@app.exception_handler(RequestValidationError)
async def galat_validasi(request: Request, exc: RequestValidationError):
    return badan_galat(422, 'masukan tidak valid: butuh JSON {"text": "..."}')


@app.post('/api/v1/intent/classify', response_model=Hasil, dependencies=[Depends(batasi)], summary='Klasifikasi intent satu pesan')
def klasifikasi(masukan: Masukan):
    if STATE['artefak'] is None:
        raise HTTPException(503, 'model tidak dapat dimuat')
    hasil = IC.classify(masukan.text, STATE['artefak'])
    if not hasil.get('ok'):
        raise HTTPException(int(hasil.get('kode_galat', 422)), hasil.get('pesan', 'masukan tidak valid'))
    ent = _lengkapi_entitas(hasil.get('extracted_entities'), masukan.text)
    print(f"[INTENT] teks={masukan.text!r} -> {hasil.get('intent')} "
          f"(conf={hasil.get('confidence')}, escalate={hasil.get('escalate')}, "
          f"alasan={hasil.get('alasan_dialih')}, margin={hasil.get('margin')}) entitas={ent}", flush=True)
    return {**hasil, 'entities': ent}


@app.get('/api/v1/health', summary='Status layanan (tanpa kunci)')
def kesehatan():
    if STATE['artefak'] is None:
        raise HTTPException(503, 'model tidak dapat dimuat')
    return {'status': 'ok', 'versi_model': STATE['versi']}

# --- RAG dan ekstraktor (Sel 31) ---
from datetime import date as _date
from service.rag import MesinRAG
from service.ekstrak import ekstrak as _ekstrak
from service import generasi as GEN
from service import retrieval as RT
from service.pahami import pahami as _pahami

STATE['rag'] = None


class MasukanRAG(BaseModel):
    question: Optional[Any] = None
    text: Optional[Any] = None
    history: Optional[Any] = None   # diterima agar cocok dengan Laravel; dokumen RAG tidak memakai riwayat


class MasukanEkstrak(BaseModel):
    text: Optional[Any] = None
    raw_message: Optional[Any] = None
    today: Optional[str] = None     # untuk uji; kosong = tanggal server


def _teks(a, b):
    v = a if isinstance(a, str) and a.strip() else b
    if not isinstance(v, str) or not v.strip() or len(v) > 600:
        raise HTTPException(422, 'teks wajib berupa string 1 sampai 600 karakter')
    return v


RAG_LANGSUNG = float(os.getenv('RAG_LANGSUNG', '0.90'))   # kecocokan setara frasa pemicu: pakai teks owner apa adanya, tanpa Gemini


@app.post('/api/v1/rag/answer', dependencies=[Depends(batasi)], summary='Jawab pertanyaan dari dokumen pengetahuan owner')
def jawab_rag(masukan: MasukanRAG):
    if STATE['rag'] is None:
        STATE['rag'] = MesinRAG()
    pertanyaan = _teks(masukan.question, masukan.text)
    h = STATE['rag'].cari(pertanyaan)
    h['answer_source'] = 'extractive'
    h['retrieval'], h['konteks'] = None, []
    if not (h.get('found_in_docs') and h.get('skor', 0) >= RAG_LANGSUNG):
        kb, mode, info = None, 'dokumen_penuh', 'generasi nonaktif'
        if GEN.aktif():
            kb, mode, info = RT.pilih_konteks(STATE['rag'], pertanyaan)   # embedding + FAISS + TF-IDF; None bila tidak tersedia
        konteks = [e['id'] for e in kb] if kb else [e['id'] for e in STATE['rag'].kb if e.get('tampil')]
        if GEN.aktif():
            print(f"[RAG] retrieval={mode} konteks={konteks if kb else 'semua'} ket={info if not kb else '-'}", flush=True)
        g = GEN.jawab(pertanyaan, kb or STATE['rag'].kb)   # None bila Gemini mati, gagal, atau keluarannya ditolak validasi
        h['retrieval'], h['konteks'] = mode, konteks
        if g is not None:
            h = {**h, 'found_in_docs': g['found_in_docs'], 'answer': g['answer'], 'sumber': g['sumber_id'],
                 'answer_source': g['answer_source'], 'model': g['model'], 'alasan': None if g['found_in_docs'] else 'tidak ada di dokumen'}
    return {'ok': True, **h, 'reply': h['answer']}


class MasukanPahami(BaseModel):
    text: Optional[Any] = None
    history: Optional[Any] = None   # [{role: user|assistant, content: str}] pesan sebelumnya, tanpa pesan terakhir
    today: Optional[str] = None     # untuk uji; kosong = tanggal server (WIB)


@app.post('/api/v1/chat/understand', dependencies=[Depends(batasi)], summary='Baca pesan lanjutan: tipe kamar dan tanggal; minta yang kurang')
def pahami_pesan(masukan: MasukanPahami):
    from datetime import datetime, timedelta, timezone
    try:
        hari = _date.fromisoformat(masukan.today) if masukan.today else datetime.now(timezone(timedelta(hours=7))).date()
    except ValueError:
        raise HTTPException(422, 'today harus YYYY-MM-DD')
    return {'ok': True, **_pahami(_teks(masukan.text, None), masukan.history, hari)}


@app.post('/api/v1/booking/extract', dependencies=[Depends(batasi)], summary='Ekstrak data reservasi dari pesan WhatsApp (tidak menebak)')
def ekstrak_reservasi(masukan: MasukanEkstrak):
    try:
        hari = _date.fromisoformat(masukan.today) if masukan.today else None
    except ValueError:
        raise HTTPException(422, 'today harus YYYY-MM-DD')
    h = _ekstrak(_teks(masukan.text, masukan.raw_message), hari)
    return {'ok': True, 'data': h['extracted'], 'missing_fields': h['missing_fields']}


# --- Tanggal dan jumlah tamu dari ekstraktor untuk `entities` (lapisan layanan; model tidak diubah) ---
def _lengkapi_entitas(entitas, teks):
    """Tambahkan check_in, check_out, guests bila disebut jelas di pesan. Tidak menebak. Dibaca Laravel dari `entities`."""
    from datetime import datetime, timedelta, timezone
    if entitas is not None and not isinstance(entitas, dict):
        return entitas
    try:
        hari = datetime.now(timezone(timedelta(hours=7))).date()   # WIB
        d = _ekstrak(teks, hari)['extracted']
    except Exception:
        return entitas
    tambahan = {k: v for k, v in {'check_in': d.get('check_in'), 'check_out': d.get('check_out'), 'guests': d.get('guest_count'), 'room_type': d.get('room_type')}.items() if v}
    return {**(entitas or {}), **tambahan} if tambahan else entitas
