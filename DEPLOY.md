# Deploying to Hostinger

This guide puts the booking app on a **subdomain** (for example `book.yourdomain.com`), so your main
WordPress site keeps running untouched. Replace `yourdomain.com`, `u123456789` and the other example
values with your own.

**You need:** a Hostinger plan with **SSH access** (Premium, Business or Cloud), and access to the
private GitHub repository `AnjeshDbz/booking-ui`.

---

## 1. In hPanel (Hostinger's control panel)

1. **PHP version:** *Websites → Manage → Advanced → PHP Configuration* → choose **PHP 8.3** (8.2 minimum).
   Make sure these extensions are ticked: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `xml`, `ctype`, `tokenizer`.
2. **Subdomain:** *Domains → Subdomains* → create `book` → note the folder hPanel shows for it
   (for example `domains/yourdomain.com/public_html/book`).
3. **Database:** *Databases → MySQL Databases* → create a database and a user with a strong password.
   Write down the **database name**, **username**, **password** (Hostinger adds a prefix such as `u123456789_`)
   and the **MySQL host** shown on that page.
4. **SSH:** *Advanced → SSH Access* → enable it and note the **host, port and username**.
5. **Email (for booking emails):** *Emails* → create a mailbox such as `bookings@yourdomain.com`.

## 2. Connect to the server

From your computer (PowerShell or Terminal), using the details from step 1.4:

```bash
ssh -p 65002 u123456789@your-server-ip
```

## 3. Let the server read your private GitHub repository

```bash
ssh-keygen -t ed25519 -C "hostinger-booking" -f ~/.ssh/github_booking -N ""
cat ~/.ssh/github_booking.pub
```

Copy the printed line. On GitHub open **AnjeshDbz/booking-ui → Settings → Deploy keys → Add deploy key**,
paste it, give it a name, and leave **"Allow write access" unticked** (read-only).

Back on the server:

```bash
cat >> ~/.ssh/config <<'EOF'
Host github.com
  IdentityFile ~/.ssh/github_booking
  IdentitiesOnly yes
EOF
chmod 600 ~/.ssh/config
ssh -T git@github.com   # answer "yes"; it should greet AnjeshDbz/booking-ui
```

## 4. Install the app (outside public_html)

```bash
cd ~
git clone git@github.com:AnjeshDbz/booking-ui.git
cd booking-ui
composer install --no-dev --optimize-autoloader
cp .env.production.example .env
nano .env
```

In `.env`, fill in at least:

| Setting | Value |
|---|---|
| `APP_URL` | `https://book.yourdomain.com` |
| `WEBSITE_URL` | your main site, e.g. `https://yourdomain.com` |
| `DB_HOST` | the MySQL host from hPanel (often `localhost`) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from step 1.3 |
| `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | the mailbox from step 1.5 (or set these later in the dashboard) |

Save with **Ctrl+O, Enter, Ctrl+X**. Then:

```bash
php artisan key:generate --force
php artisan migrate --force
php artisan app:create-admin
chmod -R 775 storage bootstrap/cache
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

`app:create-admin` asks for your email and a strong password; that is your dashboard login.

> Don't run `php artisan db:seed` on the live server; it creates a test account.

## 5. Point the subdomain at the app's `public` folder

Only the `public` folder may be visible on the web. Replace the subdomain's folder with a link to it
(use the folder from step 1.2):

```bash
rm -rf ~/domains/yourdomain.com/public_html/book
ln -s ~/booking-ui/public ~/domains/yourdomain.com/public_html/book
```

## 6. HTTPS

*Security → SSL* → install the free SSL certificate for `book.yourdomain.com`, then switch on
**Force HTTPS**. Wait a few minutes and open `https://book.yourdomain.com`.

## 7. Background tasks (recommended)

*Advanced → Cron Jobs* → add a job that runs **every minute**:

```
/usr/bin/php /home/u123456789/booking-ui/artisan schedule:run
```

(Expired checkout holds are also cleared during normal page views, so this is a safety net.)

## 8. Finish in the dashboard

Sign in at `https://book.yourdomain.com/login`, then:

1. **Settings → Business details:** name *In A Swank Way!*, contact email and phone.
2. **Settings → Email (SMTP):** press **Hostinger**, enter the mailbox and its password, save, then **Send test email**.
3. **Settings → Payment gateway:** paste your **live** Razorpay Key ID and Secret, then **Test connection**.
   In Razorpay → *Settings → Webhooks* add `https://book.yourdomain.com/webhooks/razorpay`
   with events `payment.captured` and `order.paid`, and paste the same secret into the webhook field.
4. **Podcast Services / Podcast Time Slots:** add your shows and weekly times.
5. **Studios & Availability:** fill in Studio A (price, photos, hours) and switch it on.
6. **My account:** turn on two-factor sign-in.

Then on the server:

```bash
cd ~/booking-ui && php artisan app:security-check
```

Every line should say PASS (INFO for the optional CAPTCHA is fine).

---

## Updating later

After pushing new code to GitHub, on the server:

```bash
cd ~/booking-ui && bash deploy/update.sh
```

It turns on maintenance mode, pulls the code, installs packages, updates the database
(adds tables/columns, never deletes data), rebuilds caches and runs the security check.

## If something goes wrong

| Problem | Fix |
|---|---|
| **500 error** | Look at `~/booking-ui/storage/logs/laravel-*.log` (newest file). |
| **403 or a blank page** | The subdomain folder isn't linked to `public/` (step 5). Check with `ls -l ~/domains/yourdomain.com/public_html/`. |
| **"Permission denied" in logs** | `chmod -R 775 ~/booking-ui/storage ~/booking-ui/bootstrap/cache` |
| **Database connection refused** | Check `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in `.env`, then `php artisan config:cache`. |
| **Changes to `.env` don't apply** | Run `php artisan config:cache` after every `.env` edit. |
| **Emails not arriving** | Settings → Email (SMTP) → **Send test email** shows the mail server's exact error. |

---

# Option B: manual upload with File Manager (no Git)

Layout on Hostinger (example domain `speedy-chocolate-albatross-98.hostingersite.com`):

```
/domains/<domain>/booking-app/            ← the app (not reachable from the web)
/domains/<domain>/public_html/booking/    ← only the public files → https://<domain>/booking
```

1. **Build the packages** on your computer (or use the ones in `deploy/packages/`):
   - `1-booking-app.zip`: the app with production packages (`composer install --no-dev`), no `.env`, no tests.
   - `2-booking-public.zip`: the contents of `public/`, with `index.php` replaced by
     `deploy/hostinger-public-index.php` (it loads the app from `../../booking-app`).
2. **File Manager → `/domains/<domain>/`** → upload `1-booking-app.zip` → **Extract** → you get `booking-app/`.
3. **File Manager → `public_html/booking/`** → upload `2-booking-public.zip` → **Extract** here.
4. **Database:** hPanel → Databases → create database + user.
5. **`.env`:** in `booking-app/`, copy `.env.production.example` to `.env` and edit:
   `APP_URL=https://<domain>/booking`, `WEBSITE_URL=https://<domain>`, `DB_HOST` (as shown in hPanel, usually `localhost`),
   `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
6. **Terminal** (File Manager's terminal icon, or SSH):
   ```bash
   cd ~/domains/<domain>/booking-app
   php artisan key:generate --force
   php artisan migrate --force
   php artisan app:create-admin
   chmod -R 775 storage bootstrap/cache
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
7. Open `https://<domain>/booking` and sign in at `https://<domain>/booking/login`, then follow step 8 above.

**Updating manually:** upload a new `1-booking-app.zip`, extract over `booking-app/` (your `.env` and
`storage/` stay), re-upload `2-booking-public.zip` into `public_html/booking/` if public files changed,
then run `php artisan migrate --force && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache`.
