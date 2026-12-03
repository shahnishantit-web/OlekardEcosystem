# Local Mailpit inbox

The Admin Panel inbox reads from the local Mailpit instance through the authenticated Laravel API. The API endpoints require the dedicated `notifications.mailpit.read` permission and an `ADMIN` actor; they do not proxy Mailpit directly to the browser. A migration grants this permission to the `admin` role. Sign out and back in after applying it so the new permission appears in the JWT used by the Admin Panel.

## Docker Compose local services

Start Mailpit with the local Compose override:

```powershell
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d mailpit
```

The SMTP sink listens on `127.0.0.1:1025` and Mailpit's local UI/API on `127.0.0.1:8025`. Ports are bound to loopback. When the API and Horizon run in Compose, the local override points them to `mailpit` and captures outgoing email there.

Open the Admin Panel at `/notifications/mailpit` using a platform Admin account. Other roles are denied by both the admin route gate and the API permission middleware.

## API running directly on the host

Start the same Mailpit container, then set these local variables in `services/api/.env`. From `services/api`, run `php artisan config:clear` and restart the local API process so it picks up the Mailpit URL:

```dotenv
MAIL_MAILER=smtp
MAIL_URL=smtp://127.0.0.1:1025
MAILPIT_BASE_URL=http://127.0.0.1:8025
```

Do not use these local capture settings in production. Mailpit is a development sink and does not deliver mail to real recipients.
