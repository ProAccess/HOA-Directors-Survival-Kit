Texas law lets our board close part of a meeting only for a defined list of subjects. Under Section {ifThenElse(hasText(lowerCase(assn_type), "condo"), "82.108", "209.0051")} of the Texas Property Code, the board may adjourn an open meeting and reconvene in closed executive session to consider only these subjects:

- personnel
- {ifThenElse(hasText(lowerCase(assn_type), "condo"), "pending litigation", "pending or threatened litigation")}
- contract negotiations
- enforcement actions{ifThenElse(hasText(lowerCase(assn_type), "condo"), "", ", confidential communications with our attorney,")}
- matters involving the invasion of an individual owner's privacy, such as delinquency details or a payment plan
- matters the affected parties ask to keep confidential and the board agrees to keep confidential

That list is a limit, not a convenience. The most common misuse is discussing routine operations privately because the conversation will be easier without owners present. It is also the misuse that most reliably damages a board's credibility. Budgets, vendor performance in general, rule changes, and projects belong in open session.

Follow the mechanics every time:

- *Before:* {ifThenElse(hasText(lowerCase(assn_type), "condo"), "The chair must announce the general nature of the business at the open meeting before the board adjourns into executive session.", "The meeting notice to members must include a general description of any matter to be taken up in executive session. As a best practice, the chair should restate the general subject before the board adjourns into closed session.")} Describe the topic without revealing the confidential content. For example, say "a collection matter involving one account," not the owner's name.
- *During:* Take up only the announced subjects.
- *After:* {ifThenElse(hasText(lowerCase(assn_type), "condo"), "As a best practice, reconvene in open session, briefly summarize any decisions in general terms, and note in the minutes that an executive session occurred and its general subject.", "When the board reconvenes, any decision made in executive session must be summarized orally and placed in the minutes in general terms. The oral summary must include a general explanation of any expenditures approved. The summary must not breach an owner's privacy, waive attorney-client privilege, or disclose information the affected parties asked to keep confidential.")}

Do not let executive session drift into email. As a best practice, a quorum of directors should not deliberate association business through a chain of emails in place of a properly noticed meeting. {ifThenElse(hasText(lowerCase(assn_type), "condo"), "Texas law does allow our board to act by unanimous written consent of all directors, with a record filed with the minutes. That option is not available for votes on a fine, a damage assessment, an architectural appeal, or suspending an owner's rights before the owner has had a chance to be heard at a board meeting.", "")}

Keep what is said in executive session confidential. A director who repeats that discussion undermines the protection the session exists to provide. Read these requirements together with our {docs_abbrev} and bylaws, and follow whichever is stricter where they differ.