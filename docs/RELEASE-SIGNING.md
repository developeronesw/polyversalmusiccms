# Signed release staging
Only administrators with a verified authenticator session may use the updater. The official repository is fixed. Install a trusted public PEM key in the installation's private data/update-public.pem using an authorized operator session. Keep the private signing key outside GitHub source, outside the web server and outside release ZIPs. No key is bundled with this alpha.

A stable release tag vX.Y.Z must contain:
- PolyversalMusicCMS-X.Y.Z.zip (root-level, compiled, dependencies included)
- release-manifest.json (exact signed JSON bytes: repository = developeronesw/polyversalmusiccms, version = X.Y.Z, file = package basename, size = integer bytes, sha256 = lowercase digest)
- release-manifest.sig (base64 RSA/SHA-256 detached signature of the manifest)

The stager verifies the signature before downloading the archive, enforces size and path limits, checks the digest/version, rejects private data and leaves the archive in private data/updates/. It does not extract or execute the ZIP. The release signing key and an actual official signed release still must be provisioned. No activation is permitted until the deployment switch, migrations, backup restore and rollback have been tested. Never download arbitrary main branch source to update an installation.
