# Tanza e-Services

Residents of Tanza, Cavite apply for municipal services, pay fees, and track requests online. Staff review them in one place.

This is a test version. It is not an official website of the municipality. [PLAN.md](PLAN.md) says what to build and why. [IMPLEMENTATION.md](IMPLEMENTATION.md) says how it is built.

## Run it locally

You need PHP 8.3 or later (with `pdo_pgsql`, `gd`, `intl`, and `sodium`), Composer, Node 22, and Docker.

```sh
composer setup    # installs everything, starts PostgreSQL, loads sample data
composer serve    # http://127.0.0.1:8000
php artisan queue:work    # in a second terminal, sends email and SMS
```

Email, SMS, and verification codes are written to `storage/logs/laravel.log`. No real message is sent and no money moves.

### Sample accounts

Every password is `password`.

| Log in at | Email |
|---|---|
| `/login` | `juan@example.com` (verified), `resident.b@example.com` (not verified) |
| `/staff/login` | `tanza-id@example.com`, `civil-registry@example.com`, `business-permit@example.com`, `file-report@example.com` |
| `/staff/login` | `treasury@example.com`, `admin@example.com` |

Staff also need a two-step code. Add this key to an authenticator app: `TANZADEMOTANZADEMOTANZADEMOTANZA`. All sample staff share it.

To test amilyar, look up `TD-07-0099999`.

## Test it

```sh
composer test     # rules, access, and payments
npm run build && npm run e2e    # all five launch services in a browser, plus accessibility
```

The first browser run needs `npx playwright install chromium`.

## Where things are

| Path | What it does |
|---|---|
| `app/Services/RequestWorkflow.php` | The only code that changes a request's status |
| `app/Services/PaymentProcessor.php` | The only code that marks a bill as paid |
| `app/Services/DocumentStore.php` | Checks, encrypts, and reads uploaded files |
| `app/Contracts`, `app/Drivers` | Payment, SMS, and file scan providers |
| `database/data/catalog.json` | First load of services, offices, and barangays |
| `prototype/` | The original clickable prototype |

After you add an icon to a view, run `node scripts/icons.mjs`.

## Connect a real provider

1. Write a class in `app/Drivers` that implements the interface in `app/Contracts`.
2. Add it to `DRIVERS` in `app/Providers/AppServiceProvider.php`.
3. Set its name in `.env`, such as `TANZA_PAYMENT_DRIVER`.

The gateway must send its confirmations to `/webhooks/payments`. The test providers refuse to run in production.

## Go live

`php artisan tanza:preflight` lists what still blocks a launch. On the server:

- Set PHP's `upload_max_filesize` to 12M and `post_max_size` to 100M.
- Run `php artisan migrate --force` and `php artisan db:seed --force`. Never load `DemoSeeder`.
- Create the first administrator with `php artisan tanza:admin email@tanza.example "Full Name"`.
- Keep `php artisan queue:work` running, and run `php artisan schedule:run` every minute.
- If the site is behind a load balancer, configure trusted proxies so rate limits see real addresses.

## Back up and restore

```sh
BACKUP_PASSPHRASE=... scripts/backup.sh
BACKUP_PASSPHRASE=... DB_DATABASE=empty_db scripts/restore.sh backups/file.tar.enc restored/
```

**Keep a separate copy of `APP_KEY` from `.env`.** Uploaded documents and two-step keys cannot be read without it, even from a good backup. Documents on S3 are not in this backup, so turn on versioning for the bucket.
