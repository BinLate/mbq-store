# Verification before release

Requirements: compatibility by verified template content, not version allowlist.
User authorizes existing GitHub publication and SSH deployment without host backup.

Executed bundled PHP 8.2 fixture suite: exit 0, 98 assertions across 13 checks.
See test-output.txt. Fixtures use temporary files and in-memory options only.
Covered original/apply/reapply/restore for 9.1.1 and 9.2.1, synthetic future
version acceptance, cross-version receipts, modified template blocking both
writes, tampered bundled source, corrupt receipt, changed PHP tokens even with
a matching forged hash, prepared previous_hash recovery, direct cross-version
restore and atomic version drift refusal. No real orders, locks or emails.

Both changed PHP files pass syntax checks. Independent security reviewer PASS
for the hashes in manifest.json. Hash checks, receipt binding, token equality,
safe paths, locks and atomic writes remain. Admin POST/capability/nonce and
Wordfence unlock/status logic are untouched. Design detector returned no findings.

Production preflight: Wordfence 9.2.1, MBQ Store 3.1.6, auto override enabled.
Both templates match verified native hashes. Both changed plugin files match
the local before-source byte for byte. No production changes made yet.

GitHub BinLate/mbq-store exists, but its current default branch lacks this newer
module. Publish only patch, manifest, fixture harness and these instructions,
not unrelated plugin3.1.6 contents. No merge or full-release claim implied.

Limitations: fixture unlock checks cover original PHP/include preservation,
not sending a real unlock email. No new login blocking event will be triggered.
Admin browser currently requires login; sanitized render captures can verify
the exact panel markup without exporting authentication/session data.
