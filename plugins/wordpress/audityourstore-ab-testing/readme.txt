=== AuditYourStore A/B Testing ===
Contributors: mantasdigital
Tags: a/b testing, split testing, woocommerce, conversion, ab test
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A/B tests for WordPress and WooCommerce that count real orders, sign-ups and booked calls. Pick a part of a page and see which version wins.

== Description ==

Pick a part of any page on your site, change it for half your visitors, and see which version gets more orders, sign-ups or booked calls. No code to paste.

* **Pick it on your page.** Your site opens in a new tab; click the button, headline or banner you want to test.
* **Three kinds of change.** New words, hide it, or a new text or background colour.
* **Goals that matter.** A WooCommerce purchase (counted by your store, once per order), a visit to a page such as your thank-you page, a click, a sent form, or a call booked with Calendly.
* **Plain results.** "Too early to tell", "New version ahead", "New version wins", "Your page today wins" or "No real difference". A version wins only when the numbers are clear enough.
* **You decide at a winner.** After at least 14 days, the plugin asks you: show the new version to everyone, end the test, or keep it running. In Settings you can choose that a test ends by itself, or that we do not ask.
* **Per country and device.** See each version's numbers per country, device, screen, browser and where visitors came from, for all time or the dates you pick, and show the results only for the countries or devices you tick. Each test keeps a history of what was changed and when. If you want, run a test only for some countries or devices, or always show them one version. Skip it, and everyone is in the test.
* **Private previews.** Open each version on your own site before you start. Only your browser sees it; nothing is counted.
* **Safe with caching.** With your tick, the plugin asks your cache plugin (WP Rocket, LiteSpeed Cache, Autoptimize, SiteGround Speed Optimizer) through its own settings hooks not to delay the test script. Preview links are never cached. Undo any time in Settings.
* **Stop any time.** Pause or end a test, and everyone sees your page as it is today, at once.
* **Questions answered in WordPress.** On the Help screen, ask in your own words: our help articles and an answer come first, and a ticket to a person if you still need one.

**Free, and what is paid**

Everything in the plugin is free; nothing in it is locked. The free service: 3 running tests and up to 2,000 tested visitors a month. Above the limit, your tests pause and everyone sees your normal page until the 1st; nothing breaks. More tests and visitors are a paid plan on our website.

Want to know WHAT to test? Our other plugin, "AuditYourStore", adds a free audit of your site. With both installed, they share one connection and the test script loads once.

**Source code.** All of the plugin's code is in this zip as it was written. The one built file, includes/core/assets/funnel.js (the funnel drawing on Home), is readable, not minified; its TypeScript source and build script are public at https://github.com/mantasdigital/audityourstore-wordpress (apps/web/lib, `npm run build:funnel`), together with the rest of the plugin code.

== External services ==

This plugin connects to the AuditYourStore service (https://ai.audityourstore.com), run by AuditYourStore, which stores your tests and counts their results. Nothing is sent before you press "Connect my site" on the plugin's Home screen. Each call to the service, whether from your site, your WordPress admin or a visitor's browser, is also noted in the ordinary request log of its web server, together with the caller's IP address.

* **When you press Connect:** your email, your site address, the site name, its time zone, the plugin version and your two ticks (the Terms, required, and "Send me tips and offers by email", not ticked by default) are sent to make your account and email you a confirm link. Until you confirm, the plugin asks the service every few seconds whether you confirmed.
* **While connected, once an hour:** that the plugin is active, its version and the site's time zone. Also when it is activated, deactivated or deleted (deleting disconnects the site and switches its key off).
* **When you open the plugin's screens:** the plugin reads your tests, approvals and plan from the service.
* **The funnel on Home ("Where your visitors leak out"):** the plugin reads your store's funnel numbers from the service (read only, at most every 6 hours): visits, product views, carts, checkouts and orders that you connected (Google Analytics, the orders this plugin counts, your A/B tests, Clarity or Hotjar). They are drawn by a script inside this plugin (assets/funnel.js); it makes no network calls and only remembers in your browser that you hid the connect tip.
* **Usage data, only after Connect and only while "Send usage data" is on (Settings > Usage data: OFF unless you tick it, untick any time):** the names of the plugin screens you open (for example "Tests"), the names of the plugin buttons you press (for example "Start") and test steps (made, started, previewed, the goal kind), with the plugin version. Kept on your site first and sent at most once a minute (with the hourly check too). Never what you type, page addresses, orders, visitors or anything about your customers. Switching it off removes anything waiting at once. It helps us improve the plugin and is never sold or shared.
* **When you make or change a test, or open a preview:** the test (its name, pages, the part of the page and the change, the goal, the share of visitors who see the new version and, if you set them, the groups of visitors by country, device, browser or system and what each group sees) is sent, and what you choose when it has a winner.
* **While a test runs, on your site's pages:** visitors' browsers load the test script from https://ai.audityourstore.com/api/hab/s.js. It picks the version a visitor sees, keeps that choice in the visitor's browser (localStorage) and sends counts (a view, a goal) with the screen size, the browser window's width and the site or campaign link the visitor first came from, plus a mark on their first counted visit of the month. From the request the service also reads the country, the device and its model (when the browser names it), the operating system, the browser and the browser language. It keeps all of this as totals per version only. Names, emails and form contents are never kept, and neither is an IP address with these totals (the service has it for about 120 seconds, as protection against too many calls). Preview links load https://ai.audityourstore.com/api/hab/p.js instead, which counts nothing; it gets a random code for the browser, so a link works only in the browser that opened it first.
* **Kept in the visitor's browser by the test script (localStorage, no cookies):** the version they see in each test; their screen size, window width and where they first came from, written once at the first visit; what was counted for them so far (views, each goal, and orders in scrambled form); the month of their last counted visit; and, once a preview link was used in that browser, its random code.
* **While a test runs, when a page of your site reports a purchase to Google Analytics or Google Tag Manager (the page's dataLayer):** the test script reads that purchase's total, currency and order number, and sends the total, the currency and a scrambled code made from the order number (never the number itself).
* **While you show a winner to everyone (you pressed Keep):** the same script shows that version. It counts nothing and sends no order details, only the fact of a purchase if the page reports one.
* **While a test runs, for each WooCommerce order (from your site once it is paid, and from the visitor's browser on WooCommerce's thank-you page):** the order total, its currency and a scrambled code made from the order number (never the number itself, never any customer detail).
* **When you ask a question on the Help screen:** your question is sent, and the service answers from our help articles (with AI). Only if you then press "Send to a person" are the ticket's title, its details, your site address and, if you add one, a screenshot (PNG, JPEG or WebP, up to 3 MB) sent, and a person answers by email. The plugin reads your tickets and their answers when you open Help, and once an hour the number of new answers for the Help menu. None of this depends on usage data being on.

Terms of service: https://ai.audityourstore.com/terms
Privacy policy: https://ai.audityourstore.com/privacy

== Installation ==

1. Plugins > Add New, search for "AuditYourStore A/B Testing", Install, Activate. (Or upload the zip.)
2. Open "AuditYourStore" in the admin menu and press "Connect my site".
3. Open the email from AuditYourStore and press Confirm.
4. Tests > New test: pick a part of your page, write the change, choose the goal, save, check the preview, press Start.

Help pages with pictures: https://ai.audityourstore.com/docs/wordpress-plugin-first-test

== Frequently Asked Questions ==

= Will visitors see the page jump? =

The script loads in the page head, before the page body. How smooth it looks depends on your theme, so open the preview of the new version before you start.

= Does it work without WooCommerce? =

Yes. Count page visits, clicks, sent forms or Calendly bookings instead of purchases.

= Does it work with Elementor, Gutenberg or my page builder? =

Yes. The change is made in the visitor's browser on the finished page, so it works with any theme or page builder. You pick the part of the page on your live site, not in an editor.

= Does it slow my site down? =

No script is added to your pages while no test runs and you keep no winner. While a test runs, or while you show a winner to everyone, one small script is loaded once per page.

= Do I need Google Analytics? =

No. Views, clicks, sent forms, bookings and WooCommerce orders are counted by our service and your store. If you connect Google Analytics, its numbers also show in the funnel on Home.

= How many tests can I run for free? =

3 running tests at a time, with up to 2,000 tested visitors a month for the site. When a test ends, start the next one. Above the visitor limit, your tests pause and everyone sees your normal page until the 1st; nothing breaks.

= Does it use cookies? =

No. The version a visitor sees is kept in their browser's local storage, so they see the same version each time, together with the few notes described in External services. No names, emails or form contents are sent.

= How do I undo a test? =

Pause or end it on the Tests screen. All visitors see your page as it is today, at once.

= How do I get help? =

Open AuditYourStore > Help (in the admin menu) and write your question. You get the help articles that fit and an answer in a few seconds. If that does not solve it, press "Still need help? Open a ticket": a person answers within 2 business days and emails you a copy. Your tickets and their answers stay on the Help screen, with a "New answer" mark.

= What happens when I delete the plugin? =

Deactivating stops everything on your site. Deleting also removes the plugin's settings and disconnects the site (if the AuditYourStore plugin is still installed, the connection is kept for it).

== Screenshots ==

1. Tests with plain results.
2. Pick a part of your page.
3. Home: is it working, and your next step.

== Changelog ==

= 1.0.0 =
* First version: connect with your email, tests with an element picker, plain results, private previews, WooCommerce order counting, cache plugin support, and Help (answers from our help articles first, then a ticket to a person).

== Upgrade Notice ==

= 1.0.0 =
First version.
