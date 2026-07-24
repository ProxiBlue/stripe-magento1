# Uptactics RED test suite — ticket #326

These are failing-first (RED) tests written before any production code for the
"dynamic related products with inherited shipping origin" feature.

## How to run

```bash
# Install phpunit (one-time, dev only)
cd /var/www/html
composer require --dev phpunit/phpunit:^9 mockery/mockery:^1.5

# Run the Uptactics suite
cd /var/www/html/dev
../vendor/bin/phpunit --testsuite Uptactics
```

The suite is registered in `dev/phpunit.xml.dist` under the name `Uptactics`.

## Why the tests fail today

Every test in this tree references code, files, or behaviour that does not yet
exist. They are intentionally RED until each phase of the plan in issue #326 is
implemented.

## Layout mirrors the planned production layout

```
dev/tests/unit/Uptactics/
  Autorelated/         -> app/code/local/Uptactics/Autorelated/
  RelatedShipping/     -> app/code/local/Uptactics/RelatedShipping/  (new module)
  Frontend/            -> app/design/frontend/rwd/nto/template + layout
  Bundle/              -> bundle parent + accessory_required_qty attribute
  Migration/           -> shell/migrate_accessory_options_to_related.php
  _support/            -> shared test base class + this README
```
