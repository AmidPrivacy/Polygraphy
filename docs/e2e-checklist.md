# ÇapAI E2E checklist

Manual pass over the full workflow on a running app (`php artisan dev`), for both products:
**business card 90×50 mm** and **A5 flyer 148×210 mm**. Automated coverage for each step is listed in brackets.

## 0. Before you start

- [ ] `php artisan migrate --seed` ran; `/api/products` lists `business-card` and `flyer-a5` with variants.
- [ ] `.env`: `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL`, `ANTHROPIC_EFFORT` set; `MAIL_*` set (Gmail App Password).
- [ ] `php artisan storage:link` done (upload URLs work).
- [ ] An admin user exists (`is_admin = 1`).

## 1. AI layout — `POST /api/designs/generate-ai` [`FullWorkflowTest`, `DesignApiTest`]

- [ ] Card: fill headline, subheadline, contacts, CTA → layout appears; text matches what was typed (no invented phone/email).
- [ ] Flyer: same, A5 canvas.
- [ ] Text and images stay inside the safe margin (check in the admin order preview, which draws the trim and safe-zone lines); background covers the bleed.
- [ ] Response `meta.used_fallback = false`; `ai_generations_used` goes 1 → 2 → … per attempt.
- [ ] 6th attempt on one design is refused (HTTP 429), no Claude call, no log row.
- [ ] A failed generation (e.g. no network) keeps the previous layout and does **not** use up an attempt.
- [ ] `ai_generation_logs` row has tokens, `estimated_cost_usd`, `latency_ms`.

## 2. Upload & local edits [`FullWorkflowTest`, `DesignApiTest`]

- [ ] Upload PNG / JPG / WEBP → `img_1`, then `img_2`; GIF / PDF rejected.
- [ ] Image shows on the canvas; `width_px` / `height_px` correct.
- [ ] Move / edit text → save (`PUT /api/designs/{id}/local`): `local_saves_count` +1, `ai_generations_used` unchanged, no new `ai_generation_logs` row.
- [ ] Layout with an unknown `asset_code` is refused (422).

## 3. Order — `POST /api/orders` [`FullWorkflowTest`, `CheckoutTest`]

- [ ] Without template sharing: `discount_amount_azn = 0.00`, `total = base`.
- [ ] With **share as template**: `discount = base × template_discount_pct / 100` (card 30 ₼ → 4.50 ₼ off → 25.50 ₼).
- [ ] `card_to_card` → `pending_verification`; `terminal` / `cash` → `unpaid`.
- [ ] Variant must match the design's product and number of sides.

## 4. Print shop (admin) [`FullWorkflowTest`, `Admin/*Test`, `GeneratePrintFileTest`]

- [ ] **Mark paid** → `payment_status = paid`, `paid_at` set, note in history.
- [ ] Card / terminal orders can't be confirmed before payment; cash can.
- [ ] **Confirm** → print PDF generated (`print_file_path` set).
- [ ] PDF: page = trim + 2 × `bleed_mm` (card 94×54 mm, flyer 152×214 mm), TrimBox inset by bleed, images 300 DPI.
- [ ] Status steps one at a time: `confirmed → printing → ready → shipped`; skipping a step is refused; `printed_at`, `shipped_at` set.
- [ ] **Download PDF** works from the order page.
- [ ] Cancel / reopen / undo payment behave and appear in the history.
- [ ] **Templates** → review shared design → approve → `template_approved = true`, cleaned copy published without personal data or images.
- [ ] **Göstəricilər** page shows the order in the funnel, AI, payment and template figures.

## 5. Registration email

- [ ] Register a new account → "Verify Email Address" mail arrives; link verifies.
- [ ] With wrong mail settings, registration still completes (error is logged, "Resend" works later).

## Running the tests

```bash
php artisan test                                   # everything (~195 tests, ~10 s)
php artisan test --filter=FullWorkflowTest         # end-to-end flow, card + flyer
php artisan test tests/Feature/Api                 # customer API
php artisan test tests/Feature/Admin               # print shop
php artisan test --filter=GeneratePrintFileTest    # PDF rendering
vendor/bin/phpstan analyse --memory-limit=1G && vendor/bin/pint --test
```

Tests use SQLite in memory, a fake Claude (no API cost) and fake storage; the print PDF is really rendered.
Needs a TTF font on the machine (Arial on Windows, DejaVu on Linux) for text rendering.

## `test` branch verification

1. `git checkout test && git pull`
2. `composer install && npm ci && npm run build`
3. `cp .env.example .env` (or the test env), `php artisan key:generate`, `php artisan migrate:fresh --seed`
4. `php artisan test` and the PHPStan / Pint line above — all green.
5. `php artisan dev`, then go through sections 1–5 above for both products.
6. Merge only when both the automated run and the manual pass are clean.
