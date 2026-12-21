=== AgeRail Age Check ===
Tags: age verification, age check, age gate, woocommerce, checkout
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later

Asks visitors to pass an AgeRail age check before they enter your site or buy age-restricted products.

== Description ==

AgeRail Age Check asks a visitor to pass an AgeRail age check, either before they see any page of your site or at checkout for the products you mark.

You choose where the check sits:

* **When someone enters my site.** Every visitor confirms their age before any page is shown. This works on any WordPress site.
* **At checkout, for age-restricted products.** Only shoppers who buy a product you mark confirm their age, just before they pay. This needs WooCommerce 9.9 or newer.

Setup is one page under Settings, Age check, with four steps and no code:

1. Connect your site to AgeRail. You sign in to AgeRail, or create a free account, and come straight back. There is no key to copy.
2. Choose where to check and the minimum age.
3. Try it yourself in test mode. Only you and other managers of the site see the check, and test checks are free.
4. Go live.

Each order with age-restricted products records whether its buyer passed the age check. The plugin also tells you when orders came in without one.

The settings and every page a visitor sees are in English, German, Spanish and French.

You need an AgeRail account. Each live check uses one of your free checks or your AgeRail balance.

== Installation ==

1. In your WordPress admin, go to Plugins, Add New Plugin, and press Upload Plugin.
2. Choose agerail-age-check.zip, press Install Now, then Activate Plugin.
3. Go to Settings, Age check, and follow the four steps.

Both of your site addresses under Settings, General must start with https. They must also be fixed addresses, not taken from each visitor's request, as most hosts already set them.

== Frequently Asked Questions ==

= How do I switch the age check off? =

Go to Settings, Age check. While the check is live, press "Switch off", or "Back to test mode", where only you and other managers see it. You can also deactivate the plugin under Plugins. Your settings stay until you delete the plugin.

= Where should the check sit? =

At site entry, every visitor confirms their age before any page is shown. Choose this when the pages themselves are for adults only. At checkout, only shoppers who buy an age-restricted product confirm their age, just before they pay. Choose this when anyone may look and only buying is restricted. Which one you need depends on what you sell and where. AgeRail cannot decide this for you.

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

= 1.0.1 =
* Tested on WordPress 7.2 and WooCommerce 11.4. WordPress 7.2 gives signed-in users a new way to read posts and pages; with the check at site entry, it now asks for the age check too.

= 1.0.0 =
* First release: the age check at site entry or at checkout, Connect to AgeRail, test mode, order records, the fast-pay switch, and texts in English, German, Spanish and French.

The full history is in changelog.txt.
