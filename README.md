# Massuk Configuration

WordPress plugin for MASSUK registration: Stripe Checkout, seat capacity, promo codes, transactional emails, MailerLite sync, and a full record of every form submission. Configure everything at **Settings → Massuk Configuration**.

**Version:** 1.1.0  
**Shortcode:** `[muk_registration_form]`

---

## Install

1. Copy this folder to `wp-content/plugins/massuk-configuration`
2. Activate **Massuk Configuration**
3. Open **Settings → Massuk Configuration**
4. **Stripe** tab: paste Test (and Live) secret keys, set **Mode = Test**, generate a **Plugin API Key**, save webhook signing secrets
5. **Settings** tab: set capacities, pricing schedule, product names
6. Put `[muk_registration_form]` on your registration page

---

## Admin tabs

| Tab | Purpose |
|---|---|
| **Stripe** | Test/Live mode, secret keys, webhook signing secrets, plugin API key, success/cancel URLs |
| **Discounts** | Promo codes (percent/fixed, max uses, uses so far) |
| **Registrations** | Every complete form submission — filter by type/status/search, View for full JSON |
| **Settings** | Pricing schedule, default price overrides, seat capacities, product names, intro copy |
| **Email** | Sender, MailerLite token/groups, paid/failed/cancelled email templates |

---

## Frontend form (`test.html`)

The registration UI lives in one file: **`test.html`** in the plugin folder.

1. Edit `test.html` locally (HTML, CSS, and JS together)
2. Upload / deploy the updated file into `wp-content/plugins/massuk-configuration/`
3. Put **`[muk_registration_form]`** on the registration page (Shortcode block or Elementor Shortcode widget)

The shortcode reads `test.html` on every page load and injects the plugin API key automatically. There is no admin Edit tab — change the file, redeploy, done.

Use the shortcode once per page (CSS is page-wide). Do not paste the raw HTML into a normal paragraph block (it will show as text).

---

## Visual payment flow

This is what happens from the moment a visitor lands on the registration page until their payment is confirmed in WordPress.

```
┌─────────────────────────────────────────────────────────────────────────┐
│  1. VISITOR lands on registration page                                  │
│     Shortcode renders test.html                                         │
│     Browser calls GET /wp-json/muk/v1/config  (+ availability)          │
│     → Shows live price, seats left, product names, intro copy           │
└───────────────────────────────┬─────────────────────────────────────────┘
                                │
                                ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  2. VISITOR fills Symposium or Training Camp form → Submit              │
│     Browser POST /wp-json/muk/v1/checkout                               │
│     Header: X-MUK-API-Key                                               │
│                                                                         │
│     Plugin checks:                                                      │
│       • API key valid                                                   │
│       • registration_type = symposium|camp                              │
│       • amount matches current configured price                         │
│       • seats remaining                                                 │
│       • promo code (if any)                                             │
│                                                                         │
│     Then creates:                                                       │
│       • Stripe Checkout Session                                         │
│       • wp_muk_payments row     (status = pending)                      │
│       • wp_muk_submissions row  (status = pending, full form JSON)      │
│                                                                         │
│     Returns { id, url } → browser redirects to Stripe                   │
└───────────────────────────────┬─────────────────────────────────────────┘
                                │
                                ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  3. STRIPE CHECKOUT PAGE                                                │
│     Customer pays (or cancels / abandons)                               │
└──────────────┬──────────────────────────────┬───────────────────────────┘
               │                              │
               │ success                      │ cancel / abandon
               ▼                              ▼
┌──────────────────────────────┐   ┌──────────────────────────────────────┐
│ 4a. Redirect back to site    │   │ 4b. Redirect to ?payment=cancelled   │
│     ?payment=success         │   │     → Cancel modal (UI only)         │
│     &session_id=cs_xxx       │   │                                      │
│                              │   │  OR session expires → Stripe sends   │
│  Frontend:                   │   │  checkout.session.expired webhook    │
│  • Opens SUCCESS MODAL       │   │  → status = cancelled in DB          │
│    (from URL params — see    │   └──────────────────────────────────────┘
│     “Known loopholes”)       │
│  • Calls POST /confirm       │
│    (backup path; see below)  │
└──────────────┬───────────────┘
               │
               ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  5. STRIPE WEBHOOK  (source of truth — runs independently of the UI)    │
│     POST /wp-json/muk/v1/stripe-webhook                                 │
│     • Verifies Stripe-Signature (signing secret)                        │
│     • No API key required (Stripe cannot send one)                      │
│                                                                         │
│     On checkout.session.completed / async_payment_succeeded /           │
│        payment_intent.succeeded:                                        │
│       → payment_status = paid  (both tables)                            │
│       → bump sold seat count (once per session_id)                      │
│       → increment promo uses (once)                                     │
│       → send confirmation email  OR  add to MailerLite confirm group    │
│       → sync to MailerLite marketing group (if consent)                 │
│                                                                         │
│     On async_payment_failed / payment_intent.payment_failed:            │
│       → payment_status = failed                                         │
│       → send failed email                                               │
│                                                                         │
│     On checkout.session.expired / payment_intent.canceled:              │
│       → payment_status = cancelled                                      │
│       → send cancelled email                                            │
└─────────────────────────────────────────────────────────────────────────┘
```

### Mermaid version (same flow)

```mermaid
sequenceDiagram
    actor User
    participant Page as Registration page
    participant API as Plugin REST API
    participant DB as WP DB
    participant Stripe as Stripe Checkout
    participant WH as Stripe Webhook

    User->>Page: Open page
    Page->>API: GET /config + /availability
    API-->>Page: Price, seats, copy

    User->>Page: Submit form
    Page->>API: POST /checkout (+ API key)
    API->>Stripe: Create Checkout Session
    API->>DB: Insert payment + submission (pending)
    API-->>Page: { url }
    Page->>Stripe: Redirect to Checkout

    alt Pays successfully
        Stripe-->>User: Redirect ?payment=success&session_id=cs_…
        User->>Page: Lands on success URL
        Page->>Page: Open success modal (URL-driven)
        Page->>API: POST /confirm (backup)
        Stripe->>WH: checkout.session.completed
        WH->>API: POST /stripe-webhook (signed)
        API->>DB: status = paid
        API->>DB: +1 sold seat, promo use
        API->>API: Email + MailerLite
    else Cancels
        Stripe-->>User: Redirect ?payment=cancelled
        Page->>Page: Open cancel modal
    else Session expires / payment fails
        Stripe->>WH: expired / payment_failed
        WH->>API: POST /stripe-webhook
        API->>DB: status = cancelled|failed
        API->>API: Email
    end
```

---

## What the webhook does vs what `/confirm` does

| | **Webhook** `/stripe-webhook` | **Confirm** `/confirm` |
|---|---|---|
| Who calls it | Stripe servers | Browser after redirect |
| Auth | Stripe-Signature HMAC | `X-MUK-API-Key` |
| When | Always (if endpoint is set up) | Only if user returns with `session_id` |
| Role | **Source of truth** — updates DB, seats, email, MailerLite | **Backup** — same `apply_event` + `handle_payment_change` if webhook is slow/missing |
| Idempotent seats? | Yes — `muk_confirmed_sessions` prevents double-counting | Same |

**Important:** Seats, emails, and MailerLite are updated by the **webhook** (or by `/confirm` if it runs first). The green “Payment successful” modal on the page is **not** proof that payment succeeded — see below.

---

## How payment status is updated

Two tables start as `pending` when checkout is created:

| Table | Purpose |
|---|---|
| `wp_muk_payments` | Stripe lifecycle: session id, intent, amount, gateway/webhook JSON, email/MailerLite delivery flags |
| `wp_muk_submissions` | Full form fields + raw JSON; status mirrored from payment |

Status mapping from Stripe events:

| Stripe event | Stored status |
|---|---|
| `checkout.session.completed` *(if payment_status ≠ unpaid)* | `paid` |
| `checkout.session.async_payment_succeeded` | `paid` |
| `payment_intent.succeeded` | `paid` |
| `checkout.session.async_payment_failed` | `failed` |
| `payment_intent.payment_failed` | `failed` |
| `checkout.session.expired` | `cancelled` |
| `payment_intent.canceled` | `cancelled` |

Only when status **changes** does the plugin send email / sync MailerLite / bump seats (so retries are safe).

View results in **Registrations** tab (submissions) or query the DB tables directly.

---

## Known loopholes / static success UI

### Success modal requires Stripe verification (fixed)

After Checkout redirects to `?payment=success&session_id=cs_…`, the page:

1. Opens a **“Confirming payment…”** loader (not the green success modal)
2. Calls `POST /confirm` with that `session_id` (retries for a few seconds if Stripe is still settling)
3. Shows **Payment successful** only when the plugin confirms Stripe `payment_status === paid`
4. Shows **Payment not verified / not confirmed** if there is no `session_id`, a fake URL, or confirm fails

Visiting `?payment=success` alone (no real `cs_…` session) no longer shows success.

`/confirm` asks Stripe for the session and applies the same side effects as the webhook (status, seats, email/MailerLite), so the UI does not depend on the webhook arriving first — but you should still configure the webhook for reliability when the user never returns to the page.

### Seats are not reserved at checkout start

Capacity is checked when creating the session. Two people can both enter Checkout when one seat remains; both can pay. Webhook confirmations are idempotent per session, but sold count can exceed capacity in that race. Mitigate by setting capacity carefully and monitoring sold vs capacity.

### Plugin API key is in the page HTML

The shortcode injects the API key into the form so the browser can call `/config`, `/checkout`, etc. Treat it as a **public client key** for those routes — protect Stripe secret keys and webhook secrets separately (they never leave the server).

---

## Stripe webhook setup

1. **Settings → Massuk Configuration → Stripe**  
   - Mode = **Test** while developing  
   - Paste **Test webhook signing secret** (`whsec_…`)
2. In [Stripe Dashboard → Developers → Webhooks](https://dashboard.stripe.com/test/webhooks) (Test mode):
   - Endpoint URL:  
     `https://YOUR-SITE/wp-json/muk/v1/stripe-webhook`
   - Events to send:
     - `checkout.session.completed`
     - `checkout.session.async_payment_succeeded`
     - `checkout.session.async_payment_failed`
     - `checkout.session.expired`
     - `payment_intent.succeeded`
     - `payment_intent.payment_failed`
     - `payment_intent.canceled`
3. Copy the signing secret into the plugin and **Save**
4. Repeat for Live mode when going live (live secret + Live mode toggle)

Local sites (`localhost`) need a tunnel (ngrok, Cloudflare Tunnel, Stripe CLI) so Stripe can reach the webhook URL.

---

## How to test everything

### A. Prerequisites

- WordPress with the plugin activated  
- Stripe **Test** secret key (`sk_test_…`) saved, Mode = Test  
- Plugin API key generated  
- Registration page with `[muk_registration_form]`  
- Webhook endpoint pointing at your site (or Stripe CLI — see below)

### B. Config & availability

1. Open the registration page  
2. DevTools → Network: expect `/muk/v1/config` and `/muk/v1/availability` → 200  
3. Price and seat labels should match **Settings** tab  
4. Change a price in admin, refresh the page — new price should appear (responses are no-cache)

### C. Happy-path payment (end-to-end)

1. Fill the form with a real test email you control  
2. Submit → redirect to Stripe Checkout  
3. Pay with test card `4242 4242 4242 4242`, any future expiry, any CVC  
4. Stripe redirects to `?payment=success&session_id=cs_test_…`  
5. Success modal appears  
6. Within a few seconds, check:
   - **Registrations** tab → new row, status **paid**
   - Sold count increased by 1 on **Settings**
   - Confirmation email received (if Email provider = WordPress) **or** subscriber in MailerLite confirm group
   - Stripe Dashboard → Webhooks → event delivered with HTTP 200

### D. Cancel path

1. Start checkout, click Back / Cancel on Stripe  
2. Land on `?payment=cancelled` → cancel modal  
3. Registrations row should stay **pending** until session expires, then webhook may set **cancelled**

### E. Promo code

1. Add a code on **Discounts** (e.g. 10% off, max uses 5)  
2. Enter it on the form, submit  
3. Stripe amount should be discounted  
4. After paid webhook: “uses so far” increments by 1 (only once even if webhook retries)

### F. Sold out

1. Set capacity = sold (or sold = capacity − 0) so remaining = 0  
2. Submit form → expect HTTP 409 / “registration is currently full”  
3. No Stripe redirect

### G. Wrong price rejection

1. Tamper in DevTools: change the `amount` in the checkout POST body  
2. Expect HTTP 409 “price is no longer available”

### H. Fake success URL (must fail)

1. Visit `https://YOUR-SITE/registration/?payment=success` **without** paying  
2. Expect **Payment not verified** (not the green success modal)  
3. Visit with a junk id: `?payment=success&session_id=cs_test_fake` → loader then **Payment not confirmed**  
4. **Registrations** should not show a new paid row

### I. Testing the webhook specifically

**Option 1 — Stripe CLI (best for local)**

```bash
# Install: https://stripe.com/docs/stripe-cli
stripe login
stripe listen --forward-to https://YOUR-SITE/wp-json/muk/v1/stripe-webhook
```

Copy the CLI `whsec_…` into the plugin’s **Test webhook signing secret**, Save, then:

```bash
# Trigger a fake completed session (only useful if you already have a matching payment row)
stripe trigger checkout.session.completed
```

Better: complete a real Test Checkout (step C) while `stripe listen` is running — you’ll see the event forwarded and the DB update.

**Option 2 — Stripe Dashboard**

1. Complete a test payment  
2. Developers → Webhooks → your endpoint → check delivery attempts  
3. Expect 200 `{ "received": true }`  
4. Bad signature → 400 (try wrong secret to confirm verification works)

**Option 3 — curl (signature must be valid)**

Unsigned POSTs are rejected. Use Stripe CLI or Dashboard “Send test webhook” / real events — do not invent signatures by hand.

### J. Confirm endpoint (backup)

After a real paid session, with the API key:

```bash
curl -X POST 'https://YOUR-SITE/wp-json/muk/v1/confirm' \
  -H 'Content-Type: application/json' \
  -H 'X-MUK-API-Key: YOUR_PLUGIN_API_KEY' \
  -d '{"session_id":"cs_test_XXXX"}'
```

- Paid session → `{ "payment_status": "paid" }` and seats/email if not already applied  
- Unpaid / fake id → 402 or Stripe error  
- Calling twice is safe (idempotent seat confirm)

### K. Emails

1. **Email** tab → provider WordPress, set From address  
2. Complete a test payment → check inbox (and spam)  
3. Failed/cancelled templates fire when those webhook events arrive (not when the cancel modal opens)

### L. MailerLite

1. Set API token + marketing group (+ optional confirm groups per type)  
2. Submit form with marketing consent checked  
3. After paid: subscriber appears in group; confirm group triggers MailerLite automation if configured

---

## Pricing

**Settings** tab → monthly schedule (August / September / October by default). Each month has an “applies until” date, amount in £, and label. Forms use the month that covers today.

**Default price (override)** for Symposium or Camp: if set, it always wins over the schedule. Leave blank (“None”) to follow the calendar tabs.

Checkout rejects amounts that don’t match the active price.

---

## REST endpoints

| Method | Path | Auth | Purpose |
|---|---|---|---|
| `GET/POST` | `/wp-json/muk/v1/config` | API key | Price, seats, products, copy |
| `GET/POST` | `/wp-json/muk/v1/availability` | API key | Seat snapshot |
| `POST` | `/wp-json/muk/v1/checkout` | API key | Create Stripe session + DB rows |
| `POST` | `/wp-json/muk/v1/confirm` | API key | Backup: verify session paid, apply same side effects as webhook |
| `POST` | `/wp-json/muk/v1/stripe-webhook` | Stripe signature | Source of truth for status / seats / email / MailerLite |

### Checkout body (main fields)

| Field | Required | Notes |
|---|---|---|
| `amount` | yes | Smallest currency unit (e.g. `3500` = £35.00) |
| `currency` | yes | e.g. `gbp` |
| `product_name` | yes | Line item on Stripe |
| `registration_type` | yes | `symposium` or `camp` (also via `metadata`) |
| `customer_email` | recommended | Prefill + emails |
| `metadata` | no | Small Stripe metadata (names, type, consent, …) |
| `customer_data` | no | Full form — stored in WP only, not sent to Stripe |
| `promo_code` | no | Applied server-side |
| `success_url` / `cancel_url` | no | Override defaults; success URL gets `session_id={CHECKOUT_SESSION_ID}` |

For MailerLite marketing consent, set `metadata.marketing_consent` to `"true"` only when the customer opted in.

---

## MailerLite

- Marketing group: paid customers with consent (unless “require consent” is disabled)  
- Confirm groups (Symposium / Camp): used when Email provider = MailerLite — plugin only adds the subscriber; Automations send the email  
- Filter `muk_mailerlite_fields` for custom fields

---

## Email templates

Placeholders: `{name}`, `{amount}`, `{reference}` — separate subjects/bodies for symposium and camp × paid / failed / cancelled.

---

## Security notes

- Stripe secret keys and webhook secrets never leave the server  
- Webhook rejects bad/missing/old signatures (±5 minutes)  
- Plugin API key required for browser routes — keep it out of public git repos; rotate if leaked  
- Use Test mode until go-live  
- Do not treat the success modal as payment proof — check **Registrations** / Stripe Dashboard

---

## Uninstall

Deactivating/uninstalling removes options (`muk_settings`, confirmed sessions, DB version flags). Tables `wp_muk_payments` and `wp_muk_submissions` are **kept** so history is not wiped. Drop them manually if you need a full clean slate.
