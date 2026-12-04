# GateKeeper

Keeps track of who has access to which application in which environment, and makes sure every access is removed again.

- **Admin** (emails in `ADMIN_EMAILS`) manages users, environments (local, uat, preview, production, general…) and applications (GitHub, phpMyAdmin, our apps…), sets **one responsible person per environment + application**, and sees every request with filters, a CSV export and an **ISO/IEC 42001 access control register** (Excel).
- **Users** log in with a code sent to their email (no passwords; only users the admin created can log in), request access to an environment + application with an end date and a reason, and follow their requests.
- **Responsible people** get an email with a link to the request, approve or reject it (the requester is emailed), and **close** it once they removed the access.
- A **daily cron** expires requests nobody decided before the end date and emails each responsible person one reminder a day listing the approved access past its end date, until they close it.

| Part | Stack |
|---|---|
| `backend/` | PHP 8.3, Symfony 7.4 LTS, Doctrine ORM 3, SQLite, Symfony Mailer (Twig emails) |
| `frontend/` | Vue 3, Vite, Vue Router, Pinia, Tailwind CSS 4 (built into `backend/public/app`) |

## Request statuses

```
pending ──approve──▶ approved ──close──▶ closed
   │ reject ─▶ rejected
   │ cancel (requester) ─▶ cancelled
   └ end date passed (cron) ─▶ expired
```
`approved` with an end date in the past shows as **Overdue**, and its responsible person gets the daily reminder.

Rules:
- You can only request combinations that have a responsible person, and only one open (pending/approved) request per combination.
- The responsible person can approve or reject their own request.
- Admins can approve, reject or close any request, their own included.
- When the admin assigns another responsible person, open requests move to them and they get an email.
- Users, environments and applications with history cannot be deleted. Deactivate them instead.

## ISO/IEC 42001 access control register

**All requests → Export ISO 42001 register** downloads an Excel workbook for the requests matching the current filters:

| Sheet | Contents |
|---|---|
| Summary | Purpose, generated on/by, filters, figures (active, overdue, removed, self-approved…) and a mapping to ISO/IEC 42001:2023 (7.5.3, A.3.2, A.4, A.7) and ISO/IEC 27001:2022 (A.5.3, A.5.15, A.5.16, A.5.18) |
| Access register | One row per request: user, environment, application, justification, access owner, status, access until, decision and who made it, self-approved, removal and days past the end date |
| Audit trail | Every logged action with who did it and when |
| Access owners | The responsible person per environment + application |
| Users | All users, active and administrator flags |

Access levels (privileged access) and periodic access reviews are not recorded by the application; the Summary says so.

## Setup (inside the `fairgate-web` container)

```bash
docker exec -it fairgate-web bash
cd /var/www/html/gatekeeper/backend

cp .env .env.local                 # then edit .env.local (see below)
composer install
mkdir -p var
php bin/console doctrine:migrations:migrate -n   # creates/updates the tables (applies committed migrations)

# Apache runs as www-data and must be able to write var/ (see Troubleshooting)
chown -R www-data:www-data var && chmod -R u+rwX,g+rwX var
```

Requires the PHP `pdo_sqlite` extension (e.g. `apt install php-sqlite3`).

> `doctrine:migrations:diff` is a development-only step: run it on your dev machine after changing an entity, commit the generated file in `backend/migrations/`, and run `migrate` on the server. Do not run it during server setup.

`.env.local`:
```dotenv
APP_ENV=prod
APP_SECRET=<random 32+ chars, e.g. from: php -r 'echo bin2hex(random_bytes(16));'>
APP_URL=https://gatekeeper.example.com          # used for links in emails, no trailing slash
ADMIN_EMAILS=you@example.com,other.admin@example.com
MAILER_DSN=smtp://user:pass@smtp.example.com:587
MAILER_FROM="GateKeeper <gatekeeper@example.com>"
```

Build the frontend (on the host, Node 20+):
```bash
cd gatekeeper/frontend
npm install
npm run build        # outputs to ../backend/public/app
```

### Apache vhost

Point a vhost at `backend/public` (the shipped `.htaccess` sends everything that is not a file to Symfony, and Symfony serves the Vue app for every non-`/api` page). Add it to `~/Fairgate/app.conf` and map the port in `docker-compose.yml`:

```apache
Listen 95
<VirtualHost *:95>
    DocumentRoot /var/www/html/gatekeeper/backend/public
    <Directory "/var/www/html/gatekeeper/backend/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```
```yaml
    ports:
      - "8095:95"
```
`var/` must be writable by the web server user `www-data` (SQLite database, sessions, cache, logs). After changing the vhost, reload Apache: `docker exec fairgate-web apache2ctl graceful`.

### Daily cron

```cron
0 9 * * * cd /var/www/html/gatekeeper/backend && php bin/console app:requests:daily >> var/log/cron.log 2>&1
```
Running it more than once a day is safe: a request gets at most one reminder per day.

## Deploying updates (`deploy.sh`)

After the first setup above, `deploy.sh` in the project root brings a server up to date with one command:

```bash
./deploy.sh                 # deploys main
BRANCH=release ./deploy.sh  # deploys another branch
WEB_USER=apache ./deploy.sh # web server user for var/ (default www-data)
```

It stops at the first step that fails, and runs these in order:

| Step | Command |
| --- | --- |
| 1. Update the code | `git pull --ff-only origin <branch>` |
| 2. PHP dependencies | `composer install --no-dev --optimize-autoloader` |
| 3. Autoloader | `composer dump-autoload --optimize --classmap-authoritative --no-dev` |
| 4. Symfony cache | `php bin/console cache:clear --env=prod --no-debug` |
| 5. Database | `php bin/console doctrine:migrations:migrate --no-interaction --env=prod` |
| 6. Frontend dependencies | `npm install` (in `frontend/`) |
| 7. Frontend build | `npm run build` (outputs to `backend/public/app`) |

Notes:
- It runs `php`, `composer` and `npm` from the machine it is started on, so all three must be available there. If PHP only exists in the `fairgate-web` container and Node only on the host, run the backend steps in the container and the frontend steps on the host instead (see Setup).
- `git pull --ff-only` refuses to merge. If the server has local changes or has diverged from the remote, the script stops before changing anything else.
- Migrations change the database. Copy `backend/var/data.db` before a deploy that adds one; the file is the whole database.
- Run as root, the script gives `backend/var/` back to the web user afterwards. Run as a normal user, it prints the `chown` command to run, because cache files created by another user cause the "readonly database" error (see Troubleshooting).
- `--no-dev` leaves out PHPUnit, so run the tests (see Tests) on a development machine, not on the server.
- The first time, make sure the file is executable (`chmod +x deploy.sh`). It is stored that way in git.

## Development

```bash
# backend
php bin/console cache:clear
# frontend with hot reload; /api is proxied to the backend (default http://localhost:8095)
cd frontend && VITE_API_TARGET=http://localhost:8095 npm run dev
```

Catch emails locally with Mailpit:
```bash
docker run -d --name gatekeeper-mailpit --network <the tether network> -p 8025:8025 axllent/mailpit
# .env.local: MAILER_DSN=smtp://gatekeeper-mailpit:1025   → open http://localhost:8025
```

## Tests

```bash
cd backend
php vendor/bin/phpunit
```
Functional tests cover the OTP login (wrong, expired, reused and brute-forced codes; unknown emails get the same answer), access rules (401/403, CSRF header), the request lifecycle and its permission rules, reassignment, admin filters and CSV export, and the daily cron (expiry, one digest per person, no second email on the same day).

## Troubleshooting

### `SQLSTATE[HY000]: General error: 8 attempt to write a readonly database`

Apache runs as `www-data`, but `backend/var/` (or `var/data.db`) belongs to another user, often `root` after unzipping, copying or running a console command as root. SQLite needs to write both the database file **and** the `var/` folder, because it creates a journal file next to the database on every write.

Fix it inside the container (use the project's path):
```bash
docker exec fairgate-web bash -c 'cd /var/www/html/gatekeeper/backend && chown -R www-data:www-data var && chmod -R u+rwX,g+rwX var'
```
Check: `docker exec -u www-data fairgate-web touch /var/www/html/gatekeeper/backend/var/.w` must work.

To keep it from coming back:
- Run console commands as `www-data`, so new cache, log and database files get the right owner:
  `docker exec -u www-data fairgate-web php /var/www/html/gatekeeper/backend/bin/console cache:clear`
- After moving, copying or unzipping the project, run the fix above again. If the copy was made as root, also give the project files back to your own user so you can edit and build them:
  `docker exec fairgate-web chown -R 1000:1000 /var/www/html/gatekeeper` (then the `var` fix above).

### "Not Found" from Apache after changing the vhost

Apache only reads `app.conf` when it starts. Reload it: `docker exec fairgate-web apache2ctl graceful`. Also check the port is mapped in `docker-compose.yml`; changing a port mapping needs `docker compose up -d web`.

### "Too many login codes requested. Try again later."

At most 5 codes per email and 20 per IP address are sent in 15 minutes (`config/packages/framework.yaml`). Locally every request comes from the Docker gateway IP, so all users share the 20. Wait 15 minutes, or reset the counters:
```bash
docker exec -u www-data fairgate-web php /var/www/html/gatekeeper/backend/bin/console cache:pool:clear cache.rate_limiter
```

## API overview

All endpoints take and return JSON. Calls that change data need the `X-Requested-With: XMLHttpRequest` header.

| Method | Path | Who |
|---|---|---|
| POST | `/api/auth/request-otp` `{email}` | anyone |
| POST | `/api/auth/verify-otp` `{email, code}` | anyone |
| GET | `/api/auth/me` | anyone |
| POST | `/api/auth/logout` | user |
| GET | `/api/catalog` | user |
| POST | `/api/requests` `{environmentId, applicationId, endDate, description}` | user |
| GET | `/api/requests/mine`, `/api/approvals` | user |
| GET | `/api/requests/{id}` | requester, responsible, admin |
| POST | `/api/requests/{id}/approve\|reject\|close\|cancel` `{note?}` | see rules |
| GET/POST/PUT/DELETE | `/api/admin/users`, `/api/admin/environments`, `/api/admin/applications` | admin |
| GET/PUT | `/api/admin/responsibilities` `{environmentId, applicationId, userId\|null}` | admin |
| GET | `/api/admin/requests?environment=&application=&user=&approver=&status=&from=&to=&q=&page=` | admin |
| GET | `/api/admin/requests/export` (same filters, CSV) | admin |
| GET | `/api/admin/requests/export-iso` (same filters, .xlsx access control register) | admin |
