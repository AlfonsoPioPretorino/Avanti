# Avanti

Avanti ("Avanti il prossimo!") is a multi-tenant web app for booking appointments with local businesses in
Italy: barbers, hair & beauty salons, medical and dental practices, physiotherapists and anyone who works by
appointment. Customers search for a shop and book online; shops manage their calendar, services, staff and
customers; platform admins manage shops from a Filament panel. The UI is Italian-first, times are stored in UTC
and shown in `Europe/Rome`, and the stack is kept small enough to run on a 1 vCPU / 1 GB VPS (Laravel, Livewire,
Tailwind, MySQL; queue, cache and sessions on the database).

## Requirements

- PHP 8.4+ with `intl`, `pdo_mysql`, `gd`, `bcmath`
- Composer 2
- Node.js 22+ and npm (only to build assets; not needed at runtime)
- MySQL 8
- Optional: [Mailpit](https://mailpit.axllent.org/) to preview outgoing emails

## Local setup

```bash
git clone <repo-url> avanti && cd avanti
composer install
npm install
cp .env.example .env
php artisan key:generate

# Create the databases (dev + tests); adjust user/password to your MySQL setup
mysql -h 127.0.0.1 -u root -e "CREATE DATABASE avanti CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
                               CREATE DATABASE avanti_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

php artisan migrate --seed   # schema + categories + base accounts
php artisan db:seed --class=DemoSeeder   # optional: 3 realistic demo shops with appointments
composer run dev             # app server + Vite + queue worker + logs
```

The app is then available at http://localhost:8000.

### Demo data

`migrate --seed` creates the categories and three accounts (password `password`):
`admin@avanti.test` (Super Admin, `/admin`), `cliente@avanti.test` (use it to create a shop) and
`utente@avanti.test` (plain customer).

`DemoSeeder` adds three invented shops: a barber in Milano, a beauty centre in Bologna (manual approval, so it has
pending requests) and a physiotherapy studio in Roma. Each has an owner, staff, opening hours with breaks, a holiday
closure, services, eight demo customers and about two weeks of past and two weeks of future appointments. Logins are
`*@demo.avanti.test` with password `password`; the command prints the full list with links. It can be re-run at any
time: it never duplicates users or shops, rebuilds the demo appointments around today, sends no e-mails and does not
touch any other data.

### Email

By default `MAIL_MAILER=log`: emails are written to `storage/logs/laravel.log`. To see them in Mailpit, start
Mailpit, set `MAIL_MAILER=smtp` in `.env` and uncomment `MAIL_HOST=127.0.0.1` / `MAIL_PORT=1025`; the inbox is
at http://localhost:8025.

## Quality

```bash
composer test        # Pest (runs on MySQL `avanti_testing`, see phpunit.xml)
composer lint        # Pint, check only
composer format      # Pint, fix
composer analyse     # Larastan (phpstan.neon, level 6)
```

The same checks run on GitHub Actions (`.github/workflows/ci.yml`) for every push and pull request.

## Documentation

| Doc | What |
|---|---|
| [`context.md`](context.md) | Vision, constraints, Decisions log (source of truth) |
| [`docs/01-PRODUCT-SPEC.md`](docs/01-PRODUCT-SPEC.md) | MVP scope and features |
| [`docs/02-ARCHITECTURE.md`](docs/02-ARCHITECTURE.md) | Stack, tenancy, time handling, security |
| [`docs/03-DATA-MODEL.md`](docs/03-DATA-MODEL.md) | Tables, columns, enums |
| [`docs/04-BOOKING-ENGINE.md`](docs/04-BOOKING-ENGINE.md) | Slot calculation, locking, DST rules |
| [`docs/05-ROADMAP.md`](docs/05-ROADMAP.md) | Phases and task checklist |
| [`docs/06-UI-GUIDELINES.md`](docs/06-UI-GUIDELINES.md) | Brand, layout, Italian copy rules |
| [`CLAUDE.md`](CLAUDE.md) | Working rules for Claude Code |

## Troubleshooting

- **`composer install` fails with "Could not authenticate against github.com"**: an invalid or expired GitHub
  token is stored in `~/.composer/auth.json` (or `~/.config/composer/auth.json`). Remove the `github-oauth` entry
  or refresh it with `composer config --global --auth github-oauth.github.com <new-token>`.
- **Tests fail with "Unknown database 'avanti_testing'"**: create the test database (see Local setup).
