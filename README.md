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

php artisan migrate --seed   # schema + categories + Super Admin
php artisan db:seed --class=DemoSeeder   # optional: demo customers and shops with bookings
composer demo                # local only: drop all tables, migrate, seed defaults + demo (all in one)
composer run dev             # app server + Vite + queue worker + logs
```

The app is then available at http://localhost:8000.

### Demo data

`php artisan migrate --seed` runs the default seeders, which are safe in production: the categories and the first
Super Admin (`AVANTI_ADMIN_EMAIL` / `AVANTI_ADMIN_PASSWORD` in `.env`; locally the password defaults to `password`,
in production the seeder refuses to run without a password of 12+ characters).

`php artisan db:seed --class=DemoSeeder` adds data for trying features locally: 2 customers without a shop and
2 shops, each with an owner and a collaborator (own working hours, only some of the services), with bookings from
Monday of this week to Sunday of next week (past ones completed, no-show or cancelled; future ones confirmed, pending or
cancelled), plus 16 weeks of past visits with 40 more guests (regulars, lapsed, new) for the statistics page
`/gestione/{shop}/statistiche` (owners). The next national holiday is a closure and each owner has next Wednesday afternoon off. It can be re-run at
any time: it never duplicates users or shops, rebuilds the demo bookings around today, sends no e-mails and does not
touch any other data.

To start over from an empty database: `composer demo` (= `php artisan avanti:demo --fresh --force`). It drops every
table of the configured database, migrates and runs both seeders. It only runs with `APP_ENV=local` and refuses a
database whose name ends in `_testing`. You are logged out afterwards (sessions live in the database).

Every account below uses the password **`password`**. Local only: never seed the demo data on a real server.

| Email | Role | Use it to |
|---|---|---|
| `admin@avanti.test` | Super Admin (`migrate --seed`) | Open the admin panel at `/admin` |
| `giulia.bianchi@demo.avanti.test` | Customer, no shop | Search, book, manage "I miei appuntamenti" |
| `luca.verdi@demo.avanti.test` | Customer, no shop | Same as Giulia (a second customer for concurrent tests) |

The six demo shops are all in the province of Foggia, around the Gargano (map search with real clusters). Each has
an owner and a collaborator with a login (own working hours, only some services), same password:

| Shop (town) | Owner | Collaborator |
|---|---|---|
| Barberia Garganica (San Nicandro Garganico; auto-confirm) | `antonio.lombardi@demo.avanti.test` | `michele.desantis@demo.avanti.test` |
| Parrucchiera Stella (San Nicandro Garganico) | `stella.ciavarella@demo.avanti.test` | `anna.giuliani@demo.avanti.test` |
| Nail Studio Aurora (San Nicandro Garganico) | `aurora.mastromatteo@demo.avanti.test` | `ilaria.fania@demo.avanti.test` |
| Studio di Fisioterapia del Gargano (San Nicandro Garganico; health category, manual approval) | `nicola.damiani@demo.avanti.test` | `teresa.lauriola@demo.avanti.test` |
| Hair Lab Apricena (Apricena) | `giuseppe.petrucci@demo.avanti.test` | `martina.zuccarino@demo.avanti.test` |
| Centro Estetico Varano (Cagnano Varano; manual approval) | `lucia.sacco@demo.avanti.test` | `elena.notarangelo@demo.avanti.test` |

Ratings (Phase 7): most demo shops have a few ratings from Giulia, Luca and five reviewer accounts
(`marta.colombo@`, `paolo.esposito@`, `sofia.greco@`, `antonio.marino@`, `elisa.fontana@demo.avanti.test`, same
password). Some have an owner reply, and one rating at Centro Estetico Varano is reported (admin `/admin/ratings`).
Parrucchiera Stella and Hair Lab Apricena stay "Nuovo su Avanti" (under 3 ratings). Invitation e-mails go out at
10:00 for yesterday's visits: `php artisan avanti:rating-invitations`.

Pictures (logo, cover, gallery, staff photos) are optional: see `database/seeders/demo-images/README.md`.

Each shop also has two guest customers without an account (booked by the shop). To try shop creation from
scratch, register a new account at `/registrati`.

### Email

By default `MAIL_MAILER=log`: emails are written to `storage/logs/laravel.log`. To see them in Mailpit, start
Mailpit, set `MAIL_MAILER=smtp` in `.env` and uncomment `MAIL_HOST=127.0.0.1` / `MAIL_PORT=1025`; the inbox is
at http://localhost:8025.

No e-mail at all? Set `AVANTI_SKIP_EMAIL_VERIFICATION=true` in `.env`: new accounts are created already verified
(no link to click), an e-mail change keeps the account verified, and an account still waiting is verified at its
next login. Ignored when `APP_ENV=production`.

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
