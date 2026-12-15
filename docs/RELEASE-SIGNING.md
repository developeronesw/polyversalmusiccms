# Signed release staging
Only administrators with a verified authenticator session may use the updater. The official repository is fixed. Install a trusted public PEM key in the installation's private data/update-public.pem using an authorized operator session. Keep the private signing key outside GitHub source, outside the web server and outside release ZIPs. No key is bundled with this alpha.

A stable release tag vX.Y.Z must contain:
- PolyversalMusicCMS-X.Y.Z.zip (root-level, compiled, dependencies included)
- release-manifest.json (exact signed JSON bytes: repository = developeronesw/polyversalmusiccms, version = X.Y.Z, file = package basename, size = integer bytes, sha256 = lowercase digest)
- release-manifest.sig (base64 RSA/SHA-256 detached signature of the manifest)

The stager verifies the signature before downloading the archive, enforces size and path limits, checks the digest/version, rejects private data and leaves the archive in private data/updates/. It does not extract or execute the ZIP. The release signing key and an actual official signed release still must be provisioned. No activation is permitted until the deployment switch, migrations, backup restore and rollback have been tested. Never download arbitrary main branch source to update an installation.

## Commit-backed releases

The installed revision comes from BUILD_COMMIT in a signed build or the older .pv-release marker. Missing, malformed or conflicting identifiers are reported as unknown. These are revision labels, not proofs that files have never been edited. The admin comparison lists up to 15 incoming commits from main. The latest stable release is eligible in this view only when its resolved tag matches a listed commit and the main push QA run for that exact SHA succeeded. A missing asset, ambiguous history or API outage must never be interpreted as approval. The older, signed version-based API is retained for existing integrations.

On a trusted signing workstation with Python 3, OpenSSL and gh authenticated for Actions artifact downloads, use the following after reviewing the exact successful workflow run. Set RUN_ID, COMMIT_SHA, VERSION (numeric X.Y.Z greater than the installed version), and SIGNING_KEY (path to the offline RSA private key) in the local shell.

```sh
python3 tools/prepare-commit-release.py "$RUN_ID" "$COMMIT_SHA" "$VERSION" "$SIGNING_KEY" "./release-$VERSION"
```

The command checks the run, repository, SHA and artifact digest. It repackages the compiled test build with VERSION and BUILD_COMMIT and signs the resulting manifest. Use a new output directory each time. Discard partial output on failure. Test the final signed ZIP separately on an isolated installation before publishing. The repackage changes the digest. Create tag vX.Y.Z at that exact commit and attach the three output files to a stable GitHub release. Do not reuse the age backup key. The CMS must already trust the corresponding RSA public key. Test builds and moving branches cannot substitute for a signed release.

An installation still running the previous updater can bootstrap from a signed stable release using the existing version-based path once the operator provisions verification and deployment. For CloudPanel with shared FPM do not run the default switch script against the shared service. Use a dedicated site service, isolated operator, protected approval plan, verified backup and separate empty upgrade database. An activation request only queues work. Confirm the installed revision and application health after the service completes.


## Protected GitHub Actions signing (remote release management)

The optional `Prepare signed stable release` workflow uses the existing RSA key, not a new trust root. On the repository Settings > Environments page create `production-release` **before adding any secrets**. Restrict deployment branches to main, require a trusted reviewer, disable administrator bypass, and enable prevention of self-review if another trusted reviewer is available. Never add these secrets at repository or organization scope. If the only reviewer is the owner, self-review must remain allowed; use MFA and review the exact main commit and workflow before approving. Limit repository write access and protect main against unauthorized workflow modifications. GitHub Actions can access secrets while a permitted job runs; this is not equivalent to offline signing or a non-exportable HSM key.

Add environment secrets `RELEASE_SIGNING_KEY` (entire encrypted RSA PEM, including headers) and `RELEASE_SIGNING_PASSPHRASE` (the local passphrase). Never paste these into source, issues, chat, logs, workflow inputs or the VPS. Keep the original encrypted key and recovery copy offline. The pinned public key in tools/release-public.pem is public and matches the already provisioned VPS key. Only the protected signing job receives private secrets. The signing runner temporarily decrypts the key in a private directory, removes it on exit, and never uploads it.

After main push QA passes for the exact current HEAD, open Actions > Prepare signed stable release > Run workflow, select main and a new numeric version such as 0.2.0. Review and approve the environment deployment. The workflow rechecks QA, packages the exact artifact, verifies the signed metadata and ZIP, installs the signed ZIP on a disposable Ubuntu runner, and runs the browser installation acceptance suite. It then creates a **draft** release targeted at the exact commit; no public release or production installation happens automatically. Review the draft target, exact tag and three assets, then publish from the Releases page. Never publish an incomplete draft or retarget the release. A failed attempt may leave a draft; inspect it before deleting or retrying. Release publishing and VPS activation remain separate. The final signed ZIP browser acceptance is not a substitute for testing the production site's isolated deployment service.
