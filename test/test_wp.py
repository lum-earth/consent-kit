"""WordPress test for the plugin, in a throwaway local WordPress (Docker). Never touches a live site.

    python test/test_wp.py           # build, start, test, then remove the containers and volume
    python test/test_wp.py --keep    # leave WordPress running at http://localhost:8089

Covers: install of the generic zip (silent until configured), settings pushed through the config
API with configure.py (the same script used on live sites), validation and permissions of that API,
the PHP output and output buffer, the REST consent log (validation, origin check, rate limit), purge,
the admin page, CSV export, noindex, the guard against old per-site plugins, and a manual update from
a release manifest that keeps the site's settings.
"""
import base64
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request
import zipfile
from pathlib import Path
from playwright.sync_api import sync_playwright

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from build import version as built_version  # noqa: E402

CURRENT = built_version()
NEXT = ".".join(CURRENT.split(".")[:-1] + [str(int(CURRENT.split(".")[-1]) + 1)])

ROOT = Path(__file__).resolve().parent.parent
WP = Path(__file__).parent / "wp"
BASE = "http://localhost:8089"
results = []


def check(name, cond, detail=""):
    results.append((name, bool(cond)))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  [{str(detail)[:400]}]"))


def sh(*args, check_rc=True):
    r = subprocess.run(["docker", "compose", *args], cwd=WP, capture_output=True, text=True, encoding="utf-8")
    if check_rc and r.returncode:
        raise SystemExit(f"docker compose {' '.join(args)} failed:\n{r.stdout}\n{r.stderr}")
    return r.stdout.strip()


def wp(*args, check_rc=True):
    return sh("run", "--rm", "-T", "cli", "wp", *args, check_rc=check_rc)


def get(path):
    with urllib.request.urlopen(BASE + path + ("&" if "?" in path else "?") + f"nc={time.time()}") as r:
        return r.read().decode("utf-8")


def request(path, body=None, method="POST", origin=None, auth=None, ctype="text/plain;charset=UTF-8"):
    h = {"Content-Type": ctype}
    if origin:
        h["Origin"] = origin
    if auth:
        h["Authorization"] = "Basic " + base64.b64encode(auth.encode()).decode()
    req = urllib.request.Request(BASE + path, data=body.encode() if body is not None else None, method=method, headers=h)
    try:
        with urllib.request.urlopen(req) as r:
            return r.status, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()


def configure(env, *args):
    r = subprocess.run([sys.executable, str(ROOT / "configure.py"), *args], capture_output=True, text=True, env=env, encoding="utf-8")
    return r.returncode, (r.stdout + r.stderr).strip()


def make_release(version, folder):
    """A copy of the plugin with its version raised, zipped, plus update.json, as release.py would publish."""
    php = (ROOT / "wordpress" / "consent-kit.php").read_text(encoding="utf-8").replace(CURRENT, version)
    js = (ROOT / "consent-kit.js").read_text(encoding="utf-8").replace(f"Consent Kit {CURRENT}.", f"Consent Kit {version}.")
    with zipfile.ZipFile(folder / f"consent-kit-{version}.zip", "w") as z:
        z.writestr("consent-kit/consent-kit.php", php)
        z.writestr("consent-kit/consent-kit.js", js)
        z.writestr("consent-kit/admin.php", (ROOT / "wordpress" / "admin.php").read_text(encoding="utf-8"))
    (folder / "update.json").write_text(json.dumps({"version": version, "package": f"http://releases/consent-kit-{version}.zip"}))


def setup():
    subprocess.run([sys.executable, str(ROOT / "build.py")], check=True)
    shutil.rmtree(WP / "releases", ignore_errors=True)
    (WP / "releases").mkdir()
    sh("up", "-d", "db", "wordpress", "releases")
    for _ in range(60):
        try:
            urllib.request.urlopen(BASE + "/wp-admin/install.php", timeout=3)
            break
        except Exception:
            time.sleep(2)
    if subprocess.run(["docker", "compose", "run", "--rm", "-T", "cli", "wp", "core", "is-installed"], cwd=WP, capture_output=True).returncode:
        # Local throwaway admin with a random password that is never used.
        wp("core", "install", f"--url={BASE}", "--title=Consent Kit test", "--admin_user=ckadmin", f"--admin_password=ck-{time.time_ns()}", "--admin_email=admin@example.test", "--skip-email")
        wp("rewrite", "structure", "/%postname%/", "--hard")
        for slug, title in [("aviso-legal", "Aviso legal"), ("politica-de-privacidad", "Política de privacidad"), ("politica-de-cookies", "Política de cookies")]:
            wp("post", "create", "--post_type=page", "--post_status=publish", f"--post_title={title}", f"--post_name={slug}")
        wp("user", "create", "ckeditor", "editor@example.test", "--role=editor", f"--user_pass=ck-{time.time_ns()}")
    # The local throwaway admin gets a fresh random password each run, used only to sign in to this local site.
    wp("user", "update", "ckadmin", f"--user_pass={ADMIN_PASS}", "--skip-email")
    wp("plugin", "deactivate", "azvai-consent", check_rc=False)
    wp("plugin", "install", f"/dist/consent-kit-{CURRENT}.zip", "--force", "--activate")


ADMIN_PASS = f"ck-{time.time_ns()}"


def wp_admin(code):
    """Run PHP as an admin inside wp-admin, so admin.php is loaded."""
    return wp("eval", "wp_set_current_user(1); " + code, "--context=admin")


def admin_login(pg):
    pg.goto(BASE + "/wp-login.php")
    pg.fill("#user_login", "ckadmin")
    pg.fill("#user_pass", ADMIN_PASS)
    pg.click("#wp-submit")
    pg.wait_for_url("**/wp-admin/**")


def php_errors(text):
    return re.findall(r"(?:Warning|Notice|Deprecated|Fatal error|Parse error)</b>:.{0,200}", text)


def fake_plugin(folder, name):
    wp("eval", f"$d = WP_PLUGIN_DIR . '/{folder}'; wp_mkdir_p($d); file_put_contents($d . '/{folder}.php', \"<?php\\n/**\\n * Plugin Name: {name}\\n */\\n\");")


def recaptcha_tests():
    """reCAPTCHA shares hosts with harmless scripts, so it is found by path and warned about unless held back."""
    def warned(html, block="array()"):
        out = wp_admin("foreach (consent_kit_checks(array('wp' => array('policyPage' => 'x', 'block' => " + block + ")), consent_kit_scan_html('" + html + "', 'localhost')) as $i) { echo $i['level'] . ': ' . $i['text'] . PHP_EOL; }")
        return "warning: Google reCAPTCHA loads" in out, out
    v3 = '<script src="https://www.google.com/recaptcha/api.js?render=abc"></script>'
    for name, html in (("v3 script", v3), ("recaptcha.net", '<script src="https://www.recaptcha.net/recaptcha/api.js"></script>'), ("escaped address in JSON", '<script>var s = {"u":"https:\\/\\/www.google.com\\/recaptcha\\/api.js"};</script>')):
        hit, out = warned(html)
        check(f"checks: reCAPTCHA warned about ({name})", hit, out)
    hit, out = warned(v3, "array('google.com/recaptcha')")
    check("checks: no reCAPTCHA warning once it is held back", not hit, out)
    hit, out = warned('<script src="https://challenges.cloudflare.com/turnstile/v0/api.js"></script><script src="https://www.google.com/jsapi"></script><script src="https://www.gstatic.com/charts/loader.js"></script>')
    check("checks: Turnstile and other Google scripts give no reCAPTCHA warning", not hit, out)


def impact(block, hosts=()):
    """What consent_kit_impact() says for these wp.block entries and homepage hosts."""
    return json.loads(wp_admin(f"echo wp_json_encode(consent_kit_impact(array('wp' => array('block' => json_decode('{json.dumps(list(block))}', true))), array('hosts' => json_decode('{json.dumps(list(hosts))}', true))));"))


def impact_tests():
    """What visitors who don't accept go without, per tracker and per plugin."""
    lib = json.loads(wp_admin("echo wp_json_encode(consent_kit_tracker_library());"))
    check("impact: every tracker says what may be affected", all(t.get("impact") for t in lib.values()), [k for k, t in lib.items() if not t.get("impact")])
    r = impact(["js.hsforms.net", "wct-3.com"], ["js.hsforms.net", "wct-3.com", "www.googletagmanager.com"])
    check("impact: held HubSpot names its forms", "Forms" in r["hidden"].get("HubSpot", ""), r)
    check("impact: held and Consent Mode trackers are listed as not measured", {"HubSpot", "WeCanTrack", "Google Analytics or Google Tag Manager"} == set(r["unmeasured"]), r)
    check("impact: a tracker that is not held back is not listed", not any(impact([], ["wct-3.com", "code.tidio.co"]).values()))

    # EU-hosted HubSpot accounts embed their scripts from js-eu1 hosts.
    eu = ["js-eu1.hs-analytics.net", "js-eu1.hs-scripts.com", "js-eu1.hsforms.net"]
    embeds = "".join(f'<script src="//{h}/1.js"></script>' for h in eu)
    cfg = json.loads(wp_admin("echo wp_json_encode(consent_kit_auto_apply(array('wp' => array(), 'grant' => array()), consent_kit_scan_html('" + embeds + "', 'localhost')));"))
    check("automatic: EU HubSpot scripts are held back", cfg["wp"]["block"] == eu, cfg["wp"]["block"])
    r = impact(["js-eu1.hsforms.net"])
    check("impact: held EU HubSpot names its forms", "Forms" in r["hidden"].get("HubSpot", "") and not r["unknown"], r)
    r = impact(["code.tidio.co", "client.crisp.chat", "widget.intercom.io", "a.omappapi.com", "cdn.example.com"])
    check("impact: chat widgets and OptinMonster found by host, unknown hosts kept apart", set(r["hidden"]) == {"Tidio", "Crisp", "Intercom", "OptinMonster"} and list(r["unknown"]) == ["cdn.example.com"], r)

    check("impact: a plugin that is not active is not named", not impact(["wp-content/plugins/convertpro"])["hidden"])
    fake_plugin("convertpro", "Convert Pro")
    fake_plugin("acme-widget", "Acme Widget")
    fake_plugin("cp-consent-fallback", "Convert Pro Consent Fallback")
    wp("plugin", "activate", "convertpro", "acme-widget")
    for entry in ("convertpro", "plugins/convertpro/assets/js/x.js", "cp-popup.min.js"):
        r = impact([entry])
        check(f"impact: self-hosted plugin named from the entry {entry}", r["hidden"] == {"Convert Pro": "Pop-ups"} and not r["unknown"], r)
    r = impact(["wp-content/plugins/acme-widget"])
    check("impact: another held plugin is named from its header", list(r["unknown"]) == ["Acme Widget"] and not r["hidden"], r)
    check("impact: the status line names what may not show", "Convert Pro may not show" in wp_admin("echo consent_kit_status_line(array('version' => 1), consent_kit_impact(array('wp' => array('block' => array('convertpro'))), array()))[1];"))
    wp("plugin", "activate", "cp-consent-fallback")
    check("impact: Convert Pro is marked as covered while the fallback plugin is active", "covered by" in impact(["cp-popup.min.js"])["hidden"]["Convert Pro"])
    wp("plugin", "uninstall", "convertpro", "acme-widget", "cp-consent-fallback", "--deactivate")


def settings_screen_first_run():
    """A new site set up entirely in Settings > Consent Kit, as someone without the repo would."""
    wp("option", "delete", "consent_kit_config", check_rc=False)
    wp("option", "delete", "consent_kit_banner_history", check_rc=False)
    wp("transient", "delete", "--all")
    with sync_playwright() as p:
        b = p.chromium.launch()
        pg = b.new_page(viewport={"width": 1280, "height": 900})
        admin_login(pg)
        pg.goto(BASE + "/wp-admin/plugins.php")
        check("plugins screen: Settings link next to Consent Kit", pg.locator('tr[data-slug="consent-kit"] a', has_text="Settings").count() == 1)
        check("plugins screen: notice says to set it up", "no settings for this site yet" in pg.content())
        pg.goto(BASE + "/wp-admin/options-general.php?page=consent-kit")
        body = pg.content()
        check("settings screen: three tabs", all(pg.locator(".nav-tab", has_text=t).count() == 1 for t in ("Settings", "Consent log", "Banner versions")))
        check("settings screen: says it is not set up yet", "Not set up yet" in body)
        check("settings screen: homepage checked from the server", "could not be loaded" not in body and "No &quot;Cookie settings&quot; link found" not in body and pg.locator('input[name="ck[block][]"][value="wct-3.com"]').count() == 1, re.findall(r"<p>[^<]{0,160}</p>", body)[:6])
        check("settings screen: trackers found are ticked by default on a new site", pg.is_checked('input[name="ck[block][]"][value="wct-3.com"]') and not pg.is_checked('input[name="ck[block][]"][value="www.googletagmanager.com"]'))
        check("settings screen: automatic is on and the summary names the tracker", pg.is_checked('input[name="ck[auto]"]') and "WeCanTrack" in pg.inner_text("#ck-impact") and "Google Analytics" in pg.inner_text("#ck-impact"), pg.inner_text("#ck-impact"))
        check("settings screen: what visitors miss sits above the first Save button", pg.locator("#ck-impact").bounding_box()["y"] < pg.locator('button[value="save"]').first.bounding_box()["y"])
        check("settings screen: nothing visible held back, so no hidden list and no mention in the status", "They may not see" not in pg.inner_text("#ck-impact") and "may not show for visitors" not in body)
        check("settings screen: cookie policy page picked by itself", pg.locator("#ck-policy option:checked").inner_text() == "Política de cookies")
        check("settings screen: advanced settings folded away", not pg.locator("details.ck-adv").get_attribute("open") and not pg.is_visible('input[name="ck[maxAgeDays]"]'))
        check("settings screen: cookie name pre-filled from the host", pg.input_value('input[name="ck[cookie]"]') == "localhost_consent")
        check("settings screen: no PHP warnings", not php_errors(body), php_errors(body))
        pg.screenshot(path=str(ROOT / "test" / "shots" / "settings-first-run.png"), full_page=True)

        # A new admin only presses Save: everything else was filled in from the site.
        save = pg.locator('button[value="save"]').first
        save.click()
        pg.wait_for_load_state()
        body = pg.content()
        check("save: settings saved and banner live", "Settings saved." in body and "The banner is live (policy version 1)" in body, re.findall(r"<p>[^<]{0,200}</p>", body)[:4])
        check("save: no PHP warnings", not php_errors(body), php_errors(body))
        saved = json.loads(wp("option", "get", "consent_kit_config", "--format=json"))
        check("save: one click stores page, tracker, cookie row, Reject cleanup and legal pages",
              saved["cookie"] == "localhost_consent" and saved["wp"]["auto"] is True and saved["wp"]["block"] == ["wct-3.com"]
              and [c["name"] for c in saved["wp"]["cookies"]] == ["_wctrck", "_ga", "_ga_*"] and "_wctrck" in saved["clearCookies"]
              and isinstance(saved["wp"]["policyPage"], int) and "politica-de-cookies" in saved["wp"]["legalPages"], saved)

        pg.click("details.ck-adv > summary")
        pg.fill('input[name="ck[cookies][0][duration]"]', "1 year")
        pg.uncheck('input[name="ck[block][]"][value="wct-3.com"]')
        save.click()
        pg.wait_for_load_state()
        saved = json.loads(wp("option", "get", "consent_kit_config", "--format=json"))
        check("automatic: an edited cookie row is kept", saved["wp"]["cookies"][0]["name"] == "_wctrck" and saved["wp"]["cookies"][0]["duration"] == "1 year" and len(saved["wp"]["cookies"]) == 3, saved["wp"]["cookies"])
        check("automatic: a tracker found stays held back while automatic is on", saved["wp"]["block"] == ["wct-3.com"], saved["wp"]["block"])

        pg.uncheck('input[name="ck[auto]"]')
        if not pg.is_visible('input[name="ck[block][]"][value="wct-3.com"]'):
            pg.click("details.ck-adv > summary")
        pg.uncheck('input[name="ck[block][]"][value="wct-3.com"]')
        save.click()
        pg.wait_for_load_state()
        saved = json.loads(wp("option", "get", "consent_kit_config", "--format=json"))
        check("automatic off: the admin's choice is kept", saved["wp"]["auto"] is False and saved["wp"]["block"] == [], saved["wp"])
        pg.check('input[name="ck[auto]"]')
        save.click()
        pg.wait_for_load_state()

        pg.fill('textarea[name="ck[texts][en][message]"]', "We use analytics and affiliate cookies. They are only set if you accept.")
        pg.check('input[name="ck[askAgain]"]')
        save.click()
        pg.wait_for_load_state()
        check("ask everyone again: version raised to 2", json.loads(wp("option", "get", "consent_kit_config", "--format=json"))["version"] == 2 and "asked again (policy version 2)" in pg.content())

        pg.click("details.ck-adv > summary")
        pg.fill('input[name="ck[site]"]', "WWW.Example.org")
        save.click()
        pg.wait_for_load_state()
        check("site: set in wp-admin, stored lowercase", json.loads(wp("option", "get", "consent_kit_config", "--format=json"))["site"] == "www.example.org")
        pg.click("details.ck-adv > summary")
        pg.fill('input[name="ck[site]"]', "")
        save.click()
        pg.wait_for_load_state()
        check("site: left empty, falls back to this site's host", json.loads(wp("option", "get", "consent_kit_config", "--format=json"))["site"] == "localhost")

        # Position.
        stored = lambda: json.loads(wp("option", "get", "consent_kit_config", "--format=json"))
        cfg = stored()
        check("position: the form shows the default, and saving it stores nothing", pg.input_value("#ck-position") == "bottom" and "position" not in cfg, cfg)
        pg.select_option("#ck-position", "center")
        save.click()
        pg.wait_for_load_state()
        cfg = stored()
        check("position: saved in wp-admin and shown again", cfg.get("position") == "center" and pg.input_value("#ck-position") == "center", cfg)
        pg.screenshot(path=str(ROOT / "test" / "shots" / "settings-position.png"), full_page=True)
        visitor = b.new_page(viewport={"width": 1280, "height": 800})
        visitor.goto(BASE + "/")
        check("position: visitors get the card in the middle", visitor.is_visible("#consent-kit")
              and visitor.evaluate("(() => { const r = document.getElementById('consent-kit').getBoundingClientRect(); return Math.abs(r.top + r.bottom - innerHeight) <= 2 && r.width === 440; })()"))
        visitor.close()
        # A form changed by hand: a position that does not exist falls back to the default, and the rest is saved.
        pg.evaluate("document.querySelector('#ck-position option:checked').value = 'middle\"><script>'")
        save.click()
        pg.wait_for_load_state()
        cfg = stored()
        check("position: a bad value from the form falls back to the default", "Settings saved." in pg.content() and cfg.get("position") == "bottom", cfg)

        pg.click("details.ck-adv > summary")
        pg.fill('input[name="ck[maxAgeDays]"]', "999")
        save.click()
        pg.wait_for_load_state()
        check("save: bad value refused with the reason, form keeps the input", "Not saved." in pg.content() and "maxAgeDays must be 1 to 395" in pg.content() and pg.input_value('input[name="ck[maxAgeDays]"]') == "999")
        check("save: advanced opens by itself when a value there is refused", pg.is_visible('input[name="ck[maxAgeDays]"]'))

        pg.goto(BASE + "/wp-admin/options-general.php?page=consent-kit&tab=versions")
        check("versions tab: both wordings listed", pg.locator("table.widefat tbody tr").count() == 2)
        pg.goto(BASE + "/wp-admin/tools.php?page=consent-kit-log")
        check("old Tools > Consent log address opens the log tab", pg.url.endswith("page=consent-kit&tab=log") and "Look up a consent ID" in pg.content(), pg.url)

        html = get("/")
        check("front end: banner printed after saving in wp-admin", 'id="consent-kit-js"' in html and '"cookie":"localhost_consent"' in html)
        b.close()


def tests():
    for f in ("consent-kit.php", "admin.php"):
        out = sh("exec", "-T", "wordpress", "php", "-l", f"/var/www/html/wp-content/plugins/consent-kit/{f}")
        check(f"php -l {f}: no syntax errors", "No syntax errors" in out, out)

    # Fresh install: no settings yet, so no banner and an admin notice.
    wp("option", "delete", "consent_kit_config", check_rc=False)
    check("unconfigured: kit prints nothing", 'id="consent-kit-js"' not in get("/"))
    check("unconfigured: admin notice says to set it up", "no settings for this site yet" in wp_admin("do_action('admin_notices');"))

    # Homepage checks, fed HTML directly.
    (ROOT / "dist" / "scan-home.html").write_text(get("/"), encoding="utf-8")
    scan = json.loads(wp_admin("echo wp_json_encode(consent_kit_scan_html(file_get_contents('/dist/scan-home.html'), 'localhost'));"))
    check("checks: tracker hosts found, harmless ones ignored", "wct-3.com" in scan["hosts"] and "www.googletagmanager.com" in scan["hosts"] and not any("fonts." in h for h in scan["hosts"]), scan["hosts"])
    check("checks: footer #cookie-settings link found", scan["settings_link"] is True)
    other = '<script src="https://cdn.iubenda.com/cs/iubenda_cs.js"></script><script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js"></script><a href="https://hub.goadopt.io/document/abc">Privacy</a>'
    scan = json.loads(wp_admin("echo wp_json_encode(consent_kit_scan_html('" + other + "', 'localhost'));"))
    check("checks: other banner, ad network and hosted policy recognised", scan["banners"] == ["iubenda"] and scan["ads"] == ["Google AdSense"] and scan["hosted_policies"] == ["AdOpt"] and scan["settings_link"] is False, scan)
    msgs = wp_admin("foreach (consent_kit_checks(array('wp' => array('policyPage' => 'x')), consent_kit_scan_html('" + other + "', 'localhost')) as $i) { echo $i['level'] . ': ' . $i['text'] . PHP_EOL; }")
    check("checks: ads site told to keep a certified banner", "error: This site shows ads from Google AdSense" in msgs and "IAB TCF" in msgs, msgs)
    recaptcha_tests()

    impact_tests()
    settings_screen_first_run()
    wp("option", "delete", "consent_kit_config", check_rc=False)
    wp("option", "delete", "consent_kit_banner_history", check_rc=False)

    # Config API: permissions and validation.
    admin_pw = wp("user", "application-password", "create", "ckadmin", f"test-{time.time_ns()}", "--porcelain")
    editor_pw = wp("user", "application-password", "create", "ckeditor", f"test-{time.time_ns()}", "--porcelain")
    check("config API: anonymous GET refused", request("/wp-json/consent-kit/v1/config", method="GET")[0] == 401)
    check("config API: editor (not admin) refused", request("/wp-json/consent-kit/v1/config", method="GET", auth=f"ckeditor:{editor_pw}")[0] == 403)
    qc = json.loads((ROOT / "sites" / "quecafe.json").read_text(encoding="utf-8"))
    bad = json.loads(json.dumps(qc)); bad["theme"]["bg"] = "red;}body{display:none"; bad["colour"] = "x"
    code, body = request("/wp-json/consent-kit/v1/config", json.dumps(bad), method="PUT", auth=f"ckadmin:{admin_pw}", ctype="application/json")
    check("config API: CSS injection and unknown keys refused with reasons", code == 400 and "theme.bg must be a plain CSS colour" in body and 'unknown key \\"colour\\"' in body, body)

    # configure.py against the local site, with a scratch copy of the quecafe settings.
    tmp = Path(tempfile.mkdtemp())
    shutil.copy(ROOT / "sites" / "quecafe.json", tmp / "quecafe.json")
    env = {**os.environ, "CONSENT_KIT_SITES": str(tmp), "WP_QUECAFE_URL": BASE, "WP_QUECAFE_USER": "ckadmin", "WP_QUECAFE_APP_PASSWORD": admin_pw}
    rc, out = configure(env, "quecafe", "--push")
    check("configure.py --push: saved", rc == 0 and "saved on the live site" in out, out)
    rc, out = configure(env, "quecafe", "--diff")
    check("configure.py --diff: live equals the file", rc == 0 and "no differences" in out, out)
    rc, out = configure(env, "quecafe", "--set", "theme.button=#7a3b10", "--set", "texts.es.accept=Acepto")
    html = get("/")
    check("configure.py --set: change is live without re-uploading", rc == 0 and '"button":"#7a3b10"' in html and '"accept":"Acepto"' in html, out)
    configure(env, "quecafe", "--set", "texts.es.accept=Aceptar")
    hist = json.loads(wp("option", "get", "consent_kit_banner_history", "--format=json"))
    check("banner history: one entry per distinct wording, with version and text",
          len(hist) == 3 and [h["texts"]["es"]["accept"] for h in hist] == ["Aceptar", "Acepto", "Aceptar"] and all(h["version"] == 1 and h["saved_at"] for h in hist), hist)
    configure(env, "quecafe", "--push")
    check("banner history: an unchanged push adds nothing", len(json.loads(wp("option", "get", "consent_kit_banner_history", "--format=json"))) == 3)

    # Settings pushed by configure.py (policy page as a slug, theme keys the form does not show)
    # survive a save in wp-admin unchanged.
    before = wp("option", "get", "consent_kit_config", "--format=json")
    with sync_playwright() as p:
        b = p.chromium.launch()
        pg = b.new_page(viewport={"width": 1280, "height": 900})
        admin_login(pg)
        pg.goto(BASE + "/wp-admin/options-general.php?page=consent-kit")
        check("settings screen: policy page saved as a slug is selected", pg.locator("#ck-policy option:checked").inner_text() == "Política de cookies")
        pg.locator('button[value="save"]').first.click()
        pg.wait_for_load_state()
        b.close()
    after = wp("option", "get", "consent_kit_config", "--format=json")
    check("settings screen: saving unchanged settings changes nothing", json.loads(before) == json.loads(after), (before, after))
    rc, out = configure(env, "quecafe", "--diff")
    check("settings screen: configure.py still sees no differences", rc == 0 and "no differences" in out, out)

    # Position through configure.py and the config API.
    rc, out = configure(env, "quecafe", "--set", "position=bottom-right")
    check("configure.py: position is live", rc == 0 and '"position":"bottom-right"' in get("/"), out)
    rc, out = configure(env, "quecafe", "--diff")
    check("configure.py: no differences after setting it", rc == 0 and "no differences" in out, out)
    rc, out = configure(env, "quecafe", "--set", "position=middle")
    check("configure.py: a wrong position is refused before the push", rc != 0 and "position must be one of bottom, top" in out and '"position":"bottom-right"' in get("/"), out)
    for bad in ("middle", ["top"]):
        code, body = request("/wp-json/consent-kit/v1/config", json.dumps({**qc, "position": bad}), method="PUT", auth=f"ckadmin:{admin_pw}", ctype="application/json")
        cfg = json.loads(wp("option", "get", "consent_kit_config", "--format=json"))
        check(f"config API: position {bad} falls back to the default", code == 200 and cfg["position"] == "bottom", (code, body))
    shutil.copy(ROOT / "sites" / "quecafe.json", tmp / "quecafe.json")
    configure(env, "quecafe", "--push")
    cfg = json.loads(wp("option", "get", "consent_kit_config", "--format=json"))
    check("config API: position left out when not set, so older settings files still match", "position" not in cfg, list(cfg))
    shutil.rmtree(tmp, ignore_errors=True)

    html = get("/")
    head = html.split("</head>")[0]
    i_ck, i_gtag = head.find('id="consent-kit-js"'), head.find("googletagmanager.com/gtag/js")
    check("head: consent default printed before the Google tag", 0 <= i_ck < i_gtag, (i_ck, i_gtag))
    check("head: Cloudflare Rocket Loader is told to leave the banner script alone", '<script id="consent-kit-js" data-cfasync="false">' in head, re.findall(r"<script[^>]*consent-kit-js[^>]*>", head))
    cfg = json.loads(re.search(r"window\.ConsentKitConfig = (\{.*?\});\n", html).group(1))
    check("head: browser config has no wp block", "wp" not in cfg, list(cfg))
    check("head: policy link resolves to the cookie page", list(cfg["links"].values()) == [f"{BASE}/politica-de-cookies/"], cfg["links"])
    check("head: log endpoint is this site's REST route", cfg.get("logEndpoint") == f"{BASE}/wp-json/consent-kit/v1/log", cfg.get("logEndpoint"))
    check("buffer: WeCanTrack inline loader held back", re.search(r'<script type="text/plain" data-consent="granted">\s*\(function\(w, c, t, u\)', html))
    check("buffer: WeCanTrack preload and dns-prefetch removed", "wct-3.com/wct.js?type=session\" as=\"script\"" not in html and "//wct-3.com\">" not in html)
    check("buffer: unrelated preload kept", "block-library/style.min.css" in html)
    check("buffer: module script held back and keeps its type", '<script type="text/plain" data-consent="granted" data-type="module" src="https://wct-3.com/module.js">' in html, re.findall(r"<script[^>]*module[^>]*>", html))
    check("buffer: a script tag that names consent-kit is never held back", '<script data-runs-with="consent-kit">window.__runsWith = "wct-3.com";</script>' in html, re.findall(r"<script[^>]*runs-with[^>]*>", html))
    check("buffer: JSON-LD left alone", '<script type="application/ld+json">{"@context":"https://schema.org","@type":"WebSite","url":"https://wct-3.com/not-a-script"}</script>' in html)
    check("buffer: Google tag and other scripts untouched", '<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST" id="google_gtagjs-js"></script>' in html and "<script>window.__untouched = 1;</script>" in html)

    legal = get("/politica-de-cookies/")
    check("legal page: noindex, follow", re.search(r"<meta name='robots' content='[^']*noindex[^']*follow", legal), re.findall(r"<meta name='robots'[^>]*>", legal))
    check("normal page: indexable", "noindex" not in html)

    with sync_playwright() as p:
        b = p.chromium.launch()
        ctx = b.new_context(viewport={"width": 1280, "height": 800})
        ctx.route("https://wct-3.com/**", lambda r: r.fulfill(status=200, content_type="application/javascript", body="window.__wctLoaded = (window.__wctLoaded||0)+1;"))
        ctx.route("https://www.googletagmanager.com/**", lambda r: r.fulfill(status=200, content_type="application/javascript", body=""))
        pg = ctx.new_page()
        errors = []
        pg.on("pageerror", lambda e: errors.append(str(e)))
        pg.goto(BASE + "/?nc=b1"); pg.wait_for_timeout(1200)
        check("browser: banner shown in Spanish (default language)", pg.is_visible("#consent-kit") and pg.inner_text("#ck-accept") == "Aceptar")
        check("browser: WeCanTrack not loaded before a choice", not pg.evaluate("window.__wctLoaded || window._wct"))
        check("browser: ads bar hidden while the banner is open", not pg.is_visible("#qc-ads-bar"))
        with pg.expect_response("**/wp-json/consent-kit/v1/log") as resp:
            pg.click("#ck-accept")
        check("browser: log endpoint answered 201", resp.value.status == 201, resp.value.status)
        pg.wait_for_timeout(1200)
        check("browser: WeCanTrack loader and module ran after Accept", pg.evaluate("window._wct && window._wct.uid") == "TEST" and pg.evaluate("window.__wctLoaded") == 2, pg.evaluate("[window._wct, window.__wctLoaded]"))
        cid = re.fullmatch(r"granted\.([a-f0-9]{20})\.1", next(c["value"] for c in ctx.cookies() if c["name"] == "qc_consent")).group(1)
        check("browser: no JS errors", not errors, errors)
        b.close()

    rows = wp("db", "query", f"SELECT choice, policy_version, site, path FROM wp_consent_kit_log WHERE consent_id='{cid}'", "--skip-column-names")
    check("log: row stored with choice, version, site and path", rows.split() == ["granted", "1", "localhost", "/"], rows)
    good = json.dumps({"id": "a" * 20, "choice": "denied", "version": 1, "path": "/x/", "lang": "es"})
    log = "/wp-json/consent-kit/v1/log"
    check("log API: bad id rejected (400)", request(log, json.dumps({"id": "nothex", "choice": "granted", "version": 1}))[0] == 400)
    check("log API: bad choice rejected (400)", request(log, json.dumps({"id": "b" * 20, "choice": "maybe", "version": 1}))[0] == 400)
    check("log API: other site's origin rejected (403)", request(log, good, origin="https://evil.example")[0] == 403)
    check("log API: same-origin record accepted (201)", request(log, good, origin=BASE)[0] == 201)
    codes = [request(log, good, origin=BASE)[0] for _ in range(30)]
    check("log API: rate limit kicks in at 30 per hour per visitor", 429 in codes, codes)
    wp("transient", "delete", "--all")

    wp("db", "query", "INSERT INTO wp_consent_kit_log (created_at, consent_id, choice, policy_version, site) VALUES ('2020-01-01 00:00:00', 'cccccccccccccccccccc', 'granted', 1, 'old')")
    wp("cron", "event", "run", "consent_kit_purge")
    left = wp("db", "query", "SELECT COUNT(*) FROM wp_consent_kit_log WHERE consent_id='cccccccccccccccccccc'", "--skip-column-names")
    check("purge: rows past retention deleted", left == "0", left)
    check("purge: daily event scheduled", "consent_kit_purge" in wp("cron", "event", "list", "--fields=hook", "--format=csv"))
    page = wp_admin(f"$_GET['consent_id']='{cid}'; consent_kit_admin_page();")
    check("log tab: lookup finds the visitor's record", cid in page and "granted" in page and "Acceptance rate" in page, page[:300])
    page = wp_admin("consent_kit_versions_page();")
    check("versions tab: shows what the banner said per version", "What the banner said, by policy version" in page and "Acepto" in page)

    no_path = json.loads(wp("eval", "echo wp_json_encode(consent_kit_validate(array_merge(get_option('consent_kit_config'), array('logPath' => false))));"))
    check("logPath: kept when set", no_path.get("logPath") is False, no_path.get("logPath"))
    check("logPath: left out when not set, so settings files still match", "logPath" not in json.loads(wp("option", "get", "consent_kit_config", "--format=json")))

    # Cookie table and settings link for the policy page and footer.
    wp("eval", "$c = get_option('consent_kit_config'); $c['site'] = 'shop.example.org'; $c['wp']['cookies'] = array(array('name' => '_ga', 'provider' => 'Google', 'purpose' => 'Analytics <b>x</b>', 'duration' => '2 years')); update_option('consent_kit_config', consent_kit_validate($c));")
    table = wp("eval", "echo do_shortcode('[consent_kit_cookies]');")
    check("cookie table: banner cookie listed as always set, with its lifetime", "<code>qc_consent</code>" in table and "180 days" in table and "Always (needed" in table, table[:400])
    check("cookie table: banner cookie's provider is the configured site", "<code>qc_consent</code></td><td>shop.example.org</td>" in table, table[:400])
    check("cookie table: listed cookies shown as set only after Accept, tags stripped", "<code>_ga</code>" in table and "Only if you accept" in table and "<b>" not in table, table[-400:])
    link = wp("eval", "echo do_shortcode('[consent_kit_settings_link]');")
    check("settings link shortcode reopens the banner", link == '<a href="#cookie-settings" class="consent-kit-settings">Cookie settings</a>', link)
    code, body = request("/wp-json/consent-kit/v1/config", json.dumps({**qc, "wp": {**qc["wp"], "cookies": [{"name": "bad name!"}]}}), method="PUT", auth=f"ckadmin:{admin_pw}", ctype="application/json")
    check("config API: bad cookie row refused", code == 400 and "wp.cookies entries need a cookie name" in body, body)
    csv = wp("eval", "wp_set_current_user(1); $_REQUEST['_wpnonce']=wp_create_nonce('consent_kit_export'); do_action('admin_post_consent_kit_export');")
    check("admin: CSV export has header and the record", csv.startswith("created_at_utc,consent_id,choice") and cid in csv, csv[:200])

    wp("plugin", "activate", "azvai-consent")
    html2 = get("/")
    check("guard: old plugin active, kit stays silent", 'id="consent-kit-js"' not in html2 and html2.count("'consent', 'default'") == 1 and "azv-consent-default" in html2)
    check("guard: admin notice tells you to deactivate the old plugin", "deactivate Azvai Cookie Consent first" in wp("eval", "do_action('admin_notices');"))
    wp("plugin", "deactivate", "azvai-consent")
    check("guard: kit back once the old plugin is off", 'id="consent-kit-js"' in get("/"))

    # Updates: a manifest whose zip is not a release asset is ignored; a real release shows as an update,
    # is never auto-installed, and an admin's update keeps the settings.
    make_release(NEXT, WP / "releases")
    (WP / "releases" / "update.json").write_text(json.dumps({"version": "9.9.9", "package": "https://example.com/consent-kit-9.9.9.zip"}))
    wp("transient", "delete", "--all", "--network", check_rc=False)
    info = json.loads(wp("plugin", "list", "--name=consent-kit", "--fields=name,version,update,update_version", "--format=json"))[0]
    check("update: zip from outside the release URL is ignored", info["update"] == "none", info)
    make_release(NEXT, WP / "releases")
    wp("transient", "delete", "--all", "--network", check_rc=False)
    listed = wp("plugin", "list", "--name=consent-kit", "--fields=name,version,update,update_version", "--format=json")
    info = json.loads(listed)[0]
    check(f"update: WordPress sees {NEXT} from the manifest", info["update"] == "available" and info["update_version"] == NEXT, info)
    check("update: never auto-installed, even with auto-updates forced on", wp("eval", "var_export(apply_filters('auto_update_plugin', true, (object) array('plugin' => 'consent-kit/consent-kit.php')));") == "false")
    up = wp("plugin", "update", "consent-kit", check_rc=False)
    ver = wp("plugin", "get", "consent-kit", "--field=version")
    check(f"update: installed {NEXT}", ver == NEXT, up[-300:])
    html3 = get("/")
    check("update: site settings kept and banner still served", '"cookie":"qc_consent"' in html3 and f"Consent Kit {NEXT}." in html3)
    check("update: plugin still active", subprocess.run(["docker", "compose", "run", "--rm", "-T", "cli", "wp", "plugin", "is-active", "consent-kit"], cwd=WP, capture_output=True).returncode == 0)
    shutil.rmtree(WP / "releases", ignore_errors=True)


if __name__ == "__main__":
    keep = "--keep" in sys.argv
    try:
        setup()
        tests()
    finally:
        if not keep:
            sh("down", "-v", check_rc=False)
    print(f"\n{sum(ok for _, ok in results)}/{len(results)} passed")
    sys.exit(0 if results and all(ok for _, ok in results) else 1)
