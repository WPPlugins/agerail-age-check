=== AgeRail Age Check - Age Verification & Age Gate ===
Contributors: agerail
Tags: age verification, age check, age gate, age restriction, woocommerce
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later

Age verification & age gate for WordPress and WooCommerce. 1,000 free checks/month, no subscription. Check 18+/21+ at site entry or checkout.

== Description ==

AgeRail Age Check adds real age verification and age assurance to WordPress and WooCommerce, starting with **1,000 free checks every month** and no monthly subscription. Instead of a simple yes/no popup or self-declared birthday box that anyone can click past, visitors complete an AgeRail age check before entering your site or buying age-restricted products.

Built for sites that need reliable age restriction for 16+, 18+, 21+, or any custom minimum age (13 to 99), including alcohol, wine, spirits, vape, e-cigarette, tobacco, cannabis, CBD, and adult content sites.

= Pricing =

* **1,000 free live checks every month.** Unused free checks do not roll over to the next month.
* **Free test mode.** Test the full site-entry or checkout flow in test mode at no cost.
* **No subscription or contract.** Pay only if you go past 1,000 live checks in a month, with prepaid credits starting from €10 (from €0.05 per completed check; see https://agerail.com/#pricing for current details, optional extra-step rates and volume pricing).

= Choose where the age gate sits =

* **At site entry (any WordPress site).** Every visitor verifies their age before any page or post is shown. Choose public pages that stay open without a check, and keep verified search crawlers allowed so search indexing is not blocked.
* **At WooCommerce checkout (WooCommerce 9.9+).** Anyone can browse your site, and only shoppers buying marked age-restricted products or categories pass an age check just before payment. Works with both block checkout and classic checkout.

= Key features =

* **Fast, no-code setup.** Four guided steps under Settings, Age check, with no keys to copy.
* **Free test mode.** Try the full age verification flow yourself before going live; only site managers see it, and test checks are free.
* **Flexible minimum age (13 to 99).** Set 16+, 18+, 21+, or another age for your site and override per WooCommerce product or category (mixed carts use the highest age).
* **Product and category rules.** Check all products or mark individual WooCommerce products and categories as age-restricted or exempt.
* **Fast-pay protection.** Blocks checkout orders from supported express buttons (Stripe, WooPayments, PayPal) unless verified, with an option to hide those buttons until passed.
* **Order records.** Records whether each age-restricted WooCommerce order passed age verification and flags unchecked orders.
* **Page-cache friendly.** Keeps gated pages uncached and clears WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, and WP Fastest Cache automatically.
* **Built-in languages.** Settings and visitor screens in English, German, Spanish, and French.
* **EU-hosted and privacy-minded.** Processed in the European Union. Visitors need no account, your site sends nothing about the visitor to AgeRail, and ready-to-use text sits under Settings, Privacy.

= Setup in four steps =

1. Connect your site to AgeRail. Sign in to AgeRail, or create a free account, and return automatically. No manual key setup needed.
2. Choose where to verify age (site entry or WooCommerce checkout) and set your minimum age.
3. Test the age gate yourself in free test mode.
4. Go live.

You need an AgeRail account. Live age verifications use your 1,000 monthly free checks or your AgeRail prepaid balance.

== Installation ==

1. In your WordPress admin, go to Plugins, Add New Plugin, search for AgeRail Age Check, and press Install Now, then Activate.
2. Go to Settings, Age check, and follow the four setup steps.

Both of your site addresses under Settings, General must start with https. They must also be fixed addresses, not taken from each visitor's request, as most hosts already set them.

== Frequently Asked Questions ==

= How do I switch the age check off? =

Go to Settings, Age check. While the check is live, press "Switch off", or "Back to test mode", where only you and other managers see it. You can also deactivate the plugin under Plugins. Your settings stay until you delete the plugin.

= How much does AgeRail cost? =

Every AgeRail account includes 1,000 free live checks each month, plus free test checks in test mode. There is no monthly subscription or contract. If you need more than 1,000 live checks in a month, you top up prepaid credits starting from €10 (from €0.05 per completed check). Current pricing, optional extra-step rates and volume pricing are listed at https://agerail.com/#pricing.

= How is AgeRail different from a free age verification popup? =

Most age gate plugins only show a yes/no button or date-of-birth form that visitors can click past in a second. AgeRail runs a real age check on AgeRail's own EU-hosted page and confirms the result back to your site before showing restricted pages or allowing checkout.

= Where should the age gate sit: site entry or checkout? =

At site entry, every visitor confirms their age before any page is shown. Choose this when the pages themselves are for adults only (18+ or 21+ content). At checkout, only shoppers who buy an age-restricted product confirm their age just before payment. Choose this when anyone may look and only buying is restricted, such as alcohol, wine, vape, tobacco, or cannabis sites. Which one you need depends on what you sell and where. AgeRail cannot decide this for you.

= Can I set 16+, 18+, 21+, or different ages per product? =

Yes. You can set any minimum age from 13 to 99 for your site, and set a different minimum age on individual WooCommerce products or product categories. When a cart holds items with different minimum ages, the checkout asks for the highest one.

= Does it work with WooCommerce block checkout and classic checkout? =

Yes. Checkout age verification works with both WooCommerce block checkout and classic checkout on WooCommerce 9.9 or newer.

= What happens to fast-pay buttons? =

Fast-pay buttons such as Apple Pay and PayPal stay visible. The plugin does not hide or change them unless you switch that on under More options. Without a passed age check, an order from them is refused before payment.

= Why does an order show "not checked"? =

Orders made outside the shop's checkout, such as by another tool, show as not checked. Subscription renewals show as checked when the first order passed the age check.

= Does it work with a page cache? =

Yes. With the check at site entry your pages are built fresh for each visit and are not kept in a cache. When site entry takes effect, and when you press "Check again", the plugin empties the cache of WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and WP Fastest Cache. A cache at your host or in front of your site is not emptied by the plugin. The settings page tells you when a cache still shows pages without the age check.

= What do I add to my privacy policy? =

Under Settings, Privacy, the policy guide offers a text for AgeRail Age Check in your language, with a line for your cookie notice.

= Where do I get help? =

Press "Copy report for support" under More options and paste it into your message to hello@agerail.com. The report holds no key.

== Screenshots ==

1. The settings page, with the age check live.
2. The age step at checkout.
3. The age check at site entry.
4. An order that passed the age check in test mode.

== External services ==

This plugin uses AgeRail, an age check service, at https://api.agerail.com. It sends nothing until you press "Connect to AgeRail".

* When you press "Connect to AgeRail", the plugin sends the platform name, three addresses of your site (the settings page and the two pages a visitor comes back to after a check) and a one-time proof value. After you approve the connection in your AgeRail account, the plugin receives your company's name and two keys for your site.
* When you press "Disconnect" or delete the plugin, it tells AgeRail to end the connection.
* When a visitor starts an age check, the plugin sends the minimum age and the two pages of your site the visitor comes back to. The visitor then takes the check on AgeRail's own page.
* When the visitor comes back, the plugin asks AgeRail whether that check passed.

The plugin sends nothing about the visitor. AgeRail's terms of service: https://agerail.com/terms. AgeRail's privacy notice: https://agerail.com/privacy.

== Security ==

Please report a security problem privately to hello@agerail.com before you share it anywhere else.

== Changelog ==

= 1.0.2 =
* Updated the directory title, tags, description, pricing details, FAQ and banners for age verification, age gate and age-restricted sites.

= 1.0.1 =
* Tested on WordPress 7.2 and WooCommerce 11.4. WordPress 7.2 gives signed-in users a new way to read posts and pages; with the check at site entry, it now asks for the age check too.

= 1.0.0 =
* First release: the age check at site entry or at checkout, Connect to AgeRail, test mode, order records, the fast-pay switch, and texts in English, German, Spanish and French.

The full history is in changelog.txt.
