# Roadmap

## Phase 1: Universal booking calendar (this release) ✅

- Multi-calendar workspaces (agency + client sites), client logins
- Google, Microsoft, CalDAV (Yahoo, iCloud, Fastmail, Zoho, Nextcloud, cPanel) and ICS-feed connectors
- Availability engine: weekly hours, overrides, notice, window, buffers, daily limits, DST
- Embeddable inline and popup widget, hosted booking pages, public JSON API
- Per-calendar SMTP, ICS invites, confirmations, cancellations, reminders
- cPanel-friendly web installer, cron, zero dependencies

## Phase 2: Business features

- **Reschedule** (guest and host) instead of cancel-and-rebook
- **Payments** with Stripe Checkout for paid consultations and deposits
- **Team / round-robin**: several hosts per calendar, each with their own connected accounts
- **Collective events**: book a time when *all* selected people are free
- Group bookings with seat limits (tours, classes, webinars)
- Zoom integration for auto-generated meeting links
- SMS reminders (Twilio) and custom email templates
- Webhooks (booking created/cancelled) for Zapier/Make/CRMs
- Server-pushed calendar updates (Google push channels, Graph subscriptions) instead of polling + cache

## Phase 3: Family calendar app

Built on the same engine. A family is a workspace, and its members' calendars are already supported connectors.

- **Members & roles**: parents (admins), teens, kids (view-only / no email needed), caregivers and grandparents (guest access)
- **Merged family view**: everyone's Google, Outlook, Yahoo and iCloud calendars in one color-coded day/week/month view (read through the existing providers; new `events` table for family-owned events)
- **Shared family events** written back to each member's own calendar via the existing `createEvent` providers
- **"When is everyone free?"**: the availability engine run across members (the collective-events feature from Phase 2)
- **Booking links for the family**: e.g. grandparents book babysitting slots, or other parents book playdates or carpools
- Chores and lists, meal plan, school/sports ICS feeds (already supported)
- Installable mobile web app (PWA) with push notifications, then native apps using the public API

### Data model additions for the family app

```
members(id, workspace_id, user_id NULL, name, color, role)
calendar_accounts.member_id        -- which member owns a connected calendar
events(id, workspace_id, title, start_utc, end_utc, all_day, rrule, member_ids JSON, location, notes)
lists(id, workspace_id, kind: chores|shopping|todo), list_items(...)
```
