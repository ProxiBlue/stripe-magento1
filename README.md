# stripe-magento1 (ProxiBlue fork, 1.2.0)

Fork of [`stripe-archive/stripe-magento1-releases`](https://github.com/stripe-archive/stripe-magento1-releases) version **1.1.9** (the final Stripe-published M1 release; upstream is archived and receives no updates from Stripe).

Bundles the base Stripe Payments module plus companion modules — **ProxiBlue_Stripe** (patches saved-card semantics), **ProxiBlue_VirtualTerminal** (admin card-not-present card taker), and **ProxiBlue_StripeReCaptchaBypass** (opt-in Meetanshi InvisibleCaptcha bypass on saved-card path, INACTIVE by default) — required to make the base module usable against modern Stripe API and to add operator saved-card flows.

## Support policy

**Zero / best-effort.** This is throwaway code — I ([ProxiBlue](https://github.com/ProxiBlue)) built it to bridge specific client business needs on OpenMage / Magento 1 while an M2 replacement is being built. It works for the flows I need. It is NOT actively maintained beyond that scope.

- No issue triage promises.
- No PR review promises.
- No security-patch pipeline.
- Fork it, patch it, or ship your own — that's the intended path.
- If the M2 replacement lands and my client migrates, this repo likely gets archived.

## What's in 1.2.0 vs upstream 1.1.9

### `Stripe_Payments` (community, in-place fork edits)

- **Modern Stripe API compatibility** — the `charges` array was removed from PaymentIntent responses; refunds via `charge->refund()` deprecated. Now uses `latest_charge` + `\Stripe\Refund::create()`.
- **Express Checkout Element** — replaces the legacy Payment Request Button. Renders Credit Card + Google Pay + Apple Pay + Link stacked together instead of one-wallet-picked-by-browser.
- **`listCards()` fix** — the legacy `sources` collection gate returned null for modern PaymentMethod-only Stripe customers, so saved-card pickers never rendered. Now always queries `PaymentMethod::all` and returns an empty array if none.
- **`findCard` / `findCardByFingerprint` null guards** — protect against `foreach(null)` PHP warnings when a customer has no PMs yet.
- **`Method::detachPaymentMethod` seam + PM ownership check** — closes a pre-existing IDOR: `SavedcardsController::deletecardAction` accepted a `card` param and forwarded straight to `PaymentMethod::retrieve($cardId)->detach()` with no verification that the PM belonged to the session customer. Now guards `$pm->customer === $sessionCustomerStripeId` before detach.
- **`SavedcardsController::deletecardAction` CSRF** — added `_validateFormKey` + POST-only guard. Frontend delete markup switched to form POST.
- **Two-tier exception catch** on `addSavedCard`, `listCards`, `deleteCards`, and the PaymentIntent attach path — `CardException` messages surfaced verbatim (user-safe by design), `ApiErrorException` sanitised to a generic user message, both logged at CRIT to `var/log/stripe_error.log` with `forceLog=true` (survives a disabled system-log toggle).
- **Test seams** in `Helper/Data` (`retrievePaymentMethodForSave`, `attachPaymentMethodToCustomer`, `fetchPaymentMethodsFromStripe`, `logStripeError`) + `Method` (`detachPaymentMethod`) to enable unit tests without hitting the live Stripe API or mocking the final `Mage` class.
- **Payment method / status fixes for the new Stripe API** — force store context on fresh session, force `grand_total` when `collectTotals` returns 0, block native form submit at checkout (AJAX only), ConfirmationToken for Express Checkout Element wallets, admin order info displays wallet type.

### `ProxiBlue_Stripe` (new module in `app/code/local/`)

**No Meetanshi dependency** — declares only `Stripe_Payments` in `<depends>`. Works standalone on any OpenMage / M1 install.

- **`Model/PaymentIntent.php`** — extends `Stripe_Payments_Model_PaymentIntent`. Two independent paths on `setCustomer()`:
  - Path A: when the PaymentMethod is a `pm_` id AND a logged-in customer has a Stripe cus_ id, always set `customer` on the PI (required for confirming a saved PM even when the customer did NOT tick "save this card"). Guest checkouts silently no-op.
  - Path B: when `_saveCardRequested` is true, additionally set `setup_future_usage='on_session'` — the modern Stripe canonical field for on-session save — and clear any pre-set `save_payment_method` to avoid dual-signal.
  - `setSavedCardAdminOffSession($pm, $cus)` helper for admin virtual-terminal charging: sets `payment_method`, `customer`, `off_session=true`, `confirm=true` on the create params.
- **`Block/Adminhtml/Form/Saved.php`** — admin picker block for the storefront-baseline saved-cards picker path (kept for compatibility; the VT operator flow renders its own picker independently — see `ProxiBlue_VirtualTerminal` module).

### `ProxiBlue_StripeReCaptchaBypass` (OPT-IN module — inactive by default)

Ships with `<active>false</active>` in `app/etc/modules/ProxiBlue_StripeReCaptchaBypass.xml`. Enable ONLY if your project uses the [Meetanshi_InvisibleCaptcha](https://www.meetanshi.com/magento-invisible-recaptcha.html) vendor module AND you want saved-card checkout to bypass the reCAPTCHA verify (otherwise the Meetanshi observer rejects the POST because saved-card reuse sends no reCAPTCHA token — the card-fields iframe is unmounted so the reCAPTCHA JS never triggers).

- **`Model/Observer.php`** — extends `Meetanshi_InvisibleCaptcha_Model_Observer` (Meetanshi's vendor file left byte-for-byte unchanged). Short-circuits `serverVerify()` when POST `payment[cc_saved]` is present AND not `new_card` AND `fullActionName === 'checkout_onepage_savePayment'`. Other action names (`customer/account/loginPost`, `createpost`, `review/product/post`, `contacts/index/post`) always fall through to the parent verify — no CAPTCHA bypass on non-payment forms.
- **`etc/config.xml`** — declares the `<models><recaptcha><rewrite><observer>` rewrite.
- **`depends`**: both `ProxiBlue_Stripe` and `Meetanshi_InvisibleCaptcha` — module won't load without both.

### `ProxiBlue_VirtualTerminal` (new module in `app/code/local/`)

Admin-side card-not-present taker: staff types customer email, module looks up existing customer + their saved cards on Stripe, staff can either enter a new card (via Stripe Elements) or select a saved one (off-session charge, no browser tokenize round-trip). Requires the `MANUAL_PAYMENT` placeholder product (created idempotently by the setup script OR the CLI `shell/proxiblue-vt-placeholder.php --create`).

Key pieces:
- `Adminhtml/PaymentsController::lookupCustomerAction` — email → customer + `saved_cards[]` JSON.
- `Adminhtml/PaymentsController::saveAction` — resolves customer, injects placeholder, runs standard Magento order-create flow with Stripe as payment method.
- `Adminhtml/PaymentsController::indexAction` — displays a red banner if `MANUAL_PAYMENT` product is missing, with the exact CLI to fix.
- `Helper/Data::ensurePlaceholderProduct` + `loadPlaceholderProduct` — reusable placeholder-check helpers.
- Menu entry under **Sales → Take Payment** (declared in `etc/adminhtml.xml`).

### Tests

Bundled under `dev/tests/unit/Stripe/` (94 PHPUnit tests, 223 assertions) + `dev/tests/unit/ProxiBlue/Stripe/` (14 tests, 31 assertions) + `dev/tests/unit/ProxiBlue/StripeReCaptchaBypass/` (7 tests). All green against PHPUnit 9.5. Ships as reference — wire your project's test harness to include them.

Playwright spec at `dev/tests/playwright/stripe-saved-cards.spec.ts` — drafted, currently `manual_only` (requires `CUSTOMER_STORAGE_STATE` env for the customer login step).

## Install

Drop `app/**` + `shell/**` into your OpenMage / M1 project. Composer install possible via:

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/ProxiBlue/stripe-magento1.git"}
],
"require": {
    "proxiblue/stripe-magento1": "1.2.0"
}
```

(Requires a `composer.json` inside this repo — added in this release. See below.)

After install:

1. `bin/n98-magerun cache:flush`
2. `php shell/proxiblue-vt-placeholder.php --create` (creates the MANUAL_PAYMENT placeholder product needed by VT)
3. Admin → System → Configuration → Sales → Payment Methods → Stripe Payments → set **Save Customer Cards = Yes** (config path `payment/stripe_payments/ccsave = 1`) — without this the "save this card" checkbox is suppressed on checkout and the whole save-flow never fires.

## Deferred items (NOT fixed in 1.2.0)

- CSRF on `SavedcardsController::indexAction` — fetch-only, low severity. Only `deletecardAction` is CSRF-hardened.
- `cus_id` / `pm_id` may appear in Stripe SDK error messages that land in `var/log/stripe_error.log`. Consider a sanitiser if that log leaves the box.
- MOTO exemption support at Stripe requires per-account allowlisting via Stripe support. Not needed for off-session saved-card charges when the initial save was on-session (customer's `setup_future_usage='on_session'` grants consent for later charges without SCA up to Stripe's risk limits).

## Provenance

- Upstream vanilla 1.1.9 lives on the `main` branch of this repo (initial commit imported from `stripe-archive/stripe-magento1-releases`).
- 1.2.0 changes live on the `1.2.0` branch — reviewable as a single diff against `main`.

## License

Preserves the upstream `Stripe Magento Extensions License Agreement` in `LICENSE.txt`. ProxiBlue additions carry no additional license — treat them as derivative work under the same terms.

## Images

<img width="1253" height="792" alt="image" src="https://github.com/user-attachments/assets/64ca5542-073b-4f16-b2d8-df4f8c484ee4" />
<img width="850" height="695" alt="image" src="https://github.com/user-attachments/assets/43cae388-dac1-433b-8afa-5ea291728f88" />
<img width="875" height="630" alt="image" src="https://github.com/user-attachments/assets/690a12ab-4eaa-40eb-be20-290baa7039de" />



