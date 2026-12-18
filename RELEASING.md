# Releasing GT Performance

Every GitHub release is built from a pushed `v<version>` tag. The workflow does not invent tags or versions.

## Release gate

Before tagging, update every version surface:

- `composer.json`
- the plugin header and `GTPERF_VERSION` in `gt-performance.php`
- `Stable tag` and the changelog section in `readme.txt`
- the current release in `README.md`
- the default version in `bin/build-package.sh`
- `GTPERF_VERSION` in `tests/phpstan-bootstrap.php`
- a dated top section in `CHANGELOG.md`
- the `readme.txt` Changelog under 5,000 characters: add the new release at the top and drop the oldest entry above `= Earlier versions =`, which links to `CHANGELOG.md` (WordPress.org truncates longer sections; `ReadmeLimitsTest` enforces it)

Bump `UnusedCssOptimizer::ENGINE` only when the release can build different CSS for the same page: the pruner, the collector, or the markup a build places changed. The plugin version is no longer part of the CSS reuse key, so a release that leaves the engine alone keeps every page's build, and one that changes it without a bump keeps serving the old builds for up to a week or until Regenerate all.

Bumping `version` in `composer.json` changes its content hash, so refresh the lock file's hash (no package changes) or CI's strict validation fails every PHP job, as it did for 1.2.0's first push:

```bash
composer update --lock
```

Regenerate the translation template after the version bump, so its strings and `Project-Id-Version` match the release:

```bash
wp i18n make-pot . languages/gt-performance.pot --domain=gt-performance --skip-js \
  --exclude=vendor,tests,__work,__release-1.0.1,docs,build,dist,distribution-assets,bin \
  --headers='{"Report-Msgid-Bugs-To":"https://github.com/wpgaurav/gt-performance/issues"}'
```

Then run:

```bash
composer validate --strict --no-check-version
composer check
php bin/release-metadata.php
./bin/build-package.sh
```

Test the generated ZIP in WordPress Studio before the tag is created.

Manual plugin/theme file deployments do not fire WordPress's upgrader hooks.
After replacing files and compiling the theme assets, run
`wp gt-performance cache purge`, then warm a bounded set of public URLs. Verify
the current runtime markers at the origin and edge, including cache hits on
internal pages. A Cloudflare-only purge can refill the edge with stale origin HTML.

## Publish

After the release commit is on `main`, create and push an annotated tag:

```bash
VERSION=1.0.0-beta-4
git tag -a "v${VERSION}" -m "GT Performance ${VERSION}"
git push origin "v${VERSION}"
```

The Release workflow:

1. verifies that the tag, source versions, readme, and changelog agree;
2. runs coding standards, PHPStan, and PHPUnit on PHP 8.1;
3. builds the production ZIP and verifies its internal version;
4. creates and checks a SHA-256 checksum;
5. records GitHub artifact provenance for the ZIP;
6. publishes a prerelease automatically when the version contains a hyphen;
7. attaches the ZIP and checksum to the GitHub release.

Do not move a published release tag. Fix a broken release with a new version. If the workflow fails before publishing, correct the cause and rerun the failed workflow for the same immutable tag only when the tagged source itself is valid.

## Verify

```bash
VERSION=1.0.0-beta-4
gh release view "v${VERSION}"
gh release download "v${VERSION}" --pattern "gt-performance-*"
sha256sum --check "gt-performance-${VERSION}.zip.sha256"
if [[ "$(gh repo view --json visibility --jq .visibility)" == "PUBLIC" ]]; then
  gh attestation verify "gt-performance-${VERSION}.zip" --repo wpgaurav/gt-performance
fi
```

## One package

`./bin/build-package.sh` builds `dist/gt-performance-<v>.zip`, the WordPress.org
package. It is the only distribution channel. The self-hosted FluentCart package
(`src/Licensing` for license keys and its own update client, `src/SelfHosted` for
static minified-script files) was retired in 1.3.2, and the FluentCart product on
gauravtiwari.org now links to the directory.

The package is the one a reviewer reads, so the build proves rather than assumes
that it is clean. It fails if `src/Licensing` or `src/SelfHosted` comes back, if
any file in `src/` or the main file mentions licensing or the update client, if the
header carries `Update URI` or a `/product/` Plugin URI, or if an unexpected entry
appears at the top level. That last check exists because a scratch directory in the
repo root once shipped into a production install and served 531 KB of internal
notes over HTTP. `DistributionChannelTest` checks the same rules in CI.

Add-ons can still extend the admin through `gt_performance_admin_tabs`,
`gt_performance_admin_tab_labels`, `gt_performance_render_tab_<tab>` and
`gt_performance_admin_notices`.

## Deploy to WordPress.org

The slug `gt-performance` is approved in the WordPress.org plugin directory; the SVN repository is `https://plugins.svn.wordpress.org/gt-performance/`. 1.0.14 was the first directory release. Stable tags pushed to GitHub are deployed to SVN by the Release workflow's `wordpress-org` job (trunk, the version tag, and `assets/` from `distribution-assets/wordpress-org/`); prereleases are not. Every install receives updates from WordPress.org. The plugin header carries no `Update URI`, as Plugin Check requires. Installs of the retired self-hosted package keep `Update URI: false`, so they move to directory updates only when the WordPress.org package is installed over them.

The first commit needs the SVN credentials of the WordPress.org account that owns the plugin. Commit `assets/` (banners, icons, screenshots) with or before the first tag, so the listing appears complete.

`bin/build-package.sh` fails the build if the staged tree contains a file type
the directory does not permit, so the packaging step itself is the first gate.
It also strips the extensionless CLI wrappers Composer packages ship in their
own `bin/` directories (for example `matthiasmullie/minify/bin/minifyjs`),
which WordPress.org rejects.

Before every deploy:

1. run `wp plugin check gt-performance` (Plugin Check) against the built ZIP on a Studio site and resolve any errors;
2. verify the checksum, package root, plugin header, and stable tag of the release ZIP.

Deploy from the release ZIP tree into the WordPress.org SVN repository:

1. copy the extracted package tree over `trunk/` (the ZIP already excludes development files, tests, and build tooling, and includes `vendor/` with `composer.json`);
2. copy `trunk/` to `tags/<version>/`;
3. keep directory assets (banners, icons, screenshots, and `blueprints/blueprint.json`, which powers the directory's Live Preview in WordPress Playground) in the top-level `assets/` SVN directory from `distribution-assets/wordpress-org/`;
4. confirm `Stable tag` in `trunk/readme.txt` names the new tag, then commit;
5. verify the directory page renders the new version and changelog, and that a site running the previous version sees the update.
