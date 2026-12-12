=== Bouncify Email Verification & Form Guard ===
Contributors: bouncify
Tags: email verification, email validation, disposable email, woocommerce, contact form 7
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Real-time email verification for WordPress registration, WooCommerce checkout, Contact Form 7, WPForms and Gravity Forms — with a strict 3-second fail-open guard.

== Description ==

Bouncify Form Guard checks email addresses in real time at the moment they are submitted, so undeliverable, mistyped and disposable addresses are rejected before they enter your database, your CRM or your email list.

**Works with the forms you already run**

* WordPress registration (`registration_errors`)
* WooCommerce checkout and account registration
* Contact Form 7 email fields
* WPForms email fields
* Gravity Forms email fields

Each integration switches on automatically when the corresponding plugin is active, and each can be toggled individually in the settings.

**Configurable blocking rules**

Choose what gets rejected: undeliverable addresses (on by default), disposable addresses (on by default), accept-all / catch-all domains, role-based addresses (info@, support@…), and free email providers — the latter three off by default so most sites can enable the plugin and move on.

**Strict fail-open guard**

Your forms matter more than any API. Every verification call runs with a configurable timeout (1–5 seconds, default 3). If the Bouncify API is slow, unreachable, rate-limited, unauthorised, out of credits, or returns an error, the submission is **accepted** and a (disabled-by-default) redacted diagnostic line records the domain and status code — never the email address. A verification outage can never take your forms down.

**Credit-friendly caching**

An optional verdict cache (default: 15 minutes, adjustable 5 minutes–24 hours) prevents duplicate credit spend when the same visitor resubmits or double-clicks. Cache keys are salted HMAC hashes — raw email addresses are never stored in cache keys, and verdict payloads contain no personal data.

**Getting started**

1. Create a free Bouncify account and copy your API key (100 free verification credits included — no card required).
2. Settings → Bouncify Form Guard → paste the key → Test API Key.
3. Enable the integrations and blocking rules you want. Done.

== Privacy notice ==

When an integration is enabled and a visitor submits an email address through a protected form, that email address is sent to `https://api.bouncify.io/v1/verify` together with your API key, in order to return a verification verdict. The Bouncify API is operated by Bouncify; see the Bouncify privacy policy for details on how verification requests are handled.

This plugin stores in your own WordPress database: your API key (masked in the admin), aggregate integer counters (checked / blocked / fail-open counts), and — if the cache is enabled — verdict payloads keyed by a salted hash of the email address. The plugin does **not** store email addresses or any other personal data, and does not log email addresses. Removing the plugin (uninstall) deletes all of its options and cache entries.

== Installation ==

1. Upload the `bouncify-form-guard` folder to `/wp-content/plugins/`, or install the zip via Plugins → Add New → Upload Plugin.
2. Activate the plugin.
3. Go to Settings → Bouncify Form Guard, paste your Bouncify API key and press "Test API Key".
4. Enable the integrations you use and pick your blocking rules.

== Frequently Asked Questions ==

= What happens if the Bouncify API is down or slow? =

The submission is accepted. The plugin fails open on timeouts (1–5s configurable, default 3s), HTTP 5xx responses, HTTP 429 rate limits, HTTP 401/402 responses and API-level errors. Blocked forms are worse than unverified forms, so the guard always errs on the side of accepting.

= Does the verification cost a credit on every submission? =

Only when the cache misses or is disabled. With the cache enabled (default on, 15 minutes), repeated submissions of the same address within the TTL reuse the stored verdict and cost no credit.

= Will the plugin work with a form builder you don't list? =

Not out of the box. The five supported integrations are WordPress registration, WooCommerce, Contact Form 7, WPForms and Gravity Forms.

= Where are email addresses stored? =

Nowhere, by this plugin. The email address is passed to the Bouncify verification API and discarded; the cache stores verdict flags only, keyed by a salted hash. Aggregate counters are plain integers.

= Can I customise the rejection message? =

Yes — Settings → Bouncify Form Guard → Blocking rules → Rejection message. The default is "Please enter a valid, deliverable email address."

== Changelog ==

= 1.0.0 =
* Initial release: real-time verification for WordPress registration, WooCommerce, Contact Form 7, WPForms and Gravity Forms.
* Configurable blocking rules, fail-open timeout guard (1–5s, default 3s), HMAC-keyed verdict cache, Test API Key button, aggregate statistics.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
