# Consent Kit

A cookie banner for any website. It asks visitors before any tracking starts, holds trackers back until they accept, sets Google Consent Mode v2, and keeps a log of every choice as proof. It works the same way on WordPress, on Next.js or React apps, and on any other site that can add a script to its pages.

## What it does on every site

- **Asks first.** The banner offers Accept and Reject side by side, with the same size and style, on the first screen.
- **Holds trackers back.** Analytics, pixels and other optional scripts don't load, and set no cookies, until the visitor accepts.
- **Sets Google Consent Mode v2.** Every signal starts as denied, before any Google tag runs. Accept grants only the signals you choose (analytics by default).
- **Lets visitors change their mind.** A link to `#cookie-settings` anywhere on the page reopens the banner. Reject also deletes the tracking cookies.
- **Remembers the choice** for 180 days by default, and asks everyone again when you raise the policy `version`, for example after adding a tracker.
- **Logs every choice** with a random ID, the choice, the policy version, the page and the time, without any IP address.
- **Respects Global Privacy Control.** A browser that sends GPC is treated as Reject until the visitor chooses otherwise.
- **Fits the site.** Wording per language, the site's own colours, and the page's own font.
- **Sits where it suits the page.** A bar at the bottom or top, a card in the middle or a small box in a corner, with an optional overlay that asks for a choice before the page can be used.

[docs/REGULATIONS.md](docs/REGULATIONS.md) lists the EU, Spanish, UK, Californian and Google rules this follows, with official links. AI agents (and people) putting the kit on a site follow [AGENTS.md](AGENTS.md), which gives the order of work and the points where a person decides.

## Choose your stack

| | WordPress | Next.js or React | Plain HTML or any other stack |
|---|---|---|---|
| **Install** | Upload the plugin zip once | `npm install` the release | Two `<script>` tags |
| **Settings live in** | The site's database, changed in Settings > Consent Kit or with `configure.py` | A settings file in your code | The page |
| **Trackers wait by** | Found and held back automatically, or listed in `wp.block` | Wrapping them in `<ConsentGate>` | Marking them `type="text/plain"` |
| **Consent log** | Built in (Settings > Consent Kit > Consent log) | Sent to a log endpoint | Sent to a log endpoint |
| **Updates** | Shown in wp-admin, installed with one click | Change the version in `package.json` | Change the version in the script URL |

## WordPress

### Install
1. Download `consent-kit-<version>.zip` from the [latest release](https://github.com/lum-earth/consent-kit/releases/latest) and upload it in Plugins > Add New > Upload. Activate it. It shows nothing until it has settings.
2. Open **Settings > Consent Kit**. It checks the homepage and fills everything in: trackers found wait until Accept, Reject deletes their cookies, the cookie table lists them, and the cookie or privacy policy page is picked. Adjust the wording and colours, and save. The banner goes live with the first save.
3. Add `[consent_kit_settings_link]` (or any link to `#cookie-settings`) to the footer, and `[consent_kit_cookies]` to the cookie policy.
4. Check the live site with `python audit.py https://<site>/`.

[AGENTS.md](AGENTS.md) has the whole job, including moving policies off a banner service and removing an old banner.

### The settings screen
Settings > Consent Kit has three tabs.

- **Settings.** The banner's wording, policy page, main colours, position and overlay, and the trackers. With "Handle trackers automatically" on (the default for new sites), every recognised tracker found on the homepage is held back until Accept each time you save or run the checks, Accept allows analytics (and the advertising signals if Google Ads is on the site), Reject deletes their cookies, and the cookie table gets a row for each. Trackers are only ever added, never removed, because the check sees the homepage only. Everything else (trackers one by one, the cookie table, languages, more colours, the consent log, the cookie name) is under Advanced. Next to Save, "What visitors who don't accept may miss" names the pop-ups, forms, chat and measurement that may be affected, as a starting point for your own check. It also names plugins whose own scripts are held back through `wp.block`, which the homepage check leaves out. Checks at the top warn about trackers that run before a choice, other banners, ads, policies hosted elsewhere, a missing policy page or cookie table, and a missing "Cookie settings" link.
- **Consent log.** The last 30 days with the acceptance rate, a lookup by consent ID, and CSV export.
- **Banner versions.** What the banner said for each policy version, so a consent ID in the log can be matched to the wording that visitor saw.

The old Tools > Consent log address opens the log tab.

### Change settings by script
Settings can also be kept in `sites/<name>.json` and pushed through an admin-only REST route, so changes are reviewed in a pull request. `python theme.py https://<site>/ --site <name>` fills in the colours from the live site. wp-admin and `configure.py` change the same settings, so pull before editing a file and diff before pushing: a push replaces everything on the site with the file.

```bash
python configure.py <name> --diff                        # live settings vs sites/<name>.json
python configure.py <name> --set theme.button=#7a3b10    # edit the file, then push
python configure.py <name> --push                        # make the live site match the file
python configure.py <name> --auto-theme                  # colours from the live site, then push
python configure.py <name> --pull                        # copy the live settings into the file
```

`configure.py` reads `WP_<SLUG>_URL`, `WP_<SLUG>_USER` and `WP_<SLUG>_APP_PASSWORD` (an application password for an administrator) from the environment, or from a dotenv file named in `CONSENT_KIT_ENV_FILE`. After each change the plugin clears the page cache (Kinsta, WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed).

### What the plugin adds on WordPress
- **Trackers held back without code changes.** Any script that loads from or mentions a host in `wp.block` is held until Accept, and its preload hints are removed. JSON-LD and other data scripts are left alone. Adding `googletagmanager.com` gives Consent Mode's basic mode, where Google receives nothing before Accept.
- **Consent log and proof.** The Consent log and Banner versions tabs (see above). Rows are deleted after `wp.logRetentionDays` (3 years by default).
- **Shortcodes.** `[consent_kit_cookies]` prints the cookie table: the banner's own cookie, always set, plus each row in `wp.cookies`, set only after Accept, in the page's language (English or Spanish). `[consent_kit_settings_link]` prints a "Cookie settings" link that reopens the banner.
- **Log endpoint for other sites.** Sites without WordPress can send their choices to this site's log once their host is listed in `wp.allowedOrigins`.
- **Legal pages.** Pages listed in `wp.legalPages` get `noindex, follow` and are left out of the Yoast sitemap.
- **Safe by default.** With no settings the plugin prints nothing and asks an admin to set it up. While one of our older per-site banner plugins is active it stays silent, and while any other banner plugin is active it says so in wp-admin, so visitors never see two banners.
- **Reviewed updates.** The plugin reads `update.json` from this repository and shows a new release as an update in wp-admin within about 12 hours. An admin installs it with Update, so nothing reaches a live site without a person checking it. It never installs itself, even with auto-updates switched on for all plugins, and it only accepts a zip attached to one of this repository's GitHub releases. No wordpress.org plugin can overwrite it.

## Next.js and React

### Install
```bash
npm install https://codeload.github.com/lum-earth/consent-kit/tar.gz/refs/tags/v1.2.3
```
Use the release tarball URL. npm saves a `github:` address as `git+ssh` in the lockfile, which fails in CI and Docker builds that have no SSH key.

### 1. Add your settings
```ts
// lib/consentKit.ts
import type { ConsentKitConfig } from "@borjablm/consent-kit";

export const consentKitConfig: ConsentKitConfig = {
  site: "example.com",
  cookie: "ex_consent",
  version: 1,
  texts: {
    en: {
      message: "We use Google Analytics cookies to see how the site is used. They are only set if you accept.",
      accept: "Accept",
      reject: "Reject",
      link: "Privacy policy",
      label: "Cookie consent",
    },
  },
  links: { en: "/privacy-policy" },
  logEndpoint: "https://your-wordpress-site.example/wp-json/consent-kit/v1/log",
};
```
`python theme.py https://example.com/` prints a `theme` block with the site's colours. See [Settings](#settings) for every key.

### 2. Put the script first in `<head>`
In the root layout (App Router) or `_document` (Pages Router):
```tsx
import { ConsentKitScript } from "@borjablm/consent-kit/script";
import { consentKitConfig } from "@/lib/consentKit";

<html lang="en">
  <head>
    <ConsentKitScript config={consentKitConfig} />
  </head>
```

### 3. Make trackers wait
```tsx
"use client";
import { ConsentGate } from "@borjablm/consent-kit/react";
import { GoogleAnalytics } from "@next/third-parties/google";

<ConsentGate>
  <GoogleAnalytics gaId="G-XXXX" />
</ConsentGate>
```
Anything inside `<ConsentGate>` renders only after Accept, including when the visitor accepts later on the same page. `window.gtag` exists from the start, so existing `gtag("event", ...)` calls stay safe. `useConsent()` returns the current choice for your own logic.

### 4. Add the footer link
A link to `#cookie-settings` reopens the banner, or call `openConsentSettings()` from a button.

## Plain HTML and other stacks

### Install
Put both tags first in `<head>`, before any tracker, with the version pinned:
```html
<script>window.ConsentKitConfig = { /* settings, see below */ };</script>
<script src="https://cdn.jsdelivr.net/gh/lum-earth/consent-kit@v1.2.3/consent-kit.js"></script>
```
If the site uses Cloudflare Rocket Loader, add `data-cfasync="false"` to both tags, before `src`. Otherwise Rocket Loader delays them, and the Google tag can load before the Consent Mode default is set. The WordPress plugin and `<ConsentKitScript>` already do this.

### Make trackers wait
Change each optional script's type, and the kit runs it after Accept:
```html
<script type="text/plain" data-consent="granted" src="https://example-tracker.com/tag.js"></script>
```

### Footer link and page API
A link to `#cookie-settings` reopens the banner. Page code can use `ConsentKit.get()` (`"granted"`, `"denied"` or `null`), `ConsentKit.on(fn)`, `ConsentKit.open()`, or the `consentkit:change` event.

## Settings

The same settings work on every stack. [schema/config.schema.json](schema/config.schema.json) is the full definition, and the TypeScript type is `ConsentKitConfig`.

| Key | Stack | Meaning |
|---|---|---|
| `site` | All | Host name, recorded in the log. On WordPress it is also the provider of the banner's own cookie in `[consent_kit_cookies]`, so a WordPress site that feeds a site on another host (a headless front end) sets it to that host. |
| `cookie` | All | Cookie that stores the choice. Changing it loses everyone's choice. |
| `version` | All | Policy version. Raise it to ask everyone again. |
| `maxAgeDays` | All | How long a choice lasts, 1 to 395 days (default 180). |
| `grant` | All | Consent Mode signals granted on Accept: `analytics_storage` (default), `ad_storage`, `ad_user_data`, `ad_personalization`. |
| `clearCookies` | All | Cookie names or prefixes deleted on Reject (default `_ga`). |
| `texts.<lang>`, `defaultLang` | All | Wording per language (`message`, `accept`, `reject`, `link`, `label`). The language comes from `<html lang>`, or Polylang on WordPress. |
| `theme` | All | Colours and rounding (`bg`, `fg`, `border`, `link`, `button`, `buttonText`, `buttonBg`, `buttonHoverBg`, `buttonHoverFg`, `radius`, `buttonRadius`, `shadow`, `maxWidth`). |
| `position` | All | Where the banner sits (see [Position and overlay](#position-and-overlay)): `bottom` (default), `top`, `center`, `bottom-left` or `bottom-right`. |
| `overlay` | All | Dim the page and keep it out of use until the visitor chooses (default off). |
| `zIndex`, `hideWhileOpen` | All | Stacking order (not used with `overlay`, which goes above everything), and CSS selectors hidden while the banner is open (for example a chat bubble). |
| `respectGpc` | All | Treat Global Privacy Control as Reject (default on). |
| `logPath` | All | Send the page path with each choice to the log (default on). Turn it off when paths can carry codes or user IDs, such as `/invite/<code>/`. |
| `links.<lang>` | Not WordPress | Link to the privacy policy per language. |
| `logEndpoint` | Not WordPress | Where each choice is sent. |
| `wp.policyPage` | WordPress | Policy page ID, slug or URL. |
| `wp.auto` | WordPress | Handle trackers automatically from the homepage check (see [The settings screen](#the-settings-screen)). |
| `wp.block` | WordPress | Hosts whose scripts wait for Accept. |
| `wp.cookies` | WordPress | Cookies set after Accept (`name`, `provider`, `purpose`, `duration`), shown by `[consent_kit_cookies]`. |
| `wp.legalPages` | WordPress | Page slugs that get noindex. |
| `wp.log`, `wp.logRetentionDays`, `wp.allowedOrigins` | WordPress | Consent log on or off, how long it is kept, and other hosts allowed to log here. |

### Position and overlay

| `position` | On a computer | On a phone (up to 600px wide) |
|---|---|---|
| `bottom` (default) | Bar at the bottom, up to 720px wide | The same, full width |
| `top` | The same bar at the top | The same, full width |
| `center` | Card in the middle, 440px wide, message above the buttons | The same, with side margins |
| `bottom-left`, `bottom-right` | Box in the corner, 360px wide, message above the buttons | Bar at the bottom, full width |

`theme.maxWidth` replaces the width, except for the corner boxes on a phone. Accept and Reject are side by side with the same style in every layout, and the banner never moves the page.

With `overlay` on, a dark layer covers the page. The page can't be clicked, scrolled or reached with the keyboard until the visitor presses Accept or Reject. Clicking the layer or pressing Escape does nothing. It works with any position and goes best with `center`. On the policy page the banner links to, the banner shows without the overlay, so visitors can read the policy before they choose. Reject opens the page just as Accept does. If an ad blocker hides the banner, the overlay goes away too, and nothing is recorded.

An unknown `position` counts as `bottom`, and `overlay` is on only when it is `true`.

## The consent log

Each choice is stored with a random consent ID (also kept in the visitor's cookie, so a record can be matched to a browser), Accept or Reject, the policy version, the language, the page and the time in UTC. No IP address is stored. With `logPath` off, the page is left out.

- **WordPress sites** keep their log in their own database (Settings > Consent Kit > Consent log).
- **Other sites** send each choice to `logEndpoint`. Point it at a Consent Kit WordPress site run by the same organisation, and list your host in that site's `wp.allowedOrigins`. The log must stay with the organisation responsible for the site's data.
- **Your own endpoint** works too. [docs/INTEGRATION.md](docs/INTEGRATION.md#log-endpoint) describes what it receives and must check.

## Tools for any site

```bash
python audit.py https://example.com/
```
Lists the cookies and third-party requests before a choice, after Reject and after Accept, and exits with 1 if anything optional is set before consent. Run it after each deploy that adds a script, tag or embed.

```bash
python theme.py https://example.com/ --preview shots/example.png
```
Reads the colours the live page shows, checks contrast, and draws the banner over the page in a headless browser for desktop and phone. Nothing on the site changes.

Both need Python 3 with Playwright (`pip install playwright` and `playwright install chromium`).

## Not covered

Sites that show Google AdSense or Ad Manager ads in the EEA or UK need a Google-certified CMP that supports the IAB TCF. Consent Kit is not one.

## Maintaining this repository

| Path | What it is |
|---|---|
| `consent-kit.js` | The banner. Every stack runs this file. |
| `adapters/` | The `@borjablm/consent-kit` package: `inlineScript()` and helpers, `<ConsentKitScript>`, `useConsent()` and `<ConsentGate>`, with TypeScript types. `core.mjs` is generated from `consent-kit.js`. |
| `wordpress/consent-kit.php`, `wordpress/admin.php` | The WordPress plugin: the banner, blocking and log, and the wp-admin screens with the homepage checks. |
| `schema/config.schema.json` | The settings, as a JSON Schema. |
| `sites/*.json` | Settings for each WordPress site we run. `_template.json` starts a new one. |
| `configure.py`, `theme.py`, `audit.py` | Settings push, colours from a live site, and the cookie audit. |
| `docs/` | `INTEGRATION.md` (the technical contract) and `REGULATIONS.md` (the rules). |
| `AGENTS.md`, `CLAUDE.md` | How an AI agent puts the kit on a site, and where it starts. |
| `build.py`, `release.py`, `test/` | Build, release and tests. |

**Tests.** `python test/lint.py` runs gitleaks, PHP 7.4+ compatibility, the WordPress-Extra coding standards and ESLint, with zero findings allowed. `python test/test_js.py` runs the banner in Chrome with every settings file. `python test/test_adapters.py` (after `npm install`) checks the React adapters with React 18. `python test/test_wp.py` runs the plugin in a throwaway WordPress, including an update. The lint and WordPress tests need Docker.

**Releases.** Raise the version in the plugin header, in `CONSENT_KIT_VERSION`, in `package.json` and on the first line of `consent-kit.js`. Then run `python build.py`, commit, and run `python release.py`. It runs every test and stops on any failure, pushes, tags that exact commit, and only then updates `update.json`, which WordPress sites read. Then install the update on each site from Plugins in wp-admin. To roll back, release the earlier code under a higher version number.

## Licence

GPL-2.0-or-later, see [LICENSE](LICENSE).
