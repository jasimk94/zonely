# Zonely: Subdomain & Mail Management Platform

A Laravel + PostgreSQL SaaS that sells two **separate products** on domains the platform controls:

- **Subdomain management**: customers claim `label.parent-domain` and point it at a target (A / AAAA / CNAME), with DNS automated through Cloudflare.
- **Mail management**: email accounts on the **built-in mail server** (read in the built-in webmail) and temporary receive-only inboxes on mail-enabled domains. Domains and email accounts are sold as **separate products**.

Each domain has **two independent admin switches**: Subdomain ON/OFF and Mail ON/OFF. They are enforced in the service layer, web controllers and API, not just hidden in the UI.

> "Zonely" is a placeholder product name. Branding (name, logo, colours, support email) is set in Admin → Branding.

---

## Deployment

- **Run locally:** [docs/LOCAL-SETUP.md](docs/LOCAL-SETUP.md): `docker compose up --build`, then http://localhost:8000 (PostgreSQL, Redis, queue, scheduler and the Mailpit mail viewer on :8025, with demo data).
- **VPS (PostgreSQL + Redis, recommended):** [docs/DEPLOYMENT-VPS-POSTGRESQL.md](docs/DEPLOYMENT-VPS-POSTGRESQL.md), with the one-shot installer `deploy/vps/install.sh` (Nginx, PHP 8.3-FPM, PostgreSQL, Redis, Supervisor, cron, Let's Encrypt), plus `update.sh` and `backup.sh`.
- **Shared hosting (Hostinger hPanel / cPanel, MySQL):** [docs/DEPLOYMENT-HOSTINGER-CPANEL.md](docs/DEPLOYMENT-HOSTINGER-CPANEL.md).
- Build a release ZIP (vendor + compiled assets, no secrets): `deploy/make-release.sh`.

## 1. Architecture

| Layer | Location | Notes |
|---|---|---|
| HTTP (web) | `app/Http/Controllers/{Public,Customer,Admin}` | Blade + Tailwind v4 + Alpine. Responsive; tables collapse to cards on mobile. |
| HTTP (API) | `app/Http/Controllers/Api/V1`, `routes/api.php` | `/api/v1`, Sanctum tokens, `{success,data,meta}` / `{success:false,error}` envelope (`App\Support\ApiResponse`). OpenAPI at `public/docs/openapi.yaml`, rendered at `/docs/api`. |
| Services | `app/Services/*` | All business rules live here and are shared by web, API, jobs and console. They throw `ServiceException(code, message, field, status)`. |
| Providers | `Dns/`, `Cloudflare/`, `MailProviders/`, `Payments/`, `Registrar/` | Each external system sits behind an interface with a fake driver for local dev and tests. |
| Jobs | `app/Jobs` | DNS provisioning/removal, mail DNS checks. Retryable failures back off and retry. |
| Scheduler | `routes/console.php` | Lifecycle, payment sweep, temp-mail cleanup, verification checks. |
| Policies | `app/Policies` | `OwnedResourcePolicy` plus `visibleTo` scopes; resources use ULID `public_id` route keys, never internal IDs. |
| RBAC | `RolesAndPermissionsSeeder`, `permission:` middleware | Roles: super_admin, admin, staff (support), customer. Admin routes are gated per permission. |
| Audit | `App\Services\Audit\AuditLogger` | Every admin/customer state change. Secrets are redacted recursively. |

### Key modules

- **Domains & capabilities** (`Services/Domains`): inventory, ownership verification (TXT `_zonely-verify`), switches, bulk preview/confirm (plus bulk pause/resume of customers, customer domains and email accounts under People), and the policy for **switching a service OFF**: `keep_active`, `read_only`, `suspend`, or `migrate` (subdomains only). Existing resources are never silently deleted.
- **Subdomains** (`Services/Subdomains`): label validation, reserved labels, per-plan and per-domain quotas, target validation (private/reserved/TEST-NET ranges rejected), idempotency keys, async DNS provisioning with retry, customer DNS records when the plan allows.
- **Cloudflare / DNS** (`Services/Cloudflare`, `Services/Dns`): scoped **API tokens only** (never the global key), stored with Laravel's `encrypted` cast and never serialised. Changing DNS records does **not** change registrar-level nameservers; the nameserver screen only shows the expected values and a status. A registrar integration is behind `RegistrarInterface` (`NullRegistrar` by default).
- **Mail** (`Services/MailProviders`, `Services/Mail`, `Services/TemporaryMail`): `MailProviderInterface` with `LocalInboundProvider` (temp mail via signed webhook) and `HttpApiMailProvider` (generic REST mail backend). MX/SPF/DKIM/DMARC values come **only** from the configured provider profile; none are invented.
- **Billing** (`Services/Plans`, `Subscriptions`, `Payments`, `Invoices`): server-side entitlements, Free / Monthly / Yearly plans, coupons, tax, bKash Tokenized Checkout or Checkout (popup) with server-to-server verification, idempotent callbacks, sequential immutable invoices + credit notes, PDF via dompdf. Money uses integer cents (`App\Support\Money`), so `bcmath` is not required.
- **Branding** (`Services/Branding`, `ResolveBranding` middleware): one site-wide brand from Admin → Branding. There are no reseller accounts.
- **Support, abuse, notifications**: tickets, abuse reports, templated mail + in-app notifications.

---

## 2. Requirements

- PHP 8.3+ with `pdo_pgsql`, `redis` (phpredis), `mbstring`, `intl`, `gd` (for PDFs)
- Composer 2, Node 20+
- PostgreSQL 14+ and Redis 6+

## 3. Setup

```bash
composer install
npm ci && npm run build          # no external font CDN; system font stack
cp .env.example .env
php artisan key:generate

# PostgreSQL
createuser saas -P               # then set DB_PASSWORD in .env
createdb -O saas saas
createdb -O saas saas_test       # used by the test suite (phpunit.xml)

php artisan migrate --seed       # plans, roles, demo data
php artisan storage:link
```

Run the app (three processes):

```bash
php artisan serve
php artisan queue:work --tries=5          # DNS provisioning, notifications
php artisan schedule:work                 # or a cron entry: * * * * * php artisan schedule:run
```

### Demo accounts (seeded by `DemoSeeder`)

| Email | Password | Role |
|---|---|---|
| `admin@example.com` | `password` | super_admin |
| `customer@example.com` | `password` | customer |

Demo domains: `alpha.example.com` (subdomain only), `beta.example.com` (mail only), `gamma.example.com` (both), `old.example.com` (neither). **Change these passwords, and do not run `DemoSeeder` in production.**

### Local drivers

| Variable | `fake` (default) | Real |
|---|---|---|
| `CLOUDFLARE_DRIVER` | In-cache DNS zone; no network | `cloudflare`: uses the encrypted token of each connection (Admin → Cloudflare) |
| `DNS_RESOLVER_DRIVER` | `fake` | `system`: live lookups for verification / mail DNS checks |
| `BKASH_DRIVER` | Simulator page at `/fake-gateway/{id}` (success / cancel / fail) | `bkash`: needs `BKASH_BASE_URL`, `BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_USERNAME`, `BKASH_PASSWORD` |

The bKash base URL and credentials come from configuration only; nothing is hard-coded. Use the sandbox URL until merchant onboarding is complete.

#### Testing against the bKash sandbox

1. In `.env`, set `BKASH_DRIVER=bkash` and `BKASH_BASE_URL=https://tokenized.sandbox.bka.sh/v1.2.0-beta`, plus the four sandbox values `BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_USERNAME` and `BKASH_PASSWORD`. Run `php artisan config:clear` and `php artisan queue:restart`.
2. Check out a paid plan, then pay on the bKash page with a sandbox wallet (e.g. `01929918378`), OTP `123456` and PIN `12121`.
3. The success, cancel and refund flows were verified end to end against the sandbox.

If the server sits behind an outbound allowlist, it needs `tokenized.sandbox.bka.sh` (Tokenized API) or `checkout.sandbox.bka.sh` (Checkout API); the Checkout popup also loads `scripts.sandbox.bka.sh` and jQuery from `code.jquery.com` in the customer's browser. The customer's browser also loads `sandbox.payment.bkash.com` and `tc-customer-validation.sbpgw-tc.pay.bka.sh`. In production, use the live base URL and hosts from your bKash merchant onboarding.

The test suite always uses the fake driver (`phpunit.xml`), so it never calls bKash.

### Built-in mail and Cloudflare (automatic)

Turning **Mail** on for a domain (Admin → Domains) attaches the built-in mail server and, through the Cloudflare API (`SetupMailRouting` job → `MailRoutingService`):

1. deploys the `zonely-mail` Worker (`deploy/cloudflare-email-worker.js`) once per Cloudflare account, with the inbound URL and a secret binding;
2. turns on Cloudflare Email Routing for the zone (Cloudflare adds and locks its own MX/SPF records);
3. sets the zone's catch-all rule to that Worker, which posts each signed raw message to `POST /api/v1/inbound/raw/{profile}`.

Creating an email account re-runs the setup if it is not ready. Status and errors per domain: **Admin → Mail server**. Outgoing mail uses **Admin → SMTP server**.

### Inbound mail (temporary inboxes)

Your MTA / inbound processor POSTs each parsed message to:

```
POST /api/v1/inbound/mail/{provider_profile_public_id}
X-Zonely-Timestamp: <unix seconds>
X-Zonely-Signature: hex(hmac_sha256(secret, timestamp + "." + raw_body))
```

Requests older than 300 s or with a bad signature get `401`. Mail for unknown or expired addresses is answered with `202 accepted` and discarded, so senders cannot probe which addresses exist. HTML bodies are sanitised and served with a restrictive CSP. Attachments are disabled by default. The built-in mail server's secret can be replaced any time in **Admin → Mail server**; the Cloudflare Worker is updated automatically.

### Scheduled commands

| Command | Frequency | Purpose |
|---|---|---|
| `subscriptions:lifecycle` | hourly | reminders → past_due → grace → suspended → expired (resources retained; new creation blocked) |
| `payments:sweep` | 10 min | reconcile pending payments with the gateway, expire stale orders |
| `temp-mail:cleanup` | 10 min | expire inboxes, purge old messages |
| `domains:check-verifications` | hourly | re-check ownership TXT records |
| `mail:check-dns`, `mail:sync-usage` | daily | mail DNS health, mailbox storage |

---

## 4. Tests

```bash
php artisan test
```

The suite runs against PostgreSQL (`saas_test`) with fake drivers and covers the spec §22 acceptance criteria:

- **DomainCapabilityTest**: switches default OFF, pickers are separated, forged requests rejected, OFF policies (keep / read-only / suspend / migrate), audit, bulk preview → confirm.
- **SubdomainTest**: duplicates, reserved/invalid labels, quotas, prohibited targets, idempotency, provider failure → retry, delete, API envelope.
- **MailTest**: signed inbound delivery, HTML sanitising, replay/bad signature, guest limits, cleanup, provider-driven DNS, provider errors never shown as active, ownership.
- **BillingTest**: server-side verification, untrusted redirects, replayed callbacks, amount/currency/reference/duplicate-trx mismatch, coupon + tax computed on the server, sequential immutable invoices, refunds → credit notes, PDF access, lifecycle.
- **SecurityTest**: cross-tenant IDOR (web + API), no internal IDs, per-permission admin RBAC, encrypted Cloudflare tokens, audit redaction, API entitlement re-checked per request, rate limits (429), security headers, suspended accounts.
- **Unit/MoneyTest**: cent-exact arithmetic.

---

## 5. Decisions (spec §24)

These are the defaults this build assumes. Each can be changed without code changes unless noted.

1. **Platform vs customer domains**: the first release sells subdomains on **platform-owned parent domains**. Customer-owned domains can be added by admins (with TXT ownership verification) for mail; self-service customer domain connection is left for a later phase.
2. **Launch switches**: every domain starts with **both services OFF**. Admins turn on what each domain should sell. The demo seed shows all four combinations.
3. **Mail scope**: **both**. Temporary receive-only inboxes work out of the box with `LocalInboundProvider`. Full mailboxes need a provider profile (`HttpApiMailProvider`) pointing at a real backend.
4. **Mail backend**: **not chosen yet**. The REST provider is generic. Pick a hosted provider or a self-hosted stack (e.g. Postfix/Dovecot with an admin API), then enter its MX/SPF/DKIM/DMARC values in the provider profile. No defaults are invented.
5. **Cloudflare ownership**: **one platform account** (or several platform connections) using scoped API tokens with `Zone:Zone:Edit` (to add/delete domains from the admin panel; `Read` otherwise), `Zone:DNS:Edit`, `Zone:Email Routing Rules:Edit`, `Zone:Zone Settings:Edit` `Account:Workers Scripts:Edit` and `Account:Workers KV Storage:Edit`. Connecting a token lists every zone as a domain automatically (Admin → Cloudflare), a sync every 15 minutes picks up new zones, and domains can be added to, tested in and deleted from Cloudflare directly in the admin panel (typed confirmation; customer resources are suspended, never erased).
6. **Registrar API**: **not required** for v1. Nameserver delegation is manual and the UI only shows the expected nameservers and a status. `RegistrarInterface` is the extension point.
7. **Plans** (seeded, editable in Admin → Plans):

   | | Free | Starter | Business |
   |---|---|---|---|
   | Price (BDT, monthly / yearly) | 0 | 199 / 1,990 | 799 / 7,990 |
   | Subdomains | 1 | 10 | 100 |
   | Custom targets / DNS management | – | ✓ | ✓ |
   | Temp inboxes (lifetime) | 2 (1 h) | 10 (24 h) | 50 (7 days) |
   | Mailboxes | – | 3 | 25 (10 GB each) |
   | API access | – | ✓ | ✓ |

8. **Scale assumptions**: up to roughly 10k customers, 100k subdomains, a few thousand mailboxes and about 100k inbound temp messages a day on one app server, one Postgres and one Redis. Heavy paths are queued and indexed. Temp messages have a hard 24 h retention cap.
9. **bKash**: both bKash products are supported, chosen in Admin → bKash payment API: **Tokenized Checkout** (redirect to bKash) and **Checkout (popup)** (bKash `checkout.js` on our page). Both use create → execute → query with server-to-server verification, and tested with the fake gateway. Switch `BKASH_DRIVER=bkash` once merchant credentials are issued, and test in sandbox before going live.
10. **No resellers**: there is a single platform brand and no reseller or white-label accounts.

---

## 6. Security notes

- Cloudflare tokens, bKash and SMTP credentials are encrypted at rest (`APP_KEY`). Keep `APP_KEY` secret and backed up.
- Payment success is decided only by server-side verification with the gateway. The browser redirect is never trusted.
- Accounts use Fortify (email verification, optional TOTP 2FA, session management). Tokens are scoped to plans with API access.
- Abuse controls: reserved labels and local parts, blocked terms, per-IP and per-account limits, abuse reports, and admin suspension. This service is not intended or marketed for bypassing third-party identity or anti-abuse checks; see `/legal/acceptable-use`.
