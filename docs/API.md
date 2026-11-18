# Public API (v1)

The embeddable widget uses this JSON API, and you can use it to build custom booking pages or a mobile app. All times are ISO-8601 UTC. CORS follows each calendar's **Websites allowed to embed** setting (any origin when it's empty).

`{ws}` is the calendar's page address (slug) and `{type}` is a booking type's link.

### `GET /api/v1/{ws}`
Calendar info and its active booking types.

```json
{ "workspace": { "name": "Wanderlust Travel", "slug": "wanderlust-travel", "timezone": "America/New_York", "brand_color": "#0f766e", "logo_url": null },
  "event_types": [{ "slug": "30min", "title": "Trip Planning Call", "description": "…", "duration": 30, "location": "",
                    "needs_phone": false, "questions": [{ "label": "Where would you like to go?", "required": true }], "max_days_ahead": 60 }] }
```

### `GET /api/v1/{ws}/{type}`
A single booking type (same shape, as `event_type`).

### `GET /api/v1/{ws}/{type}/slots?from=…&to=…`
Open start times between two instants (at most 62 days apart).

```json
{ "slots": ["2026-11-23T14:00:00Z", "2026-11-23T14:30:00Z"], "duration": 30, "host_timezone": "America/New_York" }
```

### `POST /api/v1/{ws}/{type}/book`
```json
{ "start": "2026-11-23T17:00:00Z", "name": "Ana", "email": "ana@example.com", "timezone": "Europe/Lisbon",
  "answers": ["Lisbon and Porto", "2"], "phone": "" }
```
`answers` follows the order of `questions`. Returns `201` with:

```json
{ "booking": { "uid": "…", "title": "…", "start": "…", "end": "…", "location": "…", "meeting_url": null, "status": "confirmed",
               "manage_url": "…", "ics_url": "…", "google_calendar_url": "…", "outlook_calendar_url": "…" } }
```
Errors return `422` with `{ "error": "message safe to show the visitor" }`, e.g. when the slot was just taken.

### `GET /api/v1/booking/{uid}/ics?token=…`
Download the booking as an `.ics` file.

### `POST /api/v1/booking/{uid}/cancel`
`{ "token": "…", "reason": "optional" }` cancels the booking, removes it from the host's calendar, and emails both sides.

The token is the `token` query parameter in `manage_url`.
