# Mailvetted for WordPress

Stops fake, mistyped and disposable email addresses at WordPress registration, WooCommerce checkout, Contact
Form 7, WPForms, Gravity Forms and Elementor Pro forms, with a "Did you mean ...?" hint. If the check can't run,
the form still works.

See [readme.txt](readme.txt) for the full description. Install from a release zip (Plugins > Add New > Upload),
add your [Mailvetted API key](https://mailvetted.com/account#api) in Settings > Mailvetted, and use
"Try an address" to see what your forms will do.

For developers: `apply_filters( 'mailvetted_skip', false, $email, $source )`,
`apply_filters( 'mailvetted_error_message', $message, $reason, $result, $source )`, and
`Mailvetted_Checker::error_for( $email )` for other form plugins.

License: GPLv2 or later.
