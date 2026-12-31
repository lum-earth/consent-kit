# Putting Consent Kit on a site (instructions for AI agents)

This file is for an AI agent (Claude Code, Codex, Cursor and similar) asked to put Consent Kit on a website, or to check a site that already has it. A person can follow it too. [README.md](README.md) explains what the kit does. This file is the order of work, the points where a person must decide, and the mistakes we have already made.

The person who asked you is responsible for the site. Some steps below change a live website or its legal pages. Those steps are marked **Stop and ask**. Show the person what you will do and wait for a clear yes.

## Before you start

You need three things from the person.

1. The site's address.
2. How you may reach it. For WordPress, either they do the wp-admin steps while you guide them, or they give you an administrator application password in an environment variable (see [Settings by script](#settings-by-script)). Never ask for it in chat, and never write it in a file or a commit.
3. Who approves the wording of the cookie and privacy policies.

The audit needs Playwright, installed once with `pip install playwright` and `playwright install chromium`.

## The job, for one site

### 1. Check the site as it is

```bash
python audit.py https://example.com/ https://example.com/a-blog-post/ https://example.com/a-product/
```

Give it the homepage and one page of each other kind (post, product, contact form), because some scripts load only on some pages. It lists the cookies and third-party requests before any choice, after Reject and after Accept, and exits with 1 if anything optional is set before consent.

From the output and the page source, write down:

- **Ads.** AdSense, Google Ad Manager, Mediavine, Raptive (AdThrive), Ezoic, Monumetric, Freestar or Amazon Publisher Services. **Stop and ask.** A site that shows ads to visitors in the EEA, UK or Switzerland needs a Google-certified banner (IAB TCF). Consent Kit is not one. Tell the person, recommend they keep or install a certified one, and do not install Consent Kit on that site.
- **An existing banner** (Complianz, CookieYes, Cookiebot, iubenda, AdOpt, Termly, OneTrust, Usercentrics and others). It is removed in step 6, after the new banner is ready.
- **Policies hosted by a banner service.** Links to iubenda.com, goadopt.io, termly.io and similar. Those pages disappear when the service is cancelled.
- **Trackers** and the cookies each one sets, with how long they last. This becomes the cookie table.
- **The footer.** Whether there is already a "Cookie settings" link.

### 2. Policies on the site itself

The banner must link to a cookie policy (or a privacy policy that covers cookies) that is a page on the site. If the current one is hosted by a banner service, or missing, draft one from what step 1 found.

A cookie policy names each cookie, who sets it, what for and for how long; says optional cookies are only set after Accept; explains how to change the choice (the "Cookie settings" link); and says each choice is logged with a random ID, the choice, the policy version, the page and the time, without an IP address, and kept for three years unless set otherwise. Put the shortcode `[consent_kit_cookies]` where the table goes: the plugin fills it in from its settings and keeps it current.

Never invent the organisation's legal details (company name, address, contact email, data protection officer). Ask for them, or leave the existing text as it is.

**Stop and ask.** Show the person the full text. Publish or change the page only after they approve it. Copy over a hosted policy before the service is cancelled, never after.

### 3. Install the plugin (WordPress)

**Stop and ask** before installing anything on a live site.

Download `consent-kit-<version>.zip` from the [latest release](https://github.com/lum-earth/consent-kit/releases/latest). In wp-admin, go to Plugins > Add New > Upload Plugin, upload the zip and activate it. It shows nothing to visitors until its settings are saved.

Sites without WordPress follow [Next.js and React](README.md#nextjs-and-react) or [Plain HTML](README.md#plain-html-and-other-stacks) in the README instead, then continue with step 5.

### 4. Settings

Open **Settings > Consent Kit** in wp-admin. On a new site it has already checked the homepage and filled everything in.

- **Banner.** Change the message so it names the kinds of cookies the site uses (for example "We use Google Analytics to count visits and affiliate cookies to see which links are used. They are only set if you accept."). Pick the policy page. "Match my site" takes the colours from a block theme.
- **Position and overlay.** Look at the bottom of the site on a computer and on a phone, then pick the layout. **Stop and ask** before turning the overlay on, because it stops every new visitor until they choose.
  - `bottom` (the default) suits most sites. Keep it if nothing else is fixed at the bottom.
  - `top` or `center` when the site has its own sticky bar at the bottom, such as an affiliate or offer bar. They leave it free on every screen. Use `center` if the site also has a sticky header.
  - `bottom-left` or `bottom-right` to leave more of the page free on a computer, for example on the other side from a chat button. A corner box still covers part of a sticky bottom bar, and on a phone it becomes a bar that covers most of it.
  - The overlay ("Visitors must choose before using the page"), with `center`, when visitors ignore the banner, or when a sticky bar or pop-up would sit on it or under it. Nothing on the page can be used until they choose, so pop-ups and sticky bars stay behind it.
- **Trackers.** Leave "Handle trackers automatically" on. Every recognised tracker found on the homepage then waits until Accept, Reject deletes its cookies, and the cookie table lists it. "What visitors who don't accept may miss" shows the result. Trackers the check cannot see (from step 1, on other pages) go under Advanced > Other hosts.
- **Checks** at the top must show no warnings or errors when you are done, apart from the other banner, which goes in step 6.

Have the settings ready, then do step 6 straight after saving, so visitors never see two banners for long.

**List what will stop working.** Before the banner goes on, write down everything that will stop working for visitors who don't accept, and confirm it with the site owner.

- Start from "What visitors who don't accept may miss" on the settings screen. It is a pointer, not a full list, so check the site as a visitor who rejects. "They may not see" matters most (pop-ups, forms, chat), because it can cost sales or leads without anyone noticing.
- Add what the screen cannot know, such as scripts that load only on other pages, tags inside Google Tag Manager, and what a held script it doesn't recognise shows on the page.
- Ask the owner which of these earn money or bring in leads. For each one, agree either to lose it for these visitors or to show them a version that stores nothing in their browser. Don't let the original through.

**Stop and ask** before the first save, because that puts the banner live. Show the list with the question. Do the same before holding back anything new on a live site.

### 5. Footer link and cookie table

- Add `[consent_kit_settings_link]` to the footer (a Shortcode block in the footer template part, or a footer widget), or a link to `#cookie-settings`. Visitors need it to change their mind.
- Make sure the cookie policy page contains `[consent_kit_cookies]`.

### 6. Old banner off

Deactivate the old banner plugin, or remove its script from the theme or tag manager. The kit clears the common page caches when its settings change (Kinsta, WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed). Purge any other cache, including a CDN, by hand. Cancelling a paid banner service is the person's decision and their task.

### 7. Check again

```bash
python audit.py https://example.com/ https://example.com/a-blog-post/
```

It must exit with 0. Then, in wp-admin, press "Run checks again" and confirm there are no warnings. Open the site in a phone-sized window and confirm the banner shows Accept and Reject side by side, covers nothing that matters (a sticky bar, a pop-up, a chat button) and the footer link reopens it. With the overlay on, also check that Reject gives the page back and that the policy page can be read before choosing.

### 8. Report

Tell the person, in a few lines: what was on the site before, what changed, the audit result, and anything left for them (approving the policy, cancelling the old service, cookies the audit flagged but you could not place).

## Settings by script

Settings can also be kept in this repository as `sites/<name>.json` and pushed with `configure.py`, which is how sites with several people working on them stay reviewable. It reads `WP_<SLUG>_URL`, `WP_<SLUG>_USER` and `WP_<SLUG>_APP_PASSWORD` from the environment.

wp-admin and `configure.py` change the same settings. Always run `python configure.py <name> --pull` before editing a file for a site someone may have changed in wp-admin, and `--diff` before `--push`: a push replaces everything on the site with the file.

## Later changes

- **A new tracker** (a pixel, a chat widget, an embed). With automatic on, "Run checks again" adds it if it is on the homepage; otherwise add its host under Advanced. Update the policy, then tick "Ask everyone again" and save, so earlier visitors are asked about it.
- **Updates.** A new release shows in Plugins in wp-admin within about 12 hours. **Stop and ask** before pressing Update on a live site.

## Never

- Never mark a tracker as necessary, pre-tick consent, hide Reject or make it smaller than Accept to get more people to accept.
- Never install Consent Kit on a site that shows ads (see step 1).
- Never remove a working banner before the new one is saved and the policy is on the site.
- Never put passwords, application passwords or API keys in chat, files or commits.
- Never publish legal text a person has not approved.

## Pitfalls

- **Hosted policies.** On one of our sites the privacy and cookie policies lived on the old banner provider's servers, so cancelling it would have left the banner linking to nothing. Copy them first.
- **Lost footer link.** On another, a theme edit removed the "Cookie settings" link and nobody noticed. The settings screen now warns when the homepage has none, and step 7 checks it.
- **Scripts on some pages only.** The plugin's own check reads the homepage only. Audit one page of each kind.
- **Two banners.** A second banner plugin left active shows a second banner. The checks name any other banner they find.
- **A pop-up that quietly vanished.** On one site a pop-up plugin was held back until Accept, and its main offer stopped showing to everyone who didn't accept. The site serves that plugin itself, so the homepage check never listed it. Step 4 now lists these before the banner goes live.
- **Overwritten settings.** A `configure.py --push` from an old file undoes changes made in wp-admin. Pull first.
