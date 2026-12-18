=== GT Performance ===
Contributors: gauravtiwari
Tags: cache, performance, cloudflare, unused css, woocommerce
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Page caching, unused CSS removal, and Cloudflare Free edge caching that never caches a cart or checkout. Everything runs on your own server.

== Description ==

### What is GT Performance?

GT Performance is a free WordPress performance plugin. It caches finished pages on your server, trims the CSS and JavaScript each page sends, and lets Cloudflare's free plan serve your HTML from its edge. One set of rules decides what is cached at your server and at Cloudflare, what stays out of both, and what is purged when content changes.

Safety comes first. WooCommerce, Easy Digital Downloads, and FluentCart carts, checkouts, accounts, and session cookies are never cached. Riskier optimizations stay off until you turn them on, and one `wp-config.php` constant switches everything off.

Everything runs on your own server. There's no account to create, and the plugin never contacts servers of its own.

### Feature highlights

* **Page cache**: Served from an `advanced-cache.php` drop-in before WordPress loads. Atomic writes, background rebuilds, and gzip and Brotli copies stored once.
* **Unused CSS removal**: Each page gets only the CSS it uses, built on your server. On one measured page, CSS dropped from 320 KB to 101 KB.
* **Cloudflare Free edge caching**: One managed Cache Rule and exact-URL purges. No Workers, no APO.
* **Purges that follow your content**: Updating a post also clears the listings, query loops, widgets, and shop pages that showed it.
* **Cache warming**: Reads your sitemaps in resumable batches, changed pages first, within your cache size budget.
* **JavaScript defer and delay**: Follows WordPress's script dependencies, so inline jQuery keeps working. Analytics scripts are protected.
* **Explain this page**: Shows why any URL is or isn't cached, and whether Cloudflare agrees.
* **Random post links**: WordPress 7.2 sends `/random/` to a random item, store products included, and every such request skips the page cache. Keep it, limit it to blog posts, or turn it off.

### Page caching

* Security and indexing headers survive caching.
* Optional separate caches for desktop, mobile, and tablet.
* Core, plugin, and theme updates purge the cache. Every purge gets a verified receipt.
* Optimize-only mode for hosts that already cache pages, such as LiteSpeed, Hostinger, xCloud, and Kinsta.
* A cached copy per value for parameters such as `orderby` or `lang`.
* Settings that don't change cached pages don't purge them.
* Optional server rules let Apache answer hits without PHP. Nginx gets a ready snippet.
* LiteSpeed Web Server and OpenLiteSpeed can keep pages in their own cache, purged per URL.
* Multisite: each site keeps its own settings, rules, and page store, on subfolder and subdomain networks.

### Unused CSS, built on your server

* Three delivery modes: a file, all inline, or critical CSS inline with the rest in a file.
* Built in the background and reused across pages that share a template.
* Keeps the state styles of Elementor, Bricks, Divi, and other page builders, plus styles JavaScript adds later.
* Stylesheets it can't analyze safely pass through untouched. CSS Status shows savings and failures.

### Cloudflare and CDN

* One managed Cache Rule on Cloudflare Free. Your other rules are left alone.
* Exact-URL purges with retries.
* Checks that DNS is proxied and that APO isn't caching HTML too.
* Deactivating removes the rule and purges the site's pages.
* Works with xCloud's Cloudflare Enterprise add-on.
* Optional origin-pull CDN for the static file types you pick.

### More optimizations

* Product pages and shop listings clear when price or stock changes.
* Opt-in JavaScript minification.
* Hero image rules with responsive preload, and per-page options in the editor.
* Local Google Fonts and click-to-load YouTube embeds.
* WordPress 7.2 switches: random post links, editor prefetching, browser-side image processing, and an 8-bit cap for PNG uploads.
* Background database cleanup and a Redis object cache with encrypted credentials.

### Tools

* Explain this page, a health report (also in Site Health), and a background queue you can pause and retry.
* Settings history keeps your last 20 saves, with restore, export, and import. Credentials are never stored.
* WP-CLI for cache, Cloudflare, database, and health. `wp gt-performance doctor` exits with status 1 on a failed check.
* Optional AI access, off by default. On WordPress 6.9 or later, an assistant can read cache and health data and, with separate permission, purge or propose settings, through the REST API or the MCP Adapter.

### Works with

* WooCommerce, Easy Digital Downloads, FluentCart, Akismet, Jetpack, and Perfmatters
* Cloudflare Free and xCloud, including its Cloudflare Enterprise add-on
* Elementor, Bricks, Divi, Beaver Builder, Oxygen, Breakdance, and other page builders
* Apache, Nginx, LiteSpeed, OpenLiteSpeed, multisite, WordPress Studio, and Playground

### Before you turn it on

* Start page caching from the Setup tab. It checks your server and confirms a real cached page.
* Language and currency plugins can show different pages at one URL. The Integrations tab says what to set.
* Test unused CSS and JavaScript delay on staging first.
* On multisite, network-activate, then install the drop-in from the network admin screen.
* On LiteSpeed, leave the LiteSpeed Cache plugin off if GT Performance should drive the server cache.

### Privacy

Field measurements are off by default. When on, a sample of visitors sends template, viewport class, LCP element type, cohort, and timings to your own site, with no visitor identifiers or URLs. Samples expire after 28 days. Third-party services are contacted only for integrations you turn on, as listed under External Services.

### Links

* [GT Performance Home](https://gauravtiwari.org/product/gt-performance/)
* [Changelog](https://products.gatilab.com/changelogs/gt-performance/)
* [Roadmap](https://products.gatilab.com/roadmaps/gt-performance/)
* [Community](https://gauravtiwari.org/portal/)
* [GitHub](https://github.com/wpgaurav/gt-performance)

== Installation ==

1. Install and activate GT Performance from Plugins → Add New.
2. Open GT Performance in the main WordPress admin menu.
3. Open the Setup tab and follow its six steps. It detects whether your host already caches pages, installs the page-cache drop-in or switches to optimize-only mode, and verifies a cached page. Caching starts here.
4. Turn on optimization modules one at a time, and check your theme and plugins after each.
5. Optional: connect a scoped Cloudflare API token, or a Global API Key with account email, then sync the managed cache rule.
6. Optional: set up an origin-pull CDN and choose the exact file extensions it should serve.

Requires WordPress 6.6 or later and PHP 8.1 or later.

== Frequently Asked Questions ==

= Will it cache my cart or checkout? =

No. GT Performance compiles the dynamic paths, session cookies, and query parameters from active WooCommerce, Easy Digital Downloads, and FluentCart adapters into both the origin and Cloudflare bypass rules.

= Does Cloudflare require a paid plan? =

No. The baseline uses Cache Rules and targeted purge, both available on Cloudflare Free. No Worker or APO subscription is required.

= Something looks wrong. How do I switch everything off fast? =

Add `define( 'GTPERF_SAFE_MODE', true );` to `wp-config.php`. Every HTML transformation stops and no page is served from or written to the cache. Your settings stay as they are. Remove the line to turn everything back on.

= Does unused CSS work with page builders? =

Yes. When Elementor, Bricks, Divi, Beaver Builder, Oxygen, Breakdance, WPBakery, Brizy, Kadence Blocks, Spectra, GenerateBlocks, or SiteOrigin is active, the classes it adds after the page loads (open menus, active tabs, sticky headers, popups, sliders, animations) are kept. GT Page Blocks Builder and Thrive Architect styles are left untouched. Add your own selectors under Exceptions if a custom script needs more.

= Is unused CSS processed by an external service? =

No. Stylesheet collection, selector analysis, pruning, and file creation run on your WordPress server.

= Can used CSS be inlined? =

Yes. Choose Generated file, Inline all used CSS, or Critical inline + remaining file. Hybrid mode falls back to a generated file if the critical part exceeds its inline budget.

= Can I use another CDN alongside Cloudflare? =

Yes. Enter its HTTPS origin-pull URL on the CDN tab and select the static-file extensions it should serve. GT Performance rewrites only same-site assets with those extensions. Third-party URLs, HTML routes, API responses, and unselected file types stay unchanged.

= Does it work on multisite? =

Yes, from 1.3.0, on subfolder and subdomain networks. Every site keeps its own settings, bypass rules, and page cache, so one store's cart cookies or one site's purge never affect another site. Network-activate the plugin, then install the drop-in once from the network admin screen. Cloudflare and xCloud edge rules are not available on a network yet; each site's own page cache works without them.

= Does it work with LiteSpeed's server cache? =

Yes. Turn on "Let LiteSpeed cache pages" on the Cache tab. GT Performance tells the server which pages to keep, tags them per site and per URL, and purges them on every edit. Signed-in visitors and shoppers get the `_lscache_vary` cookie, which keeps them away from the public copy. The LiteSpeed Cache plugin does the same job, so GT Performance steps aside while that plugin is active.

= Can the web server serve cached pages without PHP? =

On Apache, yes: turn on "Keep copies the web server can serve" and add the server rules on the Cache tab. On Nginx, paste the snippet shown there. On LiteSpeed, use "Let LiteSpeed cache pages" instead; the server rules skip LiteSpeed because OpenLiteSpeed did not apply their cookie and query conditions reliably.

= Can I undo a settings change? =

Yes. Tools → Settings history keeps the last 20 saves for up to 90 days and restores earlier values without touching saved credentials. Settings can also be exported to and imported from a JSON file.

= Can Redis credentials be configured in wp-config.php? =

Yes. GT Performance reads the `WP_REDIS_HOST`, port, socket path, scheme, database, ACL password array, prefix, timeout, read-timeout, and disable constants used by Till Krüss's Redis Object Cache. Existing `GTPERF_REDIS_*` constants remain supported and take highest precedence. The Object Cache screen provides a copy-ready example.

= How do I turn off the /random/ links in WordPress 7.2? =

Go to GT Performance > Optimization > Editor, comments, and APIs and set Random content links to Turn off. /random/ then returns a 404 and /?random no longer redirects. Choose Blog posts only to keep /random/ for posts while products, downloads and custom post types stop being picked. GT Performance rebuilds the permalinks when you change it, so you don't need to save Settings > Permalinks. The setting appears on WordPress 7.2 and later.

= Does GT Performance send my site data to an AI service? =

Only when you ask it to. The optional abilities answer requests from an assistant you connect yourself, using an Application Password you create. They're off by default, require an administrator account, and never include credentials. The optional adviser (also off by default) sends a redacted diagnostic report to the AI provider configured in WordPress only after you review exactly what will be sent and press Send. Nothing is sent automatically, from visitors, or from scheduled tasks.

== Third-party libraries ==

GT Performance bundles three MIT-licensed PHP libraries in `vendor/`. All three are GPL-compatible and are used server-side only.

* [matthiasmullie/minify](https://github.com/matthiasmullie/minify) - JavaScript minification in memory. MIT.
* [sabberworm/php-css-parser](https://github.com/MyIntervals/PHP-CSS-Parser) - CSS parsing for the unused-CSS engine. MIT.
* [symfony/css-selector](https://github.com/symfony/css-selector) - CSS selector to XPath translation. MIT.

The full GPL-2.0 text this plugin is licensed under ships as `LICENSE` in the plugin directory.

== External Services ==

GT Performance sends no data anywhere by default. Each service below is contacted only after you turn on the feature that needs it, and only with credentials you supply.

* **Cloudflare API** (api.cloudflare.com): Used when you connect your Cloudflare account. Sends your API token or key, zone, the managed cache rule, this site's hostname when the connection check looks up its DNS records, and the URLs or hostnames being purged. [Terms](https://www.cloudflare.com/terms/), [Privacy Policy](https://www.cloudflare.com/privacypolicy/).
* **xCloud API** (app.xcloud.host): Used when you connect an xCloud-hosted site. Sends your xCloud token and site domain to refresh the integration and purge host caches. [Privacy Policy](https://xcloud.host/privacy-policy/).
* **Google Fonts** (fonts.googleapis.com, fonts.gstatic.com): Used when local font hosting is on. Your server downloads the fonts once, with no visitor data, and serves them from your domain. [Privacy Policy](https://policies.google.com/privacy).
* **YouTube** (i.ytimg.com, www.youtube-nocookie.com): Used when lightweight embeds are on. The visitor's browser loads the thumbnail, and loads the player only after the visitor clicks play. [Terms](https://www.youtube.com/t/terms), [Privacy Policy](https://policies.google.com/privacy).

Cache warming, CSS generation, and purge verification request your own site's URLs only. Script hostnames such as `googletagmanager.com` are stored only as patterns for matching the scripts your site already loads. They are never contacted.

== Upgrade Notice ==

= 1.4.2 =
Security and reliability release: logged-in pages are never cached, PHP stylesheets are never read from disk, and FluentCart private pages are protected. Also fixes the Stackless header after unused CSS removal.

= 1.4.1 =
The image a page marks as most important is no longer lazy-loaded. Adds switches for WordPress 7.2's random content links, admin editor prefetching and browser-side image processing.

= 1.4.0 =
Adds opt-in loading measurement and preload trials, staged optional scripts, repeat-visit compression for one script, and autoload, outbound HTTP and Action Scheduler diagnostics. WooCommerce order notes no longer purge the cache.

= 1.3.8 =
Adds Clear expired transients and Clear all transients to the admin bar, and fixes the Database tab's transient count.

= 1.3.7 =
Fixes oversized screenshots and broken layouts in Core Support, Core Forms and Stackless when Remove unused CSS is on. Recommended for every site running those plugins with unused CSS removal.

= 1.3.6 =
Sites on xCloud's Cloudflare Enterprise add-on are now purged at the edge visitors actually reach, not only at the origin. Recommended for every site on xCloud Cloudflare Enterprise.

= 1.3.5 =
Fixes "Updating failed" when saving posts on OpenLiteSpeed servers with LiteSpeed caching on. Recommended for every site using LiteSpeed caching.

= 1.3.4 =
Fixes a fatal error on pages that show the Query Monitor panel. Recommended for every site that runs Query Monitor.

= 1.3.3 =
Unused CSS now works on pages with TranslatePress, Fluent Forms, and other plugins that create new element IDs on every page load. Recommended for every site using unused CSS.

= 1.3.0 =
Multisite support, compressed copies of every stored page, LiteSpeed server-cache integration, and optional Apache and Nginx rules. Fixes an update path that could leave store cart cookies out of the compiled cache rules until settings were saved. Recommended for every site, especially stores.

= 1.2.1 =
In optimize-only mode, pages marked "Don't cache this page" are now sent no-store, so your host's cache can't keep them. Recommended for sites using optimize-only mode.

= 1.2.0 =
New Setup tab, optimize-only mode for hosts that already cache pages, per-page cache and CSS options, and cleaner Cloudflare deactivation. Existing settings keep working; run Setup once to verify your cache.

= 1.1.1 =
Safe mode now stops the drop-in too, cached pages keep their security headers, and signed-out purges reach Cloudflare and xCloud. Purge the cache once after updating so every cached page picks up its headers.

= 1.1.0 =
Resumable warming, dependency-aware purging, settings history, a health report, queue controls, and safer, faster unused CSS. The first wp-admin visit (or WP-CLI command) after updating upgrades the plugin's tables in small batches.

= 1.0.12 =
Protects temporary configuration files during writes, prevents generated inline CSS from closing its style element, and corrects descriptions of removed features.

= 1.0.11 =
Addresses WordPress.org review feedback. Opt-in JavaScript minification is preserved without generated JavaScript files; defer and delay remain available. Generated CSS and frontend loaders now use WordPress asset APIs.

= 1.0.10 =
Adds unused CSS status, statistics, and regeneration controls, and repairs background generation. Existing CSS settings are preserved. Use Optimization to review results and regenerate CSS after updating.

= 1.0.8 =
Removes the automatic revision limit and multisite activation. Cloudflare edge caching now respects origin headers by default. Unused CSS remains opt-in. Review Optimization and Cloudflare settings after updating.

= 1.0.4 =
Upgrading from 1.0.0 or earlier requires replacing the cache drop-in first. Run the standalone repair script linked in the 1.0.4 changelog entry before updating.

== Changelog ==

= 1.4.2 =
* Fixed: with the Stackless theme and Stackless Theme Pro, unused CSS removal dropped the styles for the submenu buttons the menu script adds after load. Empty buttons appeared under the header menu and the desktop mega menus stopped opening.
* The Stackless theme's collapsed navigation, hidden header, side rail and search result styles are now kept.
* Stackless theme: the stylesheet "One stylesheet for each page's blocks" builds is left whole.
* Unblock: the CSS Unblock generates for each page is left whole, and its block scripts are not delayed.
* Security: pages rendered for a logged-in user are never stored, whatever the login cookie is called.
* Security: a stylesheet served by PHP is fetched over HTTP, never read from disk, so its source can't end up in the page.
* Fixed: FluentCart cart, checkout, account, order review and other private pages are read from the store settings, so renamed pages are no longer cached.
* Fixed: bypass paths match in any letter case or percent-encoding.
* Fixed: spam and held comments no longer purge the cache.
* Fixed: automatic xCloud purges are limited to one a minute; later ones are batched into a single follow-up purge.
* Fixed: cache warming no longer floods the queue with preloads that have not run yet.
* Fixed: tracking parameters such as fbclid no longer split a page into separate CSS builds.
* Fixed: stylesheets using @import are left whole so the imported CSS still loads.
* Fixed: YouTube previews respect data-src consent placeholders and leave iframes inside scripts alone.
* Fixed: the Redis object cache no longer fatals on a slow flush, and counters keep their expiry.
* Fixed: database cleanup deletes only auto-drafts older than seven days, and multisite subsites clear only their own transients.
* Uninstall removes all remaining plugin data when Remove all data is on.
* Fixed: the background queue keeps a postponed job's place, so cache warming and stale-page refreshes catch up.
* Fixed: cleanup of expired cached pages now covers the whole cache, not only the first 4,000 entries.
* Fixed: a stylesheet edited without a new version number gets fresh unused-CSS results.
* Security: installing the Redis object cache clears old entries first, so outdated sessions and settings are not served.
* Security: the Cloudflare Global API Key is removed once a scoped token has replaced it.
* Database updates after an automatic plugin update now run in the background without waiting for an admin visit.
* Security: requests on an unexpected port are no longer cached, so they cannot fill the cache with copies.
* Security: the token that starts an unused-CSS build is single-use and tied to one page.
* Fixed: WebP and AVIF copies are named after the full original file, so two images with the same name never show each other.
* Fixed: with Defer on, jQuery stays in place when the page's own inline code uses it.
* Loading measurements are harder to fake: daily tokens, an hourly limit per visitor network, and at least 5 networks behind a candidate.
* The Redis object cache hands out copies of objects, as WordPress itself does.

= 1.4.1 =
* Fixed: an image marked fetchpriority="high" by WordPress, the theme or the author was also given loading="lazy" when it was not among the first two images on the page, which delayed the main image (LCP). Such an image now loads right away.
* The first image in the page is no longer given high priority when another image already has it, or when it is an SVG such as a logo.
* Images that keep the default priority no longer get fetchpriority="auto"; the attribute is left out.
* New: Random content links can stay as WordPress sets them, cover blog posts only, or be turned off. WordPress 7.2 sends /random/ to a random item, including store products. Shown on WordPress 7.2 and later.
* New: Stop prefetching editor files from the Dashboard, the post lists and the login screen (WordPress 7.2).
* New: Browser image processing can skip animated thumbnails or send resizing back to the server, so every browser produces the same files (WordPress 7.1 and later).
* New: Save PNGs at 8 bits per channel.
* Tested with WordPress 7.2.

= Earlier versions =
Every earlier release is in the [changelog on GitHub](https://github.com/wpgaurav/gt-performance/blob/main/CHANGELOG.md).
