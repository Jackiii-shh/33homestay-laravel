# WhatsApp Business App Coexistence

This project uses Meta Embedded Signup to connect the existing WhatsApp Business
App number to Cloud API. It does not call the phone-number registration endpoint,
so onboarding through this flow does not intentionally migrate the number away
from the mobile Business App.

## Server configuration

Set these variables in the server-side `.env`; never put the App Secret or access
token in browser code:

```dotenv
WHATSAPP_APP_ID=your-meta-app-id
WHATSAPP_APP_SECRET=your-meta-app-secret
WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID=your-embedded-signup-configuration-id
WHATSAPP_WABA_ID=your-verified-waba-id
WHATSAPP_PHONE_NUMBER_ID=your-verified-phone-number-id
WHATSAPP_API_VERSION=v27.0
WHATSAPP_ACCESS_TOKEN=your-existing-system-user-token
WHATSAPP_VERIFY_TOKEN=your-webhook-verification-token
```

`APP_KEY` must also be set because Laravel encrypts the onboarding access token
before storing it. The existing System User token remains in `.env`; onboarding
only stores a new token after Meta verifies the returned WABA, phone number,
Coexistence status, and WABA subscription.

Apply the schema and run the application:

```powershell
php artisan migrate
php artisan serve --host 0.0.0.0 --port 8080
```

Process accepted Coexistence sync batches with a queue worker:

```powershell
php artisan queue:work database --queue=whatsapp-coexistence --tries=3
```

For Embedded Signup, set `APP_URL` to the current public HTTPS tunnel origin
(for example, `https://<current-tunnel-host>.trycloudflare.com`) and open
`/pengelola/whatsapp` through that HTTPS URL, not `localhost` or `127.0.0.1`.
The WhatsApp page redirects to the configured HTTPS origin when opened on a
different host or over HTTP. Its AJAX callbacks are same-origin paths.

Expose the HTTPS application URL to Meta and set the webhook callback to
`https://<public-host>/webhooks/whatsapp`. Do not use an expired or changed tunnel
URL. The callback verification token must match `WHATSAPP_VERIFY_TOKEN`.

## Meta dashboard prerequisites

1. Configure Facebook Login for Business for Embedded Signup using the
   WhatsApp Business App onboarding flow (Coexistence), and set its Configuration
   ID in `WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID`.
2. Add the current tunnel hostname to App Domains and the Facebook Login for
   Business allowed domains. Add the HTTPS WhatsApp launch page to Valid OAuth
   Redirect URIs if required by the Meta configuration. This page uses
   `FB.login()` without a code-defined `redirect_uri`; the Laravel onboarding
   endpoint is a same-origin POST, not an OAuth redirect URI.
3. Configure the app's webhook callback and verify token. Subscribe the app to
   the WABA and enable the Coexistence webhook fields required by Meta:
   `messages`, `account_update`, `history`, `smb_app_state_sync`, and
   `smb_message_echoes`.
4. Ensure the app has the required WhatsApp and business permissions/access for
   the WABA and phone number.

The server subscribes the app to the WABA after successful verification.
Webhook field availability and application permissions still depend on the
Meta dashboard and the app's access level.

## Pengelola onboarding

1. Sign in with the **Pengelola** role and open **Pengelola > WhatsApp**.
   Use the configured public HTTPS URL, not `localhost` or `127.0.0.1`.
   The diagnostics on the page show the browser origin, `APP_URL`, App ID,
   Configuration ID, Facebook SDK state, and `FB.login()` state.
2. Select **Hubungkan WhatsApp Business** and complete Meta's
   `whatsapp_business_app_onboarding` flow.
3. On the phone, confirm the official WhatsApp Business App Coexistence prompts
   and permissions. Do not send an OTP or PIN to Laravel.
4. Wait for the page to report that Meta has validated the connection, then
   select **Periksa Koneksi** to read the current status from Graph API.

The integration is verified only when Meta reports `CONNECTED`,
`is_on_biz_app=true`, and `platform_type=CLOUD_API`. A successful Facebook login
alone is not proof that the phone is connected.

## Optional one-time synchronization

After checking the warning in **Pengelola > WhatsApp**, an authenticated
Pengelola may explicitly request contact synchronization or history
synchronization. These requests are never started automatically by onboarding.
Each request is one-time; if the response is ambiguous, check the displayed
status and do not retry. Meta may also require the phone owner to approve
history sharing in WhatsApp Business App.

The webhook encrypts queued sync payloads at rest. The worker imports contacts
and historical messages idempotently by Meta message ID, then clears the
temporary payload after successful processing. Failed batches retain their
encrypted payload for diagnosis and should not be replayed until the failure is
understood.

## Verify messaging

Send a real message from a personal WhatsApp account to the connected business
number. Confirm the webhook is received, the incoming message is stored, and
the conversation appears in **Pengelola > WhatsApp**. A Pengelola can reply from
the inbox; outgoing messages use the verified integration token when it is
available and otherwise preserve the existing configured credentials.

Contacts and messages that only provide a Business-Scoped User ID (BSUID) are
stored against that identifier when no phone number is available. The Inbox
masks identifiers and replies using the stored phone number or BSUID. Automated
tests mock Meta HTTP requests and never request real synchronization or send
real messages.
