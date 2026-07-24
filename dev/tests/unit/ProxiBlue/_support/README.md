# ProxiBlue Stripe RED test suite — ticket #326

These are failing-first (RED) tests written before any production code for the
"dynamic related products with inherited shipping origin" feature.

## How to run

```bash
# Install phpunit (one-time, dev only)
cd /var/www/html
composer require --dev phpunit/phpunit:^9 mockery/mockery:^1.5

# Run the ProxiBlue Stripe suite
cd /var/www/html/dev
../vendor/bin/phpunit --testsuite ProxiBlue
```

The suite is registered in your project's `dev/phpunit.xml.dist` under the name `ProxiBlue` (or whatever the calling project chooses).

## Why the tests fail today

Every test in this tree references code, files, or behaviour that does not yet
exist. They are intentionally RED until each phase of the plan in issue #326 is
implemented.

## Layout mirrors the planned production layout

```
dev/tests/unit/ProxiBlue/
  Autorelated/         -> app/code/local/ProxiBlue/Autorelated/
  RelatedShipping/     -> app/code/local/ProxiBlue/RelatedShipping/  (new module)
  Frontend/            -> app/design/frontend/rwd/nto/template + layout
  Bundle/              -> bundle parent + accessory_required_qty attribute
  Migration/           -> shell/migrate_accessory_options_to_related.php
  _support/            -> shared test base class + this README
```
