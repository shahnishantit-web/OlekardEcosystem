# POC SMS OTP delivery through private Mailpit inboxes

The Mailpit OTP adapter is off by default. It activates only when `MAILPIT_SMS_ENABLED=true`, `APP_ENV=staging` (or local/testing), and an exact E.164 destination is present in the protected `MAILPIT_SMS_ROUTES` JSON file. Production is hard-blocked in the service provider. Unlisted destinations continue through the existing OTP stub. OTP generation, expiry, single-use consumption, resend cooldowns, hourly limits, and attempt limits remain in `OtpService`.

For isolated POC onboarding without an SMS/email gateway, registration uses `POC_REGISTRATION_OTP` (default `999999`) in `local`, `testing`, and `staging`. PIN reset continues to use its separate configured POC code. Production and all other OTP challenge types continue to use random codes. Do not set `APP_ENV=staging` on a production deployment.

## Client tester topology

Provision one Mailpit instance, data volume, inbox password file, and HTTPS hostname per tester. Do not point client testers at the internal Admin Mailpit instance.

- Create the private Docker network once: `docker network create olekard-mailpit-private`.
- Create a per-tester auth file, using the same username/password the tester will enter in their browser. On an Ubuntu EC2 host with `apache2-utils` installed:

  ```sh
  sudo install -d -m 700 /etc/olekard/mailpit/auth /var/lib/olekard/mailpit
  sudo htpasswd -cm /etc/olekard/mailpit/auth/<tester-key>.htpasswd <inbox-username>
  ```

  `htpasswd -m` prompts for the password instead of putting it in shell history. Mailpit accepts APR1 password hashes, and the same file can protect its UI/API and the Nginx proxy. Mailpit documents that UI and API share the same authentication settings ([Mailpit HTTP authentication](https://mailpit.axllent.org/docs/configuration/http/), [password-file formats](https://mailpit.axllent.org/docs/configuration/passwords/)).

- Create a private per-tester data directory and env file. Example values (replace the tester key, host, port, and paths):

  ```dotenv
  MP_INSTANCE_KEY=mailpit-client-a
  MP_SMTP_ALIAS=mp-client-a
  MP_INBOX_HOST=inbox-client-a.example.test
  MP_UI_PORT=19025
  MP_DATA_DIR=/var/lib/olekard/mailpit/client-a
  MP_AUTH_FILE_HOST=/etc/olekard/mailpit/auth/client-a.htpasswd
  ```

  Set the env file to mode `0600`, create the data directory owned by the Mailpit container user, and make the hashed auth file readable by both Nginx and Mailpit. The Compose template publishes only the UI on `127.0.0.1`; SMTP remains on the private Docker network and neither port should be opened in the EC2 security group.

- Start that tester's isolated instance:

  ```sh
  docker compose --project-name mailpit-client-a \
    --env-file /etc/olekard/mailpit/client-a.env \
    -f deploy/mailpit/docker-compose.tester.yml up -d
  ```

- Add one Nginx HTTPS server block from `deploy/mailpit/nginx-mailpit-server.conf.template`. Replace the hostname, TLS certificate paths, auth-file path, and loopback UI port. The server-level `auth_basic` protects the complete path tree, including `/api/`; the same Authorization header is passed to Mailpit, so its UI/API check is also enforced. DNS for the hostname must point to the EC2 instance and the certificate must cover that hostname. Reload Nginx after `nginx -t` succeeds. Share the resulting `https://<inbox-host>/` URL and the independent inbox username/password through the client's agreed secure channel.

## Allowlisted SMS routing

Store a protected JSON route file on the API host, then mount it read-only into both `api` and `horizon` using `deploy/mailpit/docker-compose.api-poc.yml`. The API container runs as `www-data`; make the route file readable to that UID without making it world-readable. Example structure:

```json
{
  "+26770000001": {
    "instance": "mailpit-client-a",
    "host": "mp-client-a",
    "port": 1025,
    "recipient": "sms-inbox@client-a.poc.invalid",
    "subject": "POC SMS · Verification code"
  }
}
```

Use only consented demo phone numbers and assign each number to exactly one tester's `host` alias and recipient. The route map is the allowlist. It contains no SMTP or inbox passwords. Never add a client number to the internal Admin/shared inbox route. Configure the Admin internal Mailpit credentials and the protected route-file host path in the deployment environment, then run the API with the POC overlay. Keep `APP_ENV=staging`; production will ignore the adapter even if its flag is mistakenly set.

After deploying the API image, apply Laravel migrations with `php artisan migrate --force`, then recreate API and Horizon with the POC overlay so they read the mounted route file and Mailpit settings. The cleanup migration deletes any existing encrypted `identity.otp.*` message previews. New OTP delivery-log entries contain only safe metadata; the plaintext code is sent only to the assigned tester's private Mailpit inbox.

## Tester journey

1. The tester requests a verification code in the Customer or Agent app using their assigned demo phone number.
2. The tester opens their private HTTPS inbox link and signs in with that inbox's separate credentials.
3. They copy the code from the `POC SMS · Verification code` message and enter it in OleKard before the normal OTP expiry and attempt limits.

The Admin notification delivery log records delivery status and a provider reference, but not the OTP or message body. Client tester messages are never copied into the internal Admin inbox. The Admin Mailpit instance remains separate for internal email/POC inspection.
