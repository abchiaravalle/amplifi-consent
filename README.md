# amplifi.consent

First-party cookie consent for WordPress that hard-withholds tracking scripts until the visitor accepts. GPC, CCPA opt-out (Do Not Sell/Share, Limit Sensitive PI), Google Consent Mode v2, auto-blocking of unmanaged trackers, versioned legal documents and a server-side consent record.

This is the same code as the Consent feature in the [amplifi.plugins](https://github.com/abchiaravalle/amplifi.plugins) suite, packaged on its own for sites that only need consent.

## Install

Download `amplifi-consent.zip` from the [latest release](https://github.com/abchiaravalle/amplifi-consent/releases/latest), then Plugins → Add New → Upload Plugin, and activate. Later versions arrive through the normal WordPress Updates screen, and "Enable auto-updates" works.

## Moving a site off the suite

Install and activate this plugin, then turn Consent off in amplifi.plugins (or delete the suite). Both read the same stored settings, so scripts, cookies, legal documents and consent records carry over unchanged. Deleting the suite from wp-admin does not wipe them while this plugin is active.

## Updates

- The plugin header sets `Update URI`, so WordPress never checks WordPress.org for this slug.
- Each release attaches `amplifi-consent.zip` and `update.json`. Sites read `releases/latest/download/update.json` (not the rate-limited GitHub API) every 6 hours.
- Only packages from this repo's releases are accepted.
- Prereleases are never offered. Marking a bad release as a prerelease rolls sites back to the previous stable one.

## Releasing

1. Bump the version in three places: the `Version:` header and `ACCONSENT_VERSION` in `amplifi-consent.php`, and `Stable tag` in `readme.txt`. Add a changelog entry to `readme.txt`.
2. Commit and push to `main`.
3. `scripts/release.sh` (or `scripts/release.sh --pre` for a prerelease). It refuses to run on a dirty tree, a commit that is not on `origin/main`, mismatched versions, or an existing tag.

`scripts/build.sh` builds `dist/` without publishing.

## License

MIT
