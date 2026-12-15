"""Verify the exact public signed release without executing archive content."""
import base64
import hashlib
import json
import re
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

REPO = "developeronesw/polyversalmusiccms"
PUBLIC_KEY = Path(__file__).with_name("release-public.pem")
FINGERPRINT = "d7320fa1c4dcdf69ea808524d9bda85e776e7622da5aa041c0a2d1308e0f5cec"


def verify(directory, version, commit):
    if not re.fullmatch(r"(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)", version):
        raise ValueError("Invalid stable version")
    if not re.fullmatch(r"[a-f0-9]{40}", commit):
        raise ValueError("Invalid commit")
    der = subprocess.check_output(["openssl", "pkey", "-pubin", "-in", str(PUBLIC_KEY), "-outform", "DER"])
    if hashlib.sha256(der).hexdigest() != FINGERPRINT:
        raise ValueError("Unrecognized official public key")
    name = f"PolyversalMusicCMS-{version}.zip"
    manifest = directory / "release-manifest.json"
    sig = directory / "release-manifest.sig"
    archive = directory / name
    if set(p.name for p in directory.iterdir()) != {name, manifest.name, sig.name}:
        raise ValueError("Unexpected release files")
    if not all(p.is_file() and not p.is_symlink() for p in (manifest, sig, archive)):
        raise ValueError("Invalid release files")
    if not 0 < manifest.stat().st_size <= 65536 or not 0 < sig.stat().st_size <= 16384:
        raise ValueError("Invalid metadata size")
    with tempfile.TemporaryDirectory() as work:
        raw = Path(work) / "sig"
        raw.write_bytes(base64.b64decode(sig.read_bytes(), validate=True))
        subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(PUBLIC_KEY),
                        "-signature", str(raw), str(manifest)], check=True)
    m = json.loads(manifest.read_bytes())
    size = archive.stat().st_size
    if not 0 < size <= 256*1024**2:
        raise ValueError("Invalid ZIP size")
    with archive.open("rb") as f:
        digest = hashlib.file_digest(f, "sha256").hexdigest()
    expected = dict(repository=REPO, version=version, file=name, commit=commit, size=size, sha256=digest)
    if m != expected or type(m.get("size")) is not int:
        raise ValueError("Signed metadata does not match approved release")
    with zipfile.ZipFile(archive) as z:
        if len(z.namelist()) != len(set(z.namelist())):
            raise ValueError("Duplicate ZIP entries")
        if z.read("VERSION") != (version+"\n").encode() or z.read("BUILD_COMMIT") != (commit+"\n").encode():
            raise ValueError("Package identity mismatch")
    print("Verified official release signature, SHA-256, version and commit:", digest)


if __name__ == "__main__":
    verify(Path(sys.argv[1]), sys.argv[2], sys.argv[3])
