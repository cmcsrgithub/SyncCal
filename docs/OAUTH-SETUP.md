# Connecting Google and Microsoft calendars

Google and Microsoft require each SyncCal install to register as an app once. After that, you and your clients just click **Connect Google** or **Connect Microsoft** and sign in. Yahoo, iCloud and other CalDAV services need no setup; they use app passwords.

Replace `https://book.yourdomain.com` below with your SyncCal address.

## Google (Gmail / Google Workspace)

1. Go to <https://console.cloud.google.com/> and create a project, e.g. "SyncCal".
2. **APIs & Services → Library**: enable **Google Calendar API**.
3. **APIs & Services → OAuth consent screen** (Google Auth Platform → Branding / Audience):
   - User type **External**; app name, support email, and your domain under authorized domains.
   - Scopes: `openid`, `email`, `.../auth/calendar.events`, `.../auth/calendar.readonly`.
   - While in **Testing** mode, add each Google account that will connect as a test user (up to 100). To let any Google user connect, submit the app for verification. Calendar scopes are "sensitive", so Google reviews the app (usually a few days; you need a privacy policy URL).
4. **Credentials → Create credentials → OAuth client ID** → *Web application*
   - Authorized redirect URI: `https://book.yourdomain.com/oauth/google/callback`
5. Copy the client ID and secret into `config.php`:

```php
'google' => ['client_id' => '1234-abc.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-...'],
```

## Microsoft (Outlook.com, Hotmail, Live, Microsoft 365)

1. Go to <https://entra.microsoft.com/> → **Applications → App registrations → New registration**.
   - Name: SyncCal
   - Supported account types: **Accounts in any organizational directory and personal Microsoft accounts**
   - Redirect URI: platform **Web**, `https://book.yourdomain.com/oauth/microsoft/callback`
2. **Certificates & secrets → New client secret**. Copy the *Value* (not the ID). Secrets expire; set a calendar reminder to rotate it.
3. **API permissions → Add → Microsoft Graph → Delegated**: `openid`, `email`, `offline_access`, `User.Read`, `Calendars.ReadWrite`.
4. Copy the **Application (client) ID** and secret into `config.php`:

```php
'microsoft' => ['client_id' => '00000000-0000-...', 'client_secret' => '...', 'tenant' => 'common'],
```

Teams meeting links only work on Microsoft 365 work/school accounts; personal Outlook.com accounts can't create them.

## Yahoo, iCloud and others (CalDAV)

No developer setup. Each user creates an **app password** and enters it under **Calendars → CalDAV**:

- **Yahoo**: Account Info → Account Security → Generate app password. Server: `https://caldav.calendar.yahoo.com`
- **iCloud**: appleid.apple.com → Sign-In and Security → App-Specific Passwords. Server: `https://caldav.icloud.com`
- **Fastmail**: Settings → Privacy & Security → App passwords (CalDAV access). Server: `https://caldav.fastmail.com/dav/`
- **cPanel calendars**: Server `https://yourdomain.com:2080`, with the mailbox's login.
