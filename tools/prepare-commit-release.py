"""Prepare a draft's three assets on a trusted signing host. Never publishes."""
import argparse
import base64
import hashlib
import io
import json
from pathlib import Path
import re
import subprocess
import zipfile

REPO = "developeronesw/polyversalmusiccms"


def github(path):
    return subprocess.check_output(["gh", "api", f"repos/{REPO}/{path}"])


def require(ok, message):
    if not ok:
        raise ValueError(message)


def package(source, sha, version, key, out):
    out.mkdir(mode=0o700, exist_ok=False)
    target = out / f"PolyversalMusicCMS-{version}.zip"
    with zipfile.ZipFile(io.BytesIO(source)) as original, zipfile.ZipFile(target, "x", zipfile.ZIP_DEFLATED) as release:
        entries = original.infolist()
        names = set(original.namelist())
        require(len(entries) == len(names) <= 100000, "Duplicate or excessive files")
        require({"VERSION", "index.php", "vendor/autoload.php", "public/build/manifest.json"} <= names, "Expected root-level compiled ZIP")
        require(sum(e.file_size for e in entries) < 1024**3, "Expanded package too large")
        for entry in entries:
            name = entry.filename
            parts = name.rstrip("/").split("/")
            require(re.fullmatch(r"[A-Za-z0-9_@.+/-]+", name) and not {"", ".", ".."}.intersection(parts), "Unsafe archive path")
            require((entry.external_attr >> 16) & 0o170000 != 0o120000, "Symlink in release")
            require(not any(p == ".env" or p.startswith(".env.") for p in parts) or name == ".env.example", "Environment file present")
            require(parts[0] not in ("storage", "data") or entry.is_dir() or parts[-1] == ".gitignore", "Persistent files present")
            require(".pv-release" not in parts, "Deployment marker in candidate")
            if name not in ("VERSION", "BUILD_COMMIT"):
                release.writestr(entry, original.read(entry))
        release.writestr("VERSION", version + "\n")
        release.writestr("BUILD_COMMIT", sha + "\n")
    size = target.stat().st_size
    require(size <= 256 * 1024**2, "Package too large")
    manifest = out / "release-manifest.json"
    manifest.write_bytes(json.dumps(dict(repository=REPO, version=version, file=target.name, commit=sha,
        size=size, sha256=hashlib.sha256(target.read_bytes()).hexdigest()), sort_keys=True).encode())
    signature = subprocess.check_output(["openssl", "dgst", "-sha256", "-sign", str(key), str(manifest)])
    (out / "release-manifest.sig").write_bytes(base64.b64encode(signature))
    print(f"Prepared {out} for tag v{version} at {sha}. Review and test before publishing.")


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("run", type=int)
    p.add_argument("commit")
    p.add_argument("version")
    p.add_argument("key", type=Path)
    p.add_argument("output", type=Path)
    a = p.parse_args()
    require(re.fullmatch("[a-f0-9]{40}", a.commit), "Expected full commit hash")
    require(re.fullmatch(r"(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)", a.version), "Expected X.Y.Z")
    run = json.loads(github(f"actions/runs/{a.run}"))
    require(run["name"] == "Polyversal full regression QA" and run["head_sha"] == a.commit
            and run["head_branch"] == "main" and run["head_repository"]["full_name"].lower() == REPO
            and run["event"] == "push" and run["status"] == "completed" and run["conclusion"] == "success", "Unapproved build")
    assets = json.loads(github(f"actions/runs/{a.run}/artifacts"))["artifacts"]
    asset, = [x for x in assets if x["name"] == "polyversal-phase-one-test-package" and not x["expired"]]
    archive = github(f"actions/artifacts/{int(asset['id'])}/zip")
    require("sha256:" + hashlib.sha256(archive).hexdigest() == asset["digest"], "Artifact digest mismatch")
    with zipfile.ZipFile(io.BytesIO(archive)) as outer:
        item, = [i for i in outer.infolist() if re.fullmatch(r"(?:.*/)?PolyversalMusicCMS-[^/]+-test\.zip", i.filename)]
        require(item.file_size <= 256 * 1024**2, "Unexpected package size")
        package(outer.read(item), a.commit, a.version, a.key, a.output)


if __name__ == "__main__":
    main()
