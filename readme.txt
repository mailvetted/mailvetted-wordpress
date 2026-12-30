=== Mailvetted – Email Verification for Forms ===
Contributors: mailvetted
Tags: email verification, email validation, disposable email, woocommerce, contact form 7
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stops fake, mistyped and disposable email addresses at signup, checkout and contact forms, with a "Did you mean ...?" hint.

== Description ==

People mistype their email (jane@gmial.com), use throwaway inboxes, or invent addresses to get past a form. You
lose the customer, your emails bounce, and your sender reputation suffers.

Mailvetted checks each address against the recipient's real mail server **while the visitor is still on the
form**, and shows a clear message when it doesn't exist:

* "This email address does not exist. Please check it."
* "Did you mean jane@gmail.com?"
* "Please use a permanent email address, not a disposable one."

**Works with**

* WordPress registration
* WooCommerce checkout and My Account registration
* Contact Form 7
* WPForms
* Gravity Forms
* Elementor Pro forms
* Comments (optional)

**Built so it never costs you a customer**

* If the check can't run (timeout, no credits, network), the address is accepted. You choose the timeout.
* Each address is checked once a day at most, so re-submitted forms don't use credits twice.
* "Unknown" results (the mail server didn't answer) are free.
* No visitor data is stored in your database beyond a one-day cache of the result; the settings page only
  counts how many addresses were stopped.

**You decide what to reject**

Addresses that don't exist are always rejected. Disposable inboxes are rejected by default. Role addresses
(info@, sales@), catch-all domains, risky addresses and unanswered checks can be turned on.

**Try before you pay**

A free account gives 100 checks. A test key (ev_test_...) returns sample results and never uses credits, so you
can try every message on a staging site.

== External service ==

This plugin sends the email address typed into a protected form to the Mailvetted API
(https://mailvetted.com/api/v1/verify) to check whether it can receive mail. Nothing else about the visitor is
sent. The request is made only when a form with an email field is submitted, and only for forms you enable.
The settings page also asks the API for your credit balance.

* Service: https://mailvetted.com
* Terms of use: https://mailvetted.com/terms
* Privacy policy: https://mailvetted.com/privacy

The plugin adds a suggested paragraph to Settings > Privacy so you can tell your visitors about it.

== Installation ==

1. Install and activate the plugin.
2. Create a free account at mailvetted.com and copy your API key from Account > API.
3. Paste it in Settings > Mailvetted (or define `MAILVETTED_API_KEY` in wp-config.php).
4. Use "Try an address" on the same page to see what your forms will do.

== Frequently Asked Questions ==

= Will it slow my forms down? =

A check usually takes about a second. You can set a maximum wait (default 8 seconds); after that the address is
accepted.

= What happens when I run out of credits? =

Forms keep working: addresses are accepted without a check, and the settings page shows the balance.

= Can I skip some addresses, like my own domain? =

Yes, with a filter:

`add_filter( 'mailvetted_skip', function ( $skip, $email ) { return $skip || str_ends_with( $email, '@example.com' ); }, 10, 2 );`

= Can I change the messages? =

Use the `mailvetted_error_message` filter, or translate the plugin.

= Does it work with other form plugins? =

The integrations above are built in. For anything else, call `Mailvetted_Checker::error_for( $email )` in your
form's validation: it returns an error message, or null when the address is accepted.

== Screenshots ==

1. Settings: API key status, the forms to check and what to reject.
2. A mistyped address on a registration form.

== Changelog ==

= 1.0.1 =
* Short plugin name, so the plugin's address is /plugins/mailvetted.

= 1.0.0 =
* First release.
