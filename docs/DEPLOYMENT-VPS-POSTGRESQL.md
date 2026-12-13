# Zonely: VPS Deployment Guide (PostgreSQL + Redis)

This guide installs Zonely on its own server, a **VPS**, with the stack it was built on:

| Part | Used for |
|---|---|
| **Ubuntu 24.04 LTS** (22.04 also works) | Operating system |
| **Nginx** | Web server |
| **PHP 8.3-FPM** | Runs the app; a dedicated pool runs as user `zonely` |
| **PostgreSQL 16** | Database |
| **Redis** | Cache and queue |
| **Supervisor** | Keeps 2 queue workers running at all times |
| **Cron** | Runs the scheduler every minute and a backup every night |
| **Let's Encrypt (certbot)** | Free HTTPS certificate |

There are two ways to install:

- **Part A** is automatic: one installer script does everything in about 5 minutes.
- **Part B** is the same steps done by hand, if you want to understand or customise them.

> **Placeholders used below:** replace `example.com` with your domain and `203.0.113.10` with your server's IP address.

---

## Contents

- 0. Before you start: VPS, domain, files
- A. Automatic install (recommended)
- B. Manual install, step by step
- C. After install: admin setup
- D. Email (SMTP sending and receiving mail)
- E. Cloudflare and bKash
- F. Updating to a new version
- G. Backups and restore
- H. Day-to-day commands
- I. Troubleshooting
- J. Security checklist

---

## 0. Before you start

### 0.1 Choose a VPS

Any provider works: Hostinger VPS, DigitalOcean, Vultr, Linode, Contabo, AWS Lightsail and so on.

| Size | Good for |
|---|---|
| 1 vCPU / 2 GB RAM | Testing, small sites |
| **2 vCPU / 4 GB RAM** | Recommended for production |
| 4 vCPU / 8 GB RAM | Many customers and mailboxes |

- Choose **Ubuntu 24.04 LTS (64-bit)**. Start from a clean server, with no control panel installed.
- Disk: 40 GB or more. Mail attachments are stored on disk under `storage/app`.

### 0.2 Point your domain at the server

At your DNS provider (Cloudflare, or your registrar), create these records:

| Type | Name | Value |
|---|---|---|
| A | `example.com` (`@`) | `203.0.113.10` |
| A | `www` (optional) | `203.0.113.10` |

If the domain is on Cloudflare, set these two records to **DNS only** (grey cloud) until the certificate is issued in step A3. You can turn the proxy (orange cloud) on afterwards if you want.

Wait until `ping example.com` shows your server's IP.

### 0.3 Connect to the server

```bash
ssh root@203.0.113.10
```

**Windows:** use PowerShell or the Windows Terminal, or PuTTY.

If your provider gave you a sudo user instead of root, run `sudo -i` first.

### 0.4 Upload the ZIP

From **your computer**, in the folder where `zonely-release.zip` is saved:

```bash
scp zonely-release.zip root@203.0.113.10:/root/
```

You can also use **WinSCP** or **FileZilla** (SFTP, port 22) and upload it into `/root/`.

The ZIP contains:
- the app with all PHP packages and compiled CSS/JS, so no Composer or Node.js is needed on the server;
- the installer in `deploy/vps/`.

---

## A. Automatic install (recommended)

### A1. Unzip

On the server:

```bash
apt-get update && apt-get install -y unzip
unzip -o /root/zonely-release.zip -d /root
ls /root/zonely/deploy/vps        # install.sh  update.sh  backup.sh  nginx-zonely.conf ...
```

### A2. Run the installer

```bash
DOMAIN=example.com \
ADMIN_EMAIL=admin@example.com \
CERTBOT_EMAIL=admin@example.com \
bash /root/zonely/deploy/vps/install.sh
```

| Variable | Meaning |
|---|---|
| `DOMAIN` | **Required.** Your site's domain, without `https://`. |
| `ADMIN_EMAIL` | Creates the super-admin. You are asked to type a password (at least 12 characters). |
| `CERTBOT_EMAIL` | Gets a free HTTPS certificate and turns on the redirect to HTTPS. The A record from 0.2 must already point here. |
| `WITH_WWW=1` | Also serve and certify `www.example.com`. Its A record must exist. |
| `ENABLE_UFW=1` | Turns on the firewall, allowing SSH (port 22), HTTP and HTTPS. Do **not** use this if SSH runs on another port. |
| `APP_DIR=/var/www/zonely` | Install folder. This is the default. |

What the installer does, step by step:

1. Installs Nginx, PHP 8.3 (`fpm, cli, pgsql, redis, mbstring, xml, curl, gd, zip, intl, bcmath`), PostgreSQL, Redis, Supervisor and certbot.
2. Creates the system user `zonely` and copies the app to `/var/www/zonely`.
3. Creates the PostgreSQL user and database `zonely`, with a random 32-character password.
4. Restricts Redis to `127.0.0.1` and gives it a random password.
5. Writes `.env` from `.env.vps.example` and fills in your domain and both passwords.
6. Runs these Laravel commands:
   - `key:generate`
   - `migrate`
   - `db:seed` (roles, permissions and plans only, no demo data)
   - `storage:link`
   - `optimize`
7. Sets up the PHP-FPM pool `zonely` (runs as `zonely`, OPcache on).
8. Adds the Nginx site. It serves only `public/` and blocks `.env`, dot-files and every PHP file except `index.php`.
9. Starts **2 queue workers** under Supervisor, adds the scheduler cron (every minute) and a nightly backup (03:30).
10. Turns on the firewall (optional), gets the HTTPS certificate, and creates the admin.

The database and Redis passwords are saved in **`/root/zonely-credentials.txt`**, readable by root only.

The script is **safe to run again**, for example after fixing DNS so that HTTPS can be issued. A re-run never:
- deletes the database;
- overwrites your `.env`;
- touches `storage/`.

### A3. Check it

```bash
supervisorctl status            # zonely-queue_00 and _01 should be RUNNING
curl -I https://example.com     # HTTP/2 200
```

Open `https://example.com` and log in at `/login` with the admin account.

If certbot failed because DNS was not ready yet, fix DNS and run:

```bash
certbot --nginx -d example.com --redirect
sed -i 's|^APP_URL=http://|APP_URL=https://|; s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=true|' /var/www/zonely/.env
sudo -u zonely php /var/www/zonely/artisan optimize
```

Continue with **section C**.

---

## B. Manual install, step by step

These are the same steps the installer runs. Run everything as root.

### B1. Packages

```bash
apt-get update && apt-get upgrade -y
apt-get install -y nginx postgresql postgresql-contrib redis-server supervisor unzip rsync cron \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-gd php8.3-zip php8.3-intl php8.3-bcmath certbot python3-certbot-nginx
php -v      # PHP 8.3.x
```

**Ubuntu 22.04** ships PHP 8.1. Add PHP 8.3 first:

```bash
add-apt-repository -y ppa:ondrej/php && apt-get update
```

### B2. App user and files

```bash
useradd --system --create-home --shell /bin/bash zonely
mkdir -p /var/www
unzip -o /root/zonely-release.zip -d /root
rsync -a /root/zonely/ /var/www/zonely/
```

### B3. PostgreSQL

```bash
DBPASS=$(openssl rand -hex 16); echo "DB password: $DBPASS"     # save it!
sudo -u postgres psql -c "CREATE ROLE zonely WITH LOGIN PASSWORD '$DBPASS';"
sudo -u postgres createdb -O zonely -E UTF8 -T template0 zonely
```

### B4. Redis

Edit `/etc/redis/redis.conf` and make sure it contains these lines:

```
bind 127.0.0.1 -::1
requirepass PUT-A-LONG-RANDOM-PASSWORD-HERE
maxmemory-policy noeviction
```

`noeviction` stops Redis from silently dropping queued jobs when memory is full.

Then restart Redis and check it:

```bash
systemctl restart redis-server
redis-cli -a 'PUT-A-LONG-RANDOM-PASSWORD-HERE' ping     # PONG
```

### B5. `.env`

```bash
cd /var/www/zonely
cp .env.vps.example .env
nano .env
```

Set these values:

```dotenv
APP_URL=https://example.com
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=zonely
DB_USERNAME=zonely
DB_PASSWORD=<the DB password from B3>
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=database
QUEUE_WORK_FROM_SCHEDULER=false        # Supervisor runs the workers
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=<the Redis password from B4>
REDIS_PORT=6379
```

### B6. Permissions and Laravel install

```bash
cd /var/www/zonely
chown -R zonely:zonely /var/www/zonely
chmod 640 .env
chmod -R 775 storage bootstrap/cache

sudo -u zonely php artisan key:generate --force
sudo -u zonely php artisan migrate --force
sudo -u zonely php artisan db:seed --force          # roles, permissions, plans
sudo -u zonely php artisan storage:link
sudo -u zonely php artisan optimize
sudo -u zonely php artisan app:create-admin admin@example.com --name="Your Name"
```

Always run artisan commands **as `zonely`** (`sudo -u zonely php artisan …`). Otherwise root ends up owning files in `storage/`, and the site can no longer write to them.

### B7. PHP-FPM pool

```bash
cp deploy/vps/php-fpm-zonely.conf /etc/php/8.3/fpm/pool.d/zonely.conf
php-fpm8.3 -t && systemctl restart php8.3-fpm
```

The pool:
- listens on `/run/php/php8.3-fpm-zonely.sock`;
- runs as `zonely`;
- uses `memory_limit 256M`, `upload_max_filesize 32M` and `post_max_size 40M`.

For better speed, enable OPcache in `/etc/php/8.3/fpm/php.ini`:

```
opcache.enable=1
opcache.memory_consumption=192
opcache.max_accelerated_files=20000
```

### B8. Nginx

```bash
cp deploy/vps/nginx-zonely.conf /etc/nginx/sites-available/zonely
nano /etc/nginx/sites-available/zonely        # change "server_name example.com www.example.com;" to your domain
ln -s /etc/nginx/sites-available/zonely /etc/nginx/sites-enabled/zonely
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
```

If `nginx -t` reports `[::]:80 failed (97: Address family not supported)`, your server has no IPv6. Delete the `listen [::]:80;` line.

### B9. Queue workers (Supervisor)

```bash
cp deploy/vps/supervisor-zonely.conf /etc/supervisor/conf.d/zonely.conf
supervisorctl reread && supervisorctl update
supervisorctl status
```

This runs 2 workers on the Redis queue. To run more, raise `numprocs`.

### B10. Scheduler and backup cron

```bash
cp deploy/vps/zonely.cron /etc/cron.d/zonely && chmod 644 /etc/cron.d/zonely
cp deploy/vps/backup.sh /usr/local/bin/zonely-backup && chmod 750 /usr/local/bin/zonely-backup
echo "30 3 * * * root /usr/local/bin/zonely-backup >> /var/log/zonely-backup.log 2>&1" > /etc/cron.d/zonely-backup
```

The scheduler runs:
- expiry checks for domains and mail;
- DNS verification and mail DNS checks;
- the bKash payment sweep;
- temp-mail cleanup;
- token and failed-job pruning.

### B11. HTTPS and firewall

```bash
certbot --nginx -d example.com -d www.example.com -m admin@example.com --agree-tos --redirect
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable
```

The certificate renews automatically, through the certbot timer.

---

## C. After install: admin setup

Log in at `https://example.com/login`, then:

1. **Account → Security**: turn on **two-factor authentication**.
2. **Admin → SMTP server**: enter your SMTP details, then click **Send test email**. See section D.
3. **Admin → Cloudflare**: paste your API token, then click **Connect**. Every domain in your Cloudflare account appears under **Domains**. See section E.
4. **Admin → Domains**, for each domain you sell under:
   - switch **Domain** and/or **Mail** ON (Mail sets up Cloudflare Email Routing automatically, section D2);
   - set the domain price and the email price (separate products).
5. **Admin → Mail server**: check that each mail domain shows **Receiving**; set the storage per email account.
6. **Admin → bKash payment API**: enter the credentials and click **Test connection**. See section E2.
7. **Admin → Plans & limits** (optional extras: temporary mail, API access, support).
8. **Admin → WhatsApp & Live Chat**: turn the widgets ON and enter your WhatsApp number (for example `8801XXXXXXXXX`).
9. **Branding** (optional): **Admin → Branding** (name, logo, favicon, colours).
10. Register a test customer and try the full flow:
   - verification email;
   - wallet top-up;
   - create a domain;
   - create a mailbox;
   - **Login to Mail**, then send and receive.

---

## D. Email

### D1. Sending (SMTP)

1. Enter the SMTP server in **Admin → SMTP server**. It is used for all site email and for outgoing webmail.
2. For customers' webmail to send from addresses like `hello@shop.example.net`, use a **transactional provider** such as Brevo, Mailgun, Amazon SES, SMTP2GO or Postmark.
3. Verify each parent mail domain with that provider.
4. Add the **SPF and DKIM records the provider gives you** to Cloudflare DNS, plus a DMARC record.
5. Copy the values exactly as the provider shows them.

Many VPS providers block outbound port 25. Use port **587** (STARTTLS) or **465** (SSL) to reach your SMTP provider.

### D2. Receiving into the built-in webmail

All email accounts live on the built-in mail server. Setup is automatic:

1. Connect Cloudflare with a token that has the mail permissions in section E1.
2. Switch **Mail** ON for a domain (Admin → Domains → the domain).
3. The app deploys the `zonely-mail` Cloudflare Worker (once per account), turns on **Email Routing** for the zone (Cloudflare adds and locks its own MX and SPF records), and routes every address of the domain to the Worker.
4. **Admin → Mail server** shows **Receiving** per domain, or the Cloudflare error with **Run setup again**. Buying an email account re-checks the setup automatically.
5. Send a test email from Gmail to an email account you created. It appears in webmail within seconds.

Manual fallback (if you prefer a token without Workers/Email Routing permissions): deploy `deploy/cloudflare-email-worker.js` yourself as `zonely-mail`, set `ZONELY_URL` to the **Inbound address** shown in Admin → Mail server and `ZONELY_SECRET` (type Secret) to the signing secret (`sudo -u zonely php artisan tinker --execute="echo App\Services\Mail\BuiltInMail::inboundSecret();"`), enable Email Routing and add a catch-all rule **Send to a Worker → zonely-mail**.

The endpoint verifies the HMAC signature on every message, and always answers `202` so nobody can probe which addresses exist.

> **Note:** Cloudflare DNS changes take effect only if the domain uses Cloudflare's nameservers, which you set at your registrar. Adding records in Cloudflare does not change a domain's nameservers.

---

## E. Cloudflare and bKash

### E1. Cloudflare

1. Add each parent domain to your Cloudflare account, and set its nameservers **at the registrar** to the two Cloudflare nameservers. Wait until the zone shows **Active**.
2. Create a token: **My Profile → API Tokens → Create Token → Custom**.
   - Permissions: **Zone → Zone → Edit** (to add and delete domains from the admin panel; Read if you never will), **Zone → DNS → Edit**, **Zone → Email Routing Rules → Edit**, **Zone → Zone Settings → Edit**, **Account → Workers Scripts → Edit**, **Account → Workers KV Storage → Edit**.
   - Account resources: your account. Zone resources: your zones.
   - Optional: restrict the token to your VPS IP (`203.0.113.10`).
3. Admin → **Cloudflare** → paste the token → **Connect**. All zones are added as domains (services OFF until you switch them on); a sync every 15 minutes adds new zones, or click **Sync domains now**.
4. **Add a domain directly:** Admin → Cloudflare → *Add domain to Cloudflare*. The zone is created in Cloudflare and its two nameservers are shown; set them at the registrar. Use **Test domain** on the domain page to check zone, nameservers, Email Routing and MX. Deleting a domain or a connection needs a typed confirmation; customer names and email accounts are suspended, never erased.
4. Make sure `.env` has `CLOUDFLARE_DRIVER=cloudflare` (the default in `.env.vps.example`).

### E2. bKash

Admin → **bKash payment API**:

1. Mode **Sandbox**, enter the app key, app secret, username and password (stored encrypted), switch **Use these credentials** ON, **Save**, then **Test connection**.
2. For live payments switch the mode to **Live** and enter the live credentials. The live URL `https://tokenized.pay.bka.sh/v1.2.0-beta` is filled in; confirm it with bKash.

While the admin page is switched off, the `BKASH_*` values in `/var/www/zonely/.env` are used instead (run `sudo -u zonely php /var/www/zonely/artisan optimize` after editing `.env`).

- The callback URL is `https://example.com/payments/callback/bkash`. The app sends it to bKash automatically.
- If bKash asks to whitelist your IP, give them your VPS IP.

---

## F. Updating to a new version

Upload the new ZIP to `/root/`, then run:

```bash
unzip -o /root/zonely-release.zip -d /root           # refresh the scripts too
bash /root/zonely/deploy/vps/update.sh /root/zonely-release.zip
```

The update script:
1. takes a backup;
2. puts the site in maintenance mode;
3. copies the new files, keeping **`.env` and `storage/`**;
4. runs migrations;
5. rebuilds the cache;
6. reloads PHP-FPM and restarts the queue workers;
7. brings the site back up.

---

## G. Backups and restore

`/usr/local/bin/zonely-backup` runs every night at 03:30 and keeps 14 days. It writes to `/var/backups/zonely/`:

- `db-YYYY-MM-DD-HHMM.dump`: the PostgreSQL database, in custom format.
- `files-YYYY-MM-DD-HHMM.tar.gz`: `.env` (contains `APP_KEY`) and `storage/app` (mail attachments, uploads).

To run a backup by hand:

```bash
zonely-backup
```

**Copy backups off the server**, for example to your computer:

```bash
scp root@203.0.113.10:/var/backups/zonely/* ./zonely-backups/
```

You can also use your VPS provider's snapshot feature.

**Restore**, on the same or a new server installed with `install.sh`:

```bash
cd /var/www/zonely && sudo -u zonely php artisan down && supervisorctl stop 'zonely-queue:*'
sudo -u postgres dropdb --force zonely && sudo -u postgres createdb -O zonely -E UTF8 -T template0 zonely
sudo -u postgres pg_restore --no-owner --role=zonely -d zonely < /var/backups/zonely/db-XXXX.dump
tar -xzf /var/backups/zonely/files-XXXX.tar.gz -C /var/www/zonely     # restores .env and storage/app
chown -R zonely:zonely /var/www/zonely
sudo -u zonely php artisan optimize && supervisorctl restart 'zonely-queue:*' && sudo -u zonely php artisan up
```

The restored `.env` holds the **old** database and Redis passwords. If you restore onto a new server, put back the new ones from `/root/zonely-credentials.txt`.

> **Important:** keep `APP_KEY` safe. Without the same key, encrypted data cannot be read. This includes Cloudflare tokens, SMTP passwords and mailbox secrets.

---

## H. Day-to-day commands

```bash
cd /var/www/zonely
sudo -u zonely php artisan about                    # versions, drivers, cache status
tail -f storage/logs/laravel-$(date +%F).log        # app log
tail -f storage/logs/queue-worker.log               # queue worker output
supervisorctl status                                # workers
supervisorctl restart 'zonely-queue:*'              # restart workers (after .env change)
sudo -u zonely php artisan queue:failed             # failed jobs
sudo -u zonely php artisan queue:retry all          # retry them
sudo -u zonely php artisan optimize:clear && sudo -u zonely php artisan optimize   # after any .env change
sudo -u zonely php artisan down / up                # maintenance mode
systemctl status nginx php8.3-fpm postgresql redis-server
```

---

## I. Troubleshooting

| Problem | Fix |
|---|---|
| **502 Bad Gateway** | PHP-FPM is not running. Run `systemctl status php8.3-fpm` and `php-fpm8.3 -t`, then check that the socket `/run/php/php8.3-fpm-zonely.sock` exists. |
| **500 error** | Read `storage/logs/laravel-*.log`. Common causes: wrong DB or Redis password in `.env`, or the cache was not rebuilt after an edit (`optimize:clear` then `optimize`). |
| **"Permission denied" in storage** | An artisan command was run as root. Fix with `chown -R zonely:zonely /var/www/zonely/storage /var/www/zonely/bootstrap/cache`. |
| **`NOAUTH Authentication required`** | `REDIS_PASSWORD` in `.env` does not match `requirepass` in `/etc/redis/redis.conf`. |
| **`SQLSTATE[08006] … password authentication failed`** | `DB_PASSWORD` is wrong. Reset it with `sudo -u postgres psql -c "ALTER ROLE zonely PASSWORD 'new';"` and update `.env`. |
| **Emails never arrive / jobs pending** | Run `supervisorctl status` (the workers must be RUNNING) and read `storage/logs/queue-worker.log`. Then test SMTP in Admin → SMTP server, and check whether port 587/465 is blocked by the provider. |
| **Scheduled tasks not running** | Check that `/etc/cron.d/zonely` exists with mode 644, then run `grep CRON /var/log/syslog`. You can test with `sudo -u zonely php artisan schedule:run`. |
| **419 Page Expired** | `APP_URL` must match the real address. `SESSION_SECURE_COOKIE=true` requires HTTPS. |
| **Certbot fails** | The A record must point to this server, ports 80/443 must be open (`ufw status`, plus your provider's firewall), and the Cloudflare proxy must be off while the certificate is issued. |
| **Uploads fail (413)** | Raise `client_max_body_size` in the Nginx site, and `upload_max_filesize`/`post_max_size` in the FPM pool. |
| **Changed `.env`, nothing changed** | Run `sudo -u zonely php artisan optimize:clear && sudo -u zonely php artisan optimize && supervisorctl restart 'zonely-queue:*'`. |

---

## J. Security checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, HTTPS forced, and `SESSION_SECURE_COOKIE=true`.
- [ ] `https://example.com/.env` returns 403/404.
- [ ] Two-factor authentication is on for every admin.
- [ ] PostgreSQL and Redis listen only on localhost. These are Ubuntu's defaults, and the installer sets them for Redis. Check with `ss -tlnp`: nothing should be open on 5432 or 6379 publicly.
- [ ] The firewall allows only SSH, 80 and 443 (`ufw status`).
- [ ] SSH uses keys, with password login disabled (`PasswordAuthentication no` in `/etc/ssh/sshd_config`). Optionally run `apt install fail2ban`.
- [ ] Automatic security updates are on: `apt install unattended-upgrades && dpkg-reconfigure -plow unattended-upgrades`.
- [ ] Backups are copied off the server regularly, and `/root/zonely-credentials.txt` and `APP_KEY` are kept somewhere private.
- [ ] No demo data in production. Never run `DemoSeeder` or `PrototypeSeeder` on the live site.

> **"Cloudflare rejected the API token" / "missing the permission …"?** Admin → Cloudflare → **Check permissions** lists what the token lacks. Add it in Cloudflare (My Profile → API Tokens → **Edit** the token; its value stays the same), then click **Retry failed setups**. To use a different token, click **Replace token**. Failed setups are also retried automatically every hour.
