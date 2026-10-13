# Admin Automation Plan

_Drafted 2026-10-12. Nothing here is built yet. Decide after the 2026-10-12 work is committed._

## Goal

Keep the Jurisdiction Context Engine accurate with as little admin effort as possible:

- automate what can be automated;
- let a person act only on real judgments;
- tell them when that is needed, so they never have to go and look.

## Why it is needed: today nothing happens unless someone opens the admin page

| What | When it runs today |
|---|---|
| Daily check (act rules, restored sources, reader-problem scan) | When the admin page loads, at most once every 20 hours |
| Screening source pages, automatic fixes, searches, drafting | Only inside an open browser tab (Process Selected Jurisdictions, Check Source Health) |
| Reader-problem guard (holds a site's last good results) | Automatically, whenever rules are saved |
| Data back into git | `commit_data.sh`, once a developer installs its cron entry |

If no one opens the page, pages are not re-screened, changed sections are not compared, and nobody hears about problems.

## Proposal

There are four parts. Each would have its own `.env` switch and stay off until someone turns it on, following the pattern of `READER_GITHUB_ISSUES`.

### 1. Scheduled upkeep, free tier

A command-line job, `docs_factory/utilities/upkeep.php`, run nightly by cron on the server. It uses no AI and spends nothing.

- `estateCheckRun(true)`: act-rule repairs, restored sources, and the reader-problem scan (decay, drift, mass changes).
- Re-screens source pages that are due, using the same rule as the page (`SOURCE_RESCREEN_AFTER_DAYS`, through `screenSourceLink()` and `applySourceLinkVerdict()`). This also feeds the mass-flip guard.
- Runs the free official-page upgrade for each state (`officialUpgradeJurisdiction(..., apply: true, probes: 0)`). That also lifts outdated learned gates.
- Takes each state's run lock (`requireJurisdictionRunLock`), so it never collides with an admin's own run. A locked state is skipped until the next night.
- Writes `cache/upkeep_last.json`. The admin page shows "Last automatic upkeep: date, what it did".

**Switch:** `UPKEEP_ENABLED=on`.

**Cron (host), run before the data commit:**

```
30 1 * * *  cd /path/to/checkout && docker compose exec -T web php docs_factory/utilities/upkeep.php >> /var/log/hoa-upkeep.log 2>&1
15 2 * * *  cd /path/to/checkout && docs_factory/utilities/commit_data.sh --apply --push >> /var/log/hoa-data-commit.log 2>&1
```

### 2. Scheduled upkeep, small-AI tier, under a monthly cap

The same job runs weekly with `--tier=ai`. It does what "Check Source Health" automatic fixes do today:

- compare changed sections (`sourceReviewTextChanges`);
- confirm acts (`confirmJurisdictionActs`);
- fix contents links (`sourceIntegrityFixContentsLinks`);
- split and narrow bundled sources;
- repair flagged subjects;
- diagnose reader problems that have not been diagnosed yet.

**Architecture change this needs.** The automatic-fix sequence is orchestrated in the browser today (`_srcRunAutomaticFixes()` in `admin_legal_packages.php`, about 140 lines that call those server actions in order). A scheduled job cannot run browser code.

- **Recommended:** move the orchestration into one PHP function, for example `sourceAutomaticFixes($jKey, $layer, $client)`. Both the page (through one new action) and the job call it, so the two can never drift.
- **Not recommended:** a second PHP copy of the JavaScript logic. That would create exactly the drift we have repeatedly found and fixed.

**Budget:**

- `UPKEEP_MONTHLY_BUDGET_USD`, for example 10.
- The job uses an `AiSpendLedger` scope named for the month and stops all AI work at the cap. Free work continues.
- 0, or unset, means free tier only.

**Not included unless decided:** paid searches for missing sources, and drafting Adaptive Topics. Both cost more. Drafting also adds drafts to the review queue a person must work through.

### 3. Automatic approval of proven reading repairs

A proven repair (a site reading rule) is used today only after a person clicks Approve. With `READER_AUTO_APPROVE=on`, it would be used at once when its proof passed in full:

- every held source reads;
- no source that read before stops reading;
- the AI judge agrees each sample is the statute's own text.

The digest reports it. The rule stays one click from being turned off.

**Must be added with it:** suspend a rule automatically if its own site later shows a mass flip. This was planned for the Reader Doctor but has not been built. Without it, an auto-approved rule that goes bad would stay in use until someone noticed.

### 4. Email digest, sent only when something needs a person

- **Content:**
  - what still needs a person: law changes to accept, acts to confirm, reader problems without a proven repair, and drafts waiting for review (a count);
  - what the upkeep did;
  - AI spend this month against the cap.
- **Frequency:** weekly, or immediately for a new reader problem. Nothing to report means no email.
- **Switch:** `ADMIN_DIGEST_EMAIL=someone@example.com` (unset means off).
- **Prerequisite, check this first:** the app sends mail through `send_app_email()`, which calls PHP's `mail()` in production. The Docker image (`Dockerfile.web`) installs no mail program (no sendmail, msmtp or postfix), so `mail()` on the server most likely sends nothing today. That may also affect existing features such as password reset. The digest needs a working mail route, for example msmtp configured with an SMTP account and set as PHP's `sendmail_path`.

## What stays with a person, and why

| Decision | Why it is not automated |
|---|---|
| Accepting a real change in the law ("Accept new text") | It changes what the guidance relies on |
| Accepting drafted topic text | It is published to associations, and accuracy is paramount |
| Confirming acts the automatic check could not confirm | Choosing which body of law governs is a legal judgment |
| Spending beyond the monthly cap | Money |

These are infrequent. The digest brings them to the admin, who no longer has to look.

## Order and rough size

1. **Free tier and the "last upkeep" line on the page:** small. It reuses existing functions.
2. **Mail route check, then the digest:** small, once mail works.
3. **Moving the automatic fixes into PHP:** the largest piece. It also simplifies the page.
4. **AI tier with the monthly cap:** small after step 3.
5. **Auto-approval and auto-suspend:** small.

## Decisions needed

- The monthly AI budget, or none (free tier only).
- Whether the AI tier may also search for missing sources, or draft topics.
- Who receives the digest, and through which mail account.
- Who installs the two cron entries on the server, once.
