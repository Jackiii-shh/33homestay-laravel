<?php

return [
    // Chatbot AI & Extractor via Anthropic API (opsional). Tanpa key, memakai mode dasar berbasis aturan.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-4-5-20251001'),
        'version' => '2023-06-01',
        'timeout' => 30,
    ],

    // Layanan REST API FastAPI Tim AI Engineer (/api/v1/intent/classify, /rag/answer, /booking/extract)
    'fastapi' => [
        'url' => rtrim((string) env('FASTAPI_URL', ''), '/'),
        'key' => env('FASTAPI_KEY', ''),
        'timeout' => (int) env('FASTAPI_TIMEOUT', 15),
        'confidence_threshold' => (float) env('FASTAPI_CONFIDENCE_THRESHOLD', 0.60),
    ],

    // Dasbor Interaktif Pemantauan Bisnis Tim Data Science (Embed Streamlit)
    'streamlit' => [
        'url' => env('STREAMLIT_URL', ''),
    ],
    // Konfigurasi WhatsApp Chatbot
    'whatsapp' => [
        'app_id' => env('WHATSAPP_APP_ID', '2419303838605496'),
        'embedded_signup_config_id' => env('WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID', '1094420696959871'),
        'waba_id' => env('WHATSAPP_WABA_ID', '3941210292858326'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION'),
    ],

    // WAHA (WhatsApp HTTP API) — self-hosted via Docker
    'waha' => [
        'base_url' => rtrim((string) env('WAHA_BASE_URL', 'http://127.0.0.1:3000'), '/'),
        'api_key'  => env('WAHA_API_KEY', ''),
        'session'  => env('WAHA_SESSION_NAME', '33homestay'),
        'webhook_url' => env('WAHA_WEBHOOK_URL', ''),
        'webhook_secret' => env('WAHA_WEBHOOK_SECRET', ''),
        'timeout'  => 15,
    ],
];
