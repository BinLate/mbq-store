# Wordfence template compatibility patch for deployed MBQ Store 3.1.6

Wordfence 9.2.1 still ships the same two lock-page templates, but MBQ Store
rejects it because of an exact 9.1.1 version gate. This patch bases compatibility
on verified native template content. Later version numbers are accepted when
the template bytes match. Changed or unrecognized templates remain untouched.

The existing repository currently contains an older 3.1.0 snapshot without the
Wordfence module. This is a scoped patch for the deployed 3.1.6 module, not a
complete plugin release and not a synchronization of unrelated local changes.
Do not apply it to the repository's old plugin snapshot.

## Apply to the matching deployed source

Check the two input SHA-256 values in `manifest.json` first. From a matching
MBQ Store 3.1.6 directory, run:

```sh
git -c core.autocrlf=false apply --check /path/to/changes.patch
git -c core.autocrlf=false apply /path/to/changes.patch
php -l includes/class-mbq-wordfence-override-engine.php
php -l includes/class-mbq-wordfence-override.php
MBQ_WF_PLUGIN_DIR=/path/to/mbq-store php /path/to/run-tests.php
```

The test harness uses temporary fixtures and in-memory options; it does not
bootstrap WordPress or touch the real database/templates. See verification.md
for executed checks and limitations.

## Preserved safeguards

Pinned native hashes, receipt-bound managed files, native PHP token equality,
safe paths, symlink checks, locks and atomic file replacement remain required.
Receipts record the actual installed version; a version change alone no longer
invalidates an otherwise verified managed template. Version/hash drift during
the same write is still rejected. Wordfence blocking, HTTP status logic and
the native unlock form are unchanged.

After deployment, use the existing enabled setting to apply the presentation
through the engine. If template content changes, leave the updated native file
in place and review it before supporting that new content. This does not claim
to certify every future Wordfence runtime behavior.
