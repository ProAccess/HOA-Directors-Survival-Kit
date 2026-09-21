# Tests that need a fixture web server

These are kept out of the main suite because they cannot currently run on their own.

Each one screens a URL on `127.0.0.1` (ports 8897, 8898, 8899) served by a small
router script that is **not in this repository** — the scripts lived in a scratch
directory and were started by hand in a second terminal. Without them every
assertion fails with "unreachable", which is a false alarm, not a defect:

```
FAIL  verdict is ok (primary works)  -> unreachable
FAIL  recovers to ok                 -> unreachable
```

A test that fails for a missing fixture is worse than no test — it trains the
reader to ignore red. So they sit here until the fixtures are rebuilt.

## What they cover

These are worth restoring; they pin behaviour nothing else does.

| Test | Port | What it proves |
|---|---|---|
| `multiurl_test.php` | 8897 | A source with several URLs screens **every** one, records a per-URL result, and a failing alternate does not condemn a working primary. |
| `change_detect_test.php` | 8898 | A section whose wording changes is detected, diffed, reported once, and cleared by acceptance — each screen in its own process, as production does it. |
| `screen_retry_test.php` | 8899 | A slow first read is retried rather than flagged, and a 200 with unreadable content is reported as `unreadable_content`, not `unreachable`. |
| `test_governing_extraction.php` | — | Governing-document extraction. Needs a specific user's PDF (`userfiles/940437614505CPLAKE/.../CP Lakes CC&R's.pdf`) that is not in the repository. Moved here from `docs_factory/utilities/` on 2026-09-21, where it had been failing unnoticed because nothing ran it. |

`mu_worker.php` and `cd_worker.php` are the CLI halves, kept because they encode
the one-screening-per-process rule that matters to the result. Their paths are
already portable; only the web fixtures are missing.

**Note:** these tests write a scratch jurisdiction under `legal_packages/jurisdictions/test/`
and do not always clean it up. Delete that folder after running them; the main
suite leaves nothing behind.

## To restore one

1. Write the router the test expects (see the URLs it requests and, for
   `multiurl_test`, the hit log it reads).
2. Have the test start its own server with `proc_open` and stop it in a `finally`,
   so there is no manual step and no port left listening.
3. Move the file up into `docs_factory/tests/`, where `run_tests.php` finds it.
