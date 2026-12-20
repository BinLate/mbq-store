# Current plugin snapshot

The plugin source at this branch's root is the complete deployed MBQ Store
3.1.6 snapshot, including the content-based Wordfence presentation fix.
The previous GitHub snapshot was 3.1.0. No production files were changed by
this publication task.

All 60 plugin files were compared byte-for-byte between the local installation
and an SSH download of the deployed plugin before copying them here.
`plugin-snapshot.json` records the source hashes. Plugin paths preserve their
bytes through Git so native Wordfence template hash checks also work after a
Windows checkout.

Executed checks: all 37 PHP files pass syntax checks; the isolated Wordfence
suite passes 98 assertions against this exact checkout. A credential-pattern
scan found no private-key, provider-token or Telegram bot-token patterns.
API configuration remains in WordPress options, not in this source snapshot.
This is a publication check, not a new full audit of all existing plugin logic.

The patch under `patches/wordfence-template-compatibility` is retained as a
historical incremental artifact for older deployed files. Do not reapply it
to the already updated root source.
