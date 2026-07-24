# Changelog

## 1.2.0 - 2026-07-24 (ProxiBlue fork)

Bundled release — patches base module for modern Stripe API compatibility and adds two companion modules (`Uptactics_Stripe`, `Uptactics_VirtualTerminal`) needed for the flows this fork exists to support. See [README](../../../../../README.md) for full rationale + per-module change list. Highlights:

- Modern Stripe API: PaymentIntent `latest_charge` + `\Stripe\Refund::create()` replace deprecated `charges` array + `charge->refund()`.
- Express Checkout Element replaces legacy Payment Request Button (CC + Google Pay + Apple Pay + Link stacked).
- `listCards()` no longer gates on legacy Sources API `sources` collection — modern pm-only Stripe customers now render saved cards.
- `Method::detachPaymentMethod` gains PM ownership check — closes a pre-existing IDOR on `SavedcardsController::deletecardAction`.
- `SavedcardsController::deletecardAction` — `_validateFormKey` + POST-only guard.
- Two-tier exception catch on Stripe SDK calls (`addSavedCard`, `listCards`, `deleteCards`, PaymentIntent attach). `CardException` surfaced; `ApiErrorException` sanitised; both CRIT-logged to `var/log/stripe_error.log` (`forceLog=true`).
- Test seams in `Helper/Data` and `Method` for unit-testing without live SDK.
- Bundled `Uptactics_Stripe` — on-session save via `setup_future_usage='on_session'`, admin off-session helper `setSavedCardAdminOffSession()`. **No Meetanshi dependency.**
- Bundled `Uptactics_StripeReCaptchaBypass` (OPT-IN, inactive by default) — Meetanshi InvisibleCaptcha bypass gated to `checkout_onepage_savePayment` action only. Enable only if project uses Meetanshi.
- Bundled `Uptactics_VirtualTerminal` — admin card-not-present taker with saved-cards picker on email lookup, `MANUAL_PAYMENT` placeholder guard + CLI (`shell/uptactics-vt-placeholder.php --check|--create`).
- Tests: 94 Stripe + 14 Uptactics/Stripe PHPUnit + Playwright draft.

## 1.1.9 - 2021-03-10

- Fixed a WeChat amount formatting issue at the order success page
- Fixed an ACH account verification issue

## 1.1.7 - 2020-10-23

- Fixed an integration issue with Xtendo TrackingImport
- Fixed Apple Pay issue with countries that do not provide a city through the PRAPI (i.e. Japan)

## 1.1.6 - 2020-08-07

- Added support for GoMage LightChekcout

## 1.1.5 - 2020-07-15

- Fixed order migrations issue from the old Cryozonic modules

## 1.1.4 - 2020-07-06

- Fixed a CSRF issue

## 1.1.3 - 2020-05-13

- Added orders migration script when migrating from the former Cryozonic modules

## 1.1.2 - 2020-04-27

- Fixed an integration issue with some OneStepCheckout modules
- Fixed a webhooks configuration crash when table prefixes are used in the database

## 1.1.0 - 2020-02-28

- Added automatic webhook configuration support through the Magento admin area
- Added support for EcommerceTeam Tcheckout 1.0
- Integration fix with Magestore OSC

## 1.0.0 - 2019-11-13

Accept payments in Magento using the following payment methods:
- All major card networks, in 130+ currencies
- Apple Pay, Google Pay and Microsoft Pay
- Bancontact, available for customers in Belgium
- Giropay, available for customers in Germany
- iDEAL, available for customers in the Netherlands
- SEPA Direct Debit, Single Euro Payments Area cross-border bank transfers within the Economic and Monetary Union
- SOFORT, German, available in Austria, Belgium, Germany, Netherlands, Spain and Italy
- Multibanco, available for customers in Portugal
- Przelewy24 (P24), available for customers in Poland
- EPS (Electronic Payment Standard), available for customers in Austria (equivalent of iDEAL)
- Alipay
- WeChat Pay
- ACH (Automated Clearing House) bank transfers
