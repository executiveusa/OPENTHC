# Texas version

Turn it on by setting the company's CRE to `usa-tx`, or `texas/enabled` in `etc/config.php`.
Run `etc/texas.sql` once in each company database.

## What it does

- Skipping the customer step is refused. Every sale needs an ID check, on the same day.
- The ID needs a birth date and an expiry date. Under 21 or expired stops the sale.
- Each lot needs a `texas_lot` record. No record, no lab report, missing results, a recall,
  added delta-8 or total THC over 0.3% stops the sale. Total THC is 0.877 x THCA + delta-9.
- Lots over the federal 0.4 mg THC per container are stopped. The owner can turn that off
  with `texas/hold_federal => false`, with legal advice.
- Every check is logged in `texas_sale_check`, without birth dates. Keep three years.
- Sales can't be completed through the API, because nobody has checked an ID there.

## Not done yet

- A screen for entering lot facts and marking recalls. Today it takes SQL.
- A full run against a complete OpenTHC database. This repo doesn't include that schema.
  Tested so far: the rules, and the cart check and log against Postgres 16.
- Our own look for the register screens, and Texas sales tax setup.
- A lawyer's review of the rules.

## Test

    OPENTHC_TEXAS_TEST_DSN="pgsql:host=...;dbname=..." \
      vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php test/Unit/Texas_Test.php

Use an empty test database. The test clears both Texas tables.
