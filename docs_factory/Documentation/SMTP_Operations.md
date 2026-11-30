# Production SMTP relay

Application email uses the shared `send_app_email()` helper. Production PHP
`mail()` invokes msmtp synchronously; success means the relay accepted the message,
not that it arrived in the recipient's inbox. There is no local mail queue or
automatic retry. Development (`APP_ENV=development`) continues to simulate email
in the session banner without contacting a mail server.

## Runtime settings

Keep these settings in the VPS `/var/www/html/.env`, owned by root with mode `600`:

| Variable | Setting |
| --- | --- |
| `SMTP_HOST` | `us-vir-1.mailcraft.io` |
| `SMTP_PORT` | `465` |
| `SMTP_USER` | `georgemarkle@hoakit.com` |
| `SMTP_PASSWORD` | Provider password; never put it in source, commands, or logs |
| `SMTP_FROM` | `georgemarkle@hoakit.com` |

Compose loads this file at container creation. Restarting an existing container
does **not** refresh its environment: recreate it after changing settings.
With `APP_ENV=production` injected by Compose, the PHP configuration loader uses
the runtime environment without opening the root-owned dotenv file. Local
installations still load a readable `.env` when production mode is not injected.
Do not print `.env`, `docker compose config`, container environments, or the
generated msmtp configuration while troubleshooting.

At startup the image validates these settings and writes `/etc/msmtprc` outside
the document root, owned by www-data:www-data with mode `600` (msmtp requires
its private configuration to belong to the calling user). Missing or invalid
production settings prevent startup rather than silently dropping messages.
msmtp uses authenticated implicit TLS, STARTTLS disabled, certificate/hostname
verification enabled, and the system CA bundle. No SMTP debug/message log is
enabled. The configured mailbox supplies both From and the envelope sender;
contact visitors and submitting authors remain in Reply-To.

Contact links preserve the originating page in a validated local `return_url`.
After successful sending, the contact page shows a return button (Home if no
valid origin is available), clears the name, email, subject, and message fields,
and disables Send.
Send is also disabled while a request is pending. Failed requests preserve the
fields and allow retry. Successful sending displays "Success! Your message has
been sent." for three seconds, then navigates to the validated return destination.
The return button remains available during that interval.
Production Turnstile verification never permits the local-development bypass,
even if its environment flag is enabled or the reverse proxy connects over
loopback. Keep `TURNSTILE_ALLOW_LOCAL_BYPASS=0` on the VPS.

Contact messages include the signed-in user ID and active workspace association
ID in the subject, or `unknown` when unavailable. The association is diagnostic
context, not proof of authorization. Visitors can attach up to four files, with
a combined unencoded size of 6,000,000 bytes by default. Change
`$contact_attachment_max_bytes` in `docs_factory/config.php` to adjust the
limit; the browser display and server validation use the same setting. Email
base64 encoding increases attachment size by roughly one third, so confirm the
relay and receiving mailbox allow the resulting message size. Set PHP
`upload_max_filesize` to at least the attachment limit, `post_max_size` higher
than that limit to allow multipart overhead and form fields, and
`max_file_uploads` above the maximum file count. Proxy and web-server request
limits must also allow the multipart request. Smaller infrastructure limits can
reject an upload before the application sees it. In development, contact emails
with attachments omit their bodies from the simulated email log and banner.
The production Docker image sets contact-specific PHP limits of 8 MiB per file
and 10 MiB per request, and an Apache request limit of 10 MiB, in
`docker/contact-upload.conf`. Rebuild and recreate the web container to apply
that configuration. If raising the application limit beyond these allowances,
raise the infrastructure limits as well; proxy and relay limits remain separate.

`.dockerignore` excludes `.env` and `.env.*` from images/build context.
Deployment excludes these files from synchronization and keeps them mode `600`.
Apache denies HTTP requests to dotenv files and the `docker/` support directory.
Verify the public denial after changes to Apache or proxy configuration.

## Deployment and validation

From `/var/www/html` on the VPS, after deploying the code and `.dockerignore`:

```sh
chmod 600 .env
docker image tag html-web:latest html-web:smtp-rollback
docker compose -f docker-compose.prod.yml build web
docker compose -f docker-compose.prod.yml up -d --no-deps web
docker compose -f docker-compose.prod.yml ps
docker exec --user www-data hoa_web test -r /etc/msmtprc
docker exec hoa_web php -r 'echo ini_get("sendmail_path"), PHP_EOL;'
docker exec hoa_web php /var/www/html/docker/check-smtp.php
curl -sS -o /dev/null -w '%{http_code}\n' https://hoakit.org/.env
```

The last HTTP check must return `403` (or a deliberately configured `404`), never
file content. The probe verifies the server certificate and authenticates, then
quits: it sends no email. It prints only a fixed success/failure message.
Do not use actual contact, registration, or password-reset submissions as a test
until the user approves a recipient. Afterwards, verify inbox delivery and
Reply-To behavior separately; authentication alone cannot prove delivery.

Build failures do not replace the running container. If startup fails after
recreation, preserve the runtime data and `.env`, tag `html-web:smtp-rollback`
back to `html-web:latest`, and run the same `up` command with `--no-build
--force-recreate`. Do not use `down -v`. Recheck health and investigate configuration
without exposing credentials.

## Local regression checks

```sh
php docs_factory/tests/run_tests.php smtp_config
php docs_factory/tests/run_tests.php email_delivery
php docs_factory/tests/run_tests.php contact_page
php docs_factory/tests/run_tests.php contact_submission
php docs_factory/tests/run_tests.php contact_navigation
php docs_factory/tests/contact_upload_test.php
node docs_factory/tests/contact_send_ui_test.js
node docs_factory/tests/contact_attachments_ui_test.js
bash -n deploy.sh
sh -n docker/entrypoint.sh
```

The email tests disable PHP's native mail transport and substitute a fixture stub;
they never contact the provider.
The contact tests exercise multipart uploads with a local mock mail transport,
limit enforcement, valid messages, relay failures, and invalid reply addresses.
