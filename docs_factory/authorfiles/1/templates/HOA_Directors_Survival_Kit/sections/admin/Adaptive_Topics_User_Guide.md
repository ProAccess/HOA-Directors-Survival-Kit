# Adaptive Topics User Guide Chapter Draft

> New to this system? Read [Start Here: How Jurisdiction Customization Works](Jurisdiction_Context_Orientation.md) first for plain-language orientation and a glossary of terms used below.

## Placement Note

This document is chapter-draft content intended for inclusion in the overall app user guide:

* [Directors' Survival Kit App User Guide](../author/App_User_Guide.md)

It remains here temporarily so Adaptive Topics material can be iterated without blocking app-wide guide assembly.

## Purpose

This chapter is for people who operate Jurisdiction Context Engine workflows in the app. That includes authors, legal editors, and system operators who maintain sources, run verification, review suggested changes, and apply approved Adaptive Topic updates.

The goal is not to teach code. The goal is to help you make good decisions, understand what the system is doing, and move confidently from source review to approved Adaptive Topic content.

## What The System Does

The Jurisdiction Context Engine stores reusable legal content in a structured library. Templates can then pull that content into published documents through a controlled fallback chain.

In plain terms, the system helps you do four things well:

1. Store legal guidance in one authoritative place.
2. Reuse that guidance across many documents and jurisdictions.
3. Verify source authority before accepting changes.
4. Keep an audit trail of what was reviewed, accepted, rejected, or applied.

## Core Concepts

### Adaptive Topic

A Adaptive Topic is the canonical legal content unit used by the Jurisdiction Context Engine.

Each Adaptive Topic should be publication-ready and practical for volunteer directors. Keep language concise when possible, but include additional detail when clarity or compliance context requires it.

### Jurisdiction Layers

The system resolves legal content through a hierarchy.

1. Specific jurisdiction
2. `us/default`
3. `global/default`

That means a state- or province-specific Adaptive Topic can override broader fallback guidance, while still allowing the system to produce useful output when a local Adaptive Topic has not yet been written.

### Source Verification

Every jurisdiction package can hold multiple sources. Those sources should reflect the authority or best-practice basis for the Adaptive Topic content in that jurisdiction.

The Jurisdiction Sources tab lets you:

1. add and edit source entries
2. mark a source as manually verified
3. run source-by-source or jurisdiction-wide verification
4. review suggested Adaptive Topic updates generated from verification findings

Important status behavior:

1. If verification produces one or more suggested updates, the source verification timestamp can be auto-stamped for that run.
2. If verification produces zero suggested updates, the source is not auto-marked verified.
3. In a zero-suggestion run, use `Mark as Verified` only after manual source review confirms the citation URL and authority text are valid for your workflow.
4. In the source card UI, session provenance badges clarify how a source reached verified state in the current session:
  + `Verified by AI` = verification run produced suggestions and auto-stamped verification.
  + `Verified manually` = operator clicked `Mark as Verified`.
5. Source cards also show an explicit verification-state badge:
  + `Not verified yet` (neutral blue)
  + `Timestamp only (no check result yet)` (neutral blue)
  + `Verified current` (green)
  + `Stale` (yellow)
  + `Overdue` (red)

### Suggested Changes

Verification does not automatically rewrite your legal content. Instead, it creates review records.

Each record may show:

1. no meaningful change recommended
2. a change recommended
3. an accepted or rejected decision
4. whether an accepted recommendation has been applied back to the insert files

## Recommended Workflow

### Routine Maintenance Workflow

Use this workflow when you are reviewing a jurisdiction package as part of normal upkeep.

1. Open the jurisdiction in Sources.
2. Confirm the source list is complete and current.
3. Run `Verify All Sources` when you want a full jurisdiction pass.
4. Use `Verify Source` when only one citation needs review.
5. Open the review results.
6. Review each recommended change carefully.
7. Accept, reject, or defer each recommendation.
8. Apply accepted changes back to Adaptive Topic files.
9. Confirm timestamps, source review status, and audit entries.

### Fast Triage Workflow

Use this workflow when the AI check produced many suggestions and you want to sort them quickly.

1. Run verification.
2. Scan for records marked `Change recommended`.
3. Use confidence and max-change-size thresholds to auto-accept only the safest records.
4. Manually review anything that is legally sensitive, unusually large, or poorly sourced.
5. Apply accepted changes only after the accepted set looks coherent.

## Interpreting Common Status Signals

### Change Recommended

This means the system believes the insert should be updated. It does not mean the insert has already changed.

### Change Accepted

This means a human reviewer accepted the recommendation. The Adaptive Topic file may still need to be updated through the apply step if it has not already been written back to disk.

### Verified

In the Sources workflow, verified means the source has been reviewed and its verification timestamp has been updated. It does not automatically mean every related Adaptive Topic file changed.

Also note:

1. A run with zero suggested updates does not by itself set verified status.
2. Zero suggested updates can mean no matching insert files exist yet, or that the source URL is not directly extractable (for example, a gateway/index page).
3. A source with no verification date is shown as `Not verified yet` in neutral blue (not overdue red).
4. A source with a fresh verification timestamp but no persisted check result evidence is shown as `Timestamp only (no check result yet)`, not `Verified current`.

### Pending

Pending means the recommendation still needs a decision. It remains part of the active review queue.

## Working In The Sources Tab

This section walks through the two situations you will actually face at the keyboard: setting up a jurisdiction that has nothing in it yet, and keeping an existing jurisdiction's sources healthy over time. Both happen in the Jurisdiction Sources tab.

### Setting Up A New Jurisdiction

Almost every jurisdiction you will ever need is already registered — the country and state/province list already covers the standard set. **Add Jurisdiction** exists only for the rare case where the jurisdiction genuinely is not in that list yet. If yours is already there, skip step 1 and start at step 2, in the **Setup** section of the Jurisdiction Sources tab.

1. **Add the jurisdiction — only if it is not already registered.** Click **Add Jurisdiction** at the top right of the tab bar. Pick the country, then the state/province, or use the inline **+ Add new country** / **+ Add new region** fields if it genuinely does not exist in the list yet. This step only registers the jurisdiction; it adds no legal content.
2. **Open the Jurisdiction Sources tab and expand the jurisdiction.** A jurisdiction with no sources yet opens with an empty source list and a **Setup** section above it. One that has no source file at all says **Not set up yet** at the top; the controls below it still work, and the file is created when the first source is saved.
3. **Choose your scope.** In the Setup section, click **Select Jurisdictions…** and **Select Topic/Subtopics…** to pick which state(s) and which subjects you want sources for. Leaving topics blank means all of them.
4. **Check the preview, then click "New Search for Official Sources."** Below the button, a preview says what the search will do before anything is spent: for each state, how many subjects already have a verified source or a recent answer (both are skipped), how many will be searched, and roughly how many paid searches that means. "Which subjects" lists them. A subject whose only source the AI rated below 0.5 for it is searched here too, unless you have confirmed that source covers the subject (see "Choosing Which Topics A Source Covers" below). Ticking 'Also search subjects that already have a source, or that were searched in the last 30 days' updates the preview to show what re-checking everything would add. The search asks AI to find an official statute, regulation, or court decision for each subject still needing one. It costs money and can take several minutes for a full jurisdiction — the panel shows a running count and, for a longer run, an estimate before you commit. While it runs, the second line of the progress box reports how the previous subject turned out and ends with **Saved so far**, the number of sources added to this jurisdiction during the run.
5. **Read the results.** Each row lands in one of a few states:
   * **Added** — a citation was found and its cited section was confirmed to actually appear on the linked page. Nothing more to do.
   * **Needs review** — a plausible source was found but a person should look at it before it counts as authority. Click **Review** to accept, edit, or reject it.
   * **Cannot use** — the attempt failed for a technical reason (bad link, no citation returned). Safe to try again later.
   * **Not required here** — the state genuinely imposes no requirement of this kind. This is a finding, not a gap; nothing needs to be added.
   * **Already listed** — this subject already has a source, so nothing new was searched for it. If it reads **Listed (unverified origin)** instead, the existing source predates this app's provenance tracking and has not been re-verified — treat it as worth a closer look, not as settled.
6. **Read the automatic check.** When the search finishes, the app runs 'Check Source Health' on the searched jurisdictions by itself. The closing message says either that no problems were found or how many items need a look. There is no separate check to remember to run afterward; if items need a look, open the jurisdiction's Sources accordion, where the report is already filled in. For a jurisdiction searched for the first time, the report usually also offers **Confirm this state's governing acts** — click it next (see "This State's Governing Acts Have Not Been Confirmed Yet" below).
7. **For anything you already have a citation for by hand**, use **+ Add Source** instead of the AI search. Fill in the citation, the web address, and which Topic/Subtopics it covers; save it directly.
8. **Repeat for other topics or jurisdictions** using the same Setup section — the jurisdiction and topic pickers persist your last selection.

None of this searching removes or overwrites an existing source. A fresh search that finds nothing better always leaves what you already had in place.

### Maintaining Sources You Already Have

Once a jurisdiction has sources, three free checks keep them honest over time. All three live in the same jurisdiction's Sources accordion, and all three can also be run across many jurisdictions at once from the panel above the jurisdiction table on the Review Status tab — see "Checking Many Jurisdictions At Once" below.

1. **Check Source Health.** Screens each source's page, checks relevance, and reads what is on file for structural issues: a link that turns out to be a table of contents rather than the actual section, a citation that does not match any act this state is known to have, and similar. It then does on its own what the report would otherwise ask you to click: it confirms the state's governing acts, and it splits any source that bundles several acts into one source per section, each kept only for the subjects its own text addresses. Those two steps can make small paid AI calls, but each runs at most once per act or source and is never repeated, and nothing is deleted. A box at the top of the report says what was done. See "Interpreting An Integrity Report" below for what to do with anything left.
2. **Screen source pages.** Fetches every saved source's actual web page and confirms the cited section is still displayed there. This is the check that catches a link going stale after the fact — a site redesign, a renumbered section, a dead page.
3. **Verify All Source Relevance.** A fast, deterministic keyword/citation match between each source and each topic — not an AI reading of the page. It tells you which subjects a source is currently matched to; it does not judge whether the source is legally correct.

Run them roughly in that order: the integrity check is instant and free, so there is no reason not to run it first; link screening is the next cheapest; relevance verification is the slowest of the three.

### The Yearly Review

Every state comes due for review on **January 1**, when most new state laws take effect. A check made before that date does not count for the new year, even one made in December, because a state's website may not show the new text yet. States are listed as due soon in December and as overdue from January 2 until they are checked.

Mid-to-late January is a good time for the review, because some states post new text late. Run 'Check Source Health', review the changes it finds, and then update the topics they affect. The statute text used by the Report For Attorney is separate and has its own notice; see "Statute Check In The Report For Attorney."

### When A Subject Is Searched Again

A source search remembers its answer for each subject, so you never pay twice for the same question. The preview under "New Search for Official Sources" counts those subjects as recently answered and skips them. How long an answer is kept depends on what could change it:

- **The search could not run** (a network problem, an unreadable reply): offered again the next day.
- **A citation was found, but no page displayed it:** offered again after 30 days, because websites change often.
- **No law governs the subject here**, or **a source was found but none of its sections addresses the subject:** offered again on the next **January 1 or July 1**. Only a change in the law can alter these answers, and most states' new laws take effect on one of those two dates.

One exception: if a subject has never been searched under one of the state's acts, that search is still offered, because it is a new place to look. The two dates are a setting in the app's configuration and can be changed there.

A second exception is deleting a source. If you delete a source, or reject it, or untick a topic it covers, any subject that source alone covered is offered again at once, whatever its date says, because removing a source is how you ask for a replacement. Subjects another source still covers are left as they are. Discarding a draft does not do this: a draft is text, not a source, and the search only ever looks at sources.

In the search summary, "Not searched, source on file" counts subjects that already have a source, and "Not searched, answered recently" counts subjects answered inside the windows above. The checkbox 'Also search subjects that already have a source, or that were searched in the last 30 days' overrides both.

A normal search skips any subject that already has a verified source, whichever act that source comes from. In a state with several acts, that can leave one act unrepresented for a subject, and the report says so ("none from the Cooperative Act", for example). To fill those gaps, tick **Also search each act with no source yet** in the search setup. The preview shows how many searches it adds before anything is spent.

## Working In The Topics Tab

The Topics tab is where source-backed language is generated, reviewed, and accepted. Three things here regularly raise questions.

### Generating Only What Needs It

Beside **Force regenerate** is a second checkbox, **Only missing or out of date**. With it ticked, **Generate Jurisdiction-aligned Language** skips every topic that is already current and drafts only two kinds:

* **Missing** — the jurisdiction has sources for the topic but no text of its own yet.
* **Out of date** — the wording of a law behind one of the topic's sources has changed since its text was accepted. This is the same signal the integrity report shows as "The law changed — confirm your guidance." Re-checking a source that has not changed does not count.

To make that judgment against today's law rather than an old check, the app first re-reads every active source's page once, before drafting anything. That costs nothing, but it adds time in proportion to the number of sources, so expect a short pause before the first topic starts. Topics it skips are listed in the closing message, so you can see what it decided.

Use **Force regenerate** instead when you want a fresh draft of topics whose text and sources are both unchanged — for example, after editing a topic's guidance.

### What The Dialog After Generate Means

The message after **Generate** says what this request drafted, not how many drafts the state holds. 'N topic draft(s) generated and ready for review' counts only drafts created just now; if earlier drafts were kept, it says how many. 'Nothing new was generated' means every topic in scope already had a current draft or text, or the earlier run was reused because its text and sources still match; the message then lists how many of the existing drafts are activated, accepted but not yet written, or awaiting your review. Tick **Force regenerate** to draft them again.

### Why Accepted Text Becomes Read-Only

After you accept a recommendation, its **Accepted Text** box turns grey and the decision buttons are disabled. That is deliberate. The review is now settled: the decision, the text, and who made it are recorded in the audit trail, and the lock keeps that record from being changed by accident. It unlocks by itself when a newer check or regeneration produces a fresh recommendation for the same topic.

Acceptance does not lock the topic's actual text. To revise the wording, either open the topic in the editor and change it directly, or regenerate it to get a new recommendation to review.

### The Red Dot On A Topic Cell

In the jurisdiction columns of the Topics table, a colored square means text exists for that topic at that level. A small **red dot** on the square's corner means the text exists but no source has been confirmed for that topic at that level. The text is not necessarily wrong, but it currently rests on general guidance or on nothing verified. The same meaning applies to the red 'No source confirmed' tag beside a draft in the review list, and the green 'Source verified' tag is its opposite. A topic counts as having a confirmed source when an active (not rejected) source is on file for it, unless that source's own record says it does not govern the topic; a source's rating does not change this.

To clear it, find and confirm a source for the topic in the Jurisdiction Sources tab, then regenerate or review the topic's text against it.

## Troubleshooting Common Operator Problems

### Interpreting An Integrity Report

'Check Source Health' groups whatever it finds into a small number of categories, each with its own **What to do** line. Read the category label before deciding how urgent something is:

* **A colored pill with a count** ("Do not rely on this yet" / "Someone should look at this") is a real, currently actionable finding — a button is usually offered right there to fix it.
* **"For information"** is not a defect. It is a true fact the check thought worth surfacing (for example, a citation naming more than one governing act, which is often the correct, fuller answer rather than a mistake).
* **A collapsed "N other finding(s) — not actionable right now"** section holds findings that genuinely have no automated next step at the moment — most often because the state's governing acts could not be confirmed even after a real search was already tried. These are not urgent and are not hidden from you; they are just not asking you to do anything today.

When a fix is offered, it is one of two kinds, and the difference matters for planning:

* **A free rebuild** (for example, "Rebuild these links from the citations") costs nothing and runs instantly. Always safe to try.
* **An AI-assisted repair** ("Repair using AI") spends money and searches again. If it finds nothing that verifies, the source is not silently left broken — it is marked **Rejected**, with the reason recorded, and general guidance is used for that subject in the meantime. A rejected source is never deleted; it can be restored in one click if a reviewer disagrees.

### Reject A Wrong Source; Do Not Delete It

When you decide a source is wrong — for example, it cites a business-corporation statute for a subject that belongs to the association act — use **Review → Reject Source** and leave the record in place. Deleting it feels tidier, but the rejected record is doing a job:

* **It stops the same mistake coming back.** Before a new search accepts a citation, it checks the jurisdiction's rejected sources and refuses any citation already set aside. That list is made from the rejected records themselves. Delete the record and its subject looks uncovered again, so the next search can find the same citation, confirm it on the page, and add it back.
* **It has no effect on your documents.** A rejected source is not used as authority, and it is left out of the problem counts, so it will not show up as something needing a look.
* **It can be undone.** If you later decide it was right, restore it in one click with its history intact.

Delete a source only when it is clutter — an exact duplicate or a test entry — never because you judged its citation wrong.

### Choosing Which Topics A Source Covers

Click **Review** on a source card to open its panel. The box **Topics this source covers** lists each subject with a checkbox, and the checkboxes are the only control for what the source covers.

* **The AI's topics come first**, under the heading 'Topics adopted by AI' at the top of the panel. Each row shows the AI's rating for that subject and, underneath, the reason the AI gave. A subject starts ticked when the AI rated it 0.5 or higher, or gave no rating. One rated lower starts unticked and says so.
* **A ticked subject counts as covered by this source.** Drafting can use it, and 'New Search for Official Sources' does not search for that subject again. Tick a subject the AI rated low when you have read the source and it does cover it.
* **Untick a subject the source does not really cover.** The source stops counting for it, and if no other source covers it, the next search looks again. The AI's original link stays on file, marked "unticked by you" with the date, so you can tick it back.
* **'Other topics' lists every other subject the system manages**, in three groups: the same category as the AI's topics, subjects with no source yet in this jurisdiction (marked 'no source yet'), and everything else. Tick any the AI missed. Such a subject is marked "added by you" and has no AI rating; the app does not check that the page mentions it, so that judgment is yours.

Nothing is saved until you click **Save Changes** at the bottom of the panel. **Done** leaves without saving.

### What The Confidence Numbers Mean

Three different things share the word "confidence".

* **In the evidence list**, a record is either 0.9 (the source matched the subject) or 0.3 (it did not clearly match). That is a flag, not a rating, which is why you never see anything lower than 0.3 there. It is also not a reliable guide to whether a source is any good.
* **On a draft topic**, it is the AI's rating of its own draft. It is capped at 0.3 when a source link cannot be reached and at 0.6 when the cited section could not be found on its page, so such a draft is never accepted in bulk on rating alone.
* **On a source, for each subject** (shown in the Review panel), it is the AI's opinion of how well that source covers that subject. There is no lower limit, though values below 0.3 are rare.

A low source rating does not mean the page is a landing or index page, and a high one does not mean it is not. The check that matters for that is 'Screen source pages', which confirms the cited section is displayed on the page.

### Deleting, Rejecting, And Discarding: What Each Does

| You click | What happens | Effect on searching |
|---|---|---|
| The red trash button on a source | The source is removed from the file for good. | Subjects it alone covered are searched again. |
| **Reject Source** | The source stays on file, is treated as not in effect, and can be restored. | Same: its subjects are searched again, and the citation cannot be re-adopted. |
| **Discard Draft** or **Discard Selected Drafts** | One AI draft is removed from the review list. Nothing about sources changes. | None. Sources are unchanged, so a new search skips the subject. To get a new draft, draft again; use **Force regenerate** if the topic already has text. |
| **Reject Selected** or **Dismiss** on a draft | The draft is marked rejected and kept. | None. |

Many of the sources under 'Show rejected' were rejected by the app itself while splitting or repairing citations, not by you; the reason recorded on a rejected source says which. Drafts and sources are separate records, so judging a draft unusable never removes the source behind it.

### Reading The Review Status Table's Health Column

The Health column on the main jurisdiction table is a snapshot of what the checks above have already found — it does not run anything itself, and clicking on it does nothing. Three readings:

* **A green check** — checked, nothing wrong.
* **A colored number** — the count of sources affected by the worst problem found; a trailing **+** means other, lesser findings also exist (hover for the full list).
* **A grey dash** — this jurisdiction has no sources on file yet. This is not the same as "OK." It means nothing has been checked because there is nothing to check.

### What The Governing Acts Are For

Above a jurisdiction's sources, the **Governing acts** cards list the laws that govern associations in that state. Many states have more than one: Illinois has the Common Interest Community Association Act and the Condominium Property Act, and nonprofit corporation law often applies on top. Recording them lets the app answer questions that counting sources cannot, such as whether a state really has one unified act or whether you have only collected sources for one of several.

* **How an act is found.** A paid AI step proposes each act and its range of section numbers (a card reading "Governs: PROPOSED BY BOOTSTRAP — requires review" is still that proposal). A targeted search then finds an official page and quotes the passage showing the act exists, and the app checks the quote word for word against the page. An act whose proof checks out is confirmed automatically. You can also confirm or remove an act yourself, or add one with 'Add an act…'. The state counts as confirmed once every act is.
* **What it is used for.** Each source's citation is matched to an act, which is how the health check spots a citation that falls under no recorded act and how each card knows how many sources cite it. In a confirmed state with several acts, a search can run once per act, so a subject covered under one act and not another shows up as a gap. The act names also tell the AI which body of law to cite when it drafts.
* **When it goes wrong.** The section-number rule is the weak point: a range that is too narrow makes good sources look like they fall outside the acts. If a source is rejected as "outside the acts" and you know it is right, check the act's range first. 'last section not verified' or 'none known' on a card means the proof is partial.

### "This State's Governing Acts Have Not Been Confirmed Yet"

Some findings can only be repaired once the app knows which act(s) actually govern associations in a state. **Confirm this state's governing acts** re-reads whatever proof is already on file, for free. If nothing is on file, it offers a paid search for the missing proof, with the cost and expected search count shown before you commit.

This is a step not yet finished, not a fault, so it is shown as a grey **Not yet confirmed** note rather than a red health verdict. The health badge answers a different question — whether anything already on file is wrong — and a state whose sources are all sound can sit here unconfirmed indefinitely without that being a problem.

The reasons listed underneath say which of three situations applies to each act, because they call for different responses:

* **Nothing has been recorded** — the act genuinely has not been found yet. A search may help.
* **The section was read, but the recorded passage is not in it** — either the law has been amended since, or the passage was never quite right. The app re-reads the current text and refreshes the passage itself where it can, keeping the old one on file so you can see what changed.
* **The page could not be read at all** — nothing has been learned either way. This is not a verdict on the act; it means the check could not be completed, and the cause stays unknown until the page can be read.

Only the first means the act itself is unknown. Note that a passage failing to verify does **not** automatically mean a website is at fault — it may equally mean the law changed, which is precisely the kind of thing this check exists to catch.

When the proof on file is not enough, the panel offers a paid search. It looks for each act that is still missing its passage by that act's own name, reading the act's opening sections first, which costs almost nothing, and searching official sources only if that fails. Every passage it finds is checked against the official page before it counts. If an act is still missing its passage afterward, the panel names it.

Once a search has already looked for every act and still could not confirm them, the panel says so plainly and does not invite you to spend money running the identical search again. At that point there is no further button to click; automated methods have been exhausted for now, and the affected findings sit in the "not actionable right now" section described above rather than in the active problem list. If the app later gains a better way to search, it offers the search again by itself.

### When A Recommendation Will Not Accept

Occasionally a recommendation that reads as complete refuses to be accepted, reporting that it "appears truncated or incomplete." Generation appends a short confidence marker after the entry text; if it runs out of budget part-way through writing that marker, the leftover dashes stay attached to the entry and make finished prose look cut off.

This now clears itself. The leftovers are stripped when the record is read, and any stale truncation warning attached to it is dropped once the text is confirmed complete, so no regeneration is needed. If the message persists after reloading the panel, the text really is cut short and needs regenerating.

The app counts text as cut short in three cases: it stops mid-sentence, it leaves an emphasis marker (an asterisk) unclosed, or it ends inside a template expression. It does not count these as cut short:

* **A list whose items carry no closing punctuation**, when the last item is written like the others. A bulleted or numbered list in which every earlier item ends without a full stop is taken as a style, not a cut-off. A list whose other items do end in full stops, and whose last item does not, is still flagged.
* **Asterisk bullets.** A line that begins with an asterisk and a space is a list marker, not emphasis.

Every record is checked this way each time it is read, so a draft flagged under an older, stricter check clears the next time you open it. If you find text the check wrongly accepts, or one it wrongly refuses, the check lives in one place (`looksTruncated()` in `AbstractAiClient.php`) and is covered by `truncation_check_test.php`.

### Checking Many Jurisdictions At Once

Rather than opening jurisdictions one at a time, the panel above the jurisdiction table on the Review Status tab lets you pick a set of jurisdictions (using the same Select Jurisdictions… picker from Setup) and run the checks above across all of them in one pass. It shows an estimate of how many jurisdictions and how much time before you start, confirms plainly that none of the three checks use AI, and can be paused or stopped mid-run without losing anything already found. Each jurisdiction's Health cell updates live as its turn finishes, so the table itself becomes the progress display.

### Running Next Steps For Several States

The first column of the jurisdiction table holds a checkbox for each state. Ticking a box is the same as choosing that state with 'Select Jurisdictions…': the two always agree, and the box in the column heading ticks or unticks every state currently shown.

With states ticked, click 'Run Next Steps for Selected' above the table. A dialog lets you choose whether to search for missing sources and whether to draft Adaptive Topics. For topics you can draft 'Only missing or out of date', the usual choice, or 'Every topic, freshly drafted', which is for use after changing the drafting guidance. The paid AI work, as an upper limit, updates as you change the options, and nothing starts until you click 'Run'. The app then takes each state in turn and does every Next step it can do on its own:

1. Screens source pages that are due and checks and repairs the saved sources, confirming the governing acts where it can.
2. Searches for missing sources, but only once the state's sources are settled.
3. Drafts the state's Adaptive Topics that are not started or out of date, again only once its sources are settled. The drafts wait for your review in the Topics tab; nothing is written to file until you accept it.

Finishing one step can reveal the next, so the app keeps going within a run. When a state's steps are done it looks again at what is still owed, and repeats whatever it can do itself within the options you ticked: checking the sources again, screening any pages left, writing accepted topics, and drafting topics that were missing. It makes up to four rounds and stops when nothing is left, when a round changes nothing, or at a step that needs you. A draft waiting for your review does not hold up drafting the other topics, unless drafting would replace that very draft (a topic with no text yet, or an out-of-date one); in that case the run drafts nothing for that state until you accept or discard the draft.

What a state still lists afterward is therefore work for you, or a paid step you did not tick. The usual work for you is confirming a state's governing acts, approving proposed sources, and reviewing drafts that fell outside the acceptance limits ('Review N drafted Adaptive Topic(s)'). The run log's line for each state says what was done, including what it did in these extra rounds.

A draft whose subject has lost its last source is not counted in either list, because it cannot be written until a new source is found. If you meet one in the Topics tab, discard it or find a source for the subject. A draft marked as truncated, or one whose rating is below the acceptance limit, stays on the list for you to read: the run will not accept it for you.

On a single row, a Next step button works the same way for source work: after 'Run Check Source Health' it carries on to screening or searching if those become due. Topic steps do their work too, but each stops to ask first: 'Generate Adaptive Topics' says how many topics it will draft and that each uses AI, then drafts only topics that are missing or out of date and opens the Topics tab for your review; 'Write N accepted Adaptive Topic(s) to file' is free and replaces each topic's file with the accepted text. Neither carries on to a further step, so you decide when to continue.

Steps that need a person, such as reviewing proposed sources or confirming acts the app could not settle, are skipped rather than waited on. When the run ends, a 'What's next' list shows what is left for each state, with the people-only steps first. Progress appears in 'Setup & Maintenance', where you can pause, stop, or later resume the run.

Drafting Adaptive Topics reports in its own strip directly under the 'Setup & Maintenance' heading, apart from the source checks and searches, so you can watch both at once. It shows one line per state being drafted, with a progress bar and the topic in hand; it stays visible when 'Setup & Maintenance' is collapsed, and it is hidden when nothing is being drafted. When a state finishes, its line reads "N topic draft(s) ready for review" with a 'Go to Topics to Review' button that opens that state in the Topics tab. Use 'Dismiss' (or 'Clear finished') to remove finished lines. The strip appears on the Review Status tab only; the Topics tab keeps its own progress display.

**Your ticked group stays put.** Only the column-1 checkboxes and 'Select Jurisdictions…' change which states are ticked. Working on one state never changes them: you can click a row's Next step, run 'Check Source Health' or generate topics on a single state's page, or pick a state in the Topics tab, and the group is still there to run afterward. A row's 'Search for missing sources' searches only that state, after a confirmation that says so, and the status line afterward says the other ticked states were not searched. A one-off search also ignores the panel's 'Also re-search' and 'Also search each act' options, which belong to group searches. 'Show Last Source Search' reopens the results without changing the ticked states. If you ran a one-off search and then want the group searched, use 'New Search for Official Sources' in 'Setup & Maintenance'.

### Working On Several States At Once, In Separate Tabs

You can work on different states at the same time by opening this page in more than one browser tab — one tab per state, or one tab per group of states run through 'Process Selected Jurisdictions' or 'Run Next Steps for Selected'. Each tab tracks its own progress, so pausing or stopping in one tab does not affect another.

Keep two things in mind:

- **Give each tab its own states.** Working on the *same* state in two tabs at once is not supported, and the app prevents it. While something is changing a state's sources or topics, in this tab, another tab or by another admin, the buttons that would start a conflicting task for that state are greyed out. Hover over one, or click it, to see what is running and since when; it becomes available again by itself when that task finishes. Other states stay available, so you can keep working on them in parallel. Splitting states across tabs so none overlap avoids waiting entirely.
- **A handful of tabs at a time, not dozens.** Four tabs is a reasonable practical limit. Beyond that, the browser itself limits how many requests it will make to the site at once, and a state's health check or topic generation already takes a while on its own; running many at once mostly makes each one slower rather than saving time. Running several states also means the AI is billing for all of them at once — if the provider starts refusing requests because of that, each tab will report it separately, the same message you would see in one tab alone.

### Quick Reference: Symptom To Likely Cause

| You see | Likely cause | What to do |
| --- | --- | --- |
| Health shows a grey dash | No sources on file for this jurisdiction yet | Set it up — see "Setting Up A New Jurisdiction" above |
| A source reads "Listed (unverified origin)" | The source predates this app's provenance tracking | Not urgent by itself, but it will be re-searched rather than skipped if you run a fresh search over that subject |
| "For information" pill you were not expecting | The check found a true, harmless fact, not a defect | No action needed unless the detail text says otherwise |
| A finding sits in "not actionable right now" | Acts confirmation already failed for this state | Nothing to click today; revisit if the underlying law changes or new evidence becomes available |
| A source is marked Rejected | An AI repair was attempted and confirmed no replacement | Review the recorded reason; restore it in one click if you disagree |
| A source you judge to be wrong | Its citation is the wrong body of law | Reject it; do not delete it — see "Reject A Wrong Source; Do Not Delete It" |
| A search ends with "N item(s) need a look" | The automatic check found something in the saved sources | Open that jurisdiction's Sources accordion; the report is already there |
| Accepted text is greyed out | The review is settled and locked for the audit trail | Edit the topic directly, or regenerate it for a new recommendation |
| A red dot on a topic cell | The topic has text but no confirmed source at that level | Confirm a source in the Jurisdiction Sources tab, then regenerate or review the text |
| A button is greyed out and its tooltip says a task "is running for" a state | Another task is changing that state's sources or topics, here or in another tab | Nothing to do; it becomes available when that task finishes. Work on another state meanwhile |
| "…is already running for…, in this tab, another tab, or by another admin" | Two tabs (or two admins) tried to act on the same state at the same moment | Wait for the first task to finish; work that state from one tab only |

## Chapter Draft Outline

The remaining sections of this chapter should be drafted next in this order:

1. Reviewing Suggested Changes
2. Applying Accepted Changes Safely
3. Adaptive Topic Authoring Guidelines
4. Understanding Fallback Content
5. Glossary Of Terms Used In The UI

## Companion References

* [Jurisdiction Author/System Layers Diagram](../author/Jurisdiction_Author_System_Layers.md)
* [Verify Source Process Guide](Verify_Source_Process_Guide.md)
* [Rollout Workflow](Rollout_Workflow.md)
* [Technical Guide, Chapter 12](Technical_Guide.md) — the underlying mechanics behind the health checks, repair, and rejection behavior described above.
