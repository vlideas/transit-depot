=== Transit Depot ===
Contributors: vlideas
Tags: warehouse, inventory, logistics
Tested up to: 7.2
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local transit depot ledger: receiving, good stock locations, separate damaged stock, departures, actual loads and remainders.

== Description ==
Transit Depot is a working early prototype for one transit depot. Receive whole parcels, record good stock locations, keep damaged stock on HOLD, allocate stock to departures and confirm what actually ships. Corrections keep their history. Complete local CSV export and validated import into an empty ledger are included.

The local edition is free with no expiry or paid licence requirement. No telemetry, network requests, payments or external services. Proposed cloud Pro at EUR 99/month per site is NOT available. No purchase is possible. Cloud, Pro migration and TMS connections are not implemented.

Published independently by VLideas; this does not imply approval by WordPress.org.

== Languages ==
The included local catalogue provides Italian and English UI and application messages. WordPress user/site language is used automatically, with Italian fallback for other languages. Operators can select Italian, English or WordPress language as a personal preference. Notes, operational data, IDs and CSV values are never translated. No external translation calls.

== Installation ==
1. Upload the transit-depot directory to wp-content/plugins, or upload the ZIP through WordPress.
2. Activate on a single site; network activation is not supported.
3. Open Transit Depot in the admin menu, or create a page containing [transit_depot].
4. Log in as an administrator or a user with the Transit Depot Operator role.
5. Exclude the operational page from caches/CDNs. Do not expose indexed inventory on a public page.

== Usage ==
Create an ID with a reference, destination, expected quantity and location. Expected quantities are not inventory. Open Movements and corrections to receive good and damaged quantities. Damaged stock stays on HOLD and cannot be allocated.

Open a departure with the same destination code and allocate only available good stock. Allocation sets the new total for a line, not an increment; zero removes the allocation.

Physically count the load, enter the actual loaded quantity for each ID, add a note and confirm. Closed departures cannot be reopened or corrected in this version. Unloaded parcels become available for another departure. Zero on every line closes without shipping, preserving the history.

Arrivals are increments; corrections set new totals and require a reason. Shipped quantities are not rewritten. Administrators may release HOLD with a reason; operators cannot.

== Limits ==
One depot, manual input, whole parcels only. An ID represents one parcel (quantity 1) or a homogeneous lot sharing one destination and location. Individual serials within a lot are not tracked. Do not use mixed lots.

No generic CSV/XLSX imports, merging, photos, labels/PDF, camera scanning, TMS/API, customs or offline operation. Only administrators can import complete Transit Depot CSV files into a completely empty ledger, with validated preview and separate confirmation: maximum 2 MiB and 5000 events. No overwriting or duplication of an active ledger. Private local previews expire after 15 minutes.

Keep WordPress/database backups: CSV does not restore users, roles or settings. Original operator IDs may map to different users on another site. Check the CSV source; consistency validation does not certify authenticity.

Tested on WordPress 7.2 / PHP 8.3 using the SQLite Playground runtime. No general compatibility claim, MySQL/multisite validation or real-goods trial is implied. Plugin Check is a technical check, not WordPress.org approval or a security certification. Test with your workflow and arrange backups before relying on this prototype for real operations.

== Data and permissions ==
A local {prefix}transit_depot table stores the site's single ledger, including history with WordPress user IDs and UTC times. Events are kept without automatic deletion; minimise personal data in references and reasons.

Deactivation and plugin file deletion do not remove the ledger or created permissions. For explicit data removal, an administrator must export/archive as needed and remove the table and roles/capabilities through technical administration. There is no destructive automatic deletion.

Users with td_operate can read and export the whole depot. There is no per-customer segregation. td_release_hold allows HOLD release and corrections that reduce HOLD. Permissions do not constitute a legal signature.

== Source code ==
Readable PHP: transit-depot.php and includes/class-ledger.php, class-store.php, class-exchange.php, class-app.php, class-i18n.php.
Readable CSS: assets/app.css. No build, external dependency or minified code is required. GPL version 2 or later; GPLv2 text included in LICENSE.

== Changelog ==
= 0.3.1 =
English package readme and tested WordPress version. Contextual output escaping, text-only translation catalogue and single normalised preview token. Domain errors remain plain text, escaped only when displayed. No change to ledger data or operational features.

= 0.3.0 =
Italian/English interface, local message catalogue, WordPress language and nonce-protected personal language preference. Data and events unchanged.

= 0.2.0 =
Administrator-only complete CSV import, private preview and atomic confirmation into an empty ledger. Complete validation by replaying the history. No merging or partial restoration.
