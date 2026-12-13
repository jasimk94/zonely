# Run Zonely on your own computer (local)

There are two ways to run it:

| Way | For | Time |
|---|---|---|
| **A. Docker** (recommended) | Windows, Mac or Linux. One command starts everything: PostgreSQL, Redis, the app, the queue worker, the scheduler and a mail viewer. | About 5 minutes the first time |
| **B. Without Docker** | Ubuntu or WSL. You install PHP, PostgreSQL and Redis yourself. | About 15 minutes |

With either way you get **demo data**: an admin account, a customer account, domains, mailboxes and messages, so you can click around straight away.

---

## A. Docker (Windows / Mac / Linux)

### A1. Install Docker Desktop (once)

- **Windows 10/11:**
  1. Install **Docker Desktop** from docker.com. When asked, keep **"Use WSL 2"** ticked.
  2. Restart the PC.
  3. Open Docker Desktop and wait until it says **"Engine running"**.
- **Mac:** install Docker Desktop (Apple chip or Intel version), then open it.
- **Linux:** install Docker Engine and the Compose plugin, for example `sudo apt install docker.io docker-compose-v2`.

Check it in a terminal (PowerShell, Terminal or bash):

```bash
docker --version
docker compose version
```

### A2. Get the code

Either:
- unzip **`zonely-docker.zip`** (or `zonely-release.zip`) anywhere, for example `C:\zonely` or `~/zonely`, or
- clone the repository: `git clone https://github.com/jasimk94/zonely.git`.

Then open a terminal **inside that folder**, the one that contains `docker-compose.yml`:

```bash
cd C:\zonely        # Windows (PowerShell)
cd ~/zonely         # Mac / Linux
```

### A3. Start it

**Easiest:** double-click **`start-windows.bat`** (Windows), or run `bash start-mac-linux.sh` (Mac/Linux). It starts everything, waits until it is ready and opens the website. Stop it with `stop-windows.bat` / `stop-mac-linux.sh` (your data is kept).

Or by hand:

```bash
docker compose up --build
```

- The first run downloads and builds everything, which takes about 3–5 minutes.
- When you see **`Zonely is running: http://localhost:8000`**, open these addresses:

| What | Address |
|---|---|
| **Website** | http://localhost:8000 |
| **Mail viewer (Mailpit)**: every email the app sends lands here | http://localhost:8025 |

To run it in the background instead, add `-d`: `docker compose up --build -d`.

### A4. Demo logins

| Role | Where | Email | Password |
|---|---|---|---|
| Super admin | http://localhost:8000/login → **Admin** | `admin@example.com` | `password` |
| Customer | http://localhost:8000/login | `customer@example.com` | `password` |
| Webmail | http://localhost:8000/webmail/login | `hello@beta.example.com` | `Webmail12345` |
| Webmail | same | `sales@beta.example.com` | `Webmail12345` |

The demo customer has a Business plan, BDT 2,500 wallet balance, 3 domains and 2 mailboxes.

### A5. What works locally

- **Everything in the user and admin panels.** That includes domains, Manage Domain (DNS, nameservers, renewal), mail accounts, webmail, wallet, live chat, WhatsApp settings, the SMTP panel and invoices.
- **Emails:**
  - verification, welcome, notifications and webmail sent to outside addresses are caught by **Mailpit** (http://localhost:8025);
  - nothing is sent to the real internet;
  - webmail between local mailboxes (for example `hello@` to `sales@beta.example.com`) is delivered straight to the other inbox.
- **Cloudflare:** a built-in **simulator** is used, so no real DNS changes are made.
- **bKash:** a built-in **payment simulator** is used, so wallet top-ups complete without real money.

  To test the real bKash **sandbox**, edit `docker-compose.yml` and set:
  - `BKASH_DRIVER: bkash`
  - `BKASH_BASE_URL: https://tokenized.sandbox.bka.sh/v1.2.0-beta`
  - `BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_USERNAME` and `BKASH_PASSWORD`

  Then restart. Easier: leave the file alone and enter the sandbox credentials in **Admin → bKash payment API**, where you can also choose the product (**Tokenized Checkout** or **Checkout (popup)**; for Checkout use base URL `https://checkout.sandbox.bka.sh/v1.2.0-beta`, filled in automatically on that page).
- **Cloudflare:** real by default. Connect your API token in Admin → Cloudflare; the zones and their **real** nameservers are loaded. The banner on that page switches between **Real** and **Test** mode (test mode simulates everything and shows fake nameservers `ada/bob.ns.cloudflare.com`).
- **Incoming mail on a local PC:** Cloudflare cannot reach `http://localhost`, so the mail Worker stores each message in Cloudflare (Workers KV) and the app fetches it every minute and whenever a mailbox is opened. The API token needs **Account → Workers KV Storage → Edit** for this. Once the site has a public https address, enter it on Admin → Mail server and mail is pushed straight to the site instead.
- **New customer names** point to `SUBDOMAIN_DEFAULT_TARGET` if set, else the domain's own default target, else the site's public host, else the parent domain. Customers can change it in their DNS tab.

### A6. Daily commands

```bash
docker compose up -d                 # start (after the first build)
docker compose stop                  # stop (keeps all data)
docker compose logs -f app           # watch the app log
docker compose ps                    # status of all services
docker compose exec app php artisan about          # run any artisan command
docker compose exec app php artisan app:create-admin me@example.com   # add another admin
docker compose up --build -d         # after changing code: rebuild and restart
docker compose down -v               # DELETE everything (database, files) and start fresh next time
```

### A7. Port already in use?

If something else on your PC already uses port 8000 or 8025, choose other ports.

Windows PowerShell:

```powershell
$env:APP_PORT=8080; $env:MAIL_UI_PORT=8026; docker compose up --build
```

Mac / Linux:

```bash
APP_PORT=8080 MAIL_UI_PORT=8026 docker compose up --build
```

Then open http://localhost:8080.

### A8. Problems

| Problem | Fix |
|---|---|
| `docker: command not found` / `cannot connect to the Docker daemon` | Open Docker Desktop and wait for "Engine running". |
| `port is already allocated` | See A7. |
| Page shows **500** right after start | Wait 10–20 seconds: the first start runs migrations and loads demo data. Then check `docker compose logs app`. |
| Windows: `exec /usr/local/bin/zonely-entrypoint: no such file or directory` | Line-ending problem from Git. Run `git config --global core.autocrlf input`, clone again, then `docker compose up --build`. The image also strips Windows line endings itself. |
| Want a clean start (**deletes all data**) | `docker compose down -v` then `docker compose up --build`. |
| Customer domain shows **Active** but the record is not in Cloudflare | It was made while the domain was a test-mode zone (simulated). Run `docker compose exec app php artisan cloudflare:sync` (or Admin → Cloudflare → Sync): every customer domain is checked in Cloudflare and missing records are created. This also runs by itself every hour. |
| Mail server: "One step left … Workers KV Storage" | Email Routing, MX and SPF are already set in Cloudflare. On localhost the token also needs **Account → Workers KV Storage → Edit** (Account Resources: your account). Add it in Cloudflare; setup completes within the hour or click “Run setup again”. Not needed if the site has a public https address. |

---

## B. Without Docker (Ubuntu 24.04 or WSL on Windows)

This is the same stack as the VPS guide, but using the PHP development server.

```bash
# 1. packages
sudo apt update
sudo apt install -y git unzip postgresql redis-server php8.3-cli php8.3-pgsql php8.3-redis \
  php8.3-mbstring php8.3-xml php8.3-curl php8.3-gd php8.3-zip php8.3-intl php8.3-bcmath composer nodejs npm

# 2. database
sudo -u postgres psql -c "CREATE ROLE zonely WITH LOGIN PASSWORD 'secret';"
sudo -u postgres createdb -O zonely zonely

# 3. code
git clone https://github.com/jasimk94/zonely.git && cd zonely
composer install
npm ci && npm run build          # skip both if you use the release ZIP (vendor + build included)
cp .env.example .env
php artisan key:generate
```

Edit `.env` and set these values:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=zonely
DB_USERNAME=zonely
DB_PASSWORD=secret
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=database
REDIS_CLIENT=phpredis
MAIL_MAILER=log              # emails are written to storage/logs/laravel.log
CLOUDFLARE_DRIVER=fake
BKASH_DRIVER=fake
```

Then load the database and start the app:

```bash
php artisan migrate --seed                       # tables + demo data (admin@example.com / password)
php artisan db:seed --class=PrototypeSeeder      # extra demo: domains, mailboxes, messages, wallet credit
php artisan storage:link
```

Start it with **3 terminals**:

```bash
php artisan serve                 # terminal 1 -> http://localhost:8000
php artisan queue:work            # terminal 2 (emails, DNS jobs)
php artisan schedule:work         # terminal 3 (expiry checks, cleanup)
```

The logins are the same as in A4.

To run the tests, which use their own database `saas_test` with the same user as `.env`:

```bash
sudo -u postgres createdb -O zonely saas_test
php artisan test
```

---

**Going live?** See `docs/DEPLOYMENT-VPS-POSTGRESQL.md` (VPS) or `docs/DEPLOYMENT-HOSTINGER-CPANEL.md` (shared hosting). Never use the demo data or `APP_DEBUG=true` on a live site.

> **"Cloudflare rejected the API token" / "missing the permission …"?** Admin → Cloudflare → **Check permissions** lists what the token lacks. Add it in Cloudflare (My Profile → API Tokens → **Edit** the token; its value stays the same), then click **Retry failed setups**. To use a different token, click **Replace token**. Failed setups are also retried automatically every hour.
