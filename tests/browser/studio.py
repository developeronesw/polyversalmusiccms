"""Run after npm run build with Python Playwright. Inertia responses are local fixtures only."""

import json, pathlib, os
from playwright.sync_api import sync_playwright

root = pathlib.Path("public/build")
app = json.loads((root / "manifest.json").read_text())["resources/js/app.ts"]
artists = [
    dict(
        name=name,
        genre="R&B · Soul",
        id=i,
        kind="human",
        bio="Catalog biography.",
        slug="artist-" + str(i),
        published=i != 4,
        active=True,
        user_id=None,
        artwork_id=None,
    )
    for i, name in enumerate(
        ["Artist One", "Artist Two", "Artist Three", "Artist Four", "Artist Five"], 1
    )
]


def data():
    return dict(
        auth=dict(
            name="Label Admin", role="owner", roles=["owner"], email_verified_at="yes"
        ),
        controlBrand=dict(name="Polyversal"),
        labelAlpha=True,
        errors={},
        view="artists",
        label=True,
        artists=dict(data=artists, total=5),
        releases=dict(
            data=[dict(id=1, title="Test release", artist_id=1, status="draft")]
        ),
        assets=dict(data=[]),
        roster=dict(
            visible=4,
            draft=1,
            monthly=1,
            releases={"1": 1},
            media={},
            cases={
                "1": dict(
                    id=4,
                    status="claimed",
                    required=["contract", "id", "w9"],
                    received=["contract"],
                )
            },
        ),
    )


with sync_playwright() as pw:
    b = pw.chromium.launch(executable_path=os.getenv("CHROMIUM_PATH"))
    p = b.new_page()
    p.set_default_timeout(2500)
    errors = []
    posts = []
    p.on("pageerror", lambda e: errors.append(str(e)))

    def route(r):
        req = r.request
        if "/build/" in req.url:
            file = (root / req.url.split("/build/")[1]).resolve()
            assert file.is_relative_to(root.resolve())
            return r.fulfill(path=file)
        if req.method == "POST":
            posts.append((req.url, req.post_data_json))
            return r.fulfill(status=422, headers={"X-Inertia": "true"}, json=init)
        return r.fulfill(
            content_type="text/html",
            body=f"""<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/build/{app['css'][0]}"><script type="application/json" data-page="app">{json.dumps(init)}</script><div id="app"></div><script type="module" src="/build/{app['file']}"></script>""",
        )

    p.route("**/*", route)

    def load(props, component="Catalog"):
        global init
        url = "/admin/catalog?view=artists" if component == "Catalog" else "/admin"
        init = dict(component=component, url=url, version="qa", props=props)
        p.goto("http://local.test" + url)
        p.locator("main h1").first.wait_for()
        assert not errors, errors

    for w in (1672, 1366, 1191, 1024, 768, 390, 320):
        p.set_viewport_size(dict(width=w, height=941))
        load(data())
        print(
            w,
            p.evaluate("document.documentElement.scrollWidth"),
            p.locator("h1").all_text_contents(),
        )
        assert p.evaluate("document.documentElement.scrollWidth") <= w
        assert (
            p.locator(".pr-list").bounding_box()["width"] > w * 0.85
            if w < 500
            else True
        )
    p.get_by_text("Draft", exact=True).first.click()
    assert p.locator(".pr-row").count() == 1
    p.get_by_text("All", exact=True).first.click()
    p.get_by_label("Edit artist Artist Two").click()
    assert p.locator(".pr-hero h2").inner_text().lower() == "artist two"
    p.get_by_label("Search current artist page").fill("Two")
    assert p.locator(".pr-row").count() == 1
    p.get_by_text("Save Changes").click()
    p.wait_for_timeout(170)
    assert posts[0][0].endswith("/artists/2") and posts[0][1]["name"] == "Artist Two"
    d = data()
    d["roster"]["cases"] = None
    d["artists"] = {"data": [], "total": 0}
    load(d)
    assert p.get_by_text("Protected Legal Documents", exact=False).count() == 0
    p.get_by_label("Artist name", exact=True).fill("New Name")
    assert p.locator(".pr-edit input").nth(1).input_value() == "new-name"
    print(
        "selection, search, save request, restricted empty and creation passed", errors
    )
    assert not errors
    for ready, state, enabled in [
        (False, "available", False),
        (True, "incomplete", False),
        (True, "available", True),
    ]:
        load(
            dict(
                **data(),
                version="0.1.0-alpha",
                verificationReady=ready,
                managedEnabled=False,
                candidates=[],
                result=dict(
                    status=state, version="1.0.0", tag="v1.0.0", message="Test"
                ),
            ),
            "Updates",
        )
        assert p.get_by_text("Verify & download release").is_enabled() == enabled
    for eligible in (False, True):
        sha = "b" * 40
        history = dict(state="ahead",count=1,commits=[dict(sha=sha,title="Approved design")])
        if eligible:
            history.update(eligible=sha,tag="v1.0.0")
        load(dict(**data(),version="0.1.0-alpha", installedCommit="a"*40,
                  verificationReady=True, managedEnabled=False, candidates=[],
                  result=dict(status="available",version="1.0.0",tag="v1.0.0",
                              message="Release",history=history)), "Updates")
        assert p.get_by_text("Installed commit "+"a"*12).is_visible()
        assert p.get_by_text(sha[:12],exact=True).is_visible()
        button = p.get_by_text("Verify & download",exact=False).first
        assert button.is_enabled() == eligible
        if eligible:
            with p.expect_request("**/admin/updates/stage") as submitted:
                button.click()
            assert submitted.value.post_data_json=={"tag":"v1.0.0","commit":sha}
    print("Update button gating and exact commit staging request passed")
    d = data()
    d.update(
        site={"name": "Polyversal Music"},
        artistOnly=False,
        overview=dict(
            profiles=5,
            published=1,
            drafts=1,
            held=0,
            ready=1,
            pending=0,
            failed=0,
            videos=0,
            recent=[],
        ),
        pulse=None,
        activity=[],
        campaigns=[],
        days=30,
        legalEnabled=True,
    )
    for w in (390, 1672):
        p.set_viewport_size(dict(width=w, height=941))
        load(d, "Dashboard")
        print("dashboard", w, p.evaluate("document.documentElement.scrollWidth"))
        assert (
            p.get_by_text("Artist Roster", exact=True).get_attribute("href")
            == "/admin/catalog?view=artists"
        )
        assert p.evaluate("document.documentElement.scrollWidth") <= w
    print("Dashboard passed")
