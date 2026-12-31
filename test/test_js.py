"""Browser test for consent-kit.js with each real site config, without touching any site.

Serves a test page at https://<site>/__ck_test through Playwright routing (so cookies behave as on
the real origin), with the config the WordPress plugin would print, a held-back inline script and a
held-back external script, and captures what the banner sends to the log endpoint.

    python test/test_js.py            # all sites
    python test/test_js.py quecafe    # one site
    python test/test_js.py layouts    # only the banner positions and the overlay
"""
import json
import re
import sys
import time
from pathlib import Path
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parent.parent
JS = (ROOT / "consent-kit.js").read_text(encoding="utf-8")
SHOTS = Path(__file__).parent / "shots"
SHOTS.mkdir(exist_ok=True)
results = []


def check(name, cond, detail=""):
    results.append((name, bool(cond)))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  [{detail}]"))


def days_left(ctx, name):
    exp = next((c["expires"] for c in ctx.cookies() if c["name"] == name), 0)
    return round((exp - time.time()) / 86400, 2)


def page_html(cfg, lang, version=None):
    c = {k: v for k, v in cfg.items() if k != "wp"}
    c["lang"] = lang
    c["links"] = {lang: f"https://{cfg['site']}/policy-{lang}/"}
    c["logEndpoint"] = f"https://{cfg['site']}/wp-json/consent-kit/v1/log"
    if version:
        c["version"] = version
    held_inline = '<script type="text/plain" data-consent="granted">window.__heldInline = (window.__heldInline || 0) + 1; document.cookie = "_tracker_test=1; path=/";</script>'
    held_src = f'<script type="text/plain" data-consent="granted" src="https://{cfg["site"]}/__held.js" async></script>'
    ads = '<aside id="qc-ads-bar">ads</aside>'
    return (f"<!doctype html><html lang={lang}><head><meta charset=utf-8><meta name=viewport content='width=device-width,initial-scale=1'>"
            f"<script id=consent-kit-js>window.ConsentKitConfig={json.dumps(c)};\n{JS}</script>{held_inline}</head>"
            f"<body><h1>Test</h1><a href='#cookie-settings' id=reopen>Cookie settings</a>{ads}{held_src}</body></html>")


def run(site, browser):
    cfg = json.loads((ROOT / "sites" / f"{site}.json").read_text(encoding="utf-8"))
    host, name = cfg["site"], cfg["cookie"]
    clear = cfg.get("clearCookies", [])
    hides = bool(cfg.get("hideWhileOpen"))
    langs = list(cfg["texts"])
    url = f"https://{host}/__ck_test"

    for width in (1366, 375):
        tag = f"[{site} {width}]"
        lang = langs[0]
        t = cfg["texts"][lang]
        ctx = browser.new_context(viewport={"width": width, "height": 800})
        beacons = []
        state = {"html": page_html(cfg, lang)}
        ctx.route(url, lambda r: r.fulfill(status=200, content_type="text/html", body=state["html"]))
        ctx.route(f"https://{host}/__held.js", lambda r: r.fulfill(status=200, content_type="application/javascript", body="window.__heldSrc = (window.__heldSrc || 0) + 1;"))
        ctx.route(f"https://{host}/wp-json/consent-kit/v1/log", lambda r: (beacons.append(json.loads(r.request.post_data)), r.fulfill(status=201, body="{}")))
        pg = ctx.new_page()
        errors = []
        pg.on("pageerror", lambda e: errors.append(str(e)))
        cookies = lambda: {c["name"]: c["value"] for c in ctx.cookies()}
        default = lambda: pg.evaluate("Array.from(dataLayer.find(a => a[0]==='consent' && a[1]==='default'))[2]")

        pg.goto(url); pg.wait_for_timeout(600)
        check(f"{tag} first visit: banner shown", pg.is_visible("#consent-kit"))
        check(f"{tag} first visit: wording matches config", pg.inner_text("#consent-kit p").startswith(t["message"]) and pg.inner_text("#ck-accept") == t["accept"] and pg.inner_text("#ck-reject") == t["reject"])
        check(f"{tag} first visit: policy link", pg.get_attribute("#consent-kit a", "href") == f"https://{host}/policy-{lang}/" and pg.inner_text("#consent-kit a") == t["link"])
        d = default()
        check(f"{tag} first visit: every Consent Mode signal denied", all(d[s] == "denied" for s in ("ad_storage", "ad_user_data", "ad_personalization", "analytics_storage")), d)
        check(f"{tag} first visit: held scripts did not run, no tracker cookie", not pg.evaluate("window.__heldInline || window.__heldSrc") and "_tracker_test" not in cookies())
        if hides:
            check(f"{tag} first visit: ads bar hidden while banner open", not pg.is_visible("#qc-ads-bar"))
        box = pg.eval_on_selector("#consent-kit", "e => { const r = e.getBoundingClientRect(); return [r.left, r.right, document.documentElement.scrollWidth, innerWidth]; }")
        check(f"{tag} banner fits the screen", box[0] >= 0 and box[1] <= box[3] and box[2] <= box[3], box)
        pg.screenshot(path=str(SHOTS / f"{site}-{width}.png"))

        events = pg.evaluate("window.__ev = []; document.addEventListener('consentkit:change', e => __ev.push(e.detail.choice)); ConsentKit.on(c => __ev.push('cb:' + c)); 1")
        pg.click("#ck-accept"); pg.wait_for_timeout(600)
        val = cookies().get(name, "")
        m = re.fullmatch(r"granted\.([a-f0-9]{20})\.(\d+)", val)
        check(f"{tag} accept: banner closed", not pg.is_visible("#consent-kit"))
        check(f"{tag} accept: choice stored as granted.<id>.<version>", m and int(m.group(2)) == cfg["version"], val)
        check(f"{tag} accept: choice kept for maxAgeDays", abs(days_left(ctx, name) - cfg["maxAgeDays"]) < 0.01, days_left(ctx, name))
        upd = pg.evaluate("dataLayer.filter(a => a[0]==='consent' && a[1]==='update').map(a => a[2])")
        check(f"{tag} accept: Consent Mode update grants only the configured signals", upd and upd[-1] == {s: "granted" for s in cfg["grant"]}, upd)
        check(f"{tag} accept: held inline and external scripts ran once", pg.evaluate("window.__heldInline") == 1 and pg.evaluate("window.__heldSrc") == 1)
        check(f"{tag} accept: logged with the same id", beacons and beacons[-1]["id"] == (m.group(1) if m else None) and beacons[-1]["choice"] == "granted" and beacons[-1]["version"] == cfg["version"] and beacons[-1]["site"] == host and beacons[-1].get("path") == "/__ck_test", beacons)
        check(f"{tag} accept: event and callback fired", pg.evaluate("__ev") == ["cb:granted", "granted"], pg.evaluate("__ev"))
        if hides:
            check(f"{tag} accept: ads bar back", pg.is_visible("#qc-ads-bar"))

        pg.reload(); pg.wait_for_timeout(600)
        check(f"{tag} return visit: no banner, analytics granted by default, held scripts run", not pg.is_visible("#consent-kit") and default()["analytics_storage"] == "granted" and default()["ad_storage"] == "denied" and pg.evaluate("window.__heldInline") == 1 and pg.evaluate("ConsentKit.get()") == "granted")

        pg.click("#reopen"); pg.wait_for_timeout(200)
        check(f"{tag} #cookie-settings reopens banner", pg.is_visible("#consent-kit"))
        planted = [{"name": n, "value": "x", "domain": "." + host, "path": "/"} for n in [c + "_x" if c == "_ga" else c for c in clear]]
        planted += [{"name": "_ga", "value": "x", "domain": "." + host, "path": "/"}]
        ctx.add_cookies(planted)
        n_before = len(beacons)
        pg.click("#ck-reject"); pg.wait_for_timeout(600)
        left = [c for c in cookies() if any(c.startswith(p) for p in clear)]
        check(f"{tag} reject: tracking cookies cleared", not left, left)
        val2 = cookies().get(name, "")
        check(f"{tag} reject: stored as denied with the same id", m and val2 == f"denied.{m.group(1)}.{cfg['version']}", val2)
        check(f"{tag} reject: logged", len(beacons) == n_before + 1 and beacons[-1]["choice"] == "denied" and beacons[-1]["id"] == (m.group(1) if m else None))
        pg.reload(); pg.wait_for_timeout(600)
        check(f"{tag} after reject: no banner, held scripts inert, analytics denied", not pg.is_visible("#consent-kit") and not pg.evaluate("window.__heldInline || window.__heldSrc") and default()["analytics_storage"] == "denied")

        # Visitors who chose under the old per-site plugin (plain "granted") keep their choice.
        ctx.clear_cookies(); ctx.add_cookies([{"name": name, "value": "granted", "domain": host, "path": "/"}])
        pg.reload(); pg.wait_for_timeout(600)
        check(f"{tag} old-plugin cookie still counts", not pg.is_visible("#consent-kit") and default()["analytics_storage"] == "granted")

        # Bumping the policy version asks everyone again.
        state["html"] = page_html(cfg, lang, version=cfg["version"] + 1)
        pg.reload(); pg.wait_for_timeout(600)
        check(f"{tag} version bump: banner back, analytics denied until asked", pg.is_visible("#consent-kit") and default()["analytics_storage"] == "denied")

        if len(langs) > 1:
            other = langs[1]
            state["html"] = page_html(cfg, other)
            ctx.clear_cookies(); pg.reload(); pg.wait_for_timeout(600)
            check(f"{tag} {other} page shows {other} wording", pg.inner_text("#ck-accept") == cfg["texts"][other]["accept"] and pg.inner_text("#consent-kit p").startswith(cfg["texts"][other]["message"]))
            if width == 375:
                pg.screenshot(path=str(SHOTS / f"{site}-{other}-{width}.png"))

        check(f"{tag} no JS errors", not errors, errors)
        ctx.close()

        # Global Privacy Control: with no choice yet it counts as Reject (no banner, nothing stored or logged).
        # Run without maxAgeDays, to check the default lifetime as well, and with logPath off,
        # to check the path is then left out of the log.
        g = browser.new_context(viewport={"width": width, "height": 800})
        g.add_init_script("Object.defineProperty(navigator, 'globalPrivacyControl', {get: () => true});")
        state["html"] = page_html({**{k: v for k, v in cfg.items() if k != "maxAgeDays"}, "logPath": False}, lang)
        g.route(url, lambda r: r.fulfill(status=200, content_type="text/html", body=state["html"]))
        g.route(f"https://{host}/__held.js", lambda r: r.fulfill(status=200, content_type="application/javascript", body="window.__heldSrc = 1;"))
        logged = []
        g.route(f"https://{host}/wp-json/consent-kit/v1/log", lambda r: (logged.append(json.loads(r.request.post_data)), r.fulfill(status=201, body="{}")))
        gp = g.new_page(); gp.goto(url); gp.wait_for_timeout(600)
        gd = gp.evaluate("Array.from(dataLayer.find(a => a[0]==='consent' && a[1]==='default'))[2]")
        check(f"{tag} GPC: no banner, analytics denied, held scripts inert, nothing stored or logged",
              not gp.is_visible("#consent-kit") and gd["analytics_storage"] == "denied" and not gp.evaluate("window.__heldInline || window.__heldSrc")
              and name not in {c["name"] for c in g.cookies()} and not logged)
        gp.click("#reopen"); gp.wait_for_timeout(200); gp.click("#ck-accept"); gp.wait_for_timeout(400)
        check(f"{tag} GPC: visitor can still open settings and accept", gp.evaluate("ConsentKit.get()") == "granted" and gp.evaluate("window.__heldInline") == 1)
        check(f"{tag} no maxAgeDays: choice kept for the default 180 days", abs(days_left(g, name) - 180) < 0.01, days_left(g, name))
        check(f"{tag} logPath off: choice logged without the page path", logged and "path" not in logged[-1] and logged[-1]["choice"] == "granted", logged[-1:])
        g.close()

        # Cloudflare Rocket Loader fires a second, synthetic DOMContentLoaded. The banner must be built only once.
        rl = browser.new_context(viewport={"width": width, "height": 800})
        state["html"] = page_html(cfg, lang)
        rl.route(url, lambda r: r.fulfill(status=200, content_type="text/html", body=state["html"]))
        rl.route(f"https://{host}/__held.js", lambda r: r.fulfill(status=200, content_type="application/javascript", body="window.__heldSrc = (window.__heldSrc || 0) + 1;"))
        rl.route(f"https://{host}/wp-json/consent-kit/v1/log", lambda r: r.fulfill(status=201, body="{}"))
        rp = rl.new_page(); rp.goto(url); rp.wait_for_timeout(300)
        fire_again = "document.dispatchEvent(new Event('DOMContentLoaded', {bubbles: true})); 1"
        count = "[document.querySelectorAll('#consent-kit').length, document.querySelectorAll('#consent-kit-css').length]"
        rp.evaluate(fire_again)
        check(f"{tag} second DOMContentLoaded: still one banner, still open", rp.evaluate(count) == [1, 1] and rp.is_visible("#consent-kit"), rp.evaluate(count))
        rp.locator("#ck-accept").last.click(); rp.wait_for_timeout(400)
        still_open = rp.evaluate("document.querySelectorAll('#consent-kit:not([hidden])').length")
        check(f"{tag} second DOMContentLoaded: Accept leaves no banner open", still_open == 0, still_open)
        rp.evaluate(fire_again); rp.wait_for_timeout(200)
        check(f"{tag} DOMContentLoaded after Accept: banner stays closed, held scripts ran once",
              not rp.is_visible("#consent-kit") and rp.evaluate("[window.__heldInline, window.__heldSrc]") == [1, 1], rp.evaluate("[window.__heldInline, window.__heldSrc]"))
        rl.close()


HOST = "https://layout-test.example"
POSITIONS = ("bottom", "top", "center", "bottom-left", "bottom-right")
RECT = "s => { const r = document.querySelector(s).getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom].map(Math.round); }"
# Both buttons whole on the screen, on one line, same height and same computed style.
BUTTONS = """() => {
    const [a, b] = ['#ck-reject', '#ck-accept'].map(s => document.querySelector(s));
    const [r, q] = [a, b].map(e => e.getBoundingClientRect());
    const seen = [a, b].every((e, i) => { const k = [r, q][i]; return k.left >= 0 && k.top >= 0 && k.right <= innerWidth && k.bottom <= innerHeight && document.elementFromPoint(k.left + k.width / 2, k.top + k.height / 2) === e; });
    const style = e => { const c = getComputedStyle(e); return ['color', 'backgroundColor', 'borderTopColor', 'borderTopWidth', 'fontSize', 'fontWeight', 'paddingLeft', 'borderRadius', 'opacity', 'outlineStyle'].map(k => c[k]).join(); };
    return seen && Math.abs(r.top - q.top) < 1 && Math.abs(r.height - q.height) < 1 && style(a) === style(b);
}"""


def layout_page(css="", **cfg):
    """A long page with things to click, and a sticky bottom bar. With the overlay the bar has the highest z-index there is."""
    c = {"cookie": "ck_layout", "version": 1, "logEndpoint": HOST + "/log", "links": {"en": "/policy/"},
         "texts": {"en": {"message": "We use analytics and affiliate cookies. They are only set if you accept.", "accept": "Accept", "reject": "Reject", "link": "Cookie policy", "label": "Cookie consent"}}, **cfg}
    return (f"<!doctype html><html lang=en><head><meta charset=utf-8><meta name=viewport content='width=device-width,initial-scale=1'><style>body{{margin:0;font-family:sans-serif}}{css}</style>"
            f"<script>window.__clicks = 0; window.ConsentKitConfig={json.dumps(c)};\n{JS}</script></head><body><h1>Title</h1>"
            "<button id=page-button onclick='__clicks++'>Page button</button> <input id=page-input>" + "<p>Text of the page.</p>" * 80 +
            "<a href='#cookie-settings' id=reopen>Cookie settings</a>"
            f"<div id=sticky onclick='__clicks++' style='position:fixed;left:0;right:0;bottom:0;height:50px;z-index:{2147483647 if cfg.get('overlay') is True else 1000};background:#fd0'>Sticky bar</div></body></html>")


def expected(pos, w, h, box):
    """Where the box must sit: [left, top, right, bottom], with its own height."""
    phone = w <= 600
    height = box[3] - box[1]
    width = min(w - 32, {"center": 440, "bottom-left": 360, "bottom-right": 360}.get(pos, 720))
    if phone and pos.startswith("bottom-"):
        width = w - 32
    left = {"bottom-left": 16, "bottom-right": w - 16 - width}.get(pos, (w - width) / 2)
    top = {"top": 16, "center": (h - height) / 2}.get(pos, h - 16 - height)
    return [left, top, left + width, top + height]


def near(a, b):
    return all(abs(x - y) <= 1 for x, y in zip(a, b))


def layouts(browser):
    for width, height in ((1366, 800), (375, 667)):
        ctx = browser.new_context(viewport={"width": width, "height": height})
        state, beacons, errors = {}, [], []
        ctx.route(HOST + "/**", lambda r: r.fulfill(status=200, content_type="text/html", body=state["html"]))
        ctx.route(HOST + "/log", lambda r: (beacons.append(json.loads(r.request.post_data)), r.fulfill(status=201, body="{}")))
        pg = ctx.new_page()
        pg.set_default_timeout(5000)
        pg.on("pageerror", lambda e: errors.append(str(e)))

        def visit(path="/", css="", keep=False, **cfg):
            if not keep:
                ctx.clear_cookies()
                beacons.clear()
            state["html"] = layout_page(css, **cfg)
            pg.goto(HOST + path)

        css_text = lambda: pg.evaluate("document.getElementById('consent-kit-css').textContent")
        untouched = lambda: not ctx.cookies() and not beacons and pg.evaluate("ConsentKit.get()") is None
        scroll = lambda: pg.evaluate("Math.round(scrollY)")

        # Nothing set, or a value that does not exist: today's bottom bar, with no extra rules or elements.
        visit()
        plain, spot = css_text(), pg.evaluate(RECT, "#consent-kit")
        check(f"[layouts {width}] default: bottom bar, 16px from the edge, no overlay", near(spot, expected("bottom", width, height, spot)) and "ck-lock" not in plain and not pg.query_selector("#consent-kit-layer") and pg.get_attribute("#consent-kit", "aria-modal") is None, spot)
        for bad in ({"position": "bottom"}, {"position": "middle", "overlay": "yes"}, {"position": ["top"], "overlay": 1}):
            visit(**bad)
            check(f"[layouts {width}] {bad}: same as the default", css_text() == plain and pg.evaluate(RECT, "#consent-kit") == spot and not pg.query_selector("#consent-kit-layer"))

        for pos in POSITIONS:
            for overlay in (False, True):
                tag = f"[layouts {width} {pos}{' overlay' if overlay else ''}]"
                visit(position=pos, overlay=overlay, hideWhileOpen=["#page-input"])
                spot = pg.evaluate(RECT, "#consent-kit")
                check(f"{tag} sits where it should", near(spot, expected(pos, width, height, spot)), (spot, expected(pos, width, height, spot)))
                stacked = pg.evaluate("document.querySelector('.ck-buttons').getBoundingClientRect().top >= document.querySelector('#consent-kit p').getBoundingClientRect().bottom")
                check(f"{tag} message above the buttons in the card, the corner boxes and on phones", stacked == (width == 375 or pos not in ("top", "bottom")), stacked)
                check(f"{tag} Accept and Reject both visible, level and styled the same", pg.evaluate(BUTTONS))
                check(f"{tag} hideWhileOpen still hides", not pg.is_visible("#page-input"))
                pg.screenshot(path=str(SHOTS / f"layout-{pos}{'-overlay' if overlay else ''}-{width}.png"))
                title, length = pg.evaluate(RECT, "h1"), pg.evaluate("document.documentElement.scrollHeight")

                if overlay:
                    check(f"{tag} announced as a modal dialog", pg.eval_on_selector("#consent-kit", "e => [e.getAttribute('role'), e.getAttribute('aria-modal'), document.getElementById(e.getAttribute('aria-describedby')).tagName].join()") == "dialog,true,P")
                    check(f"{tag} focus moves to the banner, not to a button", pg.evaluate("document.activeElement.id") == "consent-kit")
                    # Points on the page and the sticky bar that the banner itself does not cover.
                    points = [(x, y) for x, y in ((5, 5), (width - 5, 5), (5, height - 5), (width - 5, height - 5), (width / 2, height - 5), (20, 85)) if not (spot[0] <= x <= spot[2] and spot[1] <= y <= spot[3])]
                    for x, y in points:
                        pg.mouse.click(x, y)
                    button = pg.evaluate("(() => { const r = document.getElementById('page-button').getBoundingClientRect(); return document.elementFromPoint(r.left + 5, r.top + 5).id; })()")
                    check(f"{tag} clicks do not reach the page or its sticky bar", len(points) >= 3 and pg.evaluate("__clicks") == 0 and button != "page-button", (points, button))
                    pg.keyboard.press("Escape"); pg.keyboard.press("Escape")
                    check(f"{tag} layer clicks and Escape: still open, nothing recorded", pg.is_visible("#consent-kit") and pg.is_visible("#consent-kit-layer") and untouched())
                    seen = []
                    for key in ["Tab"] * 4 + ["Shift+Tab"] * 4:
                        pg.keyboard.press(key)
                        seen.append(pg.evaluate("document.activeElement.id || document.activeElement.tagName"))
                    check(f"{tag} Tab and Shift+Tab stay inside", seen == ["A", "ck-reject", "ck-accept", "A", "ck-accept", "ck-reject", "A", "ck-accept"], seen)
                    pg.evaluate("document.getElementById('page-button').focus()")
                    check(f"{tag} a script cannot move the focus to the page", pg.evaluate("document.activeElement.id") == "consent-kit")
                    pg.mouse.move(5, 5); pg.mouse.wheel(0, 400); pg.keyboard.press("PageDown"); pg.wait_for_timeout(120)
                    check(f"{tag} page does not scroll", scroll() == 0, scroll())
                else:
                    pg.evaluate("document.getElementById('page-button').click()")
                    check(f"{tag} page stays usable and the focus stays on it", pg.evaluate("__clicks") == 1 and pg.evaluate("document.activeElement === document.body") and pg.get_attribute("#consent-kit", "aria-live") == "polite")
                    pg.keyboard.press("Escape")
                    check(f"{tag} Escape records nothing", pg.is_visible("#consent-kit") and untouched())

                pg.click("#ck-reject"); pg.wait_for_timeout(50)
                closed = "!document.querySelector('#consent-kit:not([hidden]), #consent-kit-layer:not([hidden])') && !document.documentElement.className"
                check(f"{tag} Reject closes it and is recorded", pg.evaluate(closed) and pg.evaluate("ConsentKit.get()") == "denied" and [b["choice"] for b in beacons] == ["denied"], beacons)
                check(f"{tag} the page did not move", pg.evaluate(RECT, "h1") == title and pg.evaluate("document.documentElement.scrollHeight") == length, title)

                # Reopened from the footer, far down the page: same place, and Accept gives scroll and focus back.
                pg.evaluate("document.getElementById('reopen').scrollIntoView()"); pg.focus("#reopen"); pg.wait_for_timeout(50)
                down = scroll()
                pg.keyboard.press("Enter")
                check(f"{tag} reopened from the footer in the same place", down > 500 and pg.evaluate(RECT, "#consent-kit") == spot and pg.is_visible("#consent-kit-layer") == overlay and scroll() == down, (down, scroll(), pg.evaluate(RECT, "#consent-kit"), spot))
                pg.click("#ck-accept"); pg.wait_for_timeout(50)
                back = pg.evaluate("document.activeElement.id") == "reopen" if overlay else True
                check(f"{tag} Accept closes it, scroll and focus are back", pg.evaluate(closed) and pg.evaluate("ConsentKit.get()") == "granted" and scroll() == down and back, (scroll(), pg.evaluate("document.activeElement.id")))
                pg.mouse.move(5, 200); pg.mouse.wheel(0, -300); pg.wait_for_timeout(120)
                check(f"{tag} page scrolls again after the choice", scroll() < down, (scroll(), down))

        # The policy has to be readable before choosing.
        visit("/policy", position="center", overlay=True)
        check(f"[layouts {width}] overlay stays off on the policy page itself", pg.is_visible("#consent-kit") and not pg.is_visible("#consent-kit-layer") and pg.get_attribute("#consent-kit", "aria-modal") is None and pg.evaluate("document.activeElement === document.body"))
        visit("/?page_id=4", position="center", overlay=True, links={"en": "/?page_id=3"})
        check(f"[layouts {width}] overlay on another page with plain permalinks", pg.is_visible("#consent-kit-layer"))
        visit("/?page_id=3", keep=True, position="center", overlay=True, links={"en": "/?page_id=3"})
        check(f"[layouts {width}] overlay off on the policy page with plain permalinks", pg.is_visible("#consent-kit") and not pg.is_visible("#consent-kit-layer"))

        # An ad blocker that hides the banner, from the start or later, must not leave the page locked.
        hide = "#consent-kit{display:none!important}"
        free = "!document.querySelector('#consent-kit-layer:not([hidden])') && !document.documentElement.className.includes('ck-lock')"
        visit(css=hide, position="center", overlay=True)
        check(f"[layouts {width}] banner hidden by an ad blocker: page free, nothing recorded", pg.evaluate(free) and untouched())
        visit(position="center", overlay=True)
        locked = not pg.evaluate(free)
        pg.add_style_tag(content=hide); pg.wait_for_timeout(100)
        check(f"[layouts {width}] banner hidden later: overlay comes down, nothing recorded", locked and pg.evaluate(free) and untouched())

        visit(position="center", theme={"maxWidth": "300px"})
        spot = pg.evaluate(RECT, "#consent-kit")
        check(f"[layouts {width}] theme.maxWidth overrides the width", spot[2] - spot[0] == 300, spot)

        # The longest message allowed, on a short screen.
        pg.set_viewport_size({"width": width if width > 600 else 320, "height": 360})
        long = {"en": {"message": "Long text. " * 54, "accept": "Accept", "reject": "Reject", "link": "Cookie policy", "label": "Cookie consent"}}
        for pos, overlay in [(p, False) for p in POSITIONS[1:]] + [(p, True) for p in POSITIONS]:
            visit(position=pos, overlay=overlay, texts=long)
            check(f"[layouts {width} {pos}{' overlay' if overlay else ''}] long message on a short screen: both buttons still visible", pg.evaluate(BUTTONS), pg.evaluate(RECT, "#consent-kit"))
        pg.set_viewport_size({"width": width, "height": height})

        # Themes that set overflow on <body> or <html>: locking must not make the page jump.
        for css in ("html,body{height:100%}body{overflow-x:hidden}", "html{overflow-x:hidden}", "html{overflow-y:scroll}"):
            visit(css=css, position="center", overlay=True)
            pg.click("#ck-reject")
            pg.evaluate("scrollTo(0, 700)")
            pg.evaluate("ConsentKit.open()")
            open_at = scroll()
            pg.mouse.move(5, 200); pg.mouse.wheel(0, 300); pg.wait_for_timeout(120)
            held_at = scroll()
            pg.click("#ck-reject")
            check(f"[layouts {width}] scroll lock with {css}", (open_at, held_at, scroll()) == (700, 700, 700), (open_at, held_at, scroll()))

        check(f"[layouts {width}] no JS errors", not errors, errors)
        ctx.close()

    g = browser.new_context()
    g.add_init_script("Object.defineProperty(navigator, 'globalPrivacyControl', {get: () => true});")
    g.route(HOST + "/**", lambda r: r.fulfill(status=200, content_type="text/html", body=layout_page(position="center", overlay=True)))
    gp = g.new_page(); gp.goto(HOST + "/")
    check("[layouts] GPC: no banner, no overlay, page free", not gp.is_visible("#consent-kit") and not gp.is_visible("#consent-kit-layer") and gp.evaluate("document.documentElement.className") == "")
    g.close()


def scrollbar_shift(p):
    """Desktop browsers with a visible scrollbar (Playwright hides it by default): locking must not move the page."""
    b = p.chromium.launch(ignore_default_args=["--hide-scrollbars"])
    pg = b.new_page(viewport={"width": 1000, "height": 700})
    for css in ("", "html{overflow-x:hidden}"):
        pg.route(HOST + "/**", lambda r: r.fulfill(status=200, content_type="text/html", body=layout_page(css + "h1{text-align:right}", position="center", overlay=True)))
        pg.goto(HOST + "/")
        bar = pg.evaluate("innerWidth - document.body.clientWidth")
        open_at = pg.evaluate(RECT, "h1")
        pg.click("#ck-reject")
        check(f"[layouts] visible scrollbar{' with ' + css if css else ''}: the page keeps its width while locked", bar > 0 and pg.evaluate(RECT, "h1") == open_at, (bar, open_at, pg.evaluate(RECT, "h1")))
        pg.unroute(HOST + "/**")
        pg.context.clear_cookies()
    b.close()


if __name__ == "__main__":
    names = sys.argv[1:] or sorted(p.stem for p in (ROOT / "sites").glob("*.json")) + ["layouts"]
    with sync_playwright() as p:
        b = p.chromium.launch()
        for s in names:
            if s == "layouts":
                layouts(b)
                scrollbar_shift(p)
            else:
                run(s, b)
        b.close()
    print(f"\n{sum(ok for _, ok in results)}/{len(results)} passed")
    sys.exit(0 if all(ok for _, ok in results) else 1)
