# Deploying SyncCal on cPanel

Works on Verpex and any standard cPanel host (Apache or LiteSpeed). Takes about 15 minutes.

## Requirements

- PHP 8.1 or newer, with extensions: `pdo_mysql`, `curl`, `openssl`, `sodium`, `mbstring`, `dom`. In cPanel go to **Select PHP Version** (or **MultiPHP Manager**) and pick 8.2 or 8.3. Most of these extensions are on by default.
- A MySQL / MariaDB database.
- An SSL certificate on the domain (cPanel's free AutoSSL is fine). Google and Microsoft require HTTPS for sign-in.

## 1. Create the database

cPanel → **MySQL® Database Wizard**:

1. Database name, e.g. `synccal` (cPanel prefixes it: `cpuser_synccal`)
2. A user with a strong password
3. Tick **ALL PRIVILEGES**

Keep the full database name, username and password for step 4.

## 2. Create a subdomain

cPanel → **Domains** (or **Subdomains**) → create `book.yourdomain.com`.

Set its **Document Root** to `synccal/public`, e.g. `/home/cpuser/synccal/public`. This keeps the app code and `config.php` outside the web root.

> Can't change the document root? Upload SyncCal into the folder the domain already serves. The `.htaccess` in the project root forwards requests into `public/` and blocks access to everything else.

## 3. Upload the files

Either:

- **Git** (cPanel → Git™ Version Control): clone `https://github.com/cmcsrgithub/SyncCal` into `/home/cpuser/synccal`, or
- **File Manager**: upload the repository ZIP to `/home/cpuser/` and extract it, so you get `/home/cpuser/synccal/public/index.php`.

Make sure `storage/` is writable (permissions `755`; use `775` if your host runs PHP as a different user).

## 4. Run the installer

Visit `https://book.yourdomain.com/install` and fill in:

- **Site address**: `https://book.yourdomain.com`
- **Database**: MySQL, host `localhost`, plus the name, user and password from step 1
- **Your business** and timezone
- **Admin login**

The installer creates the tables, your first calendar and your admin account, and writes `config.php`. If the server won't let it write the file, it shows the contents for you to paste into a new `config.php` via File Manager.

**Run the installer right after uploading.** Until `config.php` exists, anyone who finds `/install` could run it.

## 5. Add the cron job

cPanel → **Cron Jobs** → add, every 10 minutes (`*/10 * * * *`):

```
/usr/local/bin/php /home/cpuser/synccal/bin/cron.php >/dev/null 2>&1
```

This sends 24-hour reminders. If your plan has no cron, use a free external pinger to call `https://book.yourdomain.com/cron?key=YOUR_CRON_KEY` (the key is in `config.php`).

## 6. Email

By default SyncCal uses PHP `mail()`. For reliable delivery, set up SMTP in the admin under **Settings → Email**. Each calendar can use its own mailbox, which matters if your clients want confirmations sent from their own domain:

| Provider | Server | Port / security | Password |
|---|---|---|---|
| cPanel mailbox | `mail.yourdomain.com` | 465 SSL | mailbox password |
| Gmail / Workspace | `smtp.gmail.com` | 587 STARTTLS | [App password](https://myaccount.google.com/apppasswords) |
| Outlook / Microsoft 365 | `smtp.office365.com` | 587 STARTTLS | account password (SMTP AUTH must be enabled) |
| Yahoo | `smtp.mail.yahoo.com` | 465 SSL | App password |
| iCloud | `smtp.mail.me.com` | 587 STARTTLS | App-specific password |

Use **Send test email** to confirm it works. For best inbox placement, add SPF/DKIM for your domain (cPanel → **Email Deliverability**).

## 7. Force HTTPS

Uncomment the two `RewriteCond`/`RewriteRule` lines near the top of `public/.htaccess`.

## Updating

Pull the new version with Git, or overwrite the files, leaving `config.php` and `storage/` in place. The database schema is created with `IF NOT EXISTS`; future versions will include a migration step in their release notes.

## Backups

Back up the MySQL database and `config.php` together. **The `app_key` in `config.php` decrypts the stored calendar tokens and passwords.** Without it, connected calendars have to be reconnected.
