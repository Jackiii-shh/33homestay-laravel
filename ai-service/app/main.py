
from fastapi import FastAPI

app = FastAPI(
    title="33HomeStay AI Service",
    description="AI Service for WhatsApp Business Chatbot",
    version="1.0.0"
)


@app.get("/")
def home():
    return {
        "success": True,
        "message": "Welcome to 33HomeStay AI Service"
    }


@app.get("/api/v1/health")
def health_check():
    return {
        "success": True,
        "status": "healthy",
        "service": "33HomeStay AI Service",
        "version": "1.0.0"
    }
