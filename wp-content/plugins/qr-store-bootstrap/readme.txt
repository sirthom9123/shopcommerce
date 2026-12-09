=== QR Store Bootstrap ===
Stable tag: 1.3.4
License: GPL-2.0-or-later

Foundation bootstrap for the store: core pages, WooCommerce options, legal pages, and Google Merchant Center feed fixes.

== Changelog ==

= 1.3.4 =
* Effective date of Platform Terms, Returns Policy and Privacy Policy set to 9 December 2026 (the Stitch Pay Later clauses). Legal version 1.0.19.

= 1.3.3 =
* Stitch Pay Later terms as confirmed by Stitch support (9 Dec 2026): instalments over 2 to 4 months (was 2 to 6), depending on eligibility; no minimum or maximum order value (FAQ said R100 minimum). Platform Terms clause 7 and the FAQ updated; legal version 1.0.18 rebuilds Terms, Returns, Privacy, Contact and FAQ.

= 1.3.2 =
* Stitch Pay Later in the Platform Terms (payment clause, liability), Returns Policy, Privacy Policy and About (wording from Stitch's merchant terms). New /faq/ page. The existing About page gets only its payment sentence swapped, nothing else is rewritten. Terms, Returns, Privacy and Contact are rewritten from code on this version bump (legal version 1.0.17).

= 1.3.1 =
* Business hours (8:00 to 17:00, Monday to Friday) and the 13:00 same-day processing cut-off on Contact and Platform Terms. Contact page is now refreshed on each legal version bump (About stays editable). Legal version 1.0.16.

= 1.3.0 =
* New /contact/ and /about/ pages (created once, then editable in wp-admin). Business details (phone/WhatsApp 064 513 3490, 22 Etienne Street, Equestria, Pretoria 0054, Reg. 2026/092132/07, t/a Y-Store) kept in one place and shown on Terms, Returns and Privacy. Legal pages rebuild (legal version 1.0.15).

= 1.2.4 =
* Privacy policy: Meta Conversions API and TikTok Events API (server-sent add-to-cart, checkout and purchase events with hashed contact details, marketing consent only). Legal pages rebuild (legal version 1.0.14).

= 1.2.3 =
* Privacy policy: the Google Ads tag now loads on every page in Google Consent Mode (denied, no cookies) until marketing consent; Google added to the sharing list. Legal pages rebuild (legal version 1.0.13).

= 1.2.2 =
* Store, orders and returns contact addresses now use y-store.co.za. Legal pages rebuild (legal version 1.0.12).

= 1.2.1 =
* Google for WooCommerce: clears the cached Merchant Center claimed-URL hash when it no longer matches the site URL (left over from the old shop.yehudasolutions.com domain). It made Google for WooCommerce skip every product sync since the domain change.

= 1.2.0 =
* Google for WooCommerce: backorder products now send availabilityDate (supplier ETA `_supplier_eta` + 3 days, or today + 14 days when there is no future ETA). Fixes "Availability date is required".
* New uploads (including images sideloaded by the WooCommerce REST API / store_sync) get plain-ASCII file names (en dash, degree sign etc. removed). Fixes "Invalid image file name".
* Tools > Media file names: lists existing non-ASCII media files and renames them (all sizes), then re-saves the products that use them so Google re-syncs.

= 1.1.2 =
* Legal pages content.
