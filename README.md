# SyncCal

A self-hosted, universal booking calendar you can drop into any website. It works like Tidycal or Calendly: it checks every calendar you connect for busy time and offers visitors only the slots when you're actually free.

- **One install, many sites.** Run it once (for example `book.youragency.com`) and create a separate calendar for your own business, for each client website, or for a family. Each has its own connected accounts, hours, branding, email sender and embed code. Clients can get their own login.
- **Connects to the calendars people actually use**

  | Service | How | Reads busy time | Adds bookings | Video link |
  |---|---|---|---|---|
  | Gmail / Google Workspace | Google Calendar API (OAuth) | ✓ | ✓ (Google sends the invite) | Google Meet |
  | Outlook.com / Hotmail / Microsoft 365 | Microsoft Graph (OAuth) | ✓ | ✓ (Outlook sends the invite) | Teams (work accounts) |
  | Yahoo, iCloud, Fastmail, Zoho, GMX, Nextcloud, cPanel calendars | CalDAV + app password | ✓ | ✓ | – |
  | Anything with an iCal/ICS link (Airbnb, school, team calendars…) | ICS feed | ✓ | – | – |
  | Any SMTP mailbox (Gmail, Outlook, Yahoo, iCloud, Zoho, cPanel) | SMTP | – | Emails a standard `.ics` invite | – |

  > **POP3 / IMAP / SMTP are email-only protocols** and can't read or write calendars. SyncCal sends booking emails from any SMTP account, and every confirmation carries a standard calendar invite that Gmail, Outlook, Apple Mail and Yahoo add with one click.
- **Embeds anywhere** with one `<script>` tag: WordPress, Wix, Squarespace, Webflow, Shopify or plain HTML. Inline or popup. The widget lives in a Shadow DOM, so the host site's CSS can't break it.
- **Built for shared hosting.** Plain PHP 8.1+, MySQL or SQLite, no Composer, no Node, no background daemon. Upload, point a subdomain at `public/`, run the web installer.

## Features

- Booking types with duration, start-time interval, weekly hours, date overrides (holidays), minimum notice, booking window, buffers, daily limits and custom questions.
- Timezone-aware: hosts set hours in their zone, visitors see times in theirs, and DST is handled correctly.
- Recurring events (RRULE, EXDATE, moved instances) are expanded for CalDAV and ICS feeds.
- Live re-check at booking time, plus a database lock, prevents double-booking.
- Branded confirmation, cancellation and 24-hour reminder emails; host notifications include the guest's answers.
- Self-service cancel link for guests; cancelling removes the event from the host calendar and notifies both sides.
- Add-to-Google / Outlook / Apple buttons on the confirmation screen, and a `synccal:booked` browser event for analytics.
- Calendar errors (expired token, wrong password) are flagged on the dashboard instead of failing silently.
- Security: OAuth tokens and calendar/SMTP passwords encrypted at rest (libsodium), CSRF protection, login throttling, honeypot + per-IP rate limit on the public booking endpoint, per-calendar CORS allowlist, XXE-safe XML parsing.

## Quick start (local)

```bash
php bin/install.php --url=http://localhost:8080 --db=sqlite --business="Wanderlust Travel" \
  --tz=America/New_York --email=you@example.com --password=changeme123
php -S localhost:8080 -t public public/index.php
```

Open http://localhost:8080/admin. For local testing set `'transport' => 'log'` under `mail` in `config.php`, and emails are written to `storage/logs/mail.log`.

## Deploying on cPanel (Verpex, etc.)

See **[docs/DEPLOY-CPANEL.md](docs/DEPLOY-CPANEL.md)**. In short: create a MySQL database, upload the folder, point a subdomain's document root at `public/`, visit `/install`, then add a cron job for `bin/cron.php`.

To turn on Google and Outlook connections, see **[docs/OAUTH-SETUP.md](docs/OAUTH-SETUP.md)** (one-time, about 10 minutes each).

## Embedding

```html
<!-- Inline -->
<div data-synccal data-workspace="wanderlust-travel" data-event="consultation"></div>
<script src="https://book.youragency.com/widget.js" async></script>

<!-- Popup button -->
<button data-synccal-popup data-workspace="wanderlust-travel" data-event="consultation">Book a call</button>
```

The admin's **Add to website** page generates these for each calendar. The public JSON API the widget uses is documented in [docs/API.md](docs/API.md). Build your own front end (or a mobile app) on top of it.

## Tests

```bash
php tests/run.php
```

The suite (42 tests) covers recurrence expansion, ICS parsing and generation, availability rules and DST, the booking and cancel flow, double-booking prevention, the Google, Microsoft and CalDAV connectors (against simulated servers), the public API and CORS, and the SMTP client against a local fake server.

## Project layout

```
public/          Web root: index.php (front controller), widget.js, assets
src/
  Booking/       Availability engine, booking service
  Calendar/      Provider interface + Google, Microsoft, CalDAV, ICS feed; RRULE/ICS parsing
  Mail/          SMTP client, mailer, email templates
  Controllers/   Admin, public API/pages, installer
views/           PHP templates
bin/             cron.php, install.php
docs/            Deployment, OAuth setup, API, roadmap
```

Adding another calendar service means implementing `src/Calendar/CalendarProvider.php` and adding one line to `ProviderFactory`.

## Roadmap

See [docs/ROADMAP.md](docs/ROADMAP.md), including the **family calendar app** built on this engine.
