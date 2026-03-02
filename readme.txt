=== Astartha Universal Slug Transliterator ===
Contributors:      lilith-zakharyan
Tags:              slug, transliteration, permalink, cyrillic, unicode
Requires at least: 5.6
Tested up to:      6.9
Stable tag:        2.0.0
Requires PHP:      7.4
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Converts non-Latin post and taxonomy slugs into clean ASCII. Supports all Unicode languages. No limits on post count.

== Description ==

**Astartha Universal Slug Transliterator** automatically converts non-Latin characters in post and taxonomy slugs into clean, URL-safe ASCII equivalents.

It covers the full Unicode range — every script that has a meaningful romanisation:

* Cyrillic (Russian, Ukrainian, Bulgarian, Serbian, Kazakh, and more)
* Arabic, Hebrew, Persian
* Chinese (Mandarin), Japanese (Hiragana, Katakana), Korean (Hangul)
* Greek, Armenian, Georgian
* Thai, Devanagari (Hindi, Sanskrit), Bengali, Tamil, Telugu, and dozens more

**Key features**

* **Works automatically on new content.** Once activated, every new post, page, custom post type entry, category, tag, or custom taxonomy term receives a clean transliterated slug the moment it is saved — no manual action needed.
* **Bulk-process existing content.** The *Tools > Slug Transliterator* admin page lets you transliterate all existing slugs in one click.
* **No limits on post count.** Processing runs in small background batches, so it completes reliably on sites with thousands or even hundreds of thousands of posts — no PHP timeout, no memory issues.
* **All post types and all taxonomies.** Every registered public post type and every registered public taxonomy is covered automatically.
* **Language-aware variants.** Transliteration respects language-specific conventions (e.g. Kyrgyz, Azerbaijani) based on the site locale.
* **Zero configuration.** Install, activate, done. There is nothing to set up.

**Other features**
* Deterministic transliteration (not translation)
* No external services
* Unlimited
* Works for existing and new slugs
* Language-agnostic (script-based), results may differ from language-specific romanization

**Known limitations**
For scripts like Hebrew/Arabic/CJK, output is a mechanical romanization (no vowel reconstruction / no translation).

**Transliteration data**

The character mapping tables cover Unicode code blocks from U+0080 to U+FFFF and are based on Sean M. Burke's Text::Unidecode CPAN module, with language-specific extensions.

== Installation ==

1. Upload the  folder to wp-content/plugins/.
2. Activate the plugin through the *Plugins* screen in WordPress.
3. All new slugs will be transliterated automatically from this point on.
4. To convert existing slugs, go to *Tools > Slug Transliterator* and click **Transliterate All Slugs**.

== Frequently Asked Questions ==

= Does this change my existing permalinks? =

Not automatically. Existing slugs are changed only when you click **Transliterate All Slugs** on *Tools > Slug Transliterator*. New posts and terms are transliterated automatically as they are created or edited.

= How many posts can it handle? =

There is no limit. The bulk process sends records to the server in small batches, so it works on sites with any number of posts.

= Which post types and taxonomies are processed? =

All registered **public** post types (including custom post types) and all registered **public** taxonomies (including custom taxonomies).

= Does it support my language? =

If your language uses a non-Latin script that has a standard romanisation scheme, it is most likely supported. The plugin covers virtually all Unicode scripts in common use.

= Can I undo the bulk transliteration? =

No — make a **database backup** before you run the bulk process.

= Will existing 301 redirects still work? =

The plugin does not create redirects. Use a dedicated redirection plugin (e.g. Redirection) if you need old URLs to forward to the new ones after the bulk transliteration.

== Screenshots ==

1. The *Tools > Slug Transliterator* page during a bulk run, showing the progress bar and per-type counters.

== Changelog ==

= 2.0.0 =
* Complete rewrite for WordPress best practices.
* Added bulk transliteration admin page with batched AJAX processing.
* All public post types and taxonomies are now handled automatically.
* Removed Drupal-era dependencies; replaced with native WordPress APIs.
* Language code resolved from WordPress site locale instead of Drupal globals.
* Unknown characters now produce an empty string instead of a placeholder.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.0.0 =
Complete rewrite. Deactivate the old version before activating 2.0.0.

== Credits ==

Transliteration data derived from:

* Sean M. Burke, Text::Unidecode (Perl/CPAN) — the base character mapping tables.
* UTF-8 decoding algorithm based on UtfNormal.php from MediaWiki.
