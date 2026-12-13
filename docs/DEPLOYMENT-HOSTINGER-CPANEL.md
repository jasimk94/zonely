# Zonely: A-to-Z Deployment Guide (Hostinger hPanel and cPanel)

This guide takes you from the release ZIP to a live, secure site on shared hosting.
Part A covers what both panels need. Part B is for **Hostinger hPanel** and Part C is for **cPanel**. They do the same steps with different menu names.
Parts D to J cover mail, Cloudflare, bKash, updates, backups, troubleshooting and security, again for both panels.

> **Placeholders used below:** replace `example.com` with your domain, `u123456789` with your hosting username and `zonely` with the folder name you choose.

---

## Contents

- A. Before you start: plan, requirements, what is in the ZIP
- B. Hostinger hPanel: step by step
- C. cPanel: step by step
- D. First login and admin setup (both panels)
- E. Email: SMTP for sending, and receiving mail for the built-in webmail
- F. Cloudflare: managing customer domains and DNS
- G. bKash payments (sandbox, then live)
- H. Updating to a new version
- I. Backups
- J. Troubleshooting
- K. Security checklist
- L. Go-live checklist

---

## A. Before you start

### A1. Hosting plan

- PHP **8.3 or newer** (Laravel 13 requires it).
- A MySQL or MariaDB database. MySQL 8.0+ or MariaDB 10.6+ is recommended; MariaDB 10.11 is tested.
- **SSH access.** Strongly recommended, and available on Hostinger Premium/Business/Cloud and on most cPanel plans. Section B8 covers what to do without SSH.
- **Cron jobs.** Required: the app needs a once-a-minute cron.
- Free SSL (Let's Encrypt), which both panels provide.

On Hostinger, a **Business or Cloud** plan is recommended. Single/Premium plans work but have lower process and memory limits.

### A2. PHP extensions

These must be enabled. Most are enabled by default.

`ctype, curl, dom, fileinfo, filter, gd, hash, iconv, json, libxml, mbstring, openssl, pcre, pdo_mysql, session, tokenizer, xml`

- `gd` is used for PDF invoices.
- `pdo_mysql` is the database driver. Use `pdo_pgsql` only if you use PostgreSQL.
- `intl`, `bcmath`, `zip`, `redis`, `mailparse` and `imap` are **not** needed.

Recommended PHP settings:

| Setting | Value |
|---|---|
| `memory_limit` | `256M` |
| `upload_max_filesize` | `32M` |
| `post_max_size` | `40M` |
| `max_execution_time` | `60` |

### A3. What is in the ZIP

```
zonely/
├── app/ bootstrap/ config/ database/ resources/ routes/ storage/ vendor/   <- the application (vendor already installed)
├── public/                     <- the ONLY folder that should be web-visible (index.php, build assets)
├── .htaccess                   <- safety fallback if your document root cannot point to public/
├── .env.production.example     <- template for your .env
├── artisan                     <- command-line entry point
├── deploy/cloudflare-email-worker.js
└── docs/DEPLOYMENT-HOSTINGER-CPANEL.md (this file)
```

- `vendor/` (PHP dependencies) and `public/build/` (compiled CSS/JS) are **already included**.
- You do **not** need Composer or Node.js on the server.
- The ZIP contains **no `.env` file and no secrets**. You create `.env` in step B5/C5.

### A4. Where the files go: the key decision

The `public/` folder must be the website's document root. Everything else (`.env`, `storage/`, `vendor/`) must be **outside** the web root. There are two supported layouts:

| Layout | How | Use when |
|---|---|---|
| **1. Recommended** | App in a private folder; the domain's document root points to `zonely/public` (cPanel), or `public_html` is a symlink to it (Hostinger). | You can change the document root or use SSH. |
| **2. Fallback** | Upload the whole app **into** `public_html`. The included root `.htaccess` sends every request into `public/` and blocks `.env`, `.git` and similar files. | You cannot change the document root and have no SSH. |

Layout 2 was tested on Apache: `.env`, `storage/`, `vendor/`, `composer.json` and `artisan` are not served. Layout 1 is still safer because no private file sits under the web root at all.

---

## B. Hostinger hPanel: step by step

### B1. Set the PHP version and extensions

1. hPanel → **Websites** → your site → **Manage**.
2. **Advanced → PHP Configuration**.
3. **PHP version**: select **8.3** (or 8.4) → **Update**.
4. **PHP extensions** tab: tick every extension listed in A2 (`gd`, `fileinfo`, `pdo_mysql`, `mbstring`, `curl`, `iconv`, `dom`, `xml` …) → **Save**.
5. **PHP options** tab: set the values from A2 → **Save**.

### B2. Create the database

1. **Databases → MySQL Databases**.
2. Fill in the database name (for example `zonely`), user (for example `zonely`) and a strong password → **Create**.
3. Write down the full names hPanel shows. They are prefixed, for example `u123456789_zonely`.
4. The host is **`localhost`**.

### B3. Turn on SSH (recommended)

1. **Advanced → SSH Access** → **Enable**.
2. Note the IP, the **port (65002)** and the username. Set a password or add your SSH key.
3. Connect from your computer:

```bash
ssh -p 65002 u123456789@YOUR.SERVER.IP
```

### B4. Upload and extract

**Option A: File Manager (no SSH needed)**

1. **Files → File Manager**. Open your home folder (`/home/u123456789/`), then `domains/example.com/`.
2. Upload `zonely.zip` into `domains/example.com/` (next to `public_html`, **not inside it**).
3. Right-click the ZIP → **Extract** → into a folder named `zonely`.
4. You now have `domains/example.com/zonely/artisan`. If the files ended up one level deeper (for example `zonely/zonely/`), move them up.

**Option B: SSH**

```bash
cd ~/domains/example.com
# upload zonely.zip first (File Manager or scp), then:
unzip -q zonely.zip -d zonely
ls zonely   # should list app, artisan, public, vendor ...
```

### B5. Point the website at `zonely/public` (layout 1)

On Hostinger the document root is always `domains/example.com/public_html`. Replace that folder with a symlink, using SSH:

```bash
cd ~/domains/example.com
mv public_html public_html_old          # keep the old one as a backup (delete later when the site works)
ln -s zonely/public public_html
ls -l                                   # public_html -> zonely/public
```

**No SSH?** Use layout 2:

1. Upload and extract the ZIP **inside** `public_html` so that `public_html/artisan` and `public_html/.htaccess` exist.
2. The root `.htaccess` handles the rest.
3. In every command below, `zonely/` then means `public_html/`.

### B6. Create the `.env` file

```bash
cd ~/domains/example.com/zonely
cp .env.production.example .env
nano .env
```

With File Manager instead: copy `.env.production.example`, rename the copy to `.env`, then open it with **Edit**.

Fill in at least:

```dotenv
APP_URL=https://example.com
DB_DATABASE=u123456789_zonely
DB_USERNAME=u123456789_zonely
DB_PASSWORD=your-database-password
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@example.com      # a mailbox you create in hPanel → Emails
MAIL_PASSWORD=its-password
MAIL_FROM_ADDRESS=no-reply@example.com
SELLER_NAME="Your Company Ltd."
```

- Leave `APP_KEY=` empty. The next step fills it in.
- Leave the bKash values empty until section G.

### B7. Install: run the commands (SSH)

Hostinger's default `php` is the version you chose in B1. Check with `php -v`. If it shows an older version, use `/opt/alt/php83/usr/bin/php` (or `/usr/bin/php8.3`) instead of `php` below.

```bash
cd ~/domains/example.com/zonely

php -v                                   # must be 8.3+
php artisan key:generate --force         # writes APP_KEY into .env
php artisan migrate --force              # creates all tables
php artisan db:seed --force              # roles, permissions and plans only (no demo data in production)
php artisan storage:link                 # public/storage -> storage/app/public (logos, favicons)
php artisan app:create-admin admin@example.com --name="Your Name"
#   -> you are asked for a password (min 12 characters). This is your super-admin login.

chmod -R 775 storage bootstrap/cache
php artisan optimize                     # caches config, routes, views, events
```

If `storage:link` fails ("symlink() has been disabled"), do this instead:

```bash
cd public && ln -s ../storage/app/public storage && cd ..
```

If that also fails, logos and favicons you upload in **Branding** will not show. Everything else works.

### B8. No SSH? Run the install through a cron job, once

1. **Advanced → Cron Jobs** → create a **custom** cron set to run every minute.
2. Use this command, run it once, then **delete** the cron job:
   ```
   cd /home/u123456789/domains/example.com/zonely && php artisan key:generate --force && php artisan migrate --force && php artisan db:seed --force && php artisan storage:link && php artisan optimize
   ```
3. Create the admin with a second one-time cron, then delete it. The password must be at least 12 characters, and should be changed after the first login.
   ```
   cd /home/u123456789/domains/example.com/zonely && php artisan app:create-admin admin@example.com --password='A-Long-Temporary-Pass-123'
   ```

### B9. Add the scheduler cron (required)

1. **Advanced → Cron Jobs** → **Custom**.
2. Set it to run **every minute** (`* * * * *`) with this command:

```
/usr/bin/php /home/u123456789/domains/example.com/zonely/artisan schedule:run >> /dev/null 2>&1
```

Use the PHP path from B7 if `/usr/bin/php` is not 8.3. This one cron does all of the following:
- Sends queued emails and runs queued jobs. `QUEUE_WORK_FROM_SCHEDULER=true` makes it process the queue for up to 50 seconds each minute.
- Checks domain and mail expiry every hour.
- Runs DNS verification, payment reconciliation and other scheduled tasks.

### B10. SSL and HTTPS

1. hPanel → **Security → SSL** → install the free SSL for `example.com` (and `www`).
2. Turn on **Force HTTPS**.
3. Make sure `APP_URL` in `.env` starts with `https://`. Then run `php artisan optimize` again.

### B11. Test

Open `https://example.com`. You should see the home page. Then:
- Log in at `https://example.com/login` with the admin from B7.
- Check that `https://example.com/.env` shows **404 or 403**, never your settings.

Continue with **section D**.

---

## C. cPanel: step by step

### C1. Set the PHP version and extensions

- **MultiPHP Manager**: tick your domain → PHP **8.3** → Apply.
- **Or Select PHP Version** (CloudLinux): choose **8.3**, tick the extensions from A2, and set the options from A2 under **Options**.
- **MultiPHP INI Editor**: set `memory_limit`, `upload_max_filesize` and `post_max_size` if the panel above is missing.

### C2. Create the database

1. **MySQL® Database Wizard**.
2. Create the database (for example `cpuser_zonely`) and the user (for example `cpuser_zonely`) with a strong password.
3. Give the user **ALL PRIVILEGES** on the database.
4. The host is `localhost`.

### C3. Upload and extract

1. **File Manager** → your home directory (`/home/cpuser/`). Do not go into `public_html`.
2. **Upload** `zonely.zip`.
3. Right-click → **Extract**. You should now have `/home/cpuser/zonely/artisan`.

### C4. Set the document root to `zonely/public`

- **Addon domain or subdomain:** **Domains** → **Manage** (or **Create A New Domain**). Set the **Document Root** to `zonely/public`, untick "Share document root", then **Submit**.
- **Primary (main) domain:** some cPanel versions let you change it under **Domains** as well. If yours does not, use one of these:
  - With **Terminal/SSH**, replace `public_html` with a symlink:
    ```bash
    cd ~ && mv public_html public_html_old && ln -s zonely/public public_html
    ```
    Some hosts do not allow `public_html` to be a symlink. If yours does not, use the next option.
  - Use **layout 2**: extract the ZIP *inside* `public_html`. The root `.htaccess` routes requests to `public/` and blocks private files.

### C5. Create `.env`

Same as **B6**, but the paths are `/home/cpuser/zonely`. The database names are prefixed `cpuser_`.

### C6. Install

Open **Terminal** (cPanel → Advanced → Terminal) or SSH in, then run the same commands as **B7**:

```bash
cd ~/zonely
php -v        # if not 8.3, use e.g. /opt/cpanel/ea-php83/root/usr/bin/php or /usr/local/bin/ea-php83
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan app:create-admin admin@example.com --name="Your Name"
chmod -R 775 storage bootstrap/cache
php artisan optimize
```

No Terminal? Use one-time cron jobs as in **B8**.

### C7. Scheduler cron (required)

**Cron Jobs** → Common Settings: **Once Per Minute (\* \* \* \* \*)**, with this command:

```
/usr/local/bin/php /home/cpuser/zonely/artisan schedule:run >> /dev/null 2>&1
```

- On cPanel the CLI path for a specific version is usually `/opt/cpanel/ea-php83/root/usr/bin/php`.
- To check which PHP the cron uses, run `/usr/local/bin/php -v` in Terminal.

### C8. SSL

1. **SSL/TLS Status** → **Run AutoSSL**.
2. Force HTTPS, using **Domains → Force HTTPS Redirect** or your host's equivalent.
3. Make sure `APP_URL` uses `https://`, then run `php artisan optimize`.

### C9. Test

Same as **B11**.

---

## D. First login and admin setup (both panels)

Log in at `/login` with the admin account, then go to the **Admin** area:

1. **Account → Security** (`/dashboard/account/security`):
   - Turn on **two-factor authentication** for the admin.
   - If you created the admin with a temporary password, change it now.
2. **Branding** (optional): Admin → **Branding** (name, logo, favicon, colours).
3. **SMTP server** (Admin → SMTP server):
   - Enter the SMTP host, port, encryption, username, password and from address.
   - Click **Send test email**.
   - Once enabled, this SMTP server is used for all site email *and* for outgoing webmail. It overrides the `.env` MAIL settings. See section E1 for choosing a provider.
4. **Cloudflare**: paste your Cloudflare API token and click **Connect** (section F). Every domain in your Cloudflare account then appears under **Domains**.
5. **Domains**: open each domain you want to sell under (for example `example.net`):
   - Switch **Domain** and/or **Mail** ON.
   - Set the domain price and the email price (they are separate products).
   - Turning **Mail** on sets up Cloudflare Email Routing for that domain automatically (section E2).
6. **Mail server** (Admin → Mail server): check that each mail domain shows **Receiving**. Set the storage per email account.
7. **Plans & limits**: review the plans, prices and limits.
8. **WhatsApp & Live Chat** (Admin → Trust & support → WhatsApp & Live Chat):
   - Turn the chat widget and/or the WhatsApp button ON.
   - Enter your WhatsApp number in international format (for example `8801XXXXXXXXX`).
   - Choose where each one appears.
9. **bKash**: Admin → **bKash payment API** → enter the credentials → **Test connection** (section G).
10. Register a test customer account from the public site and check:
    - registration, then email verification (this proves SMTP and the cron are working);
    - wallet top-up;
    - creating a domain;
    - creating a mailbox;
    - **Login to Mail**.

---

## E. Email

There are two separate jobs:

1. **Sending.** Verification emails, invoices and outgoing webmail all go through **one SMTP server** (section E1).
2. **Receiving.** Mail sent to customer mailboxes such as `hello@shop.example.net` must reach the app (section E2).

### E1. Sending (SMTP)

The SMTP account must be allowed to send **as the addresses your customers use** (`anything@<your parent mail domains>`).

| Option | Good for | Notes |
|---|---|---|
| Hostinger/cPanel mailbox (`smtp.hostinger.com:465`, or `mail.example.com:465`) | Site notifications from `no-reply@example.com` | Hosting SMTP usually only lets you send **from that one mailbox**. It is fine for site mail, but **not** for customers' webmail sending from other addresses. |
| Transactional provider: Brevo, Mailgun, Amazon SES, SMTP2GO, Postmark | Site mail **and** webmail outbound | Verify each parent mail domain with the provider, then add the **SPF/DKIM records the provider gives you** in Cloudflare DNS. |

- Enter the SMTP details in **Admin → SMTP server** and send a test.
- Add an **SPF** record and the **DKIM** record from your provider.
- Also add a DMARC record, for example `_dmarc TXT "v=DMARC1; p=none; rua=mailto:postmaster@example.net"`.

Copy DNS values exactly as your provider shows them. Do not invent or guess them.

### E2. Receiving mail into the built-in webmail (automatic)

All email accounts live on the app's **built-in mail server** and are read in the built-in webmail. Nothing has to be set up by hand:

1. Connect Cloudflare with a token that has the mail permissions listed in section F.
2. Open a domain in **Admin → Domains** and switch **Mail** ON.
3. The app then, through the Cloudflare API:
   - deploys a small Cloudflare Worker named `zonely-mail` (once per Cloudflare account) holding your site's inbound address and a signing secret;
   - turns on **Email Routing** for the domain's zone (Cloudflare adds and locks its own MX and SPF records);
   - sends every address of the domain (catch-all) to that Worker.
4. **Admin → Mail server** shows each mail domain as **Receiving**, or the exact Cloudflare error with a **Run setup again** button.
5. When a customer buys an email account on that domain, the setup is checked again automatically. Send a test email from Gmail to the new address: it appears in webmail within seconds.

Notes:
- The domain's zone must be **Active** in Cloudflare (nameservers changed at the registrar).
- The endpoint always answers `202`, even for unknown addresses, so nobody can probe which addresses exist. Messages to unknown addresses are dropped.
- Cloudflare Email Routing accepts messages up to 25 MB.
- **Create new signing secret** (Admin → Mail server) updates the Worker automatically.

#### Manual fallback: set up the Worker yourself

Only needed if you prefer not to give the token the Workers and Email Routing permissions.

1. Cloudflare dashboard → **Workers & Pages** → **Create** → "Hello World" worker named `zonely-mail` → **Edit code**: paste `deploy/cloudflare-email-worker.js` → **Deploy**.
2. Worker → **Settings → Variables and Secrets**: `ZONELY_URL` = the **Inbound address** shown in Admin → Mail server; `ZONELY_SECRET` (type **Secret**) = the signing secret (run `php artisan tinker --execute="echo App\Services\Mail\BuiltInMail::inboundSecret();"` to see it). Optional `FALLBACK_EMAIL` = a verified address used if your site is down.
3. For each mail domain: **Email → Email Routing → Enable**, then **Routing rules → Catch-all address → Send to a Worker → `zonely-mail`**.

#### Method 2: cPanel "Pipe to a Program" (cPanel only, when MX points to the cPanel server)

1. Make the customer domains' **MX** point to your cPanel mail server, and add the domain in cPanel (as an addon or alias domain) so cPanel accepts its mail.
2. cPanel → **Email → Default Address** (or **Forwarders → Add Domain Forwarder**).
3. Choose the domain → **Advanced Options** → **Pipe to a Program** and enter:
   ```
   /home/cpuser/zonely/artisan mail:pipe
   ```
   On some servers you must give the PHP binary explicitly:
   ```
   |/usr/local/bin/php -q /home/cpuser/zonely/artisan mail:pipe
   ```
4. Make `artisan` executable: `chmod 755 ~/zonely/artisan`.
5. Send a test email.

Notes:
- The command prints nothing on success. Any output would cause a bounce.
- On a temporary database error it returns code 75, so the mail server retries later instead of bouncing.

> **Note:** Changing DNS records in Cloudflare does **not** change a domain's nameservers at its registrar. The parent domain must already use Cloudflare's nameservers (set at your registrar) for any Cloudflare DNS record, including MX, to take effect.

---

## F. Cloudflare: domain and DNS automation

1. Each parent domain you sell under must be added to **your Cloudflare account**, with its nameservers changed **at the registrar** to the two Cloudflare nameservers Cloudflare shows you. Wait until the zone is **Active**.
2. Create an API token: Cloudflare → **My Profile → API Tokens → Create Token** → **Custom token**.
   - Permissions:
     - **Zone → Zone → Edit** (Read is enough if you will never add or delete domains from the admin panel)
     - **Zone → DNS → Edit**
     - **Zone → Email Routing Rules → Edit** (for automatic mail setup)
     - **Zone → Zone Settings → Edit** (to turn Email Routing on)
     - **Account → Workers Scripts → Edit** (to deploy the mail Worker)
     - **Account → Workers KV Storage → Edit** (lets incoming mail work even when the site is not public, e.g. on a local PC)
   - Account resources: **Include → your account**.
   - Zone resources: **Include → All zones from an account** (needed to add new domains from the admin panel), or **Specific zone(s)**.
   - (Optional) **Client IP Address Filtering**: your server's outgoing IP.
3. Copy the token. It is shown only once.
4. Admin → **Cloudflare** → paste the token → **Connect**. The app checks the token and adds every zone as a domain under **Domains** (services stay OFF until you switch them on). New zones are picked up hourly, or click **Sync domains now**.
5. Make sure `.env` has `CLOUDFLARE_DRIVER=cloudflare`, then run `php artisan optimize`.

**Add, test and delete domains from the admin panel**

- **Add a domain:** Admin → **Cloudflare** → *Add domain to Cloudflare* (or Admin → **Domains → Add domain** and pick *Create in Cloudflare*). The app creates the zone in your Cloudflare account and shows the **two nameservers** Cloudflare assigned. Set those at your registrar; the domain stays *pending* until Cloudflare sees them. Tick **Domain** and/or **Mail** and the DNS and mail routing are set up automatically once the zone is active.
- **Test a domain:** open the domain → **Test domain**. It checks the Cloudflare zone, the nameservers (assigned versus live), the domain and mail services, Email Routing, the MX records and whether Cloudflare can reach your site to deliver mail.
- **Delete a domain:** open the domain → *Delete domain* → type the domain name. Optionally tick *Also delete the zone from Cloudflare*. Customer names and email accounts under it are **suspended, not erased**.
- **Delete a connection:** Admin → **Cloudflare** → *Delete* → type `DELETE`. Its domains stay in the panel, detached from Cloudflare, until you connect a token again.
- **Auto-sync:** zones are synced every 15 minutes by the cron, and also when an admin opens the dashboard, Domains or Cloudflare page (at most every 5 minutes). If the cron is not running, a red banner in the admin panel shows the exact cron command to add.

Every DNS change the app makes is shown in **Admin → DNS records & history**. Records are never deleted silently: removals are confirmed and logged.

---

> **"Cloudflare rejected the API token" / "missing the permission …"?** Admin → Cloudflare → **Check permissions** lists what the token lacks. Add it in Cloudflare (My Profile → API Tokens → **Edit** the token; its value stays the same), then click **Retry failed setups**. To use a different token, click **Replace token**. Failed setups are also retried automatically every hour.

---

## G. bKash payments

1. **Sandbox first.** Admin → **bKash payment API**:
   - **bKash API product**: choose the product bKash enabled for your merchant account. The credentials differ per product.
     - **Tokenized Checkout** (default): the customer is sent to the bKash payment page and returns automatically.
     - **Checkout (popup)**: the bKash payment window opens on your site (bKash `checkout.js`).
   - Mode **Sandbox**; enter the sandbox app key, app secret, username and password (secrets are stored encrypted).
   - Switch **Use these credentials** ON → **Save** → **Test connection**.
   (Alternatively, the `BKASH_*` values in `.env` are used while the admin page is switched off.)
2. Test a wallet top-up with the bKash sandbox test wallet details provided by bKash.
3. **Live.** Once bKash approves your merchant account, switch the mode to **Live**, enter the live credentials, save and test. The standard live URL for the chosen product is filled in (Tokenized: `https://tokenized.pay.bka.sh/v1.2.0-beta`; Checkout: `https://checkout.pay.bka.sh/v1.2.0-beta`); confirm the exact URL and version with bKash and change it under **Advanced** if needed.
4. **Callback URL.** The app sends bKash `https://example.com/payments/callback/bkash` automatically. Your site must be reachable over HTTPS.
5. If bKash asks for your server IP to be whitelisted, find it on hPanel's **Website → Dashboard → Hosting details**, or under **Server Information** in cPanel.

Payments are always verified server-to-server with bKash before a wallet is credited. The wallet ledger is immutable, and each payment is credited only once.

---

## H. Updating to a new version

1. **Back up** first (section I).
2. Put the site in maintenance mode:
   ```bash
   cd ~/domains/example.com/zonely     # cPanel: ~/zonely
   php artisan down --retry=60
   ```
3. Upload the new ZIP and extract it **over** the existing folder, replacing files.
   - Your `.env` and `storage/` folder are not in the ZIP, so they stay untouched.
   - Do **not** delete `storage/`: it holds mail attachments, logs and uploads.
4. Run:
   ```bash
   php artisan migrate --force
   php artisan optimize:clear
   php artisan optimize
   php artisan queue:restart
   php artisan up
   ```

Without SSH, run these as a one-time cron job, as in B8.

---

## I. Backups

- **Hostinger:** **Files → Backups**. There are automatic daily or weekly backups, depending on the plan. You can also download a database backup and a files backup by hand.
- **cPanel:** **Backup** or **Backup Wizard**. Download a full backup, or the home directory and the MySQL database separately.

The things to keep safe:

| What | Why |
|---|---|
| The MySQL database | All accounts, domains, wallet ledger, mail messages |
| `zonely/.env` | Your `APP_KEY`. **Without the same APP_KEY, encrypted data such as API tokens, SMTP passwords and mailbox secrets cannot be read.** |
| `zonely/storage/app/` | Mail attachments, branding files |

Store a copy of `.env` somewhere private, such as a password manager, and **never** in a public place.

---

## J. Troubleshooting

| Problem | Fix |
|---|---|
| **500 error / blank page** | Read `storage/logs/laravel-YYYY-MM-DD.log`. Common causes: wrong DB details in `.env`, `APP_KEY` empty, PHP below 8.3, missing extension. Run `php artisan optimize:clear` after any `.env` change, then `php artisan optimize`. |
| **"Please provide a valid cache path" / permission denied** | `chmod -R 775 storage bootstrap/cache`. If these folders went missing, create them: `mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache`. |
| **The site lists files, or shows `/public` in URLs** | The document root is not `zonely/public`. Redo B5/C4, or check that the root `.htaccess` was uploaded. File Manager hides dot-files: turn on "Show hidden files". |
| **CSS/JS missing (unstyled pages)** | `public/build/` was not uploaded. Re-extract the ZIP. Also check that `APP_URL` matches the real address, including `https`. |
| **No emails arrive / verification email never sent** | (1) The cron is not running. Check its path and PHP version; Hostinger shows the cron output if you remove `>> /dev/null 2>&1` for a test. (2) SMTP is wrong: use **Send test email** in Admin → SMTP server. Run `php artisan queue:failed` to see failed jobs, then `php artisan queue:retry all`. |
| **Jobs stay "pending"** | Check that `QUEUE_WORK_FROM_SCHEDULER=true` is in `.env` and that you ran `php artisan optimize` afterwards. Test by hand: `php artisan queue:work --stop-when-empty`. |
| **"419 Page Expired" on forms** | The session cookie is not kept. `APP_URL` must match the domain exactly, and `SESSION_SECURE_COOKIE=true` requires HTTPS. Clear the browser's cookies for the site. |
| **Logo or favicon not shown** | `public/storage` link missing: see the end of B7. |
| **Inbound mail not appearing (Worker)** | Cloudflare → Worker → **Logs** (real-time). A `401` means the secret or profile ID in `ZONELY_URL` is wrong. Check that the mailbox exists and is *active*, and that the domain's Mail service is ON. |
| **Inbound mail bounces (cPanel pipe)** | Run `chmod 755 artisan`, and check the PHP path in the pipe. Test with `php artisan mail:pipe < some-message.eml`; it must print nothing. |
| **Cloudflare verify fails** | Check the token permissions (section F) and the zone and account resources. If you set an IP filter, the server's outgoing IP must be on it. |
| **`symlink()` disabled** | Use the manual `ln -s` from B7. If that is blocked too, use layout 2. |
| **Moved or renamed the app folder → 500 error mentioning the old path** | The cached config stores absolute paths. Run `php artisan optimize:clear && php artisan optimize` from the new folder, and update the cron path. |
| **Changed `.env` but nothing changed** | The config is cached. Run `php artisan optimize:clear && php artisan optimize`. |

To see the latest errors over SSH:

```bash
tail -n 50 storage/logs/laravel-$(date +%F).log
```

Never set `APP_DEBUG=true` on the live site, except for a few minutes while debugging. It shows secrets on error pages.

---

## K. Security checklist

- [ ] `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] `https://example.com/.env`, `/storage/logs/` and `/composer.json` return 403/404.
- [ ] HTTPS is forced, and `SESSION_SECURE_COOKIE=true`.
- [ ] Two-factor authentication is on for every admin, and the admin password is 12+ characters and unique.
- [ ] The Cloudflare token has only the permissions in section F, limited to your account and zones.
- [ ] The `.env` file permissions are `640` or `600` (`chmod 600 .env`).
- [ ] Automatic backups are on, and a copy of `.env` (APP_KEY) is stored privately.
- [ ] The `public_html_old` folder and any uploaded ZIP files are deleted from the server after go-live.
- [ ] No demo data in production. Never run `php artisan db:seed --class=DemoSeeder` or `PrototypeSeeder` on the live site; PrototypeSeeder refuses to run in production anyway.

## L. Go-live checklist

- [ ] The site opens over HTTPS, and you can log in as admin.
- [ ] The cron runs every minute: `php artisan queue:failed` shows nothing and the verification email of a test account arrives.
- [ ] Admin → SMTP server: test email received.
- [ ] Cloudflare connection verified; parent domains configured with prices.
- [ ] A test customer can register, verify their email, top up the wallet (bKash sandbox, then live), create a domain, create a mailbox, log in to webmail, and send and receive mail.
- [ ] Live chat and WhatsApp buttons appear where configured, and the admin can reply in Admin → Live chat.
