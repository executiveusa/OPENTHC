# Smoke OS, the Texas version

One shop, one server, no other OpenTHC services. Needs PHP 8.3 (pgsql, redis, gd, mbstring, curl), Postgres 16 and Redis.

## Run the demo

    ./make.sh
    createuser smoke -P && createdb smoke -O smoke
    export SMOKE_SQL_PASS=...
    SMOKE_ADMIN_PASS=... SMOKE_PIN=246810 php bin/setup.php --demo --name="Sample Hemp Shop" --email=owner@example.com
    bin/serve.sh

Open http://127.0.0.1:8080, sign in, then open the register. Leave out `--demo` for a real shop, and pass `--dshs`, `--state-tax` and `--local-tax`.

## What works

- Sign in, cashier code, ID check, cart, tax, payment, PDF receipt.
- Under 21, an expired ID or no ID stops the sale. A handheld scanner fills in both dates.
- Birth dates and ID numbers are not saved with a sale or in the customer list.
- A product is stopped when it's tapped, and checked again at payment: no lab report, missing results, a recall, added delta-8, total THC over 0.3% (0.877 x THCA + delta-9), or over the federal 0.4 mg per container.
- The owner can turn off the federal stop with `texas/hold_federal => false`, after legal advice.
- Paid by cash, by card on the shop's own reader, or by Zelle or bank transfer. The register records how. It doesn't process cards, so no processor can switch it off.
- Stock page with lot facts and recalls. Today page with totals. Check log with a spreadsheet download.
- Prices come from stock, never the browser. One ticket can't be sold twice, and the last item can't be sold twice.

## Fixed in OpenTHC along the way

Tax was wrong for more than one item. Prices from the browser were trusted. The seller on a sale was whoever signed in, not the cashier.

## Not done

- A production install: HTTPS, backups, updates, monitoring. `bin/serve.sh` is for demos.
- Discounts, loyalty, saved tickets, refunds, online menu. Their buttons are hidden because they're untested here.
- Limit on wrong cashier codes. Barcode scanning of products. Receipt printer and real ID scanner tests.
- Moving products over from Square or another register.
- A lawyer's review of the rules. Vape and tobacco tax and rules.

## Tests

    vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php test/Unit/Cart_Test.php
    OPENTHC_TEXAS_TEST_DSN="pgsql:host=...;dbname=..." vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php test/Unit/Texas_Test.php

Use an empty database for the second one. It clears both Texas tables.
