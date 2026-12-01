# php-margus — Aftercare Leaflet Generator

A bilingual (Estonian default, English) web app. A patient picks the
procedure(s) done at the clinic and downloads a colourful, personalised
A5 PDF aftercare leaflet ("voldik").

- Stack: Laravel 13, PHP 8.3+, SQLite, Blade, Breeze, mPDF, endroid/qr-code
- Hosting: cPanel shared hosting; assets are built in CI and only built files are deployed
- Demo clinic: "Lumi Kliinik" (fictional, editable in admin settings)

## Branches

| Branch      | Purpose                                     |
|-------------|---------------------------------------------|
| `main`      | production; changed only by release PRs     |
| `develop`   | integration; auto-deploys to staging        |
| `feature/*` | one task each, from `develop`, PR back into `develop` |

## Docs

- [docs/PLAN.md](docs/PLAN.md): architecture, schema, routes, GDPR
- [docs/TASKS.md](docs/TASKS.md): phased task list
- [docs/PDF_DESIGN.md](docs/PDF_DESIGN.md): the leaflet design system
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): cPanel and GitHub Actions setup
- [AGENTS.md](AGENTS.md): rules for coding agents

## Local development

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
npm ci && npm run build
php artisan serve
```

> Medical content in the seed data is DRAFT and must be reviewed by clinic
> medical staff before use.

## Clinician demonstration

Use the local setup above, sign in with a verified account, and grant it admin
access with `php artisan app:make-admin your-account@example.test`. Open
`/et/clinician` or `/en/clinician`. Use synthetic information only.

```dotenv
DEMO_MODE=true
CLINICIAN_ENABLED=true
CLINICIAN_PROVIDER=openai
OPENAI_API_KEY=
OPENAI_MODEL=gpt-4.1-mini
OPENAI_BASE_URL=https://api.openai.com/v1
OPENAI_TIMEOUT=30
SESSION_DRIVER=database
SESSION_ENCRYPT=true
```

Set `OPENAI_API_KEY` in the server's local `.env`. Use the listed model or its
`gpt-4.1-mini-2025-04-14` snapshot. Other models require Chat Completions,
strict Structured Outputs and support for `temperature`. Use
`CLINICIAN_PROVIDER=fake` for offline development and leave the key empty.
After changing settings, run `php artisan config:clear` and restart the local
server if applicable.

The clinician reviews and can revise each generated leaflet before approving
an A5 or trifold download. Trifold continuations preserve longer content.
Set `DEMO_MODE=false` to restore the normal draft presentation.
