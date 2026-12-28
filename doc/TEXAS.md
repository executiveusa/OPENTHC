# The Hightower register, for Texas shops

Don't call it Smoke OS: infoTouch sells a smoke shop register named SmokeOS.

One shop, one server, no other OpenTHC services. Needs PHP 8.3 (pgsql, redis, gd, mbstring, curl), Postgres 16 and Redis.

## Run the demo without containers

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
- A product is stopped when it's tapped, and checked again at payment: no lab report, an expired report or no expiry date (25 TAC 300.301), missing results, a recall, added delta-8, total THC over 0.3% (0.877 x THCA + delta-9), or over the federal 0.4 mg per container.
- The owner can turn off the federal stop in Settings, after legal advice.
- Paid by cash, by card on the shop's own reader, or by Zelle or bank transfer. The register records how. It doesn't process cards, so no processor can switch it off.
- Stock page with lot facts and recalls. Today page with totals. Check log with a spreadsheet download.
- Prices come from stock, never the browser. One ticket can't be sold twice, and the last item can't be sold twice.
- A percent off the whole ticket, up to the owner's limit.
- Refunds by line, in part or in full, with a reason. Parts add up to exactly what was paid. Refunds count on the day the money goes back, and stock only returns if the owner says so.
- Each person has a register code. Five wrong tries lock that person out for 10 minutes. Cashiers can sell. Stock, refunds, staff and settings need an owner's code.
- Scan a barcode or a lot number to add a product. The oldest lot that can be sold goes first.
- Products without hemp, like glass and papers, skip the lab checks. A product nobody has marked yet can't be sold.
- Lab reports are stored as PDF or photo files, up to 8 MB each. A new upload is added, never written over.
- Bank packet: a zip with a PDF and the lab report files. It shows the registration, every hemp product against the Texas and federal limits, 3, 6 or 12 months of sales, and stopped sales. It shows problems too, and the owner confirms the facts first. Each packet's maker, recipient and SHA-256 are kept. Nothing in it names a customer.
- Product lists come in from a CSV file. The heading names for Square and Clover are from general knowledge and haven't been tried on a real export.
- Only the pages the register uses are reachable. OpenTHC's own API, menus, delivery and config pages return 404, because they would sell around the Texas checks.

## Fixed in OpenTHC along the way

Tax was wrong for more than one item. Prices from the browser were trusted. The seller on a sale was whoever signed in, not the cashier.

## Put it in a real shop

One server per shop, with Docker, ports 80 and 443 open and a web address pointed at it.

    git clone -b texas https://github.com/executiveusa/openthc.git register
    register/install/install.sh

It asks for the shop's details, gets its own HTTPS certificate and makes the first backup.

- **Tax:** set the shop's local rate in Settings before the first sale. It starts at 2%.
- **Backups:** every night at 3:15 Central, kept 30 days in `install/backups`. Each file is read back before it counts. Today shows a warning if none has finished in 36 hours. They sit on the same server, so copy that folder somewhere else too.
- **Restore:** `install/restore.sh install/backups/<file>`. It saves what's there first. Backups never write over each other.
- **Update:** `install/update.sh`. It backs up, pulls the code and rebuilds with current security fixes. Run it monthly.

## Not done

- A bank or processor hasn't seen a packet yet. Add what they ask for.
- The register doesn't read lab reports. The shop types the THC figures and dates in.
- Tests with a real ID scanner, receipt printer and card reader, and with a real Square or Clover export.
- A first install on a public server. It has run in containers with a local certificate.
- Copying backups off the server, and an alert when a shop goes down.
- Loyalty, saved tickets and an online menu. Their buttons are hidden.
- A lawyer's review of the rules. Vape and tobacco tax and rules.

## Tests

    vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php test/Unit/Cart_Test.php
    OPENTHC_TEXAS_TEST_DSN="pgsql:host=...;dbname=..." vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php test/Unit/Texas_Test.php

    vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php test/Unit/Import_Test.php

Use an empty database for the second one. It clears the tables.
