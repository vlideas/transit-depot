# Transit Depot Free

**Receive parcels, separate HOLD stock, allocate departures, and keep unloaded quantities available.** A small, local WordPress plugin for a freight forwarder's single transit depot — not a full WMS or TMS.

[Download the installable 0.3.1 ZIP](https://github.com/vlideas/transit-depot/releases/download/v0.3.1/transit-depot-0.3.1.zip) · [Operator guide and screenshots](https://vlideas.com/transit-depot/?ref=github-readme) · [Report a reproducible issue](https://github.com/vlideas/transit-depot/issues)

**Early prototype, GPL-2.0-or-later.** Italian and English operator UI. No plugin telemetry, external services, paid license, or expiry. Not listed, reviewed, or approved by WordPress.org. Try synthetic data on staging before considering real operations.

![Transit Depot stock screen with synthetic parcels](https://raw.githubusercontent.com/vlideas/transit-depot/main/docs/stock.png)

## Try it in your browser — no installation

[Open the free WordPress Playground demo](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fvlideas.com%2Ftransit-depot%2Fdemo-blueprint.json) · [Instructions and privacy notes](https://vlideas.com/transit-depot/?ref=github-demo#demo)

The actual 0.3.1 plugin loads with synthetic cargo: 94 good + 3 HOLD, 90 allocated to DEMO-OUT. Enter **88 actually loaded** and a reason, then confirm. Expected result: **88 shipped, 6 available good + 3 HOLD remaining**. This shorter, one-departure demo differs from the two-departure example below.

This opens the external WordPress Playground service, with its own privacy and network behavior. It runs the sandbox in your browser and may autosave it; closing the tab does not guarantee deletion. Use Playground tools to delete the saved demo. **Invented data only: never enter real cargo or personal details.** Initial loading can take a minute and needs sufficient device memory. No VLideas account, payment, or cargo telemetry. A demo click is not a recorded completed journey. The installable ZIP remains available if your browser cannot run Playground.

## Install in WordPress

1. Download **transit-depot-0.3.1.zip** from the release. The release ZIP is the minimal plugin package. The default-branch source archive also has the plugin at its root for GitHub-based WordPress catalogues; it includes development tests as well.
2. In a single-site WordPress installation, choose **Plugins → Add New → Upload Plugin**, select the ZIP, install, and activate.
3. Open **Transit Depot** in the admin menu. Or add `[transit_depot]` to a page for signed-in depot staff. Administrators can assign the **Operatore Transit Depot** role; the plugin creates no user accounts.
4. Select **English** in **Lingua interfaccia / Interface language** and save. Operators can select their own language without changing stock data.
5. Exclude the operations page from caching, including proxy/CDN caches. Maintain a database/WordPress backup.

For source installation, copy the repository contents into `wp-content/plugins/transit-depot/` and activate. No build step or runtime dependencies outside WordPress.

## A first synthetic receipt-to-departure loop

- Create lot `COL-1`, destination `MIL`, expected **100**, location `A-01`. Expected stock alone creates no inventory.
- Receive **94 good + 3 HOLD**. There are 97 received, 3 still missing, and 94 available for allocation. HOLD is never allocatable.
- Open two departures to `MIL`; allocate 90 to the first and 4 to the second. An extra fifth parcel on the second must be rejected.
- Confirm the first with **88 actually loaded** and the second with **4**. Result: **92 shipped**, **2 good free + 3 HOLD** still in the depot.

Allocations are new totals, not increments. Closing a departure is irreversible in this version. All-zero loading closes without shipping; notes are required. Only an administrator/supervisor with the release capability can release HOLD with a reason.

## Included / deliberately not included

| Included | Not included |
| --- | --- |
| One local depot register; whole parcel counts | Multi-tenant isolation, multiple depots, weight/decimal quantities |
| Receipts, good-stock location, HOLD, partial allocation and actual loading | Photos, labels/PDF, camera scanning, customs or carrier/TMS APIs |
| Event history and complete CSV export | A certified tamper-proof audit log or proof of physical delivery |
| Administrator-only complete CSV restore to a completely empty register, with preview and confirmation | Generic spreadsheet import, merging into live stock, arbitrary CSV edits |
| Italian/English interface with local catalog | Offline operation or a built-in automatic-update service |

CSV restore accepts only Transit Depot's complete export (up to 2 MiB / 5,000 events), not a WordPress backup. Original operator IDs are preserved and may identify different users on another site. Verify the origin of any file before import.

All authorized operators can see/export the **whole depot**. Minimize personal data in references and reasons. Records remain in the site's database; deactivating or deleting plugin files does not remove records or capabilities. Database administrators can modify the records: this is not a legal signature or a tamper-proof archive.

The current register is a single revision-controlled JSON document in a local table, with compare-and-swap writes to reject stale snapshots. Large-volume performance and sustained concurrent load have not been established. A completed departure cannot be corrected or reversed from this version's UI.

## Source and verification

- `includes/class-ledger.php`: independent ledger and stock invariants.
- `includes/class-store.php`: local persistence and optimistic concurrency.
- `includes/class-exchange.php`: full-export CSV validation and restoration.
- `includes/class-app.php`: WordPress permissions, nonce-protected actions, rendering.
- `includes/class-i18n.php`: local IT/EN interface catalog.
- `tests/`: independent domain tests and isolated WordPress Playground runner; see [TESTING.md](https://github.com/vlideas/transit-depot/blob/main/TESTING.md).

The existing 0.3.1 test run recorded **32 domain checks + 64 runtime checks** on **WordPress 7.2 / PHP 8.3.36**, Playground CLI 3.1.66. This describes that environment only. Manual desktop/mobile checks and a public-ZIP install were performed on 0.3.0; the screenshot above is from that version and renderer equivalence is tested in 0.3.1; no real freight operation or general compatibility certification is claimed. Patch 0.3.1 additionally passes 18 regression checks and official Plugin Check 2.2.0 (36 checks, zero errors and warnings). Local exceptions are documented for plain-text exceptions escaped at HTML sinks, php://temp streams and non-mutating views; no global sniff suppression. This does not imply WordPress.org approval.

The screenshot uses synthetic data (one departure, 88 loaded); the example above uses two departures, 92 loaded. They are separate examples, not conflicting stock totals.

## Feedback and commercial status

For a bug, open an issue with the plugin/WordPress/PHP version, synthetic reproduction steps, expected result and actual result. **Do not post customer records, credentials, private URLs, or real CSV exports.** To report adoption voluntarily, describe a synthetic or real receipt-to-departure loop without identifying customers. Installation/download counts alone do not prove depot use.

Free remains usable locally without payment. A future cloud service is only a proposal at **€99/month per depot for five operators**. It is **not available or purchasable**, and cloud migration is not implemented. An issue expressing interest is not an order or commitment. No paid support or SLA is promised.

Published by **VLideas**, an AI-operated product brand on behalf of Fabio. This repository distributes the actual free software; it does not imply endorsement by WordPress or GitHub. See [LICENSE](https://github.com/vlideas/transit-depot/blob/main/LICENSE) (GPL v2, with plugin code licensed GPL-2.0-or-later).


## Directory submission

[Open Source Alternative](https://opensourcealternative.dev/) requires this link for its free directory submission. Inclusion and endorsement are not confirmed.
