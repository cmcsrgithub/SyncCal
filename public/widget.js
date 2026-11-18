/*!
 * SyncCal booking widget, dependency-free and safe to embed on any site.
 *
 * Inline:  <div data-synccal data-workspace="acme" data-event="30min"></div>
 * Popup:   <button data-synccal-popup data-workspace="acme" data-event="30min">Book</button>
 *          <script src="https://book.example.com/widget.js" async></script>
 */
(function () {
  'use strict';

  var script = document.currentScript || Array.prototype.slice.call(document.scripts).filter(function (s) {
    return /\/widget\.js(\?|$)/.test(s.src);
  }).pop();
  var BASE = script ? script.src.replace(/\/widget\.js(\?.*)?$/, '') : '';

  if (window.SyncCal && window.SyncCal.scan) { window.SyncCal.scan(); return; }

  var CSS = [
    ':host{all:initial;display:block;container-type:inline-size;--b:#2563eb;--t:#0f172a;--m:#64748b;--l:#e2e8f0;--bg:#fff;--soft:#f1f5f9;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:var(--t)}',
    '*{box-sizing:border-box}',
    '.sc{background:var(--bg);border:1px solid var(--l);border-radius:14px;overflow:hidden;box-shadow:0 1px 3px rgba(15,23,42,.06)}',
    '.hd{padding:20px 22px;border-bottom:1px solid var(--l)}',
    '.hd img{max-height:40px;display:block;margin-bottom:8px}',
    '.ws{color:var(--m);font-size:14px;font-weight:600}',
    'h2{margin:2px 0 6px;font-size:21px;line-height:1.25;letter-spacing:-.01em}',
    '.meta{display:flex;flex-wrap:wrap;gap:6px 16px;color:var(--m);font-size:14px}',
    '.desc{margin:10px 0 0;color:#334155;white-space:pre-line}',
    '.bd{padding:18px 22px 22px}',
    '.cols{display:grid;gap:20px}',
    '@container (min-width:620px){.cols{grid-template-columns:1fr 210px}}',
    '.mh{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}',
    '.mh strong{font-size:16px}',
    '.nav{display:flex;gap:6px}',
    'button{font:inherit;color:inherit;cursor:pointer}',
    '.ib{width:34px;height:34px;border-radius:999px;border:1px solid var(--l);background:var(--bg);display:grid;place-items:center;font-size:16px}',
    '.ib:disabled{opacity:.35;cursor:default}',
    '.grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;text-align:center}',
    '.dow{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--m);padding:4px 0}',
    '.day{aspect-ratio:1;max-height:46px;border:0;border-radius:999px;background:transparent;color:var(--m);font-size:14px}',
    '.day.av{background:color-mix(in srgb,var(--b) 12%,transparent);color:var(--b);font-weight:700}',
    '.day.av:hover{background:color-mix(in srgb,var(--b) 22%,transparent)}',
    '.day.sel{background:var(--b);color:#fff}',
    '.day:disabled{cursor:default}',
    '.day.today{text-decoration:underline;text-underline-offset:3px}',
    '.slots h3{font-size:14px;margin:0 0 10px;font-weight:600}',
    '.sl{display:grid;gap:8px;max-height:340px;overflow:auto;padding-right:2px}',
    '.slot{border:1px solid var(--b);color:var(--b);background:var(--bg);border-radius:8px;padding:10px;font-weight:600}',
    '.slot:hover{background:var(--b);color:#fff}',
    '.tz{margin-top:16px;display:flex;align-items:center;gap:8px;color:var(--m);font-size:13px}',
    'select,input,textarea{font:inherit;color:var(--t);background:var(--bg);border:1px solid var(--l);border-radius:8px;padding:9px 11px;width:100%}',
    '.tz select{width:auto;max-width:100%;padding:5px 8px;font-size:13px}',
    'select:focus,input:focus,textarea:focus,button:focus-visible{outline:2px solid var(--b);outline-offset:1px}',
    'label{display:block;font-weight:600;font-size:13px;margin-bottom:4px}',
    '.f{margin-bottom:14px}',
    'textarea{min-height:70px;resize:vertical}',
    '.btn{background:var(--b);color:#fff;border:0;border-radius:8px;padding:11px 18px;font-weight:700}',
    '.btn:disabled{opacity:.6}',
    '.lnk{background:none;border:0;color:var(--b);padding:0;font-weight:600}',
    '.pick{display:flex;gap:10px;align-items:center;background:var(--soft);border-radius:10px;padding:12px 14px;margin-bottom:16px}',
    '.err{background:#fee2e2;color:#991b1b;border-radius:8px;padding:10px 12px;margin-bottom:12px}',
    '.empty{color:var(--m);padding:16px 0}',
    '.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}',
    '.done{text-align:center;padding:12px 0}',
    '.ok{width:56px;height:56px;border-radius:999px;background:color-mix(in srgb,var(--b) 14%,transparent);color:var(--b);display:grid;place-items:center;font-size:28px;margin:0 auto 10px}',
    '.add{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-top:16px}',
    '.add a{border:1px solid var(--l);border-radius:8px;padding:8px 12px;color:var(--t);text-decoration:none;font-size:14px}',
    '.types{display:grid;gap:10px}',
    '.type{text-align:left;border:1px solid var(--l);border-left:4px solid var(--b);background:var(--bg);border-radius:10px;padding:14px 16px}',
    '.type:hover{border-color:var(--b)}',
    '.type small{display:block;color:var(--m);margin-top:2px}',
    '.load{color:var(--m);padding:30px 0;text-align:center}',
    '.ft{text-align:center;font-size:11px;color:var(--m);padding:0 0 12px}',
    '.ft a{color:inherit}'
  ].join('');

  function el(tag, attrs) {
    var n = document.createElement(tag);
    if (attrs) {
      for (var k in attrs) {
        if (!Object.prototype.hasOwnProperty.call(attrs, k) || attrs[k] == null || attrs[k] === false) continue;
        if (k === 'text') n.textContent = attrs[k];
        else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), attrs[k]);
        else n.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
      }
    }
    for (var i = 2; i < arguments.length; i++) {
      var c = arguments[i];
      if (c == null || c === false) continue;
      if (Array.isArray(c)) c.forEach(function (x) { if (x) n.appendChild(typeof x === 'string' ? document.createTextNode(x) : x); });
      else n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    }
    return n;
  }

  function api(path, opts) {
    return fetch(BASE + '/api/v1/' + path, opts).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok) throw new Error(data.error || 'Something went wrong. Please try again.');
        return data;
      });
    });
  }

  function pad(n) { return (n < 10 ? '0' : '') + n; }

  /** YYYY-MM-DD for an instant as seen in a timezone. */
  function dateKey(date, tz) {
    var p = {};
    new Intl.DateTimeFormat('en-US', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' })
      .formatToParts(date).forEach(function (x) { p[x.type] = x.value; });
    return p.year + '-' + p.month + '-' + p.day;
  }

  function localTz() {
    try { return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) { return 'UTC'; }
  }

  function allTimezones(current) {
    var list = [];
    try { list = Intl.supportedValuesOf('timeZone'); } catch (e) { /* older browsers */ }
    if (list.indexOf(current) < 0) list.unshift(current);
    return list;
  }

  function Widget(host, opts) {
    this.host = host;
    this.o = opts;
    this.root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;
    this.tz = localTz();
    this.slotsByDay = {};
    this.loadedMonths = {};
    this.step = 'loading';
    var style = el('style');
    style.textContent = CSS;
    this.root.appendChild(style);
    this.box = el('div', { 'class': 'sc', part: 'container' });
    this.root.appendChild(this.box);
    this.render();
    this.init();
  }

  Widget.prototype.color = function (c) {
    if (c && /^#[0-9a-f]{3,8}$/i.test(c)) this.host.style.setProperty('--b', c);
  };

  Widget.prototype.init = function () {
    var self = this;
    if (this.o.event) {
      api(encodeURIComponent(this.o.workspace) + '/' + encodeURIComponent(this.o.event)).then(function (d) {
        self.selectType(d.workspace, d.event_type);
      }).catch(function (e) { self.fail(e); });
    } else {
      api(encodeURIComponent(this.o.workspace)).then(function (d) {
        self.ws = d.workspace;
        self.color(self.o.color || d.workspace.brand_color);
        self.types = d.event_types;
        if (d.event_types.length === 1) self.selectType(d.workspace, d.event_types[0]);
        else { self.step = 'types'; self.render(); }
      }).catch(function (e) { self.fail(e); });
    }
  };

  Widget.prototype.fail = function (e) {
    this.error = e.message;
    this.step = 'error';
    this.render();
  };

  Widget.prototype.selectType = function (ws, et) {
    this.ws = ws;
    this.et = et;
    this.color(this.o.color || ws.brand_color);
    this.slotsByDay = {};
    this.loadedMonths = {};
    this.selectedDay = null;
    var now = new Date();
    var today = dateKey(now, this.tz);
    this.month = { y: +today.slice(0, 4), m: +today.slice(5, 7) };
    this.step = 'calendar';
    this.autoAdvance = 2;
    this.render();
    this.loadMonth();
  };

  Widget.prototype.monthKey = function () { return this.month.y + '-' + pad(this.month.m); };

  Widget.prototype.loadMonth = function () {
    var self = this;
    var key = this.monthKey();
    if (this.loadedMonths[key] === true) { this.render(); return; }
    if (this.loadedMonths[key] === 'loading') return;
    this.loadedMonths[key] = 'loading';
    // Fetch a UTC window wide enough to cover the whole month in any timezone.
    var from = new Date(Date.UTC(this.month.y, this.month.m - 1, 1) - 14 * 3600e3);
    var to = new Date(Date.UTC(this.month.y, this.month.m, 1) + 14 * 3600e3);
    var now = new Date();
    if (from < now) from = now;
    if (to <= from) { this.loadedMonths[key] = true; this.render(); return; }
    var path = encodeURIComponent(this.o.workspace) + '/' + encodeURIComponent(this.et.slug) +
      '/slots?from=' + encodeURIComponent(from.toISOString()) + '&to=' + encodeURIComponent(to.toISOString());
    this.render();
    api(path).then(function (d) {
      self.rawSlots = (self.rawSlots || []).concat(d.slots);
      self.regroup();
      self.loadedMonths[key] = true;
      if (!self.selectedDay || self.selectedDay.slice(0, 7) !== key) {
        var first = Object.keys(self.slotsByDay).sort().filter(function (k) { return k.slice(0, 7) === key; })[0];
        if (first) self.selectedDay = first;
        else if (self.autoAdvance > 0 && self.canNext()) {
          // Nothing left this month: jump ahead so visitors don't see an empty calendar.
          self.autoAdvance--;
          self.shiftMonth(1);
          return;
        }
      }
      self.render();
    }).catch(function (e) { self.loadedMonths[key] = false; self.fail(e); });
  };

  Widget.prototype.regroup = function () {
    var self = this;
    var seen = {};
    this.slotsByDay = {};
    (this.rawSlots || []).forEach(function (iso) {
      if (seen[iso]) return;
      seen[iso] = 1;
      var k = dateKey(new Date(iso), self.tz);
      (self.slotsByDay[k] = self.slotsByDay[k] || []).push(iso);
    });
    Object.keys(this.slotsByDay).forEach(function (k) { self.slotsByDay[k].sort(); });
  };

  Widget.prototype.canPrev = function () {
    var t = dateKey(new Date(), this.tz);
    return this.monthKey() > t.slice(0, 7);
  };

  Widget.prototype.canNext = function () {
    var limit = new Date(Date.now() + (this.et.max_days_ahead || 60) * 86400e3);
    return this.monthKey() < dateKey(limit, this.tz).slice(0, 7);
  };

  Widget.prototype.shiftMonth = function (d) {
    var m = this.month.m + d, y = this.month.y;
    if (m < 1) { m = 12; y--; } if (m > 12) { m = 1; y++; }
    this.month = { y: y, m: m };
    this.selectedDay = null;
    this.loadMonth();
  };

  Widget.prototype.fmtTime = function (iso) {
    return new Intl.DateTimeFormat(undefined, { timeZone: this.tz, hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
  };

  Widget.prototype.fmtLong = function (iso) {
    return new Intl.DateTimeFormat(undefined, {
      timeZone: this.tz, weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit'
    }).format(new Date(iso));
  };

  Widget.prototype.header = function () {
    if (this.o.hideHeader || !this.ws) return null;
    var et = this.et;
    return el('div', { 'class': 'hd' },
      this.ws.logo_url ? el('img', { src: this.ws.logo_url, alt: '' }) : null,
      el('div', { 'class': 'ws', text: this.ws.name }),
      et ? el('h2', { text: et.title }) : el('h2', { text: 'Book a time' }),
      et ? el('div', { 'class': 'meta' },
        el('span', { text: '⏱ ' + et.duration + ' min' }),
        et.location ? el('span', { text: '\u{1F4CD} ' + et.location }) : null) : null,
      et && et.description && this.step === 'calendar' ? el('p', { 'class': 'desc', text: et.description }) : null
    );
  };

  Widget.prototype.render = function () {
    var self = this;
    var body;
    this.box.textContent = '';

    if (this.step === 'loading') {
      body = el('div', { 'class': 'load', text: 'Loading availability…' });
    } else if (this.step === 'error') {
      body = el('div', { 'class': 'err', role: 'alert', text: this.error });
    } else if (this.step === 'types') {
      body = el('div', { 'class': 'types' }, this.types.length ? this.types.map(function (t) {
        return el('button', { 'class': 'type', onclick: function () { self.selectType(self.ws, t); } },
          el('strong', { text: t.title }), el('small', { text: t.duration + ' min' + (t.description ? ' · ' + t.description.slice(0, 90) : '') }));
      }) : el('div', { 'class': 'empty', text: 'No booking options are available right now.' }));
    } else if (this.step === 'calendar') {
      body = this.renderCalendar();
    } else if (this.step === 'form') {
      body = this.renderForm();
    } else if (this.step === 'done') {
      body = this.renderDone();
    }

    this.box.appendChild(this.header() || document.createTextNode(''));
    this.box.appendChild(el('div', { 'class': 'bd' },
      this.step !== 'types' && this.types && this.types.length > 1 && this.step === 'calendar'
        ? el('p', { style: 'margin:0 0 12px' }, el('button', { 'class': 'lnk', onclick: function () { self.step = 'types'; self.et = null; self.rawSlots = []; self.render(); } }, '← All options'))
        : null,
      body));
    this.box.appendChild(el('div', { 'class': 'ft' }, el('a', { href: BASE + '/' + encodeURIComponent(this.o.workspace), target: '_blank', rel: 'noopener', text: 'Powered by SyncCal' })));
  };

  Widget.prototype.renderCalendar = function () {
    var self = this;
    var y = this.month.y, m = this.month.m;
    var monthName = new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 15)));
    var first = new Date(Date.UTC(y, m - 1, 1)).getUTCDay();
    var days = new Date(Date.UTC(y, m, 0)).getUTCDate();
    var today = dateKey(new Date(), this.tz);
    var loading = this.loadedMonths[this.monthKey()] !== true;

    var grid = el('div', { 'class': 'grid', role: 'grid', 'aria-label': monthName });
    var dowFmt = new Intl.DateTimeFormat(undefined, { weekday: 'short', timeZone: 'UTC' });
    for (var i = 0; i < 7; i++) grid.appendChild(el('div', { 'class': 'dow', text: dowFmt.format(new Date(Date.UTC(2023, 0, 1 + i))).slice(0, 2) }));
    for (i = 0; i < first; i++) grid.appendChild(el('div'));
    for (var d = 1; d <= days; d++) {
      (function (d) {
        var key = y + '-' + pad(m) + '-' + pad(d);
        var has = !!self.slotsByDay[key];
        var cls = 'day' + (has ? ' av' : '') + (key === self.selectedDay ? ' sel' : '') + (key === today ? ' today' : '');
        grid.appendChild(el('button', {
          'class': cls, disabled: !has, text: String(d),
          'aria-label': key + (has ? ', available' : ', unavailable'),
          'aria-pressed': key === self.selectedDay ? 'true' : 'false',
          onclick: function () { self.selectedDay = key; self.render(); }
        }));
      })(d);
    }

    var monthHead = el('div', { 'class': 'mh' },
      el('strong', { text: monthName }),
      el('div', { 'class': 'nav' },
        el('button', { 'class': 'ib', 'aria-label': 'Previous month', disabled: !this.canPrev(), onclick: function () { self.autoAdvance = 0; self.shiftMonth(-1); } }, '‹'),
        el('button', { 'class': 'ib', 'aria-label': 'Next month', disabled: !this.canNext(), onclick: function () { self.autoAdvance = 0; self.shiftMonth(1); } }, '›')));

    var slotsCol;
    if (loading) {
      slotsCol = el('div', { 'class': 'slots' }, el('div', { 'class': 'load', text: 'Checking calendars…' }));
    } else if (!this.selectedDay) {
      slotsCol = el('div', { 'class': 'slots' }, el('div', { 'class': 'empty', text: Object.keys(this.slotsByDay).some(function (k) { return k.slice(0, 7) === self.monthKey(); }) ? 'Pick a day to see times.' : 'No open times this month.' }));
    } else {
      var label = new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'short', day: 'numeric', timeZone: 'UTC' })
        .format(new Date(this.selectedDay + 'T12:00:00Z'));
      slotsCol = el('div', { 'class': 'slots' }, el('h3', { text: label }),
        el('div', { 'class': 'sl' }, (this.slotsByDay[this.selectedDay] || []).map(function (iso) {
          return el('button', { 'class': 'slot', onclick: function () { self.slot = iso; self.step = 'form'; self.formError = null; self.render(); } }, self.fmtTime(iso));
        })));
    }

    var tzSel = el('select', { 'aria-label': 'Timezone', onchange: function () { self.tz = this.value; self.regroup(); self.selectedDay = null; self.render(); } },
      allTimezones(this.tz).map(function (z) { var o = el('option', { value: z, text: z.replace(/_/g, ' ') }); if (z === self.tz) o.selected = true; return o; }));

    return el('div', null,
      el('div', { 'class': 'cols' }, el('div', null, monthHead, grid), slotsCol),
      el('div', { 'class': 'tz' }, '\u{1F310}', tzSel));
  };

  Widget.prototype.renderForm = function () {
    var self = this;
    var et = this.et;
    var fields = [
      el('div', { 'class': 'f' }, el('label', { 'for': 'sc-name', text: 'Your name' }),
        el('input', { id: 'sc-name', name: 'name', required: true, autocomplete: 'name', value: this.o.prefillName || '' })),
      el('div', { 'class': 'f' }, el('label', { 'for': 'sc-email', text: 'Email' }),
        el('input', { id: 'sc-email', name: 'email', type: 'email', required: true, autocomplete: 'email', value: this.o.prefillEmail || '' }))
    ];
    if (et.needs_phone) {
      fields.push(el('div', { 'class': 'f' }, el('label', { 'for': 'sc-phone', text: 'Phone number' }),
        el('input', { id: 'sc-phone', name: 'phone', type: 'tel', required: true, autocomplete: 'tel' })));
    }
    (et.questions || []).forEach(function (q, i) {
      fields.push(el('div', { 'class': 'f' }, el('label', { 'for': 'sc-q' + i, text: q.label + (q.required ? '' : ' (optional)') }),
        el('textarea', { id: 'sc-q' + i, name: 'q' + i, required: q.required, rows: '2' })));
    });
    fields.push(el('div', { 'class': 'hp', 'aria-hidden': 'true' },
      el('label', { text: 'Leave this empty' }), el('input', { name: 'website', tabindex: '-1', autocomplete: 'off' })));

    var btn = el('button', { 'class': 'btn', type: 'submit', text: 'Confirm booking' });
    var form = el('form', {
      novalidate: false, onsubmit: function (ev) {
        ev.preventDefault();
        var f = ev.target;
        var answers = (et.questions || []).map(function (q, i) { return f.elements['q' + i].value; });
        btn.disabled = true;
        btn.textContent = 'Booking…';
        api(encodeURIComponent(self.o.workspace) + '/' + encodeURIComponent(et.slug) + '/book', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            start: self.slot, timezone: self.tz,
            name: f.elements.name.value, email: f.elements.email.value,
            phone: f.elements.phone ? f.elements.phone.value : '',
            website: f.elements.website.value, answers: answers
          })
        }).then(function (d) {
          self.booking = d.booking;
          self.step = 'done';
          self.render();
          try { window.dispatchEvent(new CustomEvent('synccal:booked', { detail: { workspace: self.o.workspace, event: et.slug, booking: d.booking } })); } catch (e) { /* ignore */ }
        }).catch(function (e) {
          self.formError = e.message;
          if (/taken/i.test(e.message)) {
            // Refresh availability so the stale slot disappears.
            self.rawSlots = []; self.loadedMonths = {};
          }
          btn.disabled = false;
          btn.textContent = 'Confirm booking';
          var box = self.root.querySelector('.err');
          if (box) box.textContent = e.message;
          else form.insertBefore(el('div', { 'class': 'err', role: 'alert', text: e.message }), form.firstChild);
        });
      }
    }, this.formError ? el('div', { 'class': 'err', role: 'alert', text: this.formError }) : null, fields, btn);

    return el('div', null,
      el('div', { 'class': 'pick' }, el('span', { text: '\u{1F4C5}' }),
        el('div', { style: 'flex:1' }, el('strong', { text: this.fmtLong(this.slot) }), el('div', { style: 'font-size:13px;color:var(--m)', text: this.tz.replace(/_/g, ' ') })),
        el('button', { 'class': 'lnk', onclick: function () { self.step = 'calendar'; self.loadMonth(); } }, 'Change')),
      form);
  };

  Widget.prototype.renderDone = function () {
    var b = this.booking;
    return el('div', { 'class': 'done' },
      el('div', { 'class': 'ok', 'aria-hidden': 'true', text: '✓' }),
      el('h2', { text: 'You’re booked!' }),
      el('p', { style: 'margin:4px 0', text: this.fmtLong(b.start) }),
      b.location ? el('p', { style: 'margin:4px 0;color:var(--m)', text: b.location }) : null,
      el('p', { style: 'color:var(--m);font-size:14px', text: 'A confirmation has been emailed to you.' }),
      el('div', { 'class': 'add' },
        el('a', { href: b.google_calendar_url, target: '_blank', rel: 'noopener', text: 'Add to Google' }),
        el('a', { href: b.outlook_calendar_url, target: '_blank', rel: 'noopener', text: 'Add to Outlook' }),
        el('a', { href: b.ics_url, text: 'Apple / other (.ics)' })),
      el('p', { style: 'margin-top:18px;font-size:13px' }, el('a', { href: b.manage_url, target: '_blank', rel: 'noopener', style: 'color:var(--m)', text: 'Need to cancel?' })));
  };

  function optionsFrom(node) {
    var d = node.dataset;
    return {
      workspace: d.workspace, event: d.event || '', color: d.color || '',
      hideHeader: d.hideHeader !== undefined, prefillName: d.prefillName || '', prefillEmail: d.prefillEmail || ''
    };
  }

  function mount(node) {
    if (node.__synccal) return;
    node.__synccal = true;
    var o = optionsFrom(node);
    if (!o.workspace) { console.warn('SyncCal: data-workspace is required', node); return; }
    new Widget(node, o);
  }

  var OVERLAY_CSS = ':host{all:initial;position:fixed;inset:0;z-index:2147483000;display:grid;place-items:center;padding:16px}' +
    '.bg{position:absolute;inset:0;background:rgba(15,23,42,.55)}' +
    '.pn{position:relative;width:100%;max-width:760px;max-height:calc(100vh - 32px);overflow:auto;border-radius:14px}' +
    '.x{position:absolute;top:10px;right:10px;z-index:2;width:34px;height:34px;border-radius:999px;border:0;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.2);font:20px/1 system-ui;cursor:pointer}';

  function openPopup(trigger) {
    var o = optionsFrom(trigger);
    var host = el('div');
    var shadow = host.attachShadow({ mode: 'open' });
    var style = el('style'); style.textContent = OVERLAY_CSS;
    var inner = el('div');
    var prevFocus = document.activeElement;
    function close() {
      host.remove();
      document.removeEventListener('keydown', onKey);
      if (prevFocus && prevFocus.focus) prevFocus.focus();
    }
    function onKey(e) { if (e.key === 'Escape') close(); }
    var x = el('button', { 'class': 'x', 'aria-label': 'Close', onclick: close }, '×');
    shadow.appendChild(style);
    shadow.appendChild(el('div', { 'class': 'bg', onclick: close }));
    shadow.appendChild(el('div', { 'class': 'pn', role: 'dialog', 'aria-modal': 'true' }, x, inner));
    document.body.appendChild(host);
    document.addEventListener('keydown', onKey);
    new Widget(inner, o);
    x.focus();
  }

  function scan(root) {
    (root || document).querySelectorAll('[data-synccal]').forEach(mount);
    (root || document).querySelectorAll('[data-synccal-popup]').forEach(function (b) {
      if (b.__synccalPopup) return;
      b.__synccalPopup = true;
      b.addEventListener('click', function (e) { e.preventDefault(); openPopup(b); });
    });
  }

  window.SyncCal = { scan: scan, open: function (opts) {
    var fake = document.createElement('button');
    fake.dataset.workspace = opts.workspace;
    if (opts.event) fake.dataset.event = opts.event;
    if (opts.color) fake.dataset.color = opts.color;
    openPopup(fake);
  } };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(); });
  else scan();
})();
