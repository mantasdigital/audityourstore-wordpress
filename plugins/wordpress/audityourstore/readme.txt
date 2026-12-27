=== AuditYourStore ===
Contributors: mantasdigital
Tags: conversion rate optimization, cro, a/b testing, woocommerce, audit
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A free audit of your site, the points to fix, previews and A/B tests for WordPress and WooCommerce, all in your WordPress admin.

== Description ==

AuditYourStore checks your site the way a buyer sees it and tells you, in plain words, what costs you sales or sign-ups. Then it helps you test changes safely: half your visitors see your page as it is today, half see the new version, and you keep the one that wins.

**What it does today**

* **A free audit of your site.** Install the plugin, connect it with your email, and press one button. Our AI opens your home page like a visitor, takes a picture and checks the points that cost sales. One free audit per site every 30 days.
* **Your points, in your admin.** A short summary ("Do these 3 first"), a full list by part of your site, and a page for each point with why it matters and what to do. Mark a point done, or dismiss it (with Undo). Points we could not confirm ask you a plain question: Yes, No or Not sure.
* **A/B tests.** Pick a part of a page right on your site, change its words, hide it, or change its colour for half your visitors. Choose what counts as a win: a WooCommerce purchase, a visit to a thank-you page, a click, a sent form or a booked Calendly call.
* **Per country and device.** See a test's numbers per country, device, screen, browser and where visitors came from, for all time or the dates you pick, and show the results only for the countries or devices you tick. Each test keeps a history of what was changed and when. If you want, run it only for some countries or devices, or always show them one version. Skip it, and everyone is in the test.
* **Private previews.** Open each version of a test on your own site before it starts. Only your browser sees it, and nothing is counted.
* **Real orders.** With WooCommerce, each paid order is counted by your store itself, once, even with both of our plugins installed.
* **Works with your cache plugin.** With your tick, the plugin asks WP Rocket, LiteSpeed Cache, Autoptimize or SiteGround Speed Optimizer (through their own settings hooks) not to delay or combine the test script. Preview links are never cached. Each change has its own undo.
* **Approvals.** Changes prepared for your site wait in Approvals, with pictures on a computer, a tablet and a phone when they are ready. Nothing goes live until you approve it, signed in to your AuditYourStore account.
* **Try it on a copy first.** A change to a page or post goes to a draft copy of that page; a style change is kept aside. You preview it (only you see it), approve it, then publish it, or publish it as a test. WordPress keeps a revision of the page first, so Undo puts it back. If the page changed after the copy was made, Publish stops so your newer edits stay.
* **Designs.** Page designs made for this site (and only this site) are listed with a link to view them.
* **Help inside WordPress.** Ask a question and get our help articles and an answer in seconds. Still stuck? Open a ticket (with a screenshot if you want) and a person answers. Your tickets and replies stay on the Help screen.

**Free, and what is paid**

Everything in this plugin is free to use; nothing in it is locked. The free service includes the free audit (one per site every 30 days), 3 running A/B tests and up to 2,000 tested visitors a month. Above the visitor limit, your tests pause and everyone sees your normal page until the 1st; nothing breaks. More tests and visitors, full audits of every page type, fixes and designs are paid services on our website. The limits are kept by our service, and the plugin tells you about them in plain words.

**Nothing is added to your pages while no test runs and you keep no winner.** While a test runs, or while you show a winner to everyone, one small script loads once per page.

**Source code.** All of the plugin's code is in this zip as it was written. The one built file, includes/core/assets/funnel.js (the funnel drawing on Home), is readable, not minified; its TypeScript source and build script are public at https://github.com/mantasdigital/audityourstore-wordpress (apps/web/lib, `npm run build:funnel`), together with the rest of the plugin code.

== External services ==

This plugin connects to the AuditYourStore service (https://ai.audityourstore.com), run by AuditYourStore. It is needed for the audit, the points, the tests and their numbers. Nothing is sent before you press "Connect" on the plugin's Home screen. Like most web servers, the service's web server writes every request it gets to its standard access logs, with the IP address it came from, whether the request comes from your site, your admin or your visitors' browsers.

* **When you press Connect:** your email, your site address, the site name, its time zone, the plugin version and your two ticks (the Terms, which are required, and "Send me tips and offers by email", which is not ticked by default) are sent to make your account and email you a confirm link. Until you confirm, the plugin asks the service every few seconds whether you confirmed.
* **While connected, once an hour:** that the plugin is active, its version and the site's time zone (a "heartbeat"). Also when the plugin is activated, deactivated or deleted (deleting disconnects the site and switches its key off).
* **Usage data, only after Connect and only while "Send usage data" is on (Settings > Usage data: OFF unless you tick it, untick any time):** the names of the plugin screens you open (for example "Tests"), the names of the plugin buttons you press (for example "Start") and test steps (made, started, previewed, the goal kind), with the plugin version. Kept on your site first and sent at most once a minute (with the hourly check too). Never what you type, page addresses, orders, visitors or anything about your customers. Switching it off removes anything waiting at once. It helps us improve the plugin and is never sold or shared.
* **When you open the plugin's screens:** the plugin reads your points, tests, approvals, designs and plan from the service.
* **The funnel on Home ("Where your visitors leak out"):** the plugin reads your store's funnel numbers from the service (read only, at most every 6 hours): visits, product views, carts, checkouts and orders that you connected (Google Analytics, the orders this plugin counts, your A/B tests, Clarity or Hotjar). They are drawn by a script inside this plugin (assets/funnel.js); it makes no network calls and only remembers in your browser that you hid the connect tip.
* **When you ask for the free audit:** the service first opens the address /wp-json/audityourstore/v1/proof on your site to check a one-time code (this proves the plugin runs on the site it audits; the address answers only during that check). Then the service visits your public pages like a normal visitor and takes a picture of the home page.
* **When you make or change a test, or open a preview:** the test (its name, pages, the part of the page and the change, the goal, the share of visitors who see the new version and, if you set them, the groups of visitors by country, device, browser or system and what each group sees) is sent, and what you choose when it has a winner.
* **While a test runs, on your site's pages:** visitors' browsers load the test script from https://ai.audityourstore.com/api/hab/s.js. It decides which version a visitor sees, keeps that choice in the visitor's browser (localStorage) so they always see the same version, and sends counts (a view, a goal) to the service, with the screen size, the width of the browser window and the site or campaign link the visitor first came from, and whether it is their first counted visit this month. From the request the service also reads the country, the device and its model (when the browser names it), the operating system, the browser and the browser language. It keeps all of this as totals per version only. No names, emails or form contents are kept, and no IP address is kept with these totals; the service holds the address for about 2 minutes to limit the number of requests. Preview links load https://ai.audityourstore.com/api/hab/p.js instead, which counts nothing; it gets a random code for the browser, so a link works only in the browser that opened it first.
* **What the test script keeps in the visitor's browser (localStorage, no cookies):** the version they see in each test, their screen size, window width and where they first came from (noted once, on the first visit), which views, goals and orders were already counted (orders as scrambled codes) and the month of their last counted visit. In a browser that opened a preview link, its random code is kept there too.
* **While a test runs, when a page of your site reports a purchase to Google Analytics or Google Tag Manager (the page's dataLayer):** the test script reads that purchase's total, currency and order number, and sends the total, the currency and a scrambled code made from the order number (never the number itself).
* **While you show a winner to everyone (you pressed Keep):** the same script shows that version. It counts nothing and sends no order details; if the page reports a purchase, it sends only that there was one.
* **While a test runs, for each WooCommerce order (sent by your site when it is paid, and by the visitor's browser on the order received page):** the order total, its currency and a scrambled code made from the order number (never the number itself, never any customer detail), so the order is counted once.
* **The picture of your page** (from the free audit) is fetched from the service by your site and kept for one hour.
* **When you ask a question on the Help screen:** your question is sent, and the service answers from our help articles (with AI). Only if you then press "Send to a person" are the ticket's title, its details, your site address and, if you add one, a screenshot (PNG, JPEG or WebP, up to 3 MB) sent, and a person answers by email. The plugin reads your tickets and their answers when you open Help, and once an hour the number of new answers for the Help menu. None of this depends on usage data being on.
* **When you press "Approve on AuditYourStore" or open a design:** the page opens on our website, where you are signed in.

Terms of service: https://ai.audityourstore.com/terms
Privacy policy: https://ai.audityourstore.com/privacy

== Installation ==

1. In your WordPress admin, go to Plugins > Add New, search for "AuditYourStore" and press Install, then Activate. (Or upload the zip under Plugins > Add New > Upload Plugin.)
2. Open AuditYourStore in the admin menu and press "Connect and get my free audit".
3. Open the email from AuditYourStore and press Confirm. The plugin page updates by itself.
4. Press "Check my site and start the audit". Your points are ready in about 2 to 4 minutes.

Help pages with pictures: https://ai.audityourstore.com/docs/wordpress-plugin-install

== Frequently Asked Questions ==

= Does it slow my site down? =

No script is added to your pages while no test runs and you keep no winner. While a test runs, or while you show a winner to everyone, one small script is loaded once per page.

= My cache plugin shows the old page =

Open AuditYourStore > Settings > Safety, tick your cache plugin, save, and press "Clear the page cache for me".

= How do I undo a test? =

Pause or end it on the Tests screen. All visitors see your page as it is today, at once.

= Can the plugin change my site without me? =

No. A test starts only when you press Start. A prepared change goes live only after you approve it, signed in to your AuditYourStore account, and you press Publish. It goes through a copy first (a draft of the page, or styles kept aside) that only you can preview. The plugin does not write to your theme files.

= Can I undo a published change? =

Yes. Open it in Approvals and click Undo. A page goes back to the revision WordPress kept before publishing; for a style change, only that change's styles are taken out (other published changes stay). If the page was edited again after publishing, Undo stops so those edits stay.

= My host offers a test copy of my whole site =

Good: for bigger changes you can try them there first. The plugin reminds you when it sees WP Engine, Kinsta, SiteGround, Cloudways or the WP Staging plugin. We never copy your site or its database.

= I also have "AuditYourStore A/B Testing" installed =

Both plugins share one connection and one set of settings, and the test script is added only once. The A/B screens show inside AuditYourStore. You can keep or remove the A/B plugin; your tests keep running.

= How do I get help? =

Open AuditYourStore > Help and write your question. You get the help articles that fit and an answer in a few seconds. If that does not solve it, press "Still need help? Open a ticket": a person answers within 2 business days and emails you a copy. Your tickets and their answers stay on the Help screen, with a "New answer" mark.

= What happens when I delete the plugin? =

Deactivating stops everything on your site. Deleting also removes the plugin's settings and disconnects the site from your account (if our other plugin is still installed, the connection is kept for it). Styles published through the plugin go with it; page text you published stays, it is your page now.

== Screenshots ==

1. Home: is everything working, and your one next step.
2. Points: the summary with "Do these 3 first".
3. Points: the list with the three-dots menu and Undo.
4. Tests: plain results ("Too early to tell", "New version wins").
5. The test editor: pick a part of your page.
6. Approvals: pictures on a computer, a tablet and a phone.

== Changelog ==

= 1.0.0 =
* First version: connect with your email, the free audit after a site check, points (summary, list, dismiss with undo, questions), A/B tests with an element picker and private previews, WooCommerce order counting, cache plugin support, approvals and designs, and Help (answers from our help articles first, then a ticket to a person).

== Upgrade Notice ==

= 1.0.0 =
First version.
