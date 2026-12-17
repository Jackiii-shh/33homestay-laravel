# WAHA webhook

Laravel receives WAHA events at `POST /webhooks/waha`. The endpoint is public
for WAHA Docker, exempt from Laravel CSRF, and authenticates each raw request
body with the WAHA `X-Webhook-Hmac` SHA-512 signature. Requests without a
valid signature are rejected before their payload is processed.

## Cloudflare Tunnel configuration

Set the public HTTPS address of the running Cloudflare Tunnel and a separate
random webhook secret in the Laravel server's `.env`:

```dotenv
WAHA_WEBHOOK_URL=https://<current-tunnel-host>/webhooks/waha
WAHA_WEBHOOK_SECRET=<random-secret-at-least-32-characters>
WAHA_BASE_URL=http://127.0.0.1:3000
WAHA_API_KEY=<server-side-waha-api-key>
WAHA_SESSION_NAME=33homestay
```

Generate a secret locally with:

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

The hostname must be the current public Cloudflare Tunnel hostname, and WAHA
Docker must be able to make outbound HTTPS requests to it. Do not send the
secret to the browser or commit it. Changing the tunnel hostname requires
updating `WAHA_WEBHOOK_URL`.

QR pairing does not depend on webhook configuration. If the URL or secret is
missing or invalid, Laravel can still start the existing session and show its
QR, but WAHA events will not sync to the Inbox; the Pengelola page displays a
warning. The webhook endpoint continues to reject requests without a valid
HMAC signature.

When the Pengelola starts the WAHA connection, Laravel configures the session
for `message`, `message.any`, and `session.status` events, signed with the
configured secret and retried by WAHA. Existing sessions are updated in place;
WAHA may briefly stop and start an active session to apply the webhook, but
Laravel does not create another session, log out the account, or delete stored
messages.

## Event handling

- Incoming and outgoing message events are normalized into the existing
  `conversations` and `messages` tables.
- WAHA text events may omit the optional `payload.type`; a non-empty
  `payload.body` is still stored as a text message.
- The existing Pengelola-only WhatsApp Inbox reads those same rows and polls
  for the latest message ID every five seconds. A new message refreshes the
  conversation list and selected history. If a reply draft is present, the
  refresh waits until the draft is cleared rather than discarding it.
- Replies in WAHA conversations are sent server-side through WAHA's
  `/api/sendText`; Meta conversations continue using the existing Graph API
  integration. The Meta 24-hour free-form restriction remains unchanged.
- Outgoing WAHA messages use the existing `messages` table and transition from
  queued/sending to sent or failed. The unique `client_request_id` prevents a
  repeated submission from sending the same request twice. WAHA webhook echoes
  are reconciled with in-flight outgoing messages to avoid duplicate history.
- `payload.fromMe` determines direction and sender type. The WhatsApp message
  ID is stored in the unique `messages.whatsapp_message_id` column, so duplicate
  webhook deliveries and `message`/`message.any` echoes do not create duplicate
  rows.
- `session.status` events are logged and cached for ten minutes.
- The Pengelola page polls session status every five seconds. Each WAHA
  `session.status` event reporting `SCAN_QR_CODE` identifies a QR revision;
  Laravel fetches and caches one QR per revision, while the browser keeps the
  current image until that revision changes or the session status changes.
  WAHA does not expose a QR expiry timestamp through this API, so the page
  does not show an estimated countdown.
- A database failure returns HTTP 500 so WAHA can retry. Invalid signatures
  return HTTP 401. The endpoint does not change the Meta webhook or its routes.

This endpoint accepts server-to-server events only; it does not expose WAHA
credentials to the browser or alter the Meta webhook routes.
