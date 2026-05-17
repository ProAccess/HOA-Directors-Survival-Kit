{requireOnce("calculated_values.md")}
 
# Welcome to our Board of Directors

You are about to have a remarkable experience — with opportunities to affect your community in important ways and substantially influence the quality of life at {assn_name}. You will learn a great deal along the way: how to run a small business and read its financial statements, how to plan and oversee construction and maintenance projects, how to negotiate, mediate, and resolve disputes, and how to work effectively with our City of {city} officials and, occasionally, with neighboring associations.

You will also pick up a working familiarity with the regulations, statutes, and case law that govern common interest developments. If you have never served in public office before, a Board term will change how you view government at all levels — and how you see politicians.

Serving with other Board members builds deep relationships. You'll share successes and conflicts, victories and defeats — some issues challenging, others trivial or humorous. The best memories and friendships you gain will stay with you for as long as you live at {assn_name}.

# Our mission

{formal_name} is a non-profit {ifThen(state === "California", "mutual benefit corporation", "organization")} recognized by the State of {state}. Our mission: *to preserve, protect, and enhance our investment.*

The value of our investment — the most significant component of which is our *property values*  — is determined and impacted by many internal and external factors. We can manage most of the internal factors and can even influence many of the external ones.

## Managing internal factors

We spend most of our time managing the internal factors: our assets and living environment.

### Managing our assets

![](images-md/hoa-finances-homes-piggybank.jpg){width=45% position=float-left cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=italic cap_label_style=plain   adjust_frame_ht=-1}

Our assets include operating and reserve funds in bank savings and checking accounts and in Certificates of Deposit (CD’s). They also include physical assets like {ifThen(valueExists(streets), pluralize(streets, "street") + ", ")} {ifThen(valueExists(streets), " curbs, ") + "sidewalks, "}{conditionalPlural(driveways, 2, "driveway", ", ")}{conditionalPlural(parking_lots, 2, "parking area", ", ")}{ifThen(assn_type !== "Planned Development", "buildings, ")}{conditionalPlural(pools, 2, "pool", ", ")}{conditionalPlural(tennis_courts, 2, "tennis court", ", ")}{conditionalPlural({pickle_ball_courts}, 2, "pickle ball court", ", ")}{conditionalPlural(hot_tubs, 2, "hot tub", ", ")}{conditionalPlural(clubhouses > 0, 2, clubhouse_ref, ", ")}exterior lighting, children’s play equipment, trees and landscaping and other physical assets. 

To help us *keep score* in managing our assets, we use a budget to track income and expenses, assets and liabilities. We develop our budget beginning in {month_budget_start}, and approve and mail it to homeowners in {month_budget_due}. In preparing the budget, we estimate next year’s expenses. We also estimate remaining life for our physical assets and update our projections of their eventual replacement costs. This helps us to determine how much money must be set aside that year for reserves for future repair and replacement. Once we’ve estimated next year’s expenses and contributions to reserves, we can calculate dues.

At each Board meeting, we address maintenance decisions—painting, sealing, cleaning, repairs, and landscaping—and approve fund transfers and CD investments. We stay on track by reviewing our financial condition: income statements (income and expenses) and balance sheets (assets and liabilities). Our treasurer {ifThen(!hasText(mg_type, "self"), "or " + mg_reference, "")} reports on these documents and compares actual results to the budget.

### Managing our living environment

At meetings we also manage issues relating to our living environment, such as rules, architectural regulation, and social events.

We create and enforce rules to protect members’ interests and rights to quiet enjoyment of their properties. Respect for and protection of each others’ rights is necessary to maintain the pleasantness of our environment, very important in how we perceive the value of our properties.

![Neighborhood events provide numerous benefits!](images-md/neighborhood-picnic.png){position=float-right width=50%}
Architectural rules protect us from exterior changes that could harm property values. Our {arc_name} reviews improvement applications and grants approvals. The Board steps in to grant variances on rejected applications or to amend architectural standards.

Social events—summer picnics, holiday gatherings, and post-Annual Meeting celebrations—create real benefits. Homeowners who know their neighbors feel more invested in the community, leading to fewer conflicts and more cooperation. These gatherings also help identify future Board and committee candidates.

## Managing external factors

As a Board member, watch for external issues that could affect property values and alert colleagues so the Board can respond appropriately. We can even partner with neighboring associations to strengthen our voice with the city or other authorities. Keep an eye on city council agendas for items that might impact our association.

We can also shape our legal environment. By supporting HOA educational organizations {ifThen(valueExists(edu_org_abbrev), "such as " + edu_org_abbrev + " (" + edu_org + ")", "in our area, ")}, we can influence laws affecting us. Interested volunteers can also contact elected representatives about pending legislation affecting homeowners associations.

# The environment

As a member of our Board of Directors you will operate in a complex and interesting environment with business, legal, political and social aspects.

## The business environment

![Stepping into the role of 'Director' means a whole new way of decision-making.](images-md/crossing-fiduciary-bridge.jpg){width=50% position=float-left adjust_frame_ht=-2}
Historically, few HOA Board members have business management experience. This sometimes leads new directors to manage association business as they manage their personal affairs. However, the complexity of issues and fiduciary legal obligations require a fundamentally different approach.

You're already aware professionals and business and government leaders keep up with developments in their fields through journals, newsletters and conferences.  As HOA directors, we too are obligated to follow current, accepted practices and standards for community association management. We do so by through {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev, "HOA industry")} publications and events.

## The legal environment

### We are not a *neighborhood club*

Our Board is not simply neighbors meeting informally to resolve local issues. We are a legal entity wherein decisions are not governed by casual consensus common in social organizations but rather by governing documents, {state} statutes, case law, and canonical industry standards.

Directors must balance the social reality of being neighbors with the legal duty to enforce rules uniformly. We describe strategies for this challenge below under *The Social Environment*.

### We’re a hybrid of both a *Government* and a *Corporation*{keep_with_next=4}

We operate differently than typical businesses.

![We are a hybrid of a corporation and a government.](images-md/Law book collection.png){width=45%  position=float-right cap_text_style=italic adjust_frame_ht=-2}
{ifThen(state === "California", "Although we are a Non-Profit, Mutual-Benefit *Corporation*, it is imperative we understand the legislature intended we be operated as a *mini-government*. A California Appeals Court and the California Supreme Court have determined homeowners associations are *quasi-governments, * like small, democratic, municipal governments with mandated transparency and freedom of speech.\n\nThis is very different from most *businesses* and the legislature provided separate Corporations Code and Civil Code to ensure this difference. For example, some policies frequently employed by businesses that tightly control information to protect the Board’s and organization’s *image* to its stockholders and public would be illegal for us. Should a homeowners association Board impose some such restrictions, it may, in effect, inhibit the valid exercise of the constitutional rights of freedom of speech in connection with a public issue and violate provisions of the Davis Sterling Act mandating openness and transparency. Should the Board make decisions by e-mail or otherwise deliberate on issues without a proper meeting with notice, this too may violate the Open Meeting Act other businesses aren’t subject to.", "Although we are a Non-Profit business, it is imperative we understand we are also a *mini-government*, like a small, democratic, municipal government with mandated transparency and freedom of speech.\n\nThis is very different from most corporations and the legislature has passed laws to ensure this difference. For example, some policies frequently employed by businesses that tightly control information to protect the Board’s and organization’s *image* to its stockholders and public would be illegal for us. Should a homeowners association Board impose some such restrictions, it may, in effect, inhibit the valid exercise of the constitutional rights of freedom of speech in connection with a public issue and violate statutes mandating openness and transparency. Should the Board make decisions by e-mail or otherwise deliberate on issues without a proper meeting with notice, this too may violate transparency laws.")}

Our business/government hybrid manifests a complex environment, making a relationship with an attorney specializing in common interest law particularly important.

### You are now a fiduciary

When we become Board members, we acquire the responsibilities described in {ifThen(state === "California", "California Corporations Code for directors of a non-profit mutual benefit corporation.", state + " Corporations Code for directors.")} This means that we are obligated to duties it imposes as well as those of our {docs_abbrev} and Bylaws and rules and architectural regulations—or incur liabilities if we do not. If we’ve been too casual about adherence or enforcement, we may find ourselves on the losing end of a lawsuit—or barred from enforcement through estoppel (by previous neglect of proper enforcement). And if we lose enforcement remedies we are charged with protecting, we could be sued for that too.

If the Board and/or members feel that a rule or a particular provision of our Bylaws or {docs_abbrev} is unfair, not in our members’ interest and not otherwise justified or required by our lenders or city or the law, we can change it. Both our Bylaws and {docs_abbrev} have provisions for amendment. But we do not have the option of non-enforcement or of inconsistent, arbitrary or capricious enforcement.

As fiduciaries, we must serve all homeowners' interests, not our own. We must avoid conflicts of interest or the appearance of them. When a vote affects you personally, recuse yourself.

{legalSnippet("fiduciary/duty_of_loyalty")}

As fiduciaries, we also have a duty to exercise *due diligence* in the conduct of our members’ business. This means we are not allowed to treat our collective business as casually as some of us may conduct our personal business. We must exercise good care, as a reasonable person would in protecting others’ interests, applying generally accepted standards and practices of prudent business management.

{legalSnippet("fiduciary/due_diligence")}

### You are obligated to study and investigate to ensure decisions are informed

Decisions cannot rest on impressions, intuition, or personal values alone. {ifThen(state == "California", "California Corporations Code Section 7231 requires", "Directors must demonstrate")} *due diligence* through reasonable investigation. Failure invites personal liability.

When facing unfamiliar issues, we can consult members with relevant expertise—business management, accounting, construction, or HR. We demonstrate due diligence by relying on such advice or consulting appropriate professionals: attorneys, accountants, or engineers.

![](images-md/due-diligence.jpg){width=90% position=center cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=plain cap_label_style=plain adjust_frame_ht=-2}

### You are obligated to inform yourself of our documents and applicable laws

Failure to meet any of our obligations may get us into trouble. Lawsuits are not uncommon in homeowners associations, particularly if poorly run or neglected. We do carry liability insurance for board members but a suit may impact premiums and be quite costly in other ways, and there are exclusions in our policy.

When in doubt about your obligations as a Board member, consult our {docs_abbrev} or Bylaws or applicable laws easily assessable online. {ifThen(state === "California", "By the end of their fourth year, Directors are expected to have read and be familiar with the Davis-Stirling Act (beginning at Civil Code Section 4000) and Corporations Code for non-profit mutual benefit corporations beginning at Corporations Code Section 7210. ", "")}

When a significant legal question arises, the President or authorized Board member should consult our attorney. Whoever attends should distribute a summary to the Board. (For sensitive matters, our attorney may advise against written records, as documents outside his office may be subpoenaed and misinterpreted.)

Budget for these consultations under *Legal Services* or *Professional Services*.

## The social environment

### The mini-government dilemma

Some homeowners expect the Board to operate like neighbors informally solving problems together. This misconception can create tension when directors find themselves in a position where they must enforce rules uniformly. We address this challenge through:

* fairness
* education
{ifThen(!hasText(mg_type, "self"), "- administrative insulation")}
* participation

### Fairness

Board members must always remain sensitive to issues of fairness — in a legal sense, political sense and social sense.

*Legally,* our actions must be defensible, consistent with law, reasonable, and uniformly applied. Published rules, standards, and policies strengthen our position. Have your attorney periodically review rules and enforcement procedures to ensure compliance with {state} law.

*Politically,* maintain a healthy Board/homeowner relationship. The Board will need member support in the future—for lawsuits, amendments, or committee participation. A gentle, informative first approach usually works; most reasonable people cooperate once they understand the issue.

*Socially,* create rules that feel fair to you personally—the kind of environment where you'd want to live—while honoring collective obligations.

### Member education

Upset residents often misunderstand their rights and the Association's authority. Patient, diplomatic listening resolves most issues without escalation. Emphasize the *why* behind rules, not just the *what*. Frame Bylaws and {docs_abbrev} as tools that balance individual and collective interests—tools that protect everyone.

We can educate our members through

* our newsletter.
* our website.
* our Residents’ Handbook.
* notices and letters.
* how we relate to homeowners at meetings.
* our committees.
* neighbor-to-neighbor conversations.

Our newsletter and our website are our principal means for this. They are the face of our association — the only face many members will ever see. These important communication tools are discussed more completely under *Newsletter & Website Committee* in the Committees Handbook section.

{ifThen(!hasText(mg_type, "self"), "#### Administrative insulation\n\nWe have some degree of insulation through our professional " + mg_reference + ". Having a " + mg_ref + ", the Board can concentrate objectively on the rules, standards and policies, while the " + mg_ref + " has the administrative duties, sending notices and contacting homeowners for most violations. A good " + mg_reference + " will also have diplomatic skills to resolve problems amicably and without further involvement by the Board.")}

### Participation

Participation—attending meetings, volunteering, joining committees, or running for the Board—strengthens the association. Involved homeowners feel invested, contribute ideas, share the load, develop skills for future roles, and become candidates for Board and committee positions.

Promote participation actively—during and after your term. Encourage newcomers, support current volunteers, and recognize retiring members. *Recognition and thanks are our only currencies.* Honor contributions at the Annual Meeting with awards and public acknowledgment.

# Getting started

## Preparing to serve

Although Board composition changes after elections, the Association's business is continuous. New directors should prepare to continue projects started by predecessors. Before taking your seat:

- Attend a few Board meetings to learn current issues and how we operate
- Review Board minutes from the previous year
- Attend neighborhood walk-throughs to understand your physical assets
- **Read this Director's Orientation** and scan the **Topics** section.
- **Become familiar with our Bylaws and {docs_abbrev}.** Scan them for content and learn to reference them easily. Plan to know them well by the end of your first year—as a director, you are responsible for seeing they are followed.

![]({edu_org_logo}){position=float-right width=30%}

Review {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev + " periodicals for articles on HOA management best practices and new laws. (If you're not receiving them soon after joining, ask our " + acting_secretary + ".) ", "directors' educational publications. ")}Attend at least one educational seminar or webinar—these reveal the complexity of HOA management and provide immediately applicable knowledge.

### Your first 90 days

Use this checklist to find your footing without feeling overwhelmed. None of it requires you to be an officer or to have prior HOA experience.

**First 30 days**

- Attend your first Board meeting; introduce yourself; listen more than you speak.
- Meet the President and {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "the Treasurer")} for an informal walk-through of current priorities.
- Read the *orientation* portion of this handbook (you're already doing it).
- Skim the most recent year of Board meeting minutes and the current [Activity Tracking Report](#activities_tracking_rep).
- Walk the property with someone who knows it — ideally a Grounds & Maintenance Committee member.

**Days 30–60**

- Read our Bylaws and {docs_abbrev} once through. Mark sections you don't fully understand; ask a returning director.
- Sit in on at least one committee meeting that interests you.
- Read the most recent monthly Treasurer's report and ask any questions while it's still fresh.
- {ifThen(valueExists(edu_org_abbrev), "Attend an " + edu_org_abbrev + " webinar or read a recent " + edu_org_abbrev + " article on a topic relevant to our community.", "Read at least one article from a director's-education source on a topic relevant to our community.")}

**Days 60–90**

- Volunteer to serve as Board liaison to a committee, or to take on a small project.
- Read the [*Financial management and reserves*](#financial_management) chapter and the most recent reserves study.
- Read the [*Ethics — Conflict of interest*](#ethics_conflicts) chapter and disclose any potential conflicts to the Board.
- Identify one improvement you'd like to champion during your term.

By the end of your first year, you should be comfortable with our Bylaws and {docs_abbrev}, our budget and reserves position, and our enforcement procedures. You don't need to memorize anything — you need to know where to find it.

## Board meetings{keep_with_next=6}

### Prepare

Before each meeting, review materials and research pending issues so you're ready to vote. Contact the President to add topics to the agenda. For important topics, share written analysis with Board members a few days early. This preparation keeps meetings efficient and productive.

### Attend!

Once you’re on the Board, please try to attend all Board meetings. Occasionally you may have to miss one, but missing Board meetings handicaps us, limits your effectiveness, and may preclude a quorum and thus nullify a Board meeting. It isn’t fair to other Board members or to the membership at large.

{legalSnippet("election/quorum")}

### At the meeting

![](images-md/meeting-with-cat.jpg){width=50% position=float-right  adjust_frame_ht=-2}

Keep to the agenda. By law, we cannot act on any matter not placed on the agenda.

Board meetings are business, not social gatherings. Stay collegial, but don't compromise sound decisions to avoid hurt feelings. *Bad ideas remain bad ideas.* Respectfully voice disagreement and propose alternatives; call for a vote if compromise would be detrimental. After meetings, resolve any tensions privately so they don't damage Board relationships or objectivity.

Energetic debate is healthy, but most productive when you **know your facts** and defer decisions when more research is needed; **argue responsibly** and accept scrutiny of your positions without taking it personally; **cooperate** toward collective success rather than individual wins; and **listen** to others' expertise—everyone brings different strengths.

### Meetings must be *open* and our business *transparent*

Transparency laws require proper notice for all meetings. {ifThen(state === "California", "California Civil Code 4935", "State law")} and our Bylaws permit closed executive sessions only for specific topics: litigation, contracts, member discipline, personnel matters, or assessment payment disputes. Directors cannot arbitrarily close meetings. Minutes of all open meetings must be recorded and available to members.

{legalSnippet("open_meeting/executive_session")}

{legalSnippet("open_meeting/minutes_requirement")}

### Support each other

Board support sustains energy and productivity. When a colleague faces an unfair verbal attack from a frustrated homeowner, speak up—a calm, factual correction from someone other than the target carries real weight. Stay open to legitimate criticism, but Board members are not obligated to absorb abuse.

Commendations cost nothing and extend volunteer service. *Find every opportunity to congratulate and thank.*

### Electing officers

Officers are normally elected after Board election results. But whenever there's a significant Board change, consider reopening all officer positions—reassigning roles to best-qualified directors regardless of who held which title before.

{legalSnippet("election/candidate_eligibility")}

Avoid traditions like automatically elevating the Vice President to President. HOA Boards change frequently; elect whoever is best-equipped for each role, not necessarily whoever is *next in line*.

### Officer roles at a glance

You may not be an officer your first year — most new directors aren't. But it helps to know who does what so you can route questions and offer help. Here's the short version:

- **President — CEO.** Sets direction, runs meetings, principal liaison{ifThen(!hasText(mg_type, "self"), " with our " + mg_reference, "")}, and keeps the Board on track.
- **Vice President.** Stands in for the President when needed and takes on projects as they arise.
- **Treasurer — CFO.** Oversees finances: reviews invoices, monitors statements, leads budget preparation, and reports at meetings.
- **Secretary.** Records and archives meeting minutes, resolutions, policies, and other important Association documents.
- **All directors.** Every director, officer or not, may chair or serve on a committee, act as a Board liaison to one, and volunteer for projects.

For full month-by-month duties, inventories transferred between outgoing and incoming officers, and what to expect of each role, see [*Directors' Duties*](#directors_duties) in [*Directors' Topics*](#directors_topics).

## Our Management Assets

### Our written management tools

Over time, experienced Board members have built management tools—reserves spreadsheets, tracking procedures, policy documents, newsletters, websites, committee charters—representing thousands of dollars in institutional knowledge.

These are all important management *assets.* Discard or ignore them at great cost. Maintain them by using them regularly, evaluating their effectiveness, and updating as needed.

- **Directors’ Handbook** — This is the document you are reading. It is a distillation of the *must-know* information for Board members.
- **Activity Tracking Report** — Our most important [control document](#activities_tracking_rep) for ensuring that tasks assigned to volunteers and management are followed through to completion. It is reviewed at every Board meeting. See the [Activity Tracking Report](#activities_tracking_rep) chapter under [*Directors’ Topics*](#directors_topics) for a full description and example.
- **Periodic Events Calendar** — This is a list that helps to ensure we don’t forget activities that should happen on a regular basis, such as beginning our annual budget preparation or appointing our Nominating Committee. The [Periodic Events Calendar]{#example_calendar} is located in its own section of this Directors’ Binder. If you think of any such activity that isn’t yet on the Periodic Events Calendar, write it in.
- **Residents’ Handbook** — This is our primary orientation tool for all members about their Association. It includes an orientation, general information about who to call for what, answers to frequently asked questions, rules, architectural standards and other useful information.
- **Newsletter** — This is the primary tool for communicating regularly with membership. For many, this is the *face- of our association. It includes notices, announcements, contact information and articles to educate our members about our association and how it works. (See the charter for the Newsletter & Website Committee.)
- **Website** — This, also, is the *face* of our association. In addition to duplicating some of the newsletter functions, it lets us provide convenient access to forms, policies, architectural standards, our governing documents and other resources. (See the charter for the Newsletter & Website Committee.)
- **Written policies** — Written policies allow us to establish and uniformly apply the standards and manner in which we regulate our affairs. Having *written and published* policies helps to ensure consistency, fairness and make our actions more legally defensible.
- **Committee Handbook and Charters** — Located within this Directors’ Binder, committee charters define and describe the purpose of each committee. *Every* significant committee should have a charter. A charter may also suggest activities; this can be very helpful when a new committee is formed and to orient new committee members who may find example activities helpful.
{ifThen(valueExists(edu_org_abbrev), "- **" + edu_org_abbrev + " periodicals and directors' guides** — The " + edu_org_abbrev  + " periodicals contain interesting, valuable articles on managing a homeowners association. As a director, you should receive this. If you do not soon after joining the Board, let our " + acting_secretary + " know.\n\n")}
- **Reserves Funding Analysis** — Our Reserves Funding Analysis helps us to track remaining life for our common assets physical components, giving us visibility into future funding requirements and helping us to properly allocate to reserves accounts when preparing our annual budget.
- **Preventive Maintenance Plan** — This is a plan, prepared and overseen by our Grounds and Maintenance Committee, for maintaining our common physical assets. This may include preparing an inventory of the major physical components and development of checklists describing maintenance tasks and required attention frequencies, to be used by our maintenance contractors. Periodically, we may engage outside professionals to study our physical assets and to assist in the development of such a plan.
- **Various forms and letter templates** — These include the set of {arc_name} forms, *Courtesy Reminder* and *Vehicle Violation* notices, the *Request to correct condition*, and various letter and notice templates. Most all of these are available in computer files for easy modification and maintenance. Examples of some of these appear under [*Directors’ Topics*](#directors_topics) toward the back of this section. Although the content of a form or letter template may not *appear* to be particularly important, many were very carefully crafted to include information that we learned was necessary. Some include very subtle, yet important language or information that protects us legally. If you change a letter or form, keep this in mind.

### Our experience resources — valuable institutional knowledge{keep_with_next=8}

#### Former Directors

![Former directors, committee members and our manager represent a wealth of institutional knowledge.](images-md/institutional-knowledge-in-vault.jpg){width=50% position=float-right  adjust_frame_ht=-2}
Former Board and committee members are a valuable, often-overlooked asset. Our Board Advisory Committee charter (in the Committees Handbook) formally draws on their experience. Call on those at meetings with experience in the topic being deliberated.

{ifThen(!hasText(mg_type, "self"), "#### Our " + mg_reference + "\n\nOur " + mg_reference + " is one of our most valuable experience resources. A primary reason we contract with a " + mg_ref + " is the continuity their knowledge provides Board-to-Board, year after year. They have worked through far more issues than any of our directors will ever see. Ask their opinion often. (See the dedicated chapter on our " + mg_reference + " later in this handbook.)")}

#### Our committee resources

With {num_homes} {dwelling_type}s, {assn_name} has substantial talent available for projects and committees. Don't hesitate to knock on doors to recruit it.

Appointing volunteers isn't enough—talent must be managed. Managing committees effectively means:

- providing committees with a written charter that gives clear purpose, direction and authority.
- ensuring each committee has the resources it needs to accomplish its charter.
- appointing a Board member liaison for each committee to ensure good Board/committee communications. (In the absence of such an appointment, the President should fulfill this function.)
- providing visibility of committee activities through the newsletter and website and the committee’s presentation at our Annual Meeting.
- thanking committee members publicly through the newsletter and website and through our awards program at our Annual Meeting. (See the charter for our Awards Committee in the Committees Handbook section.)

Helping volunteers serve successfully on committees benefits all of us by their direct contributions, their education about how {assn_name} operates and by making them better prepared as possible future Board members.

A more complete discussion on getting and keeping committee volunteers, as well as committee charters, is located in the Committees’ Handbook section of this Directors’ Binder.

### Use these assets!

Every Director should be aware of this wealth of management assets — written tools as well as our experienced members. Use them! The President has the primary responsibility to be familiar with what and where they are. Most are documented here in the Directors’ binders and in computer files, convenient for periodic updating and republishing.

*Let’s build upon what we have rather than keep reinventing the wheel — to keep {assn_name} moving forward rather than in circles. Let’s make constructive use of our written management tools and experience resources.*

![](images-md/divider-decoration.svg){width=100px fill=accent-dark}

<hr>

\newpage

# Using this handbook

## Why this handbook matters

![](images-md/Kit case 750 transparent.png){width=40% position=float-right cap_text_style=italic}

Every successful business has documented policies, guidelines, rules, and procedures. Without them comes confusion, decline, and failure. Think of this handbook and related documents as your homeowners association *Directors’ Survival Kit*.

As with any business, many disciplines are involved in running a community association — project management, accounting, construction, horticulture, pest control, government, and law — and a broad range of skills: planning, problem-solving, facilitating, organizing, delegating, motivating, diplomacy, human resources, and negotiating, among others. This handbook is not a comprehensive *everything-you-need-to-know* source for managing an association. What it *does* provide is a practical orientation for directors and a framework for applying those disciplines and skills.

## You are an author of this handbook

This is a living document. So that we can build upon what we’ve learned rather than reinvent the wheel, you are encouraged as a Board member to write in additions and changes as you learn new lessons. Periodically, give a copy of your suggested changes to the President or other designated editor for consideration in an updated version. The text for this handbook is in a computer file, so is easily changed.

## Maintaining your Director’s Binder

While serving on the Board, place final versions of policies and important resolutions into the *Policies* section after they are passed, so they become part of our permanent record and are observed by future Boards. *Do not* file documents of a transient nature into the binder — minutes, agendas, or manager’s reports; our {ifThen(!hasText(mg_type, "self"), "Secretary and " + mg_reference + " keep", "Secretary keeps")} sets of those records.

When you retire from the Board, please return your binder in good order to the President or Secretary for use by a future director.

## Keeping up with industry developments

![Keeping apprised of developments in the industry via membership in a CID educational organization like this is essential for director fiduciaries.]({edu_org_logo}){position=float-right width=45% cap_text_style=italic}
Educational organizations serving the common interest development industry provide essential support to directors. Membership typically includes articles, seminars, events, and publications on community association management. {ifThen(valueExists(edu_org_abbrev), "Examples include the highly respected " + edu_org_abbrev + " (" + edu_org + "). Your area may have similar organizations.")}

As a fiduciary, you’re obligated to exercise informed oversight. These organizations’ periodicals help you stay current on accepted practices and new laws affecting homeowners associations. (If you do not begin receiving such periodicals soon after joining the Board, ask our {ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary")} to ensure we remain members and that the organization has contact information for our directors.)

A tabbed section is included in this Director’s Binder for such material, entitled *CID/HOA Industry.*

## Conflicts in authority

This handbook is subordinate to the {docs_abbrev} ({docs_name}), Bylaws, other governing documents of {formal_name}, and city and state laws. Where inconsistencies exist, federal, {state_abbr}, county, {city}, {docs_abbrev}, and {assn_name} rules take precedence, in that order. Have this handbook reviewed by your attorney every two to four years and whenever planning substantive changes.

## Important notice of reliance

This handbook reflects the experience of current and former Board and committee members of {assn_name} and other community associations, offered as lay perspectives on community association management. Contributors are not legal, accounting, or other professionals. Consult appropriate professionals as part of normal operations, and do so before implementing major changes.

![](images-md/divider-decoration.svg){width=100px fill=accent-dark}

<hr>

\newpage

[]{#directors_topics}

{style size=24pt weight=bold}Directors’ Topics

# Directors' topics introduction

In the previous orientation section, you read an overview of our responsibilities as directors.

In this section you will learn about some of the *specific* ways that we, as a Board, manage {assn_name}. This section is our way of passing on to succeeding Boards the actual *how-to* information — the nuts n’ bolts methods we’ve developed and refined over the years. Some topics discussed include

- Duties of officers and directors
- Regular meeting agenda
- Activities Tracking Report
- Annual meeting
- Annual report
- Financial management and reserves
- Insurance
- Architectural review
- Vendor management and capital projects
- Ethics and conflicts of interest
- Records retention and member access
- Dispute resolution (IDR and ADR)
- Hybrid and virtual meetings
- Emergency preparedness
- Rules enforcement
- Our {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}

We can add additional topics to this section as we learn new lessons.

\newpage

# Directors’ Duties{#directors_duties}

This is one allocation of duties that has worked well with other associations. Based on our own experience, we may change these duties from time to time.

## President — CEO

### General

Someone must be responsible for seeing that it all works. That’s the President. The President sets the course and, more than any other individual, influences the success of the Association. Duties of the President include:

- {ifThen(!hasText(mg_type, "self"), "Be principal liaison with the " + mg_reference + " and communicate with him or her as necessary between Board meetings.")}
- Ensure committees are appointed as needed and ensure each has a charter, objectives and the resources to meet them. Coordinate people and resources. Encourage the volunteers and monitor their progress toward objectives.
- Anticipate and plan for upcoming issues and activities.
- Monitor Association activities and ensure follow-up to completion.
- Identify problem areas and coordinate resources and processes for solution.
- Identify ways to improve our condition — to make things better than they were before.
- Promote the association within the neighborhood. Make residents feel good in being part of and participating in it.
- Enhance the image of the association outside of the neighborhood — to the city, real estate professionals and others.
- Build the team. Recruit talented people for the Board and committees—*providing the best candidates before an election is one of the most important things you will do.* Identify future leaders and include them in your activities.
- Set an example. How you lead shapes how future presidents will lead.
- Foster team spirit. Mutual support and encouragement build momentum—together any obstacle can be overcome.
- Recognize performance. Individuals—not committees or Boards—get work done. *Recognition and thanks are our only currencies. Ensure plenty is paid.*

### Monthly

Facilitate meetings. Board meetings are pivotal; this is where our course is set and most activity initiated. The tenor of your leadership is apparent here. For many who attend, how you run the meetings is an indication of the quality of your leadership in all association activities.

These are some things you can do to keep meetings moving and productive:

- Prepare a specific agenda before each meeting — not just "Call to Order, Unfinished Business, New Business." Draw from the Activities Tracking Report, Periodic Events Calendar, ongoing projects, and member requests.{ifThen(!hasText(mg_type, "self"), " Consult the " + mg_reference + " for additional items.")} Keep a running list between meetings. (An [example agenda](#example_agenda) is in [Directors' Topics](#directors_topics).)
- Delegate complex or time-consuming topics to committees or schedule separate meetings as needed.
- When placing a problem on the agenda, also propose a solution. Encourage other Board members to do the same. Even if the proposal isn't adopted, it seeds discussion and prevents the inefficiency of drafting policies or letters on the spot — which often produces a poor result and an unnecessarily long meeting.
- Be familiar with the rules of procedure we have adopted for meetings. Occasionally, it may be necessary to invoke a rule to resolve a procedural question or to help maintain control of a meeting.
- {ifThen(!hasText(mg_type, "self"), "Meet with the " + mg_ref + " mid-way between Board meetings to track the Activities Tracking Report. ", "Review the Activities Tracking Report")} at least once {ifThen(num_homes < 20, "monthly", ifThen(num_homes > 450, "weekly", "every 2-3 weeks"))}.
- Maintain the Periodic Events Calendar. Bring events upcoming on the calendar to the attention of the Board as necessary. Have upcoming calendar entries placed onto the Activities Tracking Report if appropriate.
- Review the newsletter before publishing. From time to time, the newsletter may contain references to (sometimes legally) sensitive issues. Since it is the communications arm of the Board, we are responsible for its contents; the President should review it to ensure that it treats those issues carefully.
- Be familiar with the content of our website.

### Quarterly

Review and update the escrow disclosure letter — the document sent to prospective buyers disclosing litigation or major facility issues as required by {state} law.{ifThen(!hasText(mg_type, "self"), " Forward any changes to our " + mg_reference, "")} for the escrow materials file.

Below is a month-by-month schedule of activities typically requiring the President's attention.

### As Needed

- Represent the association when working with outside parties, such as contractors, the city and our attorney.
- Ensure standing and ad-hoc committees are appointed as necessary. Draft volunteers onto those committees or for special projects. From time to time it also may be necessary for the Board to remove volunteers from committee positions.
- Visit and welcome new homeowners. Make them feel welcome, explain how everyone contributes to managing {assn_name}, provide them with a copy of the Residents’ Handbook if they don’t already have one and invite them to attend meetings. A warm, favorable first impression may have lasting impact on their relationship with the association and their willingness to contribute.
- When residents complain about each other, an informal private conversation with each party often resolves the issue without Board involvement—which risks precedents, liabilities, and unpleasantness. The President, or someone with diplomatic skills, should handle minor conflicts this way first.

### President’s Inventory

The following items should be transferred from an outgoing President to an incoming one:

- Records: {ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " maintains a complete off-site record set; the President maintains a working set for on-site access.", "The President maintains a complete set of Association financial records.")} Transfer active files to the incoming President; move inactive records to the Secretary for archiving.
- Master key ring with keys to all common area facilities.
- Key to irrigation control box.
- Key to padlocks on the common area breaker boxes.

## Vice President

The Vice President runs meetings and assumes presidential duties when the President is absent or unavailable. As with all Board members, the VP should also volunteer for other tasks and projects as they arise.

## Treasurer — CFO

The Treasurer oversees the financial affairs of the Association:

### General

{ifThen(!hasText(mg_type, "self"), "Once or twice each month, our " + mg_reference + " will send you vendors' invoices along with checks already made out to them. Review and sign the checks, then deliver them to the President to review, sign and mail. ", "Once or twice each month, examine each vendor's invoice and make out a check for payment. ")} In reviewing each invoice:

- Verify that the check amount is the same as the invoice amount, or reconcile any difference.
- Verify that the invoice amount is in line with what we agreed upon or expected from the vendor, or reconcile any difference.
- Verify the check amount is being posted to the correct account, for example, if we are paying to replace an outdoor light, ensure it is being posted to our Lighting Repairs account rather than to an account like Office Supplies.
- Verify that we haven’t been double-billed and that a check hasn’t already been paid.
- {ifThen(!hasText(mg_type, "self"), "If you note a problem with a check or bill that you can’t figure out, contact the " + mg_reference)}
- If you note a problem with a check or bill that you can’t figure out, contact the {mg_reference} for an explanation.
- Provide financial control by reviewing monthly statements and cash journal for correct allocation to accounts, double billings, and other discrepancies. {ifThen(!hasText(mg_type, "self"), "Work with the {mg_ref} to resolve any problems.")}
- Provide analysis of trends in expense and reserve accounts activity and keep an eye on budget versus actual.
- Initiate and ensure completion of annual budgeting process.
- Review audit report.
- Provide visibility of our financial affairs through newsletter and website articles and reports at Board meetings and the Annual Meeting in {month_annual_meeting}.
As with all Board members, the Treasurer should also volunteer for other tasks and projects as they arise.

### Monthly

- Ensure copies of paid bills, financial statements, audits, and other important financial documents are filed in the Treasurer’s records and that the files remain up-to-date.
- Review current statements and cash journals for discrepancies.
- Report on these affairs at regular meetings.

### Treasurer’s Inventory

{ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " is responsible for maintaining a complete set of Association records off site. For backup as well as for convenience for on-site access and analysis, the Treasurer is responsible for maintaining a set of records as well.", "The Treasurer is responsible for maintaining a complete set of Association financial records.")} If you become our Treasurer, please coordinate with the outgoing Treasurer to transfer to you one or more boxes of records, which include:

- Our budget
- Financial statements
- Disbursements journals
- Copies of vendors’ invoices
- Copies of CD and other bank statements
- Other records relevant to our finances.

Monthly, you will receive {ifThen(!hasText(mg_type, "self"), "from our {mg_ref} the latest journals, ")} statements and invoices. File them in the appropriate folders. Annually, or as they fill up, start new folders. Please keep them neat and organized for our next Treasurer!

## Secretary

### General

- Take notes and produce meeting minutes for meetings in the absence of the property manger.
- Be responsible for recording and archiving all important association documents such as rules, policies, resolutions and ballots.
- You may be asked by the President to maintain the [Activity Tracking Report](#activities_tracking_rep).
{ifThen(has_seal, "- Be the keeper of our " + formal_name + " corporate seal.")}

As a Board member, the Secretary should also expect to volunteer for other tasks and projects as they come up. Distributing the load among all Board members and other volunteers helps to keep tasks manageable for everyone.

### Bimonthly

Ensure that copies of each of the following and other important documents are placed into the Secretary’s files and that those files are kept up-to-date:

- regular meeting minutes
{ifThen(!hasText(mg_type, "self"), "- " + mg_ref + "'s reports\n\n", "")}
- the current [activity tracking reports](#activities_tracking_rep)
- resolutions
- policies
- copies of all newsletters. (We should have a copy of every newsletter we’ve ever published.)
- a copy of every Association mailing, including letters, ballots, etc.
- other important documents

As each important new resolution and policy is passed and printed in final form, provide copies to Board member and instruct them to place them into the Policies section of this Directors’ Binder. This will ensure that important policies will not become lost and forgotten by future Boards.

**If requested by the President:** Maintain the Activities Tracking Report—prepare an updated, priority-sorted copy monthly and bring it to each Board meeting. Mark items as completed.

### As-Needed

- Prepare and help distribute announcements and notices.
- Take minutes at meetings{ifThen(!hasText(mg_type, "self"), " when the {mg_ref} isn’t present")}.

### Secretary’s Inventory

{ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " is responsible for maintaining a complete set of Association records off site. For backup as well as for convenience for on-site access and analysis, the Secretary is responsible for maintaining a set of records as well.", "Our Secretary is responsible for maintaining a complete set of Association records.")} Should you become our Secretary, please coordinate with the outgoing Secretary to transfer to you these items and records:

- Minutes of Board meetings
{ifThen(!hasText(mg_type, "self"), "- Copies of " + mg_ref + "’s reports presented at each Board meeting")}
- All newsletters we have ever published
- Copies of all letters and notices we have ever sent to members
- Copies of key correspondence (letters to members, vendors, etc.)—noting that the President{ifThen(!hasText(mg_type, "self"), " and {mg_reference}")} also maintain files.
- The {assn_name} corporate seal (if we have one). You may wish to use this to emboss important documents, such as amendments or ballot tally sheets. You may also wish to emboss gold foil seals to place on certificates of appreciation that an awards committee prepares for valued volunteers. We present such certificates at our Annual Meeting in {month_annual_meeting}.

Many of these records—especially newsletters, correspondence, and notices—serve as legal evidence that notice requirements were met. Keep everything neat and organized for your successor.

## All directors

Every Board position is an important one. A director not serving as an officer may chair or serve on one or more committees and volunteer for special tasks and projects as they come up. Distributing the load among all directors and other volunteers helps to keep tasks manageable for everyone.

Any director may be asked by the President or Board to serve as a liaison for one of our committees. (See the Committees Handbook section of this binder.) This is a very important function; the success of a committee may depend upon you.

As liaison with a committee, you will be its principal contact with the Board. You will be responsible to

- ensure the committee has a copy of its charter.
- ensure it has the resources it needs.
- ensure Board requests for committee action are relayed to the committee and that its requests are brought back to the Board.
- energize and encourage the committee and demonstrate Board support for their activities.
- make the Board and Awards Committee and the Newsletter & Website Committee aware of special contributors deserving acknowledgment and recognition in the newsletter and on the website and at the Annual Meeting.

\newpage

# Regular meeting agenda

The regular Board meeting is our core direction-setting activity. Homeowners judge our effectiveness partly by how well we run it. The President conducts each meeting against a prepared agenda—staying on it keeps meetings efficient and prevents time wasted on issues that should have been researched beforehand.

Included below is an example agenda. Parts of it include

**Call to order** — Calling the meeting to order at the scheduled time (or as soon as a quorum is present) establishes to everyone that meetings will start on time. Otherwise Board members may learn it is okay to arrive late, and meetings will tend to start later and later.

**Approval of minutes** — Minutes should be distributed by the {ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary")} within two weeks of a meeting. Directors should review them, submit corrections promptly, and arrive at the next meeting ready to approve. Do not read minutes for the first time at the meeting.

**Open forum** — Including this section reinforces our image as being open and interested in participation by members at our meetings, while strictly limiting such discussion to five minutes, thus protecting meeting continuity.

**Treasurer’s report** — Our treasurer highlights any significant operating expenses and reserves draw, any unusual conditions or trends and the status of our finances.

{ifThen(!hasText(mg_type, "self"), "**Manager's report** — Our " + mg_reference + " reports on all significant management activites, important correspondence and notices, bid results, progress on projects, etc.")}

**Other committee reports** — This is where other committees report on their activities. Identify each reporting committee on the agenda by name. We try to give their participants visibility, thank them and validate their contributions.

**Activities Tracking report** — This [control document](#activities_tracking_rep) tracks tasks assigned to volunteers{ifThen(!hasText(mg_type, "self"), " and our {mg_ref}")} so nothing drops through the cracks. It lists maintenance items, project assignments, and management tasks with priority, owner, and target dates. Keeping it on every agenda ensures regular review—and the certainty of review has a way of getting things done.

**Unfinished business** — Historically this has been referred to as *Old* business. Much unfinished business may already have been addressed under {ifThen(!hasText(mg_type, "self"), mg_reference + "s and ", "")} other committee reports earlier. Remaining unfinished business items may be discussed at this point.

**New business** — Some new business items may already have been addressed in earlier reports. Remaining new business items may be discussed at this point.

**Adjournment**

**Policy of member participation at Board meetings** — State your member participation policy clearly to prevent misunderstandings{ifThen(num_homes > 150, " in an association of " + num_homes + " " + dwelling_type + "s", "")}. {ifThen(num_homes < 75, "With only " + num_homes + " " + dwelling_type + "s, the President may use more discretion, but the", "The")} Board may not act on matters introduced the same evening. Publish this policy on your website and in the newsletter periodically.

We may wish to include on the agenda, either regularly or occasionally, a reminder of refreshments after the meeting. (See charter for our Social Committee.) This provides an opportunity for attending members to visit with us and other neighbors afterwards in a more relaxed, social setting.

___
\newpage

## Agenda

![](images-md/Example-sticker-200.png){width=80px position=float-right}\  

**Agenda — Regular Meeting of Board of Directors**{#agenda_reg_mtg style align=center size=1.2em}

{formal_name}{style align=center}\
[Date and Time]\
[Address of meeting or meeting site login information]

<br>

1. Call to Order 

1. Approval of Minutes

1. Open Forum (for visiting members with a brief item of 5 min. or less. Other items should be submitted for inclusion onto the meeting agenda by one week prior to a meeting.

1. Treasurer’s Report

1. [Other committee reports go here]

{ifThen(!hasText(mg_type, "self"), "1. " + mg_reference + "s Report")}

1.  Activities Tracking Report Review

1.  Unfinished Business

1.  New Business

1.  Summarize pending Website/Newsletter announcements

1.  Adjournment

___

<br><br><br>

Attendees:  Welcome to a meeting of our Board of Directors! An *open forum* will take place at the beginning of our meeting to provide an opportunity for any attendee to speak for up to 3 minutes on any association-related topic. Please understand, by {state} statute, directors are not allowed to make decisions upon a topic not already on the agenda. Once the open forum portion is over, only directors may participate unless the president calls upon a non-director, for example, a committee member, former director or other volunteer with specific knowledge relevant to the topic being discussed.

___
\newpage

# Activities Tracking Report{#activities_tracking_rep}

This very important control document is used to ensure tasks assigned to volunteers and management are accomplished and objectives and projects are followed-up on.

The Activities Tracking Report is a list that includes maintenance items, projects assigned to individuals and committees, and management tasks to be completed. It includes the status for each activity such as priority, who’s responsible for completing, date first entered onto list, and objective completion date, if appropriate. Items on the list are marked-off as completed.

As each item is completed, it is moved under a “Completed” heading, until the report is again updated the following month. This has the effect of providing positive feedback on progress down the list. It provides some visibility and recognition for those who have completed assigned projects and tasks.

The example report included here may be shorter than what we can normally expect.

An updated copy of the Activities Tracking Report should be distributed before every Board meeting and should be reviewed at *every* Board meeting. The certainty of public review has a way of getting things done.

___
\newpage

## Example Activities Tracking Report

![](images-md/Example-sticker-200.png){width=70px position=float-right}\  

**{assn_name} Activities Tracking Report — [Date]**{style align=center}\

<br><br>

| ***#*** | ***Priority*** | ***Orig.*** | ***Target*** | ***Who*** | ***Description*** |
| :- | :---: | :----- | :----- | :------ | :--------------- |
| | 1=high 10=low | | | | |
| | | | | | ***Current*** |
| 1 | 3 | 5/13/{new Date().getFullYear()} | 6/15/{new Date().getFullYear()} | Sarah | Have exterior light fixtures and electrical boxes painted |
| 2 | 3 | 5/13/{new Date().getFullYear()} | 6/15/{new Date().getFullYear()} | Jim & Kevin | Locate source of replacement mailboxes to fit current mailbox standards. |
| 4 | 4 | 5/13/{new Date().getFullYear()} | 5/22/{new Date().getFullYear()} | Sarah | Send "Final notice to correct condition" to 417{ifThen(home_or_townhome === true, " Windmill Lane", "")} |
| 6 | 4 | 5/13/{new Date().getFullYear()} | 7/8/{new Date().getFullYear()} | Sarah | Establish budget expense account for {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev + " membership dues plus nominal amounts for educational events and publications.", "directors' educational publications and events attendance.")} |
| | | | | | |
| | | | | | ***Standing*** |
| 19 | 3 | | 1 wk prior to ea. mtg. | Sarah | Need to deliver board packets by weekend prior to meetings. |
| 20 | 5 | | as needed | Sarah | Follow-up on at least 60-day basis for all unanswered demand/request letters. |
| 21 | 5 | | monthly | Sarah + G&M Cmtee. | Walk-through inspection of neighborhood |
| | | | | | |
| | | | | | ***Completed*** |
| 22 | 5 | | | Sarah | Deck constructed without {arc_abbrev} application. Get {arc_abbrev} application from 340{ifThen(dwelling_type === "home" || dwelling_type === "townhome", " Windmill Lane", "")}. |
| 23 | 5 | | 3/10/{new Date().getFullYear()} | Sarah | Lamps 28, 29, 34 out. Replace. |
| 24 | 3 | | 5/1/{new Date().getFullYear()} | Sarah | Dead plants at 147{ifThen(home_or_townhome === true, " Wildflower Lane", "")} still not removed or replaced. Send notice if not corrected by 5/31. |
___
\newpage

# Financial management and reserves{#financial_management}

Sound financial management is among the most important responsibilities of a Board of Directors. The financial health of {assn_name} directly affects the condition of our common areas, our ability to fulfill legal obligations, and ultimately the property values of every {dwelling_type} in our community. This chapter provides an overview of our financial structure and the key practices we use to manage it well.

## Our financial structure

![](images-md/dues-to-operations-and-reserves.jpg){width=60% position=float-right cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=plain cap_label_style=plain  adjust_frame_ht=-1}

Our finances are divided into two distinct pools, each serving a different purpose.

**Operating funds** cover the recurring costs of running the Association: landscaping, utilities, insurance, {ifThen(!hasText(mg_type, "self"), "management fees, ")}administrative expenses, and routine maintenance. Operating funds are replenished each month by the regular assessments collected from members.

**Reserve funds** cover the cost of repairing, replacing, or restoring major components of our common areas — pavement, fencing, roofing, irrigation systems, lighting, and so on — that wear out over time and require periodic large-scale expenditure. Reserves are funded by a portion of the monthly assessment *set aside specifically for this purpose*.

It is tempting — and legally questionable in many states — to treat reserve funds as a surplus or a buffer for operating shortfalls. They are not. Failing to fund reserves adequately is one of the most serious fiduciary failures a Board can make, and it is a condition that lenders and buyers scrutinize carefully when {dwelling_type}s change hands.

## Our annual budget

Each year, the Board must adopt a budget for the coming fiscal year. The Treasurer is primarily responsible for this process, {ifThen(!hasText(mg_type, "self"), "working closely with our " + mg_reference + ", ")} and preparation should begin early enough to allow time for Board review, any required member notice period, and adoption before the new fiscal year begins.

{ifThen(state === "California", "California Civil Code § 5300 requires that our annual budget disclosure package — including the pro forma operating budget, the current reserve funding plan summary, and the required Level I or Level II reserves summary — be distributed to all members at least 30 to 60 days before the start of each fiscal year.")}

{legalSnippet("assessments/regular_assessment_procedures")}

A sound budget process includes:

- **Review of actuals** — Compare each prior-year budget line against actual expenditures. Unexplained variances should be investigated before rolling numbers forward.
- **Vendor contract review** — Confirm current contract amounts and anticipated increases, and solicit bids where contracts are expiring.
- **Reserve contribution** — Determine the required annual deposit to reserves based on the current reserves study (see below). This is not discretionary; it is the amount necessary to keep reserves on a sound funding trajectory.
- **Assessment calculation** — Divide total projected operating costs plus reserve contributions by {num_homes} {dwelling_type}s to arrive at the required monthly assessment per unit. If an increase results, apply any advance notice requirements under our governing documents and {state} law before the new rate takes effect.

{legalSnippet("assessments/assessment_increase_rules")}

### Annual budget format

You'll notice the main budget table below is followed by two pie charts, important for illustrating at-a-glance breakdown of how money is spent.

Should we ever acquire additional assets such as carports, private roads, gates, elevators, or special mechanical systems, we should add dedicated lines for their recurring operating and repair costs, and ensure corresponding reserve components are included in the reserves study.

(The format below does not contain real data but is illustrative only to show recommended formatting of a real operating budget and reserve transfer schedule. As it is only an example, the data is based upon these assumptions: Homes={num_homes}; Monthly dues per home={dues_monthly}; {new Date().getFullYear()}-{new Date().getFullYear()+1} Assessment revenue estimate ={commafy(num_homes * dues_monthly * 12)}; Budget target={commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12))})

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

{new Date().getFullYear()}-{new Date().getFullYear()+1} Annual Budget{style align=center size=1.2em weight=bold}

| EXPENDITURES | Budget Monthly {new Date().getFullYear()-1}-{new Date().getFullYear()} | Average Monthly {new Date().getFullYear()-1}-{new Date().getFullYear()} | Budget Monthly {new Date().getFullYear()}-{new Date().getFullYear()+1} | Budget {new Date().getFullYear()}-{new Date().getFullYear()+1} | % Total |
| ---- | ---: | ---: | ---: | ---: | ---: |
| **Corporate** |  |  |  |  |  |
| Insurance | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05)} | {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Insurance - Earthquake | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} | {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Legal/Accounting/Audit | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)} | {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Election/Administration | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01)} | {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Management/Admin Services | {commafy((((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)) * 0.95) / 12))} | {commafy((((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)) * 0.92) / 12))} | {commafy((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)) / 12)} | {commafy(ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015))} | {round((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| **Sub-Total Corporate** |  |  | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.12) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.12)} | {round(0.12 * 100, 1)}% |
| | | | | | |
| **Utilities** |  |  |  |  |  |
| Electricity | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06)} | {round(0.06 * 100, 1)}% |
| Gas | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} | {round(0.03 * 100, 1)}% |
| Water | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10)} | {round(0.10 * 100, 1)}% |
| Garbage | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06)} | {round(0.06 * 100, 1)}% |
| Sewer | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08)} | {round(0.08 * 100, 1)}% |
| Telephone/Internet | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01)} | {round(0.01 * 100, 1)}% |
| **Sub-Total Utilities** |  |  | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.34) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.34)} | {round(0.34 * 100, 1)}% |
| | | | | | |
| **Fixed Maintenance** |  |  |  |  |  |
| Landscape/Grounds | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06)} | {round(0.06 * 100, 1)}% |
| Additional Landscape/Tree Care | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} | {round(0.03 * 100, 1)}% |
| Pest Control/Janitorial | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} | {round(0.03 * 100, 1)}% |
| Pool Service (if applicable) | {commafy((((ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0)) * 0.95) / 12))} | {commafy((((ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0)) * 0.92) / 12))} | {commafy((ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0)) / 12)} | {commafy(ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0))} | {round((ifThen((pools + hot_tubs) > 0, 0.02, 0)) * 100, 1)}% |
| Tennis/Pickleball Surface Care (if applicable) | {commafy((((ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0)) * 0.95) / 12))} | {commafy((((ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0)) * 0.92) / 12))} | {commafy((ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0)) / 12)} | {commafy(ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0))} | {round((ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)) * 100, 1)}% |
| Security/Fire/Life Safety | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)} | {round(0.015 * 100, 1)}% |
| **Sub-Total Fixed Maintenance** |  |  | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0))) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)))} | {round((0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)) * 100, 1)}% |
| | | | | | |
| **Repairs/Supplies** |  |  |  |  |  |
| Roof/Gutters | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018)} | {round(0.018 * 100, 1)}% |
| Irrigation/Plumbing/Sewer Repairs | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} | {round(0.03 * 100, 1)}% |
| Electrical/Signs/Paint | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)} | {round(0.015 * 100, 1)}% |
| General Repairs (streets/parking/common areas) | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015))} | {round((ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 100, 1)}% |
| Recreation/Community Program | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002) * 0.95) / 12))} | {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002) * 0.92) / 12))} | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002)} | {round(0.002 * 100, 1)}% |
| **Sub-Total Repairs/Supplies** |  |  | {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015))) / 12)} | {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)))} | {round((0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 100, 1)}% |
| | | | | | |
| **TOTAL OPERATING** |  |  | **{commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.67 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) + ifThen((streets + driveways + parking_lots) > 0, 0.01, 0))) / 12)}** | **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.67 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) + ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)))}** | **{round((0.67 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) + ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)) * 100, 1)}%** |
| Monthly Reserve Transfer |  |  | **{commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0))) / 12)}** | **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)))}** | **{round((0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)) * 100, 1)}%** |
| **TOTAL EXPENSES** |  |  | **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) / 12)}** | **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12))}** | **100%** |

---

The pie chart below illustrates the approximate percentage distribution across major budget categories for {assn_name}:

```{r budget-pie, echo=FALSE, message=FALSE, warning=FALSE, fig.width=6, fig.height=4, fig.align='center', out.width='80%'}
library(ggplot2)

# Budget allocation percentages — keep these in sync with the budget table above
budget_data <- data.frame(
  category = c(
    "Corporate (insurance,\nadmin, legal)",
    "Utilities\n(electric, water,\ngas, sewer, garbage)",
    "Fixed Maintenance\n(landscape, pest,\npool, security)",
    "Repairs/Supplies\n(roof, plumbing,\nelectrical, paving)",
    "Reserves\n(replacement\nfund transfer)"
  ),
  pct = c(12, 34, 15, 6, 33)
)

budget_data$category <- factor(budget_data$category, levels = rev(budget_data$category))
budget_data$label <- paste0(budget_data$pct, "%")

ggplot(budget_data, aes(x = 2, y = pct, fill = category)) +
  geom_col(width = 1, color = "white", linewidth = 0.5) +
  coord_polar(theta = "y", start = 0) +
  xlim(0.5, 2.5) +
  scale_fill_manual(values = c(
    "#4472C4",  # Corporate  — blue
    "#ED7D31",  # Utilities   — orange
    "#A9D18E",  # Maintenance — green
    "#FF6B6B",  # Repairs     — red
    "#FFC000"   # Reserves    — gold
  )) +
  geom_text(aes(label = label),
            position = position_stack(vjust = 0.5),
            size = 3.5, fontface = "bold", color = "white") +
  theme_void() +
  theme(
    legend.title    = element_blank(),
    legend.text     = element_text(size = 8),
    legend.position = "right",
    plot.title      = element_text(hjust = 0.5, size = 11, face = "bold", margin = margin(b = 8))
  ) +
  labs(title = "Budget Allocation by Category")
```

The chart below shows the breakdown of our utility expenses:

```{r utilities-pie, echo=FALSE, message=FALSE, warning=FALSE, fig.width=6, fig.height=4, fig.align='center', out.width='80%'}
library(ggplot2)

# Utilities sub-category percentages — proportions of the Utilities subtotal
# Line items: Electricity 18%, Water 29%, Sewer 24%, Garbage 18%, Gas 9%, Telephone/Internet 3%
utils_data <- data.frame(
  category = c(
    "Electricity",
    "Water",
    "Sewer",
    "Garbage",
    "Gas",
    "Telephone/\nInternet"
  ),
  pct = c(18, 29, 24, 18, 9, 3)
)

utils_data$category <- factor(utils_data$category, levels = rev(utils_data$category))
utils_data$label <- paste0(utils_data$pct, "%")

ggplot(utils_data, aes(x = 2, y = pct, fill = category)) +
  geom_col(width = 1, color = "white", linewidth = 0.5) +
  coord_polar(theta = "y", start = 0) +
  xlim(0.5, 2.5) +
  scale_fill_manual(values = c(
    "#2E75B6",  # Electricity  — dark blue
    "#5BA3D0",  # Water        — medium blue
    "#8EC5E0",  # Sewer        — light blue
    "#70AD47",  # Garbage      — green
    "#FF9933",  # Gas          — orange
    "#AAAAAA"   # Telephone    — grey
  )) +
  geom_text(aes(label = label),
            position = position_stack(vjust = 0.5),
            size = 3.5, fontface = "bold", color = "white") +
  theme_void() +
  theme(
    legend.title    = element_blank(),
    legend.text     = element_text(size = 8),
    legend.position = "right",
    plot.title      = element_text(hjust = 0.5, size = 11, face = "bold", margin = margin(b = 8))
  ) +
  labs(title = "Utilities — Breakdown by Type")
```

\newpage

## Reserves and the reserves study

Reserves require more planning — and more discipline — than the operating budget because the needs they address may be years or even decades away. A **reserves study** is the principal planning tool.

The example below is just that — an example not suitable for actual use but useful for illustrating general format.

### What reserves cover

Reserves are set aside for components with a finite useful life and a replacement or restoration cost high enough to justify dedicated long-term saving: paving, concrete, and walkways; perimeter and common area fencing; exterior painting of common structures; irrigation systems and hardscape; exterior and pathway lighting; mailbox structures; {ifThen(valueExists(tennis_courts), "tennis courts and surfaces; ")}{ifThen(valueExists(laundry_rooms), "laundry rooms; ")}{ifThen(valueExists(pools), "pool/spa equipment, surfaces, and mechanical systems, ")}and any other major component our Association is responsible for maintaining.

![What Reserves Cover — The Reserves study is extremely important and will profoundly affect the future of your community.](images-md/foresee-reserves.jpg){width=100% position=center cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=italic cap_label_style=plain}
### The reserves study

A reserves study is not something that should be attempted by lay directors as it involves extensive knowledge of engineering, construction, costing, accounting and law. A professional reserve report company is set up to efficiently conduct the study and produce the required report. It should engage qualified professionals to assess each major component's current condition, estimated remaining useful life, and projected replacement cost. From these inputs, the study calculates how much the Association should currently have in reserves — expressed as a *percent funded* — and how much should be contributed each year to remain on a fully funded trajectory.

We should commission a professional reserves study at least every {ifThen(state === "California", "three years, as required by California Civil Code § 5550. A paper (Type II) update may be substituted in intervening years provided a full on-site study was completed within the prior three-year window.", "three to five years, or sooner if significant common-area work has been completed or is anticipated.")} The Treasurer is responsible for ensuring the study is scheduled on time and that its funding recommendations are incorporated into the budget.

{legalSnippet("reserve/study_requirement")}

### Funding must not be compromised

Reserve funding is not optional. Voices will always argue against dues increases, and cutting reserve contributions may seem a convenient way to quiet dissension—but it is a fiduciary failure with inevitable consequences. History offers examples ranging from property value declines to catastrophic structural failures caused by directors sacrificing long-term health for short-term political ease. Do not compromise reserve funding.

{legalSnippet("reserve/funding_standard")}

### Reserve funding summary

Notice the **annual reserve contribution** calculated in the reserve study report is divided by 12 and transferred to one of the last lines in the budget: **Monthly Reserve Transfer.** In this example, the budgeted reserve transfer equals *${commafy(reserve_transfer_annual_example)} annually*, or about *${commafy(reserve_transfer_monthly_example)} per month* total, which is approximately *${commafy(reserve_transfer_monthly_per_home_example)} per home per month*.

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

{new Date().getFullYear()}-{new Date().getFullYear()+1} Reserve Funding Summary{style align=center size=1.2em weight=bold}

| Component / Basis | Est. Life | Est. Remain. Life | Replacement Cost | % Funded | Annual Funding | % Transfer |
| ----------- | -: | --: | ---: | --: | --: | --: |
| **Roofs** - {reserve_roofs_basis_example} | {reserve_roofs_estimated_life_example} | {reserve_roofs_remaining_life_example} | {commafy(round(reserve_roofs_replacement_cost_example, 0))} | {round(reserve_roofs_percent_funded_example, 1)}% | {commafy(reserve_roofs_annual_example)} | {round(reserve_roofs_pct_example, 1)}% |
| **Siding** - {reserve_siding_basis_example} | {reserve_siding_estimated_life_example} | {reserve_siding_remaining_life_example} | {commafy(round(reserve_siding_replacement_cost_example, 0))} | {round(reserve_siding_percent_funded_example, 1)}% | {commafy(reserve_siding_annual_example)} | {round(reserve_siding_pct_example, 1)}% |
| **Balconies** - {reserve_balconies_basis_example} | {reserve_balconies_estimated_life_example} | {reserve_balconies_remaining_life_example} | {commafy(round(reserve_balconies_replacement_cost_example, 0))} | {round(reserve_balconies_percent_funded_example, 1)}% | {commafy(reserve_balconies_annual_example)} | {round(reserve_balconies_pct_example, 1)}% |
| **Asphalt** - {reserve_asphalt_basis_example} | {reserve_asphalt_estimated_life_example} | {reserve_asphalt_remaining_life_example} | {commafy(round(reserve_asphalt_replacement_cost_example, 0))} | {round(reserve_asphalt_percent_funded_example, 1)}% | {commafy(reserve_asphalt_annual_example)} | {round(reserve_asphalt_pct_example, 1)}% |
| **Sidewalks** - {reserve_sidewalks_basis_example} | {reserve_sidewalks_estimated_life_example} | {reserve_sidewalks_remaining_life_example} | {commafy(round(reserve_sidewalks_replacement_cost_example, 0))} | {round(reserve_sidewalks_percent_funded_example, 1)}% | {commafy(reserve_sidewalks_annual_example)} | {round(reserve_sidewalks_pct_example, 1)}% |
| **Underground Pipes** - {reserve_underground_pipes_basis_example} | {reserve_underground_pipes_estimated_life_example} | {reserve_underground_pipes_remaining_life_example} | {commafy(round(reserve_underground_pipes_replacement_cost_example, 0))} | {round(reserve_underground_pipes_percent_funded_example, 1)}% | {commafy(reserve_underground_pipes_annual_example)} | {round(reserve_underground_pipes_pct_example, 1)}% |
| **Pool Pump** - {reserve_pool_pump_basis_example} | {reserve_pool_pump_estimated_life_example} | {reserve_pool_pump_remaining_life_example} | {commafy(round(reserve_pool_pump_replacement_cost_example, 0))} | {round(reserve_pool_pump_percent_funded_example, 1)}% | {commafy(reserve_pool_pump_annual_example)} | {round(reserve_pool_pump_pct_example, 1)}% |
| **Pool Filter** - {reserve_pool_filter_basis_example} | {reserve_pool_filter_estimated_life_example} | {reserve_pool_filter_remaining_life_example} | {commafy(round(reserve_pool_filter_replacement_cost_example, 0))} | {round(reserve_pool_filter_percent_funded_example, 1)}% | {commafy(reserve_pool_filter_annual_example)} | {round(reserve_pool_filter_pct_example, 1)}% |
| **Pool Furniture** - {reserve_pool_furniture_basis_example} | {reserve_pool_furniture_estimated_life_example} | {reserve_pool_furniture_remaining_life_example} | {commafy(round(reserve_pool_furniture_replacement_cost_example, 0))} | {round(reserve_pool_furniture_percent_funded_example, 1)}% | {commafy(reserve_pool_furniture_annual_example)} | {round(reserve_pool_furniture_pct_example, 1)}% |
| **Pool Replaster** - {reserve_pool_replaster_basis_example} | {reserve_pool_replaster_estimated_life_example} | {reserve_pool_replaster_remaining_life_example} | {commafy(round(reserve_pool_replaster_replacement_cost_example, 0))} | {round(reserve_pool_replaster_percent_funded_example, 1)}% | {commafy(reserve_pool_replaster_annual_example)} | {round(reserve_pool_replaster_pct_example, 1)}% |
| **Tennis Court Resurfacing** - {reserve_tennis_resurfacing_basis_example} | {reserve_tennis_resurfacing_estimated_life_example} | {reserve_tennis_resurfacing_remaining_life_example} | {commafy(round(reserve_tennis_resurfacing_replacement_cost_example, 0))} | {round(reserve_tennis_resurfacing_percent_funded_example, 1)}% | {commafy(reserve_tennis_resurfacing_annual_example)} | {round(reserve_tennis_resurfacing_pct_example, 1)}% |
| **Tennis Court Replacement** - {reserve_tennis_replacement_basis_example} | {reserve_tennis_replacement_estimated_life_example} | {reserve_tennis_replacement_remaining_life_example} | {commafy(round(reserve_tennis_replacement_replacement_cost_example, 0))} | {round(reserve_tennis_replacement_percent_funded_example, 1)}% | {commafy(reserve_tennis_replacement_annual_example)} | {round(reserve_tennis_replacement_pct_example, 1)}% |
| **{reserve_clubhouse_term_example} Roof** - {reserve_clubhouse_roof_basis_example} | {reserve_clubhouse_roof_estimated_life_example} | {reserve_clubhouse_roof_remaining_life_example} | {commafy(round(reserve_clubhouse_roof_replacement_cost_example, 0))} | {round(reserve_clubhouse_roof_percent_funded_example, 1)}% | {commafy(reserve_clubhouse_roof_annual_example)} | {round(reserve_clubhouse_roof_pct_example, 1)}% |
| **{reserve_clubhouse_term_example} Windows/Siding** - {reserve_clubhouse_windows_siding_basis_example} | {reserve_clubhouse_windows_siding_estimated_life_example} | {reserve_clubhouse_windows_siding_remaining_life_example} | {commafy(round(reserve_clubhouse_windows_siding_replacement_cost_example, 0))} | {round(reserve_clubhouse_windows_siding_percent_funded_example, 1)}% | {commafy(reserve_clubhouse_windows_siding_annual_example)} | {round(reserve_clubhouse_windows_siding_pct_example, 1)}% |
| **{reserve_clubhouse_term_example} Refurbishment** - {reserve_clubhouse_refurbishment_basis_example} | {reserve_clubhouse_refurbishment_estimated_life_example} | {reserve_clubhouse_refurbishment_remaining_life_example} | {commafy(round(reserve_clubhouse_refurbishment_replacement_cost_example, 0))} | {round(reserve_clubhouse_refurbishment_percent_funded_example, 1)}% | {commafy(reserve_clubhouse_refurbishment_annual_example)} | {round(reserve_clubhouse_refurbishment_pct_example, 1)}% |
| **Fences & Gates** - {reserve_fences_gates_basis_example} | {reserve_fences_gates_estimated_life_example} | {reserve_fences_gates_remaining_life_example} | {commafy(round(reserve_fences_gates_replacement_cost_example, 0))} | {round(reserve_fences_gates_percent_funded_example, 1)}% | {commafy(reserve_fences_gates_annual_example)} | {round(reserve_fences_gates_pct_example, 1)}% |
| **Elevator Systems** - {reserve_elevators_basis_example} | {reserve_elevators_estimated_life_example} | {reserve_elevators_remaining_life_example} | {commafy(round(reserve_elevators_replacement_cost_example, 0))} | {round(reserve_elevators_percent_funded_example, 1)}% | {commafy(reserve_elevators_annual_example)} | {round(reserve_elevators_pct_example, 1)}% |
| **Laundry Equipment** - {reserve_laundry_basis_example} | {reserve_laundry_estimated_life_example} | {reserve_laundry_remaining_life_example} | {commafy(round(reserve_laundry_replacement_cost_example, 0))} | {round(reserve_laundry_percent_funded_example, 1)}% | {commafy(reserve_laundry_annual_example)} | {round(reserve_laundry_pct_example, 1)}% |
| **Lighting** - {reserve_lighting_basis_example} | {reserve_lighting_estimated_life_example} | {reserve_lighting_remaining_life_example} | {commafy(round(reserve_lighting_replacement_cost_example, 0))} | {round(reserve_lighting_percent_funded_example, 1)}% | {commafy(reserve_lighting_annual_example)} | {round(reserve_lighting_pct_example, 1)}% |
| **Irrigation** - {reserve_irrigation_basis_example} | {reserve_irrigation_estimated_life_example} | {reserve_irrigation_remaining_life_example} | {commafy(round(reserve_irrigation_replacement_cost_example, 0))} | {round(reserve_irrigation_percent_funded_example, 1)}% | {commafy(reserve_irrigation_annual_example)} | {round(reserve_irrigation_pct_example, 1)}% |
| **Signage** - {reserve_signage_basis_example} | {reserve_signage_estimated_life_example} | {reserve_signage_remaining_life_example} | {commafy(round(reserve_signage_replacement_cost_example, 0))} | {round(reserve_signage_percent_funded_example, 1)}% | {commafy(reserve_signage_annual_example)} | {round(reserve_signage_pct_example, 1)}% |
| **Total annual reserve contribution** |  |  |  |  | **{commafy(reserve_transfer_annual_example)}** | **100%** |

This example is *not* a complete reserve study but rather a short example. A real study should include all major reserve components, current condition data, and current replacement pricing.

A fully funded reserves position means the Association has accumulated, at this moment, the proportionate share of the total lifetime cost of each component based on how much of its useful life has already elapsed. Most associations are not at 100% funded — a position above 70% is generally considered healthy. Below 50% is a warning sign deserving immediate Board attention and a written plan to improve the funding trajectory.

{ifThen(state === "California", "California Civil Code § 5565 defines percent funded and requires disclosure of this figure in the annual budget disclosure package mailed to members.")}

### Special assessments

When reserves are underfunded and a major repair cannot be deferred, the Board may be forced to levy a *special assessment* — a one-time charge against all members over and above regular assessments. Special assessments are among the most unpopular actions a Board can take and are almost always a consequence of years of inadequate reserve funding. Keeping reserves properly funded is the most effective way to ensure we never need one.

{legalSnippet("assessments/special_assessment_procedures")}

{ifThen(state === "California", "Under California Civil Code § 5605, a special assessment exceeding 5% of the current fiscal year's budgeted gross expenses requires *member approval by majority vote* before it may be levied. Consult our attorney before proceeding with any special assessment.")}

\newpage

## Reading financial statements

The two most important monthly financial statements for directors are the **Income Statement** and the **Balance Sheet**. Read them together, in this order:

* **Income Statement first** — Shows what happened during a period (usually month-to-date and year-to-date): income collected, expenses incurred, reserve transfers, and operating surplus/deficit.
* **Balance Sheet second** — Shows where we stand at a point in time: cash, income we're expecting (receivables), expenses we're expecting to make (payables), reserve cash, and fund balances.
* **Budget comparison alongside both** — The Board should always compare actual results to budget and identify any trend that repeats for more than one month.

Account numbers differ by accounting system, but the examples below use common HOA-style ranges so directors can quickly relate statement lines to ledger accounts.

\newpage

### How to read an income statement

Start at total income, compare it to operating expenses, then confirm reserve transfer was made. The key checkpoint is whether the period ended with a small planned surplus, breakeven, or an unexpected deficit requiring follow-up.

Use this quick sequence each month:

* Confirm assessments collected are in line with budget.
* Check whether any expense category is running ahead of budget year-to-date.
* Verify reserve transfer was made exactly as budgeted.
* Confirm any deficit has a documented recovery plan.

---

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

Example Monthly Income Statement for {assn_name}{style align=center size=1.2em weight=bold}

| Acct # | Income Statement Line | Monthly Actual | YTD Actual ({stmt_ytd_months_example} mos) | Annual Budget |
| ---: | ---- | ---: | ---: | ---: |
| 4000 | Assessment income | {commafy(round(stmt_assessment_income_monthly_example, 0))} | {commafy(round(stmt_assessment_income_ytd_example, 0))} | {commafy(round(stmt_assessment_income_annual_budget, 0))} |
| 4900 | Other income (interest, late fees, etc.) | {commafy(round(stmt_other_income_monthly_example, 0))} | {commafy(round(stmt_other_income_ytd_example, 0))} | {commafy(round(stmt_other_income_annual_budget, 0))} |
|  | **Total income** | **{commafy(round(stmt_total_income_monthly_example, 0))}** | **{commafy(round(stmt_total_income_ytd_example, 0))}** | **{commafy(round(stmt_total_income_annual_budget, 0))}** |
| 5000-7999 | Operating expenses | ({commafy(round(stmt_operating_expense_monthly_example, 0))}) | ({commafy(round(stmt_operating_expense_ytd_example, 0))}) | ({commafy(round(stmt_operating_expense_annual_budget, 0))}) |
|  | **Net operating surplus (deficit)** | **{commafy(round(stmt_net_operating_monthly_example, 0))}** | **{commafy(round(stmt_net_operating_ytd_example, 0))}** | **{commafy(round(stmt_net_operating_annual_budget, 0))}** |
| 9000 | Reserve transfer | ({commafy(round(stmt_reserve_transfer_monthly_example, 0))}) | ({commafy(round(stmt_reserve_transfer_ytd_example, 0))}) | ({commafy(round(stmt_reserve_transfer_annual_example, 0))}) |
|  | **Net after reserve transfer** | **{commafy(round(stmt_net_after_reserves_monthly_example, 0))}** | **{commafy(round(stmt_net_after_reserves_ytd_example, 0))}** | **{commafy(round(stmt_net_after_reserves_annual_budget, 0))}** |

<br>

Interpretation: a negative **net after reserve transfer** means operations or collections should be reviewed promptly. A modest positive amount is acceptable when consistent with budget assumptions.

Income statement red-flag checklist:

* Assessment income below budget for two consecutive months.
* Operating expenses over budget by more than 10% year-to-date.
* Reserve transfer missed or partially funded.
* Repeated operating deficits without a Board-approved correction plan.

\newpage

### How to read a balance sheet

The Balance Sheet is a snapshot of our current assets and liabilities. Confirm this equation always holds:

**Assets = Liabilities + Equity (Fund Balances)**

Then focus on whether reserve cash is being protected, whether receivables are rising, and whether payables are being kept current.

Directors should also check whether operating cash is adequate for near-term bills and whether delinquency trends are improving or worsening.

---

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

Example Balance Sheet Snapshot for {assn_name}{style align=center size=1.2em weight=bold}

| Acct # | Balance Sheet Line | Amount |
| ---: | ---- | ---: |
|  | **Assets** |  |
| 1010 | Operating cash | {commafy(round(bs_operating_cash_example, 0))} |
| 1110 | Reserve cash | {commafy(round(bs_reserve_cash_example, 0))} |
| 1200 | Accounts receivable | {commafy(round(bs_accounts_receivable_example, 0))} |
| 1300 | Prepaid expenses | {commafy(round(bs_prepaid_expenses_example, 0))} |
|  | **Total assets** | **{commafy(round(bs_total_assets_example, 0))}** |
|  | **Liabilities** |  |
| 2100 | Accounts payable | {commafy(round(bs_accounts_payable_example, 0))} |
| 2300 | Prepaid assessments | {commafy(round(bs_prepaid_assessments_example, 0))} |
|  | **Total liabilities** | **{commafy(round(bs_total_liabilities_example, 0))}** |
|  | **Equity / Fund balances** |  |
| 3100 | Operating fund balance | {commafy(round(bs_operating_fund_balance_example, 0))} |
| 3200 | Reserve fund balance | {commafy(round(bs_reserve_fund_balance_example, 0))} |
|  | **Total equity / fund balances** | **{commafy(round(bs_total_equity_example, 0))}** |
|  | **Liabilities + equity** | **{commafy(round(bs_total_liabilities_example + bs_total_equity_example, 0))}** |

<br>

Interpretation: rising receivables, declining operating cash, or missed reserve transfers are early warning signs and should be addressed before they become special-assessment issues.

Balance sheet red-flag checklist:

* Operating cash below one month of typical operating expenses.
* Accounts receivable increasing month-over-month.
* Accounts payable aging (old unpaid vendor balances).
* Reserve cash reduced for non-reserve purposes without formal Board action.

\newpage

## Financial controls

Sound controls protect Association funds from error and misappropriation.

* **Dual signatures** — Checks above a Board-established threshold require two authorized signatures. {ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " prepares checks; the President and Treasurer each review and co-sign above threshold.", "Two officer signatures are required on any disbursement above $[threshold].")}
* **Monthly statement review** — The Treasurer reviews monthly financial statements and the disbursements journal before each Board meeting and reports any discrepancies to the full Board.
* **Segregation of duties** — The person who processes disbursements should not be the person who performs the bank reconciliation. {ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " handles day-to-day disbursements; the Treasurer performs independent monthly reconciliation.", "Officers rotate disbursement and reconciliation duties so no single person controls both.")}
* **Separate reserve accounts** — Reserve funds must be held in accounts *separate* from operating accounts, ideally with withdrawal restrictions requiring Board authorization rather than individual signature.
* **Conservative investment** — Reserve funds should be held in insured deposits, U. S. Treasuries, or money-market instruments. Speculative investments of Association funds are inappropriate regardless of potential return.

## Transparency and member communication

Our members have a right to understand how their assessments are used. Clear financial communication builds confidence in the Board and reduces conflict.

* The Treasurer's report at each regular Board meeting should include a brief comparison of operating expenses to budget, any notable variances, and the current reserve balance.
* The Annual Report should include year-end financial statements and a plain-language summary of our reserve funding position.
* Any member may request a copy of current financial statements or the most recent reserves study and is entitled to receive them within a reasonable time.

{ifThen(state === "California", "California Civil Code § 5205 requires that the Association make specified financial records available to members for inspection and copying within ten business days of a written request.")}

## Audits and financial reviews

An independent review of our finances provides credibility and catches errors that internal review may miss.

{ifThen(state === "California", "California Corporations Code § 8321 requires that an incorporated association with gross revenues of $75, 000 or more in a fiscal year prepare a *reviewed* financial statement within 120 days of the fiscal year-end and distribute it to any member on request. Associations with revenues of $150, 000 or more must obtain an independent *audit*. We should confirm each year which threshold applies to " + assn_name + ".", "We recommend arranging for an independent financial review or audit at least every two to three years, or whenever there is a change in management. Consult our accountant or attorney about the appropriate level for an association our size.")}

The Treasurer is responsible for engaging a qualified CPA, ensuring the report is received and reviewed by the full Board, and filing it in the Association's permanent financial records.

___
\newpage

# Insurance{#insurance}

Insurance is one of the principal risk-management tools available to our Board. Even associations with well-run operations and strong financial controls can face unexpected losses from storms, fire, water intrusion, theft, cyber incidents, accidents in common areas, employment claims, or allegations of Board misconduct. Proper coverage helps protect both our assets and our members.

## Why insurance matters

Our insurance program has two core purposes:

* **Protect the Association's property and operations** so a major loss does not cripple our finances.
* **Protect volunteer directors and officers** from personal financial exposure when acting in good faith within the scope of their duties.

Without adequate insurance, even a single large claim can force severe assessment increases, special assessments, deferred maintenance, or litigation.

## Core coverages

While exact needs vary by association type and governing documents, a sound baseline insurance program should include the following:

### Property insurance

Covers physical damage to insurable common-area assets for covered perils. This includes buildings and structures the Association is obligated to maintain and insure under our governing documents.

The Board should confirm each year that the policy limits are based on **current replacement cost**, not historical cost.

### General liability insurance

Provides defense and indemnity if the Association is accused of bodily injury or property damage to third parties (for example, trip-and-fall incidents in common areas).

Pay careful attention to policy exclusions, deductibles, and whether contractual obligations with vendors require higher limits.

### Directors and Officers (D&O) liability insurance

D&O coverage is essential for a homeowners association. It helps protect current and former directors, officers, and committee volunteers from claims alleging wrongful acts in governance decisions (for example, election disputes, enforcement disputes, or alleged procedural defects).

The Board should verify whether the policy is claims-made, confirm retroactive dates, and avoid coverage gaps during carrier changes.

### Fidelity / crime coverage

Protects against theft, embezzlement, or fraudulent transfer of Association funds by individuals with access to accounts.

Coverage limits should be sufficient relative to our cash balances, including reserve funds.

### Workers' compensation / employer liability

If the Association has employees (or state law otherwise requires), this coverage is mandatory. Even where no direct employees exist, verify whether this coverage is required by contract or statute.

### Umbrella / excess liability

Adds additional limits over primary liability policies and can provide important protection for catastrophic claims.

## Periodic insurance review process

The Board should perform a documented insurance review with our broker and legal counsel every five years or after any major change that might affect coverage. This review should include:

* Current declarations pages and all endorsements.
* Limits, deductibles, and key exclusions.
* Named insured and additional insured language.
* Claims history for at least five years.
* Consistency with our governing documents and lender expectations.
* Quotes or benchmarking from at least one additional broker periodically to validate cost and coverage quality.

{ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " should compile these materials before renewal and provide a comparison summary for Board review.")}

## Claims handling and communication

If an incident occurs, prompt and disciplined response is critical.

* Notify carrier(s) immediately in accordance with policy terms.
* Preserve evidence, photographs, correspondence, and incident reports.
* Centralize communications through a designated Board contact {ifThen(!hasText(mg_type, "self"), "and our " + mg_reference, "")}; avoid inconsistent statements.
* Do not admit liability on behalf of the Association.

Members should receive timely, factual updates where appropriate, without disclosing privileged legal strategy.

## Insurance and reserves coordination

Insurance and reserves should be managed together. Insurance handles *covered sudden losses*; reserves fund *predictable wear, aging, and replacement cycles.* Underinsuring property and underfunding reserves simultaneously creates compounding risk.

The Treasurer should present, at least annually, a short Board briefing that aligns insurance deductibles, expected uninsured exposure, and reserve funding assumptions.

___
\newpage

# Architectural review{#architectural_review}

Few areas generate more friction between Boards and members than architectural review. Members feel strongly about their own homes; the Association has a fiduciary duty to protect the appearance and value of the community as a whole. A clear, fair, and consistent review process serves both interests.

## Why we have architectural review

Our {docs_abbrev} grant the Association authority over exterior modifications visible from common areas or neighboring properties. The purpose is not aesthetic policing for its own sake — it is to:

- Protect property values across all {num_homes} {dwelling_type}s by maintaining a coherent appearance.
- Prevent modifications that would damage common-area components or shift maintenance obligations onto the Association.
- Ensure changes comply with city ordinances, building codes, and our governing documents.
- Give members a predictable process so they know what is allowed and how to seek approval.

{legalSnippet("arc/approval_authority")}

## Our review structure

Our {arc_name} ({arc_abbrev}) is the body that reviews architectural applications. {arc_article} of our {docs_abbrev} establishes its authority. The Board oversees the {arc_abbrev}, hears appeals, grants variances on rejected applications when warranted, and approves changes to architectural standards.

Committee members are appointed by the Board. We seek members with relevant skill (architecture, construction, landscaping, or careful judgment about visual harmony) and a track record of fair-minded service.

## The application process

For any significant exterior modification, members must submit an application *before* beginning work. Typical applications include:

- Paint color changes
- Roof material or color changes
- Window or door replacement where appearance changes
- Fencing, gates, walls
- Patios, decks, pergolas, awnings
- Landscaping changes affecting common views
- Solar panels, antennas, satellite dishes (subject to applicable law that may limit our authority)
- Air conditioning units or other visible mechanical equipment
- Storage sheds and outbuildings

The member submits the application with sufficient documentation — drawings, dimensions, materials, colors, and a site plan — to allow the {arc_abbrev} to render an informed decision.

## Decision standards and timeline

The {arc_abbrev} evaluates applications against published architectural standards (in the *Architectural Standards* section of the Residents’ Handbook), not against personal taste. Decisions should be:

- **Reasonable** — supported by an articulable standard.
- **Consistent** — similar projects produce similar decisions.
- **Documented** — the decision and its rationale recorded in writing.
- **Timely** — issued within the period our governing documents and applicable law require.

{legalSnippet("arc/decision_timeline")}

When the {arc_abbrev} approves an application, the approval should specify any conditions (for example, completion deadlines, color codes, or matching existing materials). When it denies an application, the denial must state the specific standard the proposal does not meet, so the member can either appeal or revise and resubmit.

## Appeals and variances

A member whose application is denied may appeal to the Board.

{legalSnippet("arc/appeal_rights")}

The Board hears the appeal at a properly noticed meeting and may:

- Affirm the {arc_abbrev}’s decision.
- Reverse the decision.
- Grant a *variance* — an exception to a standard for a specific property when strict application would create unfair hardship and the variance does not damage community interests.

Variances should be granted sparingly and documented thoroughly. A pattern of variances effectively rewrites the standard; if the Board finds itself granting many similar variances, the standard itself probably needs to be revised through the rules-modification process described in our *Guidelines for Rules Creation/Modification*.

## Enforcement of architectural rules

When exterior work has been done without prior approval, follow the same enforcement chain documented in [*Rules creation and enforcement*](#rules_enforcement) — starting with a *Request to correct condition* or *Final notice to submit application*. Do not allow unapproved work to stand uncontested; doing so weakens the Board’s position to enforce the standard against future applicants (estoppel by neglect).

## Common pitfalls

- **Aesthetic-only denials.** A denial based purely on personal taste, without reference to a published standard, will not survive a member challenge.
- **Inconsistent treatment.** If a similar modification was approved last year, denying this year’s creates exposure. Track decisions; when standards change, update the published standards before denying on the new basis.
- **Silent timeouts.** Failing to act within the required period may result in the application being deemed approved by default. Track every application from receipt to decision.
- **Conflicts of interest.** A {arc_abbrev} member should recuse from review of their own application, a relative’s, or a neighbor’s where a personal interest exists. See [*Ethics — Conflict of interest*](#ethics_conflicts).

## Keeping standards current

Review architectural standards every two to three years. Materials, technologies, and aesthetics evolve; standards that don’t evolve produce more appeals and more variances. The {arc_abbrev} should propose updates; the Board adopts changes through the rules-modification process described in the Policies section of this binder.

___
\newpage

# Vendor management and capital projects{#vendor_management}

Most of the Association’s spending flows through outside vendors — landscapers, painters, roofers, plumbers, accountants, attorneys, and reserve consultants. Disciplined vendor management is one of the highest-leverage things a Board can do to control cost and quality.

## Selecting vendors

For any non-trivial recurring contract or capital project, follow a documented selection process:

1. **Define the scope.** A written *scope of work* describing the deliverables, quality standards, schedule, and acceptance criteria. Vague scopes produce disputes; precise scopes produce comparable bids.
2. **Solicit competitive bids.** For routine contracts, three bids is a useful baseline. For major capital projects, more.
3. **Verify credentials.** License, insurance (general liability and workers’ compensation), bonding where appropriate, and references from comparable HOA accounts.
4. **Evaluate on value, not price alone.** A low bid that omits work or uses inferior materials usually costs more by the end. Ask each bidder what is *not* included.
5. **Document the decision.** Record in meeting minutes the bids received, the basis for selection, and any conflict-of-interest disclosures or recusals.

## Contract essentials

Every vendor contract should specify:

- The exact scope of work (referenced or attached).
- Compensation and payment schedule, with retainage on capital projects.
- Schedule, including milestones and completion criteria.
- Insurance requirements, with the Association named as additional insured where appropriate.
- Indemnification appropriate to the work.
- Term, renewal, and termination provisions.
- Performance standards and remedy provisions for failure to meet them.
- Warranty period for completed work.

For any non-routine contract, have the Association attorney review before signing. The cost of an hour of legal review is small compared to the cost of an unfavorable contract.

## Capital projects — a different discipline

A *capital project* is a discrete, large expenditure typically funded from reserves: roof replacement, painting cycle, paving, fencing replacement, mechanical system overhaul. Capital projects deserve more rigor than routine contracts:

- **Engage a qualified specifier.** For roof, paving, or paint projects, an independent consultant or architect develops the specifications. Bidding from contractor-supplied specifications invites apples-to-oranges proposals.
- **Phase the work** when the project is large enough that phasing reduces cash-flow strain or community disruption.
- **Designate a project liaison.** A single Board member (or {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "a designated officer")}) is the contractor’s sole point of contact, preventing conflicting direction.
- **Schedule progress reviews** at defined milestones; tie payments to completion of each milestone, not the calendar.
- **Communicate with members** before, during, and after. Surprises generate complaints; advance notice and timely updates do not.
- **Hold a final walkthrough** with the contractor before the last payment. Document any punch-list items in writing with completion dates.

## Managing the relationship

Good vendors want long, stable relationships with well-run associations. Cultivate them:

- Pay on time. Slow-paying clients drop down vendor priority lists.
- Communicate respectfully. {ifThen(!hasText(mg_type, "self"), "Route routine direction through our " + mg_reference + " rather than directly from individual directors.", "Route direction through one designated officer rather than from individual directors.")}
- Address performance issues promptly and privately, not at meetings.
- Recognize good work — a thank-you letter or a positive reference costs nothing.

When performance falls short, escalate in writing: a clear statement of the problem, the contract provision affected, and the corrective action required. Keep payment current unless the contract expressly authorizes withholding — unilateral withholding may be a breach.

## Records to keep

For each vendor and capital project, maintain a file with:

- The contract and any amendments
- Insurance certificates (renewed annually)
- Scope of work and specifications
- All written change orders
- Invoices, payment records, and lien releases (for construction)
- Inspection reports and warranty documents
- Final acceptance documentation

These records support audits, future bidding, and any dispute that might arise during the warranty period or beyond.

___
\newpage

# Ethics — Conflict of interest{#ethics_conflicts}

Every director is a fiduciary. Fiduciary duty is not only about money and maintenance; it is also about how decisions are made. Ethical discipline protects the Board's credibility, supports fair treatment of members, and reduces legal risk.

## Fiduciary duties in practice

As directors, we owe duties of:

* **Care** — make informed decisions after reasonable review and inquiry.
* **Loyalty** — place the Association's interests above personal interests.
* **Obedience** — act consistently with our governing documents and applicable law.

Most ethics failures arise not from bad intent, but from informal habits: side discussions, undisclosed relationships, selective enforcement, or voting where a personal interest exists.

## What is a conflict of interest

A conflict exists when a director's personal, family, business, or financial interests could influence — or appear to influence — the director's judgment on an Association matter.

Common examples:

* A director or close relative owns or works for a vendor bidding on Association work.
* A vote affects the director's own enforcement matter, architectural application, or delinquency status.
* A decision could provide special financial benefit to the director beyond that received by members generally.
* The director has a personal dispute with a member involved in a pending Board action.

Appearance matters. Even when no actual wrongdoing occurs, unresolved perceived conflicts erode trust and invite challenge.

## Required conflict protocol

When a potential conflict exists, use this protocol every time:

01. **Disclose early**: disclose the relationship or interest before discussion begins.
02. **Record disclosure**: ensure the disclosure is documented in meeting minutes.
03. **Recuse from deliberation**: do not advocate, debate, or steer discussion on the item.
04. **Recuse from vote**: do not vote on the item.
05. **Leave during deliberation when appropriate**: if counsel recommends, step out during discussion and vote to avoid undue influence.

This protocol protects both the Association and the individual director.

## Confidentiality and proper use of information

Directors routinely receive sensitive information (legal advice, delinquency data, personnel issues, disciplinary matters, contract negotiations). Ethical handling requires:

* Sharing confidential information only with those who have a legitimate need to know.
* Avoiding use of inside information for personal advantage.
* Avoiding public or social-media commentary on pending enforcement or legal matters.
* Routing legal questions through Board-approved counsel rather than private interpretations.

## Fair process and consistent treatment

Ethical governance requires procedural consistency.

* Apply rules uniformly.
* Give notice and hearing rights as required.
* Base decisions on documented facts and adopted policy.
* Avoid selectively accelerating action for friends or delaying action for allies.

Inconsistent treatment is both an ethics failure and a legal exposure.

## Gifts, favors, and vendor relationships

Directors should not accept gifts, favors, discounts, or hospitality from current or prospective vendors beyond nominal courtesy items. Any offered benefit that could influence judgment, or appear to do so, should be declined and disclosed.

Contract decisions should follow a transparent process using written scopes, competitive bids where practical, and objective selection criteria documented in meeting records.

## Board conduct standards

To maintain a productive and ethical Board culture:

* Debate ideas vigorously, but avoid personal attacks.
* Do not predetermine votes outside properly noticed meetings.
* Keep meeting communications professional and on record.
* Correct misinformation promptly and respectfully.

Our tone as directors sets the standard for the entire community.

## Annual ethics checkup

After officers have been elected following the annual meeting, the Board should:

* Review this conflict protocol and any applicable state-law conflict rules.
* Confirm each director has disclosed material relationships that could create conflicts.
* Reaffirm our policy for recusals, confidentiality, and vendor interactions.

If uncertainty exists on a specific conflict question, consult Association counsel before action is taken.

___
\newpage

# Records retention and member access{#records_retention}

Good records are the memory of the Association. They protect the Board from challenges to past decisions, support consistent enforcement, satisfy legal disclosure obligations, and give members confidence in how their assessments are managed.

## What we keep

The Association maintains, at minimum, the following records:

- **Governing documents.** {docs_abbrev}, Bylaws, Articles of Incorporation, recorded amendments, plat maps.
- **Meeting records.** Notices, agendas, minutes (open and executive session), and supporting materials for Board, committee, and member meetings.
- **Financial records.** Annual budgets, monthly financial statements, general ledger, bank statements and reconciliations, paid invoices, tax returns, audits or reviews, and the reserves study.
- **Membership records.** Current owner names and addresses, voting eligibility, delinquency records.
- **Insurance records.** Current and historical declarations pages, endorsements, claims history.
- **Contracts and vendor records.** Active and recently expired contracts, certificates of insurance, change orders, warranties.
- **Architectural records.** Applications, decisions, conditions of approval, appeals, variance grants.
- **Enforcement records.** Notices issued, hearing records, fines assessed, payment history.
- **Legal correspondence.** Attorney communications (which may be privileged), demand letters, lawsuit filings.
- **Election records.** Ballots, ballot envelopes, receipt logs, tabulation worksheets, Inspector reports.

## How long we keep them

Some records have minimum retention periods set by statute or governing documents. Others should be kept indefinitely because they may be needed years later. As a practical baseline:

- **Indefinitely** — Governing documents and amendments; minutes; resolutions and policies; reserves studies; permanent financial summaries; significant legal correspondence; insurance claims history.
- **At least seven years** — Detailed financial records (invoices, journals, statements); tax returns; audit/review reports.
- **Per statute or governing documents** — Election materials (ballots, envelopes, receipt logs, tabulation worksheets) for the period required for election challenges.
- **Through warranty plus a margin** — Capital project records (specifications, contracts, change orders, inspection reports, lien releases).

{legalSnippet("disclosure/annual_disclosure")}

Adopt a written records-retention policy and review it every few years. The Secretary{ifThen(!hasText(mg_type, "self"), " and our " + mg_reference, "")} are jointly responsible for ensuring records are filed in the correct categories and retained for the required period.

## Where records live

For most associations, records exist in a mix of:

- {ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + "’s offices, which typically maintain the master set;", "The Treasurer’s and Secretary’s files, which together form the master set;")}
- A working set kept on-site by the President for current operations;
- Officer-specific binders (Treasurer’s financial files, Secretary’s minutes and correspondence);
- Digital archives — cloud storage or association-management software — with appropriate access controls and backup.

*Avoid* keeping the only copy of any important record in a personal email account, a personal computer, or a single binder in someone’s home. Records that exist in only one place can be lost overnight.

## Member access to records

Members generally have a statutory right to inspect and copy specified Association records. The exact list of accessible records, the response timeframes, the format in which records must be provided, and what may be redacted vary by jurisdiction.

{legalSection("disclosure/annual_disclosure")}

A few principles that apply broadly:

- **Respond promptly.** Statutory response windows are typically tight. Treat every member records request as time-sensitive.
- **Document the request and response.** Keep a copy of the request and a record of what was provided and when.
- **Redact carefully.** Personal information, attorney-client privileged material, and certain personnel matters typically may (or must) be redacted. Consult counsel where the line is unclear.
- **Be even-handed.** Provide records to a member who is on poor terms with the Board on the same basis as to a friendly member.
- **Charge only what is permitted.** Some jurisdictions limit copying and labor charges; respect those limits.

## Privacy and data security

Member records often include sensitive information — home addresses, payment histories, delinquencies, complaints. The Board has a duty to protect that information from inappropriate disclosure.

- Limit access to those who need it for Association business.
- Use secure storage for digital records (access controls, strong passwords, two-factor authentication for cloud services).
- Shred paper records that contain personal information when their retention period expires.
- Do not transmit sensitive member information over unsecured channels.
- When a director leaves the Board, recover Association records in their possession; do not allow them to retain copies of member-identifying data.

## Transition between Boards and managers

At every Board transition, the outgoing Board ensures that records are passed forward intact. {ifThen(!hasText(mg_type, "self"), "At every change of " + mg_reference + ", insist on a documented records transfer with an inventory; recovering complete records from a departing manager has been the source of more disputes than almost any other transition issue.", "")}If the Association ever changes management arrangement (self-managed to professional, or vice versa), plan the records transition months in advance.

___
\
ewpage

# Dispute resolution — IDR and ADR{#dispute_resolution}

Disputes are inevitable in any community of {num_homes} {dwelling_type}s. Most dissolve quickly with patient, fair handling. The remainder — if not addressed through a sound process — can consume Board time, drain Association funds, and damage neighbor relationships for years. A documented dispute-resolution path protects everyone.

## Three layers of resolution

Think of dispute resolution as three escalating layers, used in order:

1. **Informal resolution.** A direct conversation, a courtesy reminder, a brief letter. Most issues end here.
2. **Internal Dispute Resolution (IDR).** A structured but informal meet-and-confer process between the member and one or more Board representatives.
3. **Alternative Dispute Resolution (ADR).** Mediation or arbitration with a neutral third party, typically required before either side may file a lawsuit on certain types of claims.

Litigation is the layer beyond, used only when the others have failed or the matter requires a court order.

## Informal resolution — the first and best step

A private, low-key conversation resolves more disputes than any other tool. When a member raises a concern:

- Listen first. Most members want to be heard before they want to be answered.
- Acknowledge what you understand the concern to be, in your own words.
- Explain the rule, standard, or constraint involved — the *why*, not just the *what*.
- Identify what the Association can and cannot do.
- Agree on next steps, even if the next step is “I’ll raise this at the next meeting and get back to you.”

The President or a director with diplomatic skills usually handles these conversations. Done well, they prevent escalation; done poorly (dismissive, defensive, or evasive), they guarantee it.

## Internal Dispute Resolution (IDR)

IDR is a structured but informal process for members and the Association to resolve disagreements before they escalate further. Either side may request IDR.

{legalSection("enforcement/idrs")}

A workable IDR process generally includes:

- A written request from the member, briefly describing the dispute and the desired outcome.
- Designation of one or two Board representatives to meet with the member.
- A meeting (in person, by phone, or by video) within a reasonable timeframe.
- A good-faith discussion focused on resolution, not blame.
- A written record of any agreement reached, signed by both sides.

IDR is not a hearing. It is a conversation with the goal of finding a workable resolution. Its informality is a feature, not a defect.

## Alternative Dispute Resolution (ADR)

ADR engages a neutral third party. The two main forms are:

- **Mediation.** A trained mediator helps the parties negotiate their own resolution. The mediator does not decide; the parties do. Mediated agreements that are reduced to writing become enforceable contracts.
- **Arbitration.** A trained arbitrator hears evidence and renders a decision. Arbitration may be binding (the decision is final, with very limited appeal) or non-binding (either party may proceed to court if dissatisfied). Read your governing documents and any ADR clause carefully — “arbitration” means very different things in different contracts.

{legalSection("enforcement/adrs")}

## When ADR is required before suit

Many jurisdictions require the parties to attempt ADR before filing certain types of HOA lawsuits. The categories typically covered include enforcement of governing documents, election challenges, and disputes over the meaning of the {docs_abbrev}.

{legalSnippet("enforcement/idrs")}

Check with counsel before initiating or responding to litigation; failure to satisfy a pre-suit ADR requirement can result in dismissal or recovery of the other side’s legal fees.

## What disputes are *not* suitable for IDR/ADR

Some matters belong on a different track:

- **Imminent threats to safety or property.** Use the enforcement process — and, where appropriate, civil authorities.
- **Delinquency collection.** Follow the collection policy; ADR is generally not the first step.
- **Disciplinary hearings for rule violations.** Use the hearing process described in [*Rules creation and enforcement*](#rules_enforcement) — not IDR.
- **Insurance claims and litigation.** Coordinate with the carrier and counsel; do not commit the Association in IDR to positions that affect coverage.

## Practical tips

- **Be even-handed.** A member who senses the Board has prejudged the matter is unlikely to settle.
- **Do not negotiate in public.** ADR and IDR work because they are confidential and exploratory; conducting them at an open meeting freezes positions.
- **Confirm authority.** Whoever represents the Association in ADR should know the Board’s authorized settlement range. Coming back to the Board to ratify each tentative agreement breeds frustration.
- **Document the outcome.** A handshake resolution that no one writes down becomes the source of next year’s dispute.
- **Use counsel for non-routine matters.** A short pre-mediation conversation with the Association attorney prevents many missteps.

## After the dispute

When a dispute concludes, capture any lessons learned:

- Did a rule, standard, or procedure produce the dispute? Should it be revised?
- Did the disclosure or notification process fail? Can it be improved?
- Did the Board’s tone contribute to escalation? What can we do differently next time?

A Board that learns from disputes has fewer of them.

___
newpage

# Hybrid and virtual meetings{#virtual_meetings}

Most Boards now hold at least some meetings online, in whole or in part. Done well, hybrid and virtual meetings expand member participation and reduce barriers to attending. Done poorly, they create governance and notice problems.

## When virtual or hybrid meetings are permitted

Whether the Association may hold a meeting entirely online, or only as a hybrid (some members in person, some online), depends on:

- Our governing documents (Bylaws may address it expressly or be silent);
- The state statutes governing common interest developments;
- The notice provided to members for that specific meeting.

{legalSnippet("open_meeting/notice_requirement")}

When the governing documents are silent and the statute permits, the Board may adopt a policy describing when virtual or hybrid meetings will be used. That policy then becomes the consistent basis for future meetings.

## Notice requirements still apply

The shift to virtual or hybrid does *not* relax notice requirements. Notices must:

- Reach members through the same channels (mail, email, posting) used for in-person meetings.
- Be sent within the same timeframes our governing documents and statute require.
- Identify the meeting platform and provide login information clearly enough that any member can join.
- Identify a physical location for hybrid meetings.
- Be archived as part of the meeting record.

## Conducting the meeting

A few practices keep virtual and hybrid meetings orderly:

- **Test the technology before each meeting.** Confirm audio, video, screen-sharing, and remote access work for the chair and any presenters.
- **Identify everyone.** At the start of the meeting, every Board member states their name. Members joining are admitted from a waiting room and identified.
- **Use a clear participation protocol.** State how members raise their hands (chat, reaction, voice), how the chair recognizes speakers, and how the open forum will be conducted online.
- **Run the meeting against the agenda.** The meeting structure stays the same as for in-person meetings; only the medium changes.
- **Mute when not speaking.** Background noise breaks meetings.
- **Confirm votes audibly.** Roll-call voting is simpler than visual hand-counts in a virtual environment and produces a clear minute record.
- **Address technical interruptions calmly.** If a director loses connection, pause; if a member is disrupting, mute and address it under your participation policy.

## Executive sessions

Virtual executive sessions are permitted in most jurisdictions where executive session is permitted at all, but use a separate, secured channel — a different meeting link, password-protected, with a waiting room. After the executive session ends, the open meeting resumes on the original link.

## Recording meetings

Do not record Board meetings as a default practice. Recordings of open meetings:

- Are likely discoverable in litigation, even when minutes would have been the only formal record.
- May discourage candid Board discussion.
- Raise privacy questions if members appear in the recording.
- Create a retention obligation that adds to the Board’s records workload.

Minutes — not recordings — are the legal record of what was decided. If a recording is made for the limited purpose of preparing the minutes, delete it after the minutes are approved.

## Accessibility

Virtual meetings should not become a barrier for members without internet access or with limited technical comfort. A telephone dial-in option, in-person attendance for hybrid meetings, and patient onboarding for first-time virtual attendees keep the door open for everyone.

___
\
ewpage

# Emergency preparedness{#emergency_preparedness}

No Board can prevent every emergency, but every Board can prepare for one. The work done in advance — plans, contact lists, vendor relationships, insurance review, reserve liquidity — is the difference between a well-handled crisis and one that compounds into a second crisis.

## What “emergency” means here

For an Association, an *emergency* is any event that:

- Threatens life or safety on Association property;
- Causes significant damage to common-area assets;
- Disrupts essential services (water, power, sewer, access);
- Triggers an insurance claim or potential liability; or
- Requires Board action faster than the regular meeting cycle allows.

Common examples: storm damage, fire, water main break, fallen tree blocking access, gas leak, sewer overflow, sustained power outage, prolonged elevator outage, criminal activity, or, in some regions, earthquake, wildfire, hurricane, or flood.

## A simple emergency plan

A workable plan covers four areas:

### 1. Roles and authority

Define in advance who has authority to act when there is no time for a Board meeting:

- Which officer (typically the President) may authorize emergency repairs up to a stated dollar threshold.
- Which officer may engage emergency vendors {ifThen(!hasText(mg_type, "self"), "or direct our " + mg_reference, "")} on the Association’s behalf.
- Who notifies members and through what channels.
- Who coordinates with civil authorities (police, fire, building department).
- The threshold above which a special Board meeting must be called.

Document these authorizations in a Board resolution. Without it, well-intentioned action by an individual director may not bind the Association.

### 2. Emergency contacts

Maintain an up-to-date list, available to every director, of:

- {ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " (24-hour line);", "Each officer (with after-hours contact);")}
- Insurance agent or broker, with carrier claims numbers;
- Association attorney;
- Reliable vendors for emergency response: plumber, electrician, roofer, water-extraction/restoration, tree service, locksmith, security, snow removal where applicable;
- Local utilities (water, power, gas, sewer);
- City of {city} non-emergency dispatch and relevant departments (public works, building);
- A few committed volunteer members who have agreed to help in a serious incident.

Review the list every six months. Phone numbers go stale faster than you would expect.

### 3. Member communication

In an emergency, *information vacuum is filled by rumor*. Plan for fast, factual communication through multiple channels:

- Email blast or association-management software notification;
- Posted notice at the {ifThen(valueExists(clubhouse_ref), clubhouse_ref + " or other prominent common area", "main entrance or other prominent common area")};
- Door hangers for issues affecting specific {dwelling_type}s;
- Phone-tree for members without email;
- Website update for members and prospective buyers.

Every message should state: what happened, what is being done, who is doing it, what members should do (if anything), and when the next update will follow. Even “we don’t yet know X; we expect to know by Y” is information.

### 4. Insurance and financial readiness

Three things to confirm *before* an emergency:

- **Insurance coverage limits and deductibles** are adequate for the most likely losses (see [*Insurance*](#insurance)).
- **Operating cash and reserves** include enough liquid funds to pay an emergency contractor before insurance proceeds arrive. Reserve cash should be in instruments that can be liquidated quickly.
- **Authority to advance funds** between accounts, if needed, is documented in a Board resolution so the Treasurer can act without waiting for a meeting.

## Region-specific risks

The single most useful step a Board can take is to identify the two or three emergencies most likely to affect *our* community and prepare specifically for them. {ifThen(state === "California", "For California associations, earthquake and wildfire risk are foundational; review earthquake coverage and any Wildland-Urban Interface obligations annually. ", "")}If our community is in a flood plain, hurricane zone, or area subject to severe winter storms, plan accordingly. Local emergency management agencies publish hazard assessments that are worth a read.

## After the emergency

Within a few weeks of any significant incident, conduct a brief debrief:

- What worked? What didn’t?
- Were the right people contacted, in the right order?
- Was member communication timely and accurate?
- Did insurance respond as expected?
- What should change in the plan?

Update the plan and the contact list. File the debrief with the Board records. Each emergency, used well, makes the next one less of one.

## A note on legal exposure

In an emergency, directors making good-faith decisions to protect the Association are generally protected by the business judgment rule and by D&O insurance — *provided* they act within the scope of their authority and in compliance with the governing documents. The plan described above is part of how directors stay within that protection.

{legalSnippet("fiduciary/business_judgment")}

___
\newpage

# Our Annual Meeting and Elections

Our Annual Meeting and Elections are *the big event*—often the only meeting many homeowners attend, and where many form their impression of how well the Board operates. Our Bylaws require us to hold it in {month_annual_meeting}.

For the elections component, larger associations may wish to engage an *elections service* to handle ballots, notifications, and Inspector duties. If so, engage them at least 4–6 months in advance.

## Preparation checklist for our Annual Meeting and Elections

Preparation begins months ahead, as documented in the Periodic Calendar and [Directors Duties](#directors_duties).

Preparation includes the following:

### At least three months before the meeting

An ad hoc Nominating Committee is appointed to develop a list of qualified candidates — one for each opening. (See the Nominating Committee charter described in our Committees’ Handbook.)

A notice is sent to our members announcing Board openings and requesting that any interested members submit their names and a brief biographical and/or campaign statement of up to (for example) 200 words.

### Two months before the meeting

An Awards Committee is appointed. (See the charter for the Awards Committee described in our Committees’ Handbook.)

Appoint one or three Election Inspectors to oversee election fairness. Inspectors must be independent third parties—not related to candidates or Board members, and not employed by or under contract with the Association (unless expressly authorized as neutral). {ifThen(state === "California", "Duties are defined under California Civil Code § 5110. ", "")}A [list of Inspector duties](#page_election_inspectors) is included later in this section.

{ifThen(ballot_counters > 1, "About the same time we appoint " + ballot_counters + " or so pairs of ballot counters (a reader and a tally marker in each pair) to assist the Election Inspectors(s) in counting ballots. They, too, should be independent third parties, unrelated to candidates or Board members and not employed by the Association.", "")}

### At least forty-five days before the meeting

The Nominating committee completes its nominations and forwards any nominee statements it has received to our {ifThen(!hasText(mg_type, "self"), mg_ref, "secretary")} for preparing our [Annual Meeting and ballot announcement mailer](#elections_mailer_illus).

### At least thirty days before the meeting

Our Annual Meeting and ballot announcement mailer must be mailed *at least* 30-days before the meeting.

The Social Committee is contacted to arrange for our post-meeting social.

Committee chairs are contacted to prepare a report for their respective committees, if so desired.

Preparations are scheduled and listed in the Periodic Calendar section of our Directors’ Binders and in discussion of [Directors Duties](#directors_duties).

In scheduling our meeting and conducting elections we must ensure we comply with our Election Rules, located in the Rules section of our Residents’ Handbook.

## Our Annual Meeting

The President usually conducts this key meeting. Except for aspects related to the election, we have flexibility in the content and conduct of the meeting. Here is a list of suggested activities that have worked well:

* The President opens the meeting and welcomes members.
* The Election Inspector accepts final Board candidate nominations from the floor, accepts remaining ballots and closes the polls. Voting early in the meeting before incumbents are introduced allows us to avoid *equal time* candidate issues that otherwise might arise.
* Board and committee volunteers are introduced.
* Our Treasurer reports on our finances.
* Our committees report on their activities and accomplishments.
* Our President reports on our projects and activities for the year and our plans for the future.
* We discuss Association business.
* We present awards to valued volunteers.
* Ballots are counted, subject to member observation, while refreshments are served.
* We announce the results of the election and adjourn to a social.

### The President opens the meeting

Our President opens the meeting, welcomes members and explains the agenda for the evening.

### We conduct our Board Elections

At this time in the meeting, any Board candidates who wish may make a statement of up to three minutes. Up to three proponents and three opponents for each published ballot issue may make statements of up to three minutes each.

The Election Inspector opens the floor for final write-in nominations. Then, nominations are closed and members mark, seal and submit any remaining ballots. Then, the polls are closed.

If we do not have a quorum represented by attendees, ballots and proxies, elections may not be completed that evening and the Annual Meeting will be reconvened at the first Board meeting following the Annual Meeting{ifThen(state === "California", " at which time the legal quorum requirement drops to 25% of membership, making it much easier to conclude the election", " giving us more time to solicit sufficient ballots and proxies to conclude the elections")}.

While the meeting continues, the Election Inspector(s) should complete validation of submitted ballots and then, in preparation for counting the ballots, remove the inner ballot envelopes from any mailing envelope containing voter identification. The inner ballot envelopes should remain sealed for now.

### We introduce our Board and committee volunteers

This meeting is a great opportunity to recognize our volunteers and for members to connect names with the faces of those they’ve been reading about in our newsletters and on our website.

### Treasurer’s report

The Treasurer gives a brief overview of how our dues are spent, highlights significant operating expenses and reserve items, underscoring any that have changed significantly, and explains trends or upcoming events that may affect us. Finally, the Treasurer gives a brief summary of our financial condition.

### Committee reports

Committee reports allow our volunteers to brief members about what they’ve been doing for us and what they plan for the future, to encourage homeowners to join the committee and to acknowledge individual committee member’s contributions.

### President’s report

The President outlines our activities and projects for the year, explains special issues we have dealt with, proposed solutions and plans for the future.

### We discuss Association business

Discussion and substantive decisions may be limited to only those items placed onto the agenda by the deadline indicated in the Annual Meeting and ballot announcement letter. The President also may allow other matters to be discussed, at his or her discretion. However, the full agenda may cause the meeting to run late if unexpected business isn’t dealt with efficiently.

A common Annual Meeting pitfall: members who skip regular meetings may arrive with accumulated grievances. Meetings can spiral off-agenda, lose attendee interest, and run very late. Guard against this by:

- Requiring agenda items to be submitted by a published deadline—stated in the meeting announcement, newsletter, and website.
- Inviting members with concerns to an upcoming regular Board meeting *before* the Annual Meeting, where issues can receive proper time and attention.
- Opening the Annual Meeting with a reminder of that invitation, keeping the agenda moving, and tabling items that threaten progress.

### We present awards

Few investments yield a better return. Recognition repays itself many times over in future volunteer commitment. As a volunteer-driven organization, our awards program is vital.

Traditionally, toward the end of our Annual Meeting we have presented awards to
* retiring Board and committee volunteers who have contributed at least a full {numberToWords(yrs_dir_term)} year term of service with good effort.
* volunteers who have made especially notable contributions.
* homeowners with the best landscape maintenance (our *beautification* awards).

You may wish to read the charter for our Awards Committee in the Committees Handbook section of this Directors’ binder. (And don’t forget, if someone on the Awards Committee deserves an award, ensure he or she is taken care of by an *unofficial* awards committee!)

Awards don't have to be expensive—a plaque, certificate, or bouquet is enough. It's the public acknowledgment that matters. The Awards Committee charter includes a certificate example you can produce with any computer. {ifThen(has_seal, "Emboss it with our corporate seal, kept by our Secretary. ")}Signed by the President and framed, it becomes a lasting expression of thanks for little more than the cost of a frame.

### Ballots are counted

The/an Election Inspector announces that the counting and tabulation of ballots will begin and that any member is welcome to observe the process.

By this point the Election Inspector(s) should have removed all inner ballot envelopes from any mailing envelopes containing voter identification information. Additionally, the inner ballot envelopes already may have been divided up into piles for any ballot counters the Election Inspector(s) wish to use.

{ifThen(ballot_counters > 1, "For an association our size, the Election Inspector(s) may find it useful to have " + numberToWords(ballot_counters) + " pairs of ballot counters to assist in counting ballots. These should be independent third parties, unrelated to candidates or Board members; additionally, they should not be a person or part of a business entity who is currently employed or under contract to the association for any paid services unless expressly authorized and deemed neutral and without conflict of interest by the Board of Directors. In pairs, one person can open and read ballots to the other, who tallies the votes onto a [Ballots Tabulation Worksheet](#ballot_tab_worksheet).", "")} {ifThen(ballot_counters > 2, "Results from multiple worksheets can then be aggregated onto a single summary sheet.", "")}

The President may announce that, while ballots are being counted, we will recess for refreshments. This allows members to witness the counting—important for demonstrating transparency—and/or socialize, making good use of the time.

Upon completion of the tabulation, the/an Election Inspector informs the President of the results, who then announces the results to the Board and membership, adjourns the meeting and invites members to continue the post-meeting social.

### After the meeting we have a social

The Social Committee can arrange coffee, drinks, and refreshments—perhaps a cake with a *Thank you* message honoring retiring volunteers. The social is also a natural opportunity to identify future Board and committee candidates.

## Our Annual Meeting and ballot announcement{#elections_mailer}

This is our official notification of our Annual Meeting and elections.

At least 30-days before we mail this announcement, we should send members a notice, via our newsletter or a letter, requesting those interested in running for the Board to inform the Board and provide a brief personal statement by no later than 45-days before the Annual Meeting. This allows us to include their names on the ballot and their statements with our Annual Meeting and ballot announcement.

{ifThen(state === "California", "California Civil Code 5115 requires that — for an association that conducts elections at its annual meeting — we must mail our Annual Meeting and ballot announcement at least 30 days before the elections.", "Our Bylaws list specific requirements for mailing the meeting notice. In any event, to give our members sufficient notice to attend, we should try to mail it at least 30 days before the meeting.")}

### Annual Meeting and ballot announcement mailer{#elections_mailer_illus}

Our Annual Meeting and ballot announcement mailer should include

* Envelope for mailing the materials to members.
* A letter announcing the meeting and elections and encouraging members to attend.
* Agenda.
* Statements by candidates running for the Board. Ensure you coordinate with the Nominating Committee to have their list in time for the mailing, and include statements from other candidates as well. All candidates — including those not nominated by the committee — must be allowed the same opportunity to include such statements. We may set a limit on the length of such statements, e.g., 200 words.
* Proxy form (if permitted by your governing documents), which allows one to transfer their voting right to another person or to the Board.
* A secret ballot for electing Board members and any pending issues votes. It must meet requirements for a mailed secret ballot:
  + It must be on a separate sheet or detachable from any other page containing ballot instructions or member ID.
  + It must not contain any marks that would enable the voter to be identified.
  + A separate [ballot envelope](#elections_mailer_illus) must be included for the voter to enclose and seal the ballot. Such envelope must not contain any information that would allow identification of the voter.
  + A [return envelope](#elections_mailer_illus) must be provided for mailing the sealed ballot envelope back to the designated Election Inspector(s).

![Annual Meeting and ballot announcement mailer](images-md/Election materials.jpg){width=75% cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=plain cap_label_style=plain}
___
\newpage

### Annual Meeting & Ballot Announcement

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

**{formal_name}**{style align=center size=1.2em}

{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + ", " + mg_address1 + ifThen(valueExists(mg_address2), ", " + mg_address2) + "; " + mg_city + ", " + mg_state + " " + mg_zip, address1 + " " + ifThen(valueExists(address2), ", " + address2) + "; " + city + ", " + state + " " + zip)}\

<br>

**Re: Our Annual Meeting, Board Elections and Social\
{month_annual_meeting} [day], [year]**

<br>

Dear Neighbor:

Our Annual Meeting, Board Elections and Social will be here soon. Please mark your calendar and plan to attend and show our volunteers who have been working for us all year we support them. Even if you haven’t attended regular meetings before, you won’t want to miss this important annual event.

This year, our {assn_name} Annual Meeting, elections and social will be on {month_annual_meeting} [day], [year] from [suggested: 7-to-10 PM]. We’ll be meeting at [location]. Those attending online can do so via [meeting login information].

 We will be electing [number] Directors to our Board for {numberToWords(yrs_dir_term)} year terms and will briefly review our finances, accomplishments for the year, current issues affecting us such as [most significant issues here], and plans for future projects. We’ll also say “Thanks” to a few of our neighbors who have made notable contributions for us this year. Afterwards we’ll have a social.

**Please complete and return enclosed secret ballot**

Please complete your Ballot, seal it in the Secret Ballot envelope, sign the Secret Ballot envelope, and **return it to the Election Inspector in the enclosed mailing envelope at least five days before the meeting or hand-deliver to the Election Inspector before ballots are counted at the meeting.**

**If you do not vote**

*Please do return your ballot regardless as it helps us to attain quorum* which, historically, has been difficult and failing to meet quorum requires additional time and burden on your neighbors.

**Whether you vote or not...**

We look forward to seeing you there and at our social afterwards! It's a great time to meet neighbors, learn more about our neighborhood and opportunities to become involved in our community!

Sincerely, 

[President’s name], President

___
\newpage

### Agenda{#example_agenda}

\

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

**Agenda**{style align=center size=1.2em}

Annual Meeting — {formal_name}{style align=center}\
{month_annual_meeting} [day], [year]\
[Address of meeting]\
[Online meeting login information]

<br>

01. Call to Order

02. Final candidate nominations from the floor

03. Statements from candidates and issues advocates  
(3 minute limit)

01. Submission of remaining ballots, closing of polls

02. Introductions of current Board and Committee members

03. Treasurer’s report

04. Committee reports

05. President’s report

06. Unfinished business

07. New business

08. [Any special programs can go here]

09. Awards presentation

10. Recess for refreshments and counting of Ballots

11. Election results are announced if quorum represented

12. Adjournment

___
\newpage

### Statements by Candidates for Board of Directors

\

![](images-md/Example-sticker-200.png){width=80px position=float-right}\  

**Statements by Candidates for Board of Directors**{style align=center size=1.2em}

Annual Meeting and Elections{style align=center}\
{formal_name}\
{month_annual_meeting} [day], [year]

<br>

Introductions below are not for campaign purposes.

<br>

Candidates for this year’s elections include Greg McManus, Linda Olson and Jim Barton. Nominations will also be accepted from the floor on the evening of the meeting.

**Greg McManus** {ifThen(home_or_townhome === false, "# 220", "620 Fountain Lane ")}

I bought a {dwelling_type} here at {assn_name} in 2010 and have very much enjoyed living here. I have served on our Board for the past year and on the Architectural Committee for the two years preceding that. I am keenly interested in the appearance of our neighborhood and in maintaining the quality and uniqueness that attracted me here. As a Board member, I would continue to help the Board protect our property values and represent the interests of our community.

**Linda Olson** {ifThen(home_or_townhome === false, "# 156", "716 Fountain Lane ")}

I am presently employed as accounting supervisor for a local manufacturing firm, where I have been working for 7 years. I have a Masters in Accounting from Northeastern University. I have participated for the last two years on the Budget committee as well as the Grounds and Maintenance Committee. Last year I worked with our Treasurer on long term cash flow projections, analyses of maintenance and utility expenses and projects to improve the market value of our property. I hope to continue to serve our community by being elected to our Board.

**Jim Barton** {ifThen(home_or_townhome === false, "# 132", "712 Fountain Lane ")}

Jim has lived in {city} for eight years and has enjoyed watching {city} develop and the downtown area be renovated. He and Jane have two children: Linda, four years old and Janine, 16 months old. He has previously served 4 years on our Board. A registered Professional Engineer, Jim is a project manager for a nearby mechanical engineering and contracting firm. He told us “I would be pleased to fulfill my duty and take my turn helping to manage {assn_name}.”

___
\newpage

### Secret Ballot

![](images-md/Example-sticker-200.png){width=80px position=float-right}\  

**Secret Ballot**{style align=center size=1.2em}

Annual Meeting — {formal_name}{style align=center}\
{month_annual_meeting} [day], [year]\
[Meeting location]

**Instructions**: Record your vote below. We use a *cumulative* system of voting for candidates. This means each household has a total of [Number of Board openings this election] votes that may be allocated as the homeowner(s) chooses. For example, you may cast one vote for each candidate, or all votes for a single candidate, or any other combination you choose so long as the total number of votes you cast does not exceed the total allowed.

{legalSnippet("election/timeline")}

{legalSnippet("election/ballot_requirements")}

* Seal your ballot within the envelope marked *Ballot*
* Seal the ballot envelope within the enclosed mailing envelope. Include no identifying information.
* Enter your name, address and signature on the mailing envelope to qualify your ballot for counting.
* Either mail the enclosed mailing envelope at least five days before the meeting or hand-deliver to the Election Inspector before ballots are counted at the meeting.

**I/We hereby cast our [Number of openings] votes for Board of Directors candidates as follows:**

|  | **Number <br>of votes** |  | **Candidate** |
| :--- | :--: | --: | :--------------------- |
| | ____ | | [ Pre-announced candidate name ] |
| | ____ | | [Pre-announced candidate name] |
| | ____ | | [Pre-announced candidate name] |
| | ____ | | Write-in: |
| | ____ | | Write-in: |
| | ____ | | Write-in: |
| **Total** | ____ | <span style='font-size:14px; '>&#8592; </span>| Total must not be more than [number of Board openings] |

___

**I/We hereby cast my/our votes for issues as follows:**

| **Issues** | | |
| :------------------- | --- | --- |
| [Issue 1 description ] |  ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} Yes |  ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} No |
| [Issue 2 description ] |  ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} Yes |  ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} No |

<hr>

Seal your ballot within the envelope marked *Ballot*. Either return in the enclosed mailing envelope or hand-deliver to the Election Inspector at the Annual Meeting. *It must be received before the polls are closed at the Annual Meeting to be counted.*

___
\newpage

### Ballot Envelope

To meet requirements for a *secret* ballot, an envelope must be provided to each member for *sealing* their ballot. This ballot envelope must not contain a return address or any information or markings that would enable identification of the voter. #9-size envelope is suggested.

### Return Envelope for Ballot Envelope or Proxy

An envelope must be enclosed to enable members to return the Ballot Envelope or proxy by mail. This envelope should be addressed to the *Election Inspector* at the association’s mailing address. #10-size envelope is suggested.

### Mailing envelope for entire election *package*

This is the largest of the envelopes, for mailing out the annual election components. #11-size envelope is suggested.

## The Election Inspector(s){#page_election_inspectors}

To ensure fair elections, our Board appoints an Election Inspector{ifThen(state == "California", " in accordance with California Civil Code § 5105, which applies to\n\n- board elections.\n- any required voting for assessments.\n- voting required by the governing documents for amendments to the governing documents.\n- voting on granting exclusive use for any common area.", ".")}

{legalSnippet("election/inspector")}

### Election Inspector(s) must be an independent third party

An Election Inspector must be an *independent third party*—someone not on the Board, not a candidate, and not related to either. They may not be employed by or under contract with the Association unless expressly deemed neutral by the Board.

### Election Inspector(s) duties

{ifThen(state === "California", "California Civil Code § 5110 describes the Election Inspector(s) and their duties. To comply we use the following list:\n\n- Determine the number of members entitled to vote and the voting power of each. Preparing a [*Ballots Receipt Log*](#ballots_receipt_log) with names of eligible voters will help to ensure the correct number of ballots are received from each eligible voting interest.")}

* Determine when the polls shall close, consistent with our governing documents. Barring unforseen circumstances, this will be at our Annual Meeting as indicated on our Annual Meeting agenda.

* Receive mailed ballots. As each ballot mailing envelope is received, the voter is verified and checked-off on the *Ballots Receipt Log.*

* Determine the authenticity, validity and effect of proxies, if used. Exchange valid proxies (if proxies are being used) for ballots and ballot sealing envelopes at the Annual Meeting.

* Accept any nominations from the floor at the Annual Meeting for write-in candidates.

* Accept sealed ballots from members who present them at the Annual Meeting and then close the polls, as indicated on our Annual Meeting agenda.

* Count and tabulate all votes and determine the results of the election. Having a prepared *Ballots Tabulation Worksheet* (see example on page 57 ) can facilitate this. (The Election Inspector(s) may decide to be assisted by other ballot counters who, themselves, must be independent third parties, unrelated to candidates or Board members and not employed by the Association.) The ballot counting and tabulating process shall occur only at the properly noticed Annual Meeting — no ballot may be opened prior to this — and the process may be witnessed by any member. However, to save time, verification of members’ information and signature on the outer envelope may be done by the Election Inspector(s) prior to the meeting or ballot counting.

* Report the tabulated results of the election to the Board of Directors.

* Keep all ballots and ballot receipt and tabulation records until the time allowed by law for challenging the election has expired, {ifThen(state === "California", "which is nine months in California")}at which time custody shall be transferred to the association.

* If a recount or other challenge to the election process is made, upon written request, make the ballots available for inspection and review by an association member or his or her authorized representative. Any recount shall be conducted in a manner that preserves the confidentiality of the vote.

* Hear and determine all challenges and questions arising out of or in connection with the right to vote.

* Perform any acts as may be proper to conduct the election with fairness to all members in accordance with our Election Rules, governing documents and applicable laws.

* Decisions or acts of a majority of Election Inspectors will be deemed the decisions or acts of all.

* Any report made by the Election Inspector is prima facie evidence of the facts stated in the report.

___
\newpage

### Ballots Receipt Log{#ballots_receipt_log}

\

![](images-md/Example-sticker-200.png){width=80px position=float-right}\  

**Ballots Receipt Log**{style align=center size=1.2em}

Annual Meeting Elections — {formal_name}{style align=center}\
{month_annual_meeting} [day], [year]

Using a prepared list of eligible voters helps to ensure only one vote is received from each eligible voting interest.

&nbsp; 

| Date Received (before meeting) | Rcvd at Annual Meeting (checkmark) | Eligible Members | Property Address |
| ---------- | ---------- | -------------------------- | ------------------------- |
| | | [Pre-populate this list with our eligible members and addresses] | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |
| &nbsp; | | | |

___
\newpage

### Ballots Tabulation Worksheet{#ballot_tab_worksheet}

![](images-md/Example-sticker-200.png){width=80px position=float-right}\  

**Ballots Tabulation Worksheet**{style align=center size=1.2em}

Annual Meeting Elections for {formal_name}{style align=center}\
{month_annual_meeting} [day], [year]

&nbsp; 

Hint: To expedite counting, use tick marks to tally votes, e.g., 12 = ![](images-md/tally-marks-12.png){height=13px class="inline-icon"}

| **Candidates** | **Votes** | **Total**
| :----------------------- | :-------------------------------------------------: | :--: |
| [Pre-announced candidate] | |
| [Pre-announced candidate] | |
| [Pre-announced candidate] | |
| Write-in: | |
| Write-in: | |
| Write-in: | |

&nbsp; 

| **Issues** (if any) | Yes | No |
| :--------------------- | :----------------------------: | :----------------------------: |
| Issue 1  &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; | &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; | &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; |
| Issue 2 | | |
| Issue 3 | | |
| **Totals** | | |

___
\newpage

# Annual report

Most volunteer contributions go unnoticed by the broader membership. An annual report addresses this by:

* Giving visibility to volunteers' work
* Strengthening the Board/homeowner relationship
* Helping meet state reporting requirements

{ifThen(state === "California", "Note, California Corporate Code § 8321 specifically requires that an incorporated association, with more than $10, 000 in gross revenues or receipts during the fiscal year, prepare an Annual Report not later than 120 days after the close of the corporation’s fiscal year. It requires that the report include\n\n- a balance sheet as of the end of the fiscal year.\n- an income statement for the fiscal year.\n- a statement of changes in financial position for the fiscal year.\n- any report by independent accountants or, if there is no report, the certificate of an officer that such statements were prepared without audit from the books and records of the corporation.\n- the address of where the names and addresses of the current members are located.")}

___
\newpage

## {assn_name} {new Date().getFullYear()} Annual Report

\

![](images-md/Example-sticker-200.png){width=80px position=float-right}

Completing our {yearsSince(yr_assn)} year as an Association closes a busy period for us. Our most significant accomplishments for {new Date().getFullYear()} describe what is mostly involved in restructuring a business — and the product reflects the quality time some of our neighbors have given to make it happen.

### Our new look

No matter how well run, almost any organization can benefit periodically by taking a fresh look at the way it manages itself. This year we reviewed some management tools developed and used by other associations and compared them with our own. Thanks to the talent we’ve been fortunate to have had on previous Boards and committees, we found our practices and procedures compared quite favorably and were far superior to many. Nonetheless, we were determined to undertake a healthy checkup. The result is some new policies and further improvements in the ways we manage our as sociation.

As part of our organizational refurbishment, we’ve crafted a new Directors’ Handbook. It includes an orientation for new Board members, descriptions of directors’ duties, charters for our current committees and those we may appoint in the future, management tools, forms and letters, control documents such as our periodic events calendar and activities tracking report, and reference sections for our policies, rules, architectural standards, Bylaws and {docs_abbrev}.

You may have seen some changes as a result of our efforts. A few of them are described below.

We are especially appreciative to Marge Bates who volunteered as chief editor of our Directors’ Handbook. We are also grateful to Gary Kiel for lending his digital expertise to our project and for the time he spent interviewing our committee chairs and revising committee charters.

We have already received healthy returns for our time investment in this project!

### Board Advisory Committee Chartered

Each year, a homeowners association loses Board members as their terms expire or as they retire. Losing a valued director after a two year term, perhaps just when making his or her most valuable contributions, is difficult. Last May, we chartered a Board Advisory Committee to which we can appoint outstanding former Board members whose experience we would regret losing to retirement. It provides standing for their continued participation in meetings and on projects, but without the burden of an active directorship. Since our appointments of Jeff Dean, JoAnne Minor and Bill Gossett, this committee has proven invaluable.

### Volunteers Recognition

We very much depend upon volunteers in our organization. At our {new Date().getFullYear()} Annual Meeting we inaugurated our annual awards program to recognize volunteers who have made notable contributions of time and talent.

### Adopted Guidelines for Rules Creation

In May, we drafted and approved a set of guidelines for Rules Creation and Modification. These guidelines ensure for openness and member participa tion in creating or modifying our rules. Following those guidelines, we drafted, published, held hearings for, and passed a set of rules we feel are fair and should address many of the problems common for a community like ours.

### Amendments to {docs_abbrev}

In January we passed much-needed amendments to our Bylaws and {docs_abbrev}. As a result, we have *plugged some loopholes, * eliminated a couple of unfair provisions and brought it more up to date with {state} state law as well as contemporary lifestyles:

01. An application for approval by the {arc_name} now needn’t be mailed to the official address of the Association — one may simply give it directly to the {arc_abbrev} chair person or Board President.

02. The provision allowing the chair the power to approve an architectural application has been eliminated. Now, applications will always be acted upon by the {arc_name}, better ensuring balanced and fair consideration of each application.

03. It is no longer a violation of the {docs_abbrev} for a writer, artist, computer programmer, consultant, or other person whose work is completely unobtrusive — to work at home.

04. We may now appoint non-directors to committees.

05. The loophole allowing residents to park their vehicles in guest parking places has been closed, enabling us to greatly improve our parking situation.

### Master Plan

Now, our big project is the Master Plan. It includes our architectural standards for exterior improvements and policies relating to our Architectural Review process. A draft has been completed. Once approved, it should help our {arc_name} in administering prudent controls to protect our property values. {ifThen(assn_type == "Planned Development", "Providing a copy to the City of " + city + " Planning Department may help our residents to obtain city approval more easily for those projects that require it.")}

### Socials Great Success!

We had two very enjoyable social get-togethers. Our potluck picnic and barbecue this summer and our social following our Annual Meeting were both a lot of fun. Watch for the next one and don’t miss it!

### Signage

We have placed a number of signs: We have new speed limit and five “Slow — Children At Play” signs. Reports from members of speeding are way down. “Private Property — No Soliciting” signs have been ordered for each of our entrances.

### Recycling

Recycling is doing very well here. Jeff Dean, Alice Shannon and I have signed up as block captains for {city} ’s recycling program. If you would like information about recycling, or need containers for your plastic bottles, glass or cans, contact one of us.

### City Projects

We’ve participated jointly with neighboring HOAs on projects such as car wash noise abatement, initiating a program addressing disaster preparedness and water conservation, and successfully representing our collective households in the Public Works hearing on closure of the Rosewood Road access to Central Expressway.

### Newsletter Inaugurated

In April we approved a new charter for our newsletter committee. Since then we’ve used our new format to keep everyone informed of events, significant issues, problems and solutions, notice of meetings, alerts to hazards, and our involvement in City matters. Of course, we are always interested in contributions and involvement with our Newsletter Committee.

### The Future

*You* are the future of {assn_name}. Our future depends upon your participation. If we are content to assume others will manage it in our best interest, we may be robbing ourselves. We will always depend upon member participation, upon the initiative of those who will attend Board meetings, serve on committees or the Board, involve themselves directly to ensure we are soundly managed, anticipate and minimize problems, engineer sound solutions, plan our finances, provide good communications with our membership and ensure the continued good health of our investments.

Karen Mason
President

___

## Treasurer's Report

### Closing Out {new Date().getFullYear()}

Included in the back of this report you will find an income statement and a balance sheet as of the end of the fiscal year and a statement of changes in financial position for the fiscal year.

During {new Date().getFullYear()}, our Board worked hard to maintain the sound financial position of the Association. As a {numberToWords(yearsSince(yr_built))} year-old development, our cash outlays have been primarily to pay for maintenance, common area utilities and administrative expenses of the Association. However, it is crucial to our long term property values that we also continue to accumulate adequate reserves. Over the last {numberToWords(yearsSince(yr_built))} years we have steadily added to our reserves so we will have funds available when needed to replace or make substantial repairs to our common areas. As we close new {new Date().getFullYear()}, we carry forward substantial assets, key components of which break down as illustrated in figure “Our Assets.”

In developing the budget for {new Date().getFullYear() + 1}, a copy of which members received in {month_budget_due}, our Board focused upon two principal goals:

01. Ensure that expenses of the current period are well-considered, giving our Association the best value for the dollar; and

02. Ensure creation of adequate reserves to fund future replacements and repairs of our common areas.

The new budget requires a monthly assessment increase of $24 which is needed primarily as a reserves adjustment to ensure that reserves will be adequate to preserve the value of our common areas.

### Expenses

The budget was prepared using actual cost information from the Association’s financial statements through {month_fiscal_end}, {new Date().getFullYear()}. Expenses for {new Date().getFullYear() + 1} are expected to increase by about 4% for each homeowner. The most significant increases are {amount_taxes_inc} to cover state and federal taxes on interest earned on cash balances held in our reserve accounts, $3, 500 for professional fees and an estimated {amount_insur_inc} increase in insurance costs. These increases, fortunately, are partially offset by a {amount_util_red} reduction in utility costs re-estimated for {new Date().getFullYear() + 1} based on actual {new Date().getFullYear()} costs which we have been able to hold down to a level significantly below that originally budgeted.

### Reserves

Healthy reserve balances play a crucial role in maintaining the property values of a {assn_type}. In addition to maintaining the appearance of our individual {dwelling_type}s, property appraisers and lenders demand careful planning for long term maintenance of common areas and accumulation of adequate funds in reserves to carry out these plans. The Board’s responsibility in managing your funds is to have funds available when needed — without accumulating excessive amounts of members’ money in reserves.

We use a two-step process in determining the budget allocation for a particular reserve fund item, such as asphalt or lighting. First, the total amount needed for an item is calculated using the average of actual quotation information presented by companies that repair, replace or service the particular reserve fund item. Next, the incremental annual budget is determined by dividing the unfunded balance of the reserve needed by the number of years remaining prior to the planned repair, replacement or service.

At our Annual Meeting in {month_annual_meeting}, homeowners were presented an overview of the problems we have had with some of our physical assets and our plans to deal with them. As a part of this plan, our {new Date().getFullYear() + 1} budget supplements our existing reserve for asphalt slurry seal on a five year cycle with a new reserve for a complete asphalt resurfacing. {new Date().getFullYear() + 1} funding for the new reserve will be {amount_asphalt} equating to about $6.25 monthly for each homeowner.

The Board welcomes any and all comments and sug gestions that will help us manage your money more effectively. Please join us at board meetings and make your thoughts known.

William Bonner
Treasurer

[Here, include income statement and balance sheet as of the end of the fiscal year, and a statement of changes in financial position for the fiscal year.{ifThen(state === "California", " If we received $10, 000 or more in gross revenues or receipts during the fiscal year, we must accompany our statements with any report by an independent accountant or, if there is no such report, the certificate of an authorized officer that such statements were prepared without audit from the books and records of the association.", "")} ]

___

### Statement of Records Location

Corporate books and records, including names and addresses of our current members, are located at {ifThen(!hasText(mg_type, "self"), mg_co + ", " + mg_address1 + ifThen(valueExists(mg_address2), ", " + mg_address2, "") + ", " + mg_city + ", " + mg_state + " " + mg_zip, address1 + ifThen(valueExists(address2), ", " + address2, "") + ", " + city + ", " + state + " " + zip)}. They may be examined by members by appointment during normal business hours.

___
\newpage

# Rules creation and enforcement{#rules_enforcement}

In addition to restrictions specifically described in our {docs_abbrev}, that document also provides for the creation of other rules by our Board of Directors.

We have two general classes of rules passed by our Board:

* Architectural rules that relate to the review process for approval of exterior improvements that members may make to their properties and the *standards* for those improvements, and
* General rules that regulate other behavior.

Both classes of rules are in our Residents’ Handbook, a section of this binder intended also to be copied and distributed to all residents. Below is a discussion of rules creation and enforcement.

## Why have rules?

Most of us would like to believe that we can live without rules—and we can, *mostly*. However, over time it becomes apparent that a high-density living environment like ours is vulnerable to certain kinds of problems, some of which can seriously affect both quality of life and the value of our investments. A carefully crafted set of rules, created through an open and transparent process and tailored to the needs of our community without being overly burdensome, is necessary both to prevent problems and to resolve them.

Most of the value of having rules is in their *prevention* of problems. Knowing what our rules are helps to sensitize us to each others’ rights and interests and helps to prevent problems from occurring in the first place.

Should problems occur, having published rules provides a basis for resolution, legally if required. Rules provide objective standards that, under the authority of our {docs_abbrev} and Bylaws and the laws of the state of {state}, are legally enforceable.

## Creating rules

In order to ensure fairness, first we must agree on the process for rules creation, consistent with our Bylaws and ensuring member participation and state requirements. The process we use is described in our policy entitled *Guidelines for Rules Creation/Modification, * located in the *Policies* section of this Directors’ binder. Objectives of the policy are

{legalSnippet("rules/amendment_procedures")}

* to ensure transparency and ability of members to review and comment during the process.
* to ensure rules are reasonable; they should not be unnecessarily restrictive and there should be a good reason for their existence.
* to ensure rules are consistent with laws and local ordinances.
* to ensure publicity for new rules. Members and residents must know what the rules are and, to be legally enforceable, they must be published and we must be able to document timely notification of them. It may be especially useful to remind members on our website and in the newsletter about those rules pertaining to frequently recurring issues.

## Enforcing rules

Rules enforcement is one of the most difficult issues faced by new directors, most of whom have never been in the position of enforcing rules and may initially find the idea uncomfortable. However, this hurdle can and must be overcome by understanding that enforcement is a process completely divorced from, and insulated against, personal relationships, without *fear or favor* in its administration. Objective, uniform enforcement of rules by the Board is required in order to preserve the protections those rules afford. A Board may even be sued for failure to enforce. Fortunately, it is possible to create and administer rules in a way that does not significantly interfere with relationships. Methods we use to do this include

* fairness
* education
* administrative insulation
* participation

These methods, part of the *art* of rules enforcement, are discussed earlier in this section in the *Directors’ Orientation* under *Legal Environment.*

### Rules must be published

Before enforcement can take place, *rules must be published.* A court will require proof of thorough publication. This is why our Secretary archives every newsletter and notice, and why our procedure requires multiple notices before a disciplinary hearing. Enforcement takes longer, but the legal foundation is far stronger.

### Enforcement must be uniform

We are required to be uniform in administering enforcement. This usually means we cannot treat one member differently from another — even a director. Consistency is a test that may be applied should enforcement be challenged and inconsistency may compromise the association’s case. We must not allow ourselves to be in a position wherein a judge rules a certain rule is not enforceable because the administrative authority was *arbitrary or capricious* in its enforcement.

{legalSnippet("rules/enforcement_consistency")}

### Enforcement must be careful and deliberate

Don't let emotions drive enforcement—patience and deliberation pay off. Aggressive enforcement is warranted for imminent threats to property or safety, but a stepped notice process has clear advantages:

Most violators comply once notified. Most homeowners are responsible people who occasionally step over a line—a gentle, benefit-of-the-doubt reminder usually resolves the matter without straining the Board/homeowner relationship. Ignored reminders escalate to firmer language.

A consistent schedule is also administratively easier {ifThen(!hasText(mg_type, "self"), "for the " + mg_reference + " and the Board alike", "to maintain uniformly")}—making uniform enforcement more likely.

If you ever defend the Association in court over a contested enforcement action, you will understand firsthand how critical every procedural detail is: evidence of publication, proper notice delivery, documented consistency. Judges often favor the individual over the "bureaucratic HOA." Our thorough procedure may feel excessive at first, but it is your best protection should enforcement be challenged.

### Our enforcement procedure

Our Bylaws, {docs_abbrev}, and state law define due process requirements for enforcement. The flowchart below (*Guidelines for Rules Enforcement*) translates those requirements into practical steps—a concise reference that is more likely to be followed consistently. Further detail follows the chart in *Enforcement tools*.

## Guidelines for Rules Enforcement — {formal_name}

### Enforcement tools

Our enforcement flowchart refers to the following tools we use to enforce our rules:

**Courtesy reminder** and **Vehicle violation** forms — to notify those who violate vehicle rules. (These forms are located with the charter for the *Parking and Vehicles Committee* in the *Committees’ Handbook*.)

**Request to correct condition**  — to notify those who violate other rules.

**Final notice to correct condition**  — final warning to comply with a rule.

**Final notice to submit application**  — final warning to submit an Architectural Application for an improvement constructed without committee approval.

**Notice of hearing**  — to notify violators who have not complied or responded to earlier notices to attend a disciplinary hearing.

\newpage

### Courtesy Reminder and Vehicle Violation forms

Parking violations are among the most common—and most time-sensitive—enforcement situations. Copies of both notices are in the *Parking and Vehicles Committee* charter in the Committees Handbook. Have them printed as two-part NCR forms so every posted notice produces a copy for records.

The two notices are our *Courtesy Reminder* and *Vehicle Violation* forms:

**Courtesy Reminder** — for use by residents as well as directors and management, this form has at least three important benefits:

01. It provides a courteous way to inform a visitor or a first-time or infrequent offender about what our rules are. This usually resolves the problem.
02. Residents may become extremely frustrated by certain vehicle-rule violations, such as vehicles parked where they should not be. Providing residents with Courtesy Reminder forms both relieves frustration—by allowing residents to take constructive action with the support of the association—and educates offenders about our rules. Because these are simply notices about what our rules are, rather than real *tickets* carrying actual fines, any member may post them.
03. Because the two-part NCR forms produce copies for our records, those copies help document the offenses and strengthen our position should enforcement become necessary.

**Vehicle Violation** — for use only by Board members and management, or others specifically authorized by the Board, such as a Parking and Vehicles Committee. (See charter for that committee.) We use this form under these circumstances: 1. Typically, we will use it for all vehicle violations occurring after we have collected three Courtesy Reminders documenting vehicle violations by the same offender. Should the offense happen a fourth time (or more), a member of the Parking and Vehicles Committee, a Board member {ifThen(!hasText(mg_type, "self"), "or the {mg_reference} ")} or other party specifically authorized by the Board may be contacted either to place a Vehicle Violation notice upon a windshield or to send it to the responsible property owner, if known. 1. This form may be used without previous Courtesy Reminder notices for blatant violations of well-known city vehicle ordinances or state vehicle code or association rules where there is risk to property or safety, for example, parking in a fire lane.

After a Vehicle Violation notice has been issued, another form entitled *Notice of hearing* should also be sent to the property owner, pursuant to our Bylaws and Rules Enforcement Policy requirements for such notice, notifying the owner of a hearing for consideration of levying a fine. (That form and the disciplinary hearing are discussed later in this section.) The form also provides the option that the violator may elect not to contest the violation and not to attend the hearing by paying a fine as listed under *Fine Schedules * in the Policies section of the Directors’ Binder. This has the benefit of allowing uncontested violations to be resolved easily and without a hearing while informing the alleged violator of the right to a hearing.

**On towing:** Towing is *not* a penalty for a parking violation—it is only a remedy for a hazardous, obstructive, or prolonged nuisance condition, and only when no other recourse is practical. {ifThen(state === "California", "California Vehicle Code § 22658 permits towing for fire lane violations, blocked access, or parking within fifteen feet of a fire hydrant. ", "")}The towing warning on our forms protects us in situations where towing is genuinely warranted—not as a routine enforcement tool. For standard violations, notices and fines are the appropriate response.

\newpage

### Request to Correct Condition

We use this form for all non-vehicle rule violations. It takes an educational approach—framing the rule as protecting the recipient's own investment. If ignored, we send it again marked "2nd notice." We omit a "2nd notice" checkbox from the form itself so recipients don't assume on first receipt that another chance will automatically follow.

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

**{formal_name}**{style align=center color=accent size=1.2em}

{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + "; " + mg_address1 + "; " + ifThen(valueExists(mg_address2), mg_address2 + "; ") + mg_city + ", " + mg_state + " " + mg_zip + " " +  ifThen(valueExists(mg_email), "; " + mg_email), address1 + "; " + ifThen(valueExists(address2), address2) + "; " + city + ", " + state + " " + zip)}{style  color=accent size=0.8em align=center lineheight=1.1 offset=-8pt pdf.offset=-12pt}

<br>

***Request to correct condition*** 

Notice date: [date of notice]

To: [owner of {dwelling_type}]
Re: [alleged violation]

Dear [owner of record:]

The value of your {dwelling_type}, one of your most important investments, can be affected significantly by the appearance of and activities around other {dwelling_type}s in our neighborhood. That is why our {docs_abbrev} ({docs_name} ), which you agreed to abide by when purchasing your {dwelling_type}, provides important means for protecting your investment — for preserving the quality of our environment and appearance of our neighborhood. It does this by requiring each of us to {ifThen(dwelling_type === "home" || dwelling_type === "townhome", "maintain our homes to certain standards and to ")} comply with our rules and standards — created in a fair and open process in which all members may participate.

Your neighbors would appreciate your attention to the following. Please review your Residents’ Handbook for a description of our {ifThen(!maint_yard_assn, "maintenance obligations, ", "")} rules, architectural standards and approval procedures and take the steps indicated below:

![](images-md/checkbox-24.png){width=12px .inline-icon} **Advisory only** —No violation is being reported. We are using this form simply to inform you about the following. (See below.)

![](images-md/checkbox-24.png){width=12px .inline-icon} **Condition of non-conformance**  — Activities, objects and/or conditions exist on your property not in conformance with our rules, architectural or maintenance standards. We would very much appreciate your correcting them within ![](images-md/line_1px.png){width=50px height=1px style="vertical-align:baseline" .inline-icon} days of the date at the top of this notice.

![](images-md/checkbox-24.png){width=12px .inline-icon} **Application Required** — A change may have been made to your property that requires approval, but no application has been received. Before making any significant exterior change to property, our {docs_abbrev} require that a homeowner submit an application to the {arc_name} and obtain approval through the Architectural Review process. (Please see “The Architectural Review Process” in your Residents’ Handbook.) Please complete and submit an application with drawings within two weeks of the date at the top of this notice. This is *important*. Making a modification without prior approval may result in changes having to be undone at the homeowner’s expense. Your neighbors on our {arc_name} look forward to working with you on your project. The exterior change requiring approval is described below.

**Explanation:**

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

Thank you for helping us. For correspondence or answers to questions, please contact us using contact information at the top of this form.

![](images-md/divider-decoration.svg){width=60px fill=accent-dark}

\newpage

### Final notice to correct condition

We send whichever one of these is appropriate should the previous *Request to correct condition* notices be ignored. We send the *Final notice to submit application* if the infraction is the construction of an exterior improvement without approval by the {arc_name}. Otherwise, we send the *Final notice to correct condition.* These notices clearly indicate that we are on the course for enforcement action if necessary to elicit compliance.

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

**{formal_name}**{style align=center color=accent size=1.2em}

{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + "; " + mg_address1 + "; " + ifThen(valueExists(mg_address2), mg_address2 + "; ") + mg_city + ", " + mg_state + " " + mg_zip + " " +  ifThen(valueExists(mg_email), "; " + mg_email), address1 + "; " + ifThen(valueExists(address2), address2) + "; " + city + ", " + state + " " + zip)}{style  color=accent size=0.8em align=center lineheight=1.1 offset=-8pt pdf.offset=-12pt}

***Final notice to correct condition*** 

Notice date: [date of notice]

To: [owner of {dwelling_type}]
Re: [alleged violation]

A consequence of living in a high-density {assn_type} is that some of our actions may affect others. Therefore, {ifThen(state == "California", "before purchasing your " + dwelling_type + ", you may have been required by " + state + ", " + city + ", and your lender to sign a form" + ifThen(assn_type == "Planned Development", "entitled *Planned Unit Development Rider, FNMA/FHLMC uniform instrument number 3150*") + " in which you certified to your lender and participating parties that you agreed to become bound by and to abide by the CC&R’s, Bylaws and rules of " + formal_name + ".", "when purchasing your " + dwelling_type + " you agreed to become bound by and to abide by the CC&R’s, Bylaws and rules of " + formal_name)} This was intended to protect all parties.

We each received a copy of our {docs_abbrev} and Bylaws before purchasing our {dwelling_type} s. Additionally, we notify all members about our rules through our newsletter, mailings and our Residents’ Handbook, which all members have received. Although we have been careful to notify everyone what our rules are, still, a rule may have been broken that relates to your {dwelling_type}.

Just as each of us is legally obligated to abide by our rules, collectively we are obligated to enforce them. We have been trying very hard to meet our obligations but you must also do your part. On [date(s) previous notice(s) sent] we requested that you correct the problem described below. However, the violation remains uncorrected.

**IMPORTANT NOTICE:** Any or all of the following may be put into effect if the following condition is not corrected within 15 days of the date at the top of this letter, or as of any other date indicated below: Pursuant to our Bylaws and established policies, fines may be levied against your property up to $200 for *each* violation or month or partial month during which your property is in violation, and other penalties may be imposed as described in our Bylaws and {docs_abbrev} including, but not limited to, suspension of voting rights, restrictions on use of common facilities, recovery of any damages and/or injunctive relief sought through the court. You may bear the costs for any of these enforcement actions.

The violation is described as:

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

{formline width=100% thickness=1px color=#ccc}

Thank you for your prompt attention to this. Your neighbors have always welcomed and encouraged your attendance at Board and committee meetings. We have found that our *openness* policy has been very effective in preventing problems and misunderstandings. As always, we invite your attendance so that you may learn more about your homeowners association.

Sincerely, 

Board of Directors

![](images-md/divider-decoration.svg){width=60px fill=accent-dark}

\newpage

![](images-md/Example-sticker-200.png){width=80px position=float-right}\  

**{formal_name}**{style align=center color=accent size=1.2em}

{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + "; " + mg_address1 + "; " + ifThen(valueExists(mg_address2), mg_address2 + "; ") + mg_city + ", " + mg_state + " " + mg_zip + " " +  ifThen(valueExists(mg_email), "; " + mg_email), address1 + "; " + ifThen(valueExists(address2), address2) + "; " + city + ", " + state + " " + zip)}{style  color=accent size=0.8em align=center lineheight=1.1 offset=-8pt pdf.offset=-12pt}

***Final notice to submit application***

Notice date: [date of notice]

To: [owner of {dwelling_type}]
Re: [alleged violation]

Because of our high-density living environment and our common design elements, our property values may be impacted by exterior changes residents may make to their {dwelling_type} s. Therefore, our lenders, {ifThen(state === "California", "the California Department of Real Estate", "the state of " + state)} and the City of {city} required that certain protections against uncontrolled changes be provided, to run with the land as {docs_name} ({docs_abbrev} ). {arc_article} of our {docs_abbrev} prescribes a process through which exterior modifications are reviewed for compatibility with architectural standards approved by our Board of Directors.

As part of the review process, a member must submit an application for approval of exterior modifications to a {dwelling_type}. In addition to having been informed of this requirement before purchasing your {dwelling_type}, you have since also received additional notices in the form of letters, {arc_abbrev} guidelines, newsletter articles and your Residents’ Handbook. Additionally, before purchasing your {dwelling_type}, you signed a form in which you certified to your lender and participating parties that you agreed to become bound by and to abide by the {docs_abbrev}, rules, regulations and other Association governing documents. Just as you are legally obligated to abide by our review process, collectively we are obligated to enforce it. We have been trying very hard to meet our obligation to maintain this process but you must also do your part. On [date(s) previous notice(s) sent] we sent you a notice of the requirement to submit an application for approval of an improvement you have made to your {dwelling_type} exterior. We still have not received your completed application.

**IMPORTANT NOTICE:** Any or all of the following may be put into effect if we have not received your completed application within 15 days of the date at the top of this letter: Fines may be levied for each month during which an application has not been received: $40 1st mo., $80 2nd mo., $120 3rd mo., $160 4th mo., and $200 each month thereafter. A notice of non-compliance may be filed with the County Recorder against your property, possibly affecting its marketability. Injunctive relief may be sought through the court, forcing removal of modifications. As provided in the {docs_abbrev}, you may bear the costs of any or all of these enforcement actions.

Thank you for your prompt attention to this. Your neighbors have always welcomed and encouraged your attendance at Board and committee meetings. We have found that our *openness* policy has been very effective in preventing problems and misunderstandings. As always, we invite your attendance so that you may learn more about your homeowners association.

Sincerely, 

Board of Directors

![](images-md/divider-decoration.svg){width=60px fill=accent-dark}

\newpage

### Notice of hearing

We send this *Notice of hearing* once other methods to elicit compliance have failed. It is the key enforcement notice that also helps us to meet requirements of our governing documents and state laws for due process.

This notice also provides the option—appropriate for many common types of violations—that the violator may elect not to contest the violation and not to attend the hearing by paying a fine as listed under *Fine Schedules* in the Policies section of the Directors’ Binder. This allows common, uncontested violations to be resolved easily and without a hearing while still informing the alleged violator of the right to a hearing.

Our Bylaws may have specific requirements for delivery of this notice. We must ensure we comply with them.

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right}\  

**{formal_name}**{style align=center color=accent size=1.2em}

{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + "; " + mg_address1 + "; " + ifThen(valueExists(mg_address2), mg_address2 + "; ") + mg_city + ", " + mg_state + " " + mg_zip + " " +  ifThen(valueExists(mg_email), "; " + mg_email), address1 + "; " + ifThen(valueExists(address2), address2) + "; " + city + ", " + state + " " + zip)}{style  color=accent size=0.8em align=center lineheight=1.1 offset=-8pt pdf.offset=-12pt}

***Notice of hearing*** 
Notice date: [date of notice]

To: [owner of {dwelling_type}]
Re: [alleged violation]

A consequence of living in a high-density {assn_type} is that some of our actions may affect others. Therefore, {ifThen(state === "California", "before purchasing your " + dwelling_type + ", you were required by the State, City and your lender to sign a form in which you certified to your lender and participating parties that you agreed to become bound by the CC&R’s, Bylaws and rules of " + formal_name + ".", "when purchasing your {dwelling_type} you agreed to become bound by the CC&R’s, Bylaws and rules of " + formal_name + ".")} This was intended to protect all parties.

We each received a copy of our {docs_abbrev} and Bylaws before purchasing our {dwelling_type} s. Additionally, we notify all members about our rules through our newsletter, mailings and our Residents’ Handbook, which all members have received. Although we have been careful to notify everyone what our rules are, still, a rule may have been broken that relates to your {dwelling_type}.

Just as each of us is legally obligated to abide by our rules, collectively we are obligated to enforce them. We have been trying very hard to meet our obligations but you must also do your part. Although we have sent you notices to correct the problem described below, the violation remains uncorrected.

**An Association rule or a provision of our governing documents may have been violated that relates to your {dwelling_type}. You are requested to attend a hearing before the **{formal_name} ** Board of Directors to show why a fine should not be levied against your property or other penalties imposed for a violation described as follows:**

[description of alleged violation(s)]

Your hearing is scheduled for: [time] on [date]
at [location].

If this coincides with a meeting of the board of directors wherein other matters are being deliberated, the time of your hearing may not be precise but best efforts will be made to accommodate your presence.

The effective date of any determined penalties will be either 15 days from the date at the top of this notice, or 5 days after the date of the hearing, whichever is later.

**IMPORTANT NOTICE:&nbsp; ** 

![](images-md/checkbox-24.png){width=12px .inline-icon} If this box is checked, you may elect not to contest this violation and not to attend this hearing by paying a fine of $ ![](images-md/line_1px.png){width=100px height=1px style="vertical-align:baseline" .inline-icon}. Otherwise, it is very important that you attend this hearing. Pursuant to our Bylaws and Rules Enforcement Policy, fines may be levied against your property up to $100 for *each* violation or month or partial month during which your property is in violation, and other penalties may be imposed including, but not limited to, suspension of voting rights, restrictions on use of common facilities, recovery of any damages and/or injunctive relief sought through the court. You may bear the costs for any of these enforcement actions.

Sincerely, 
Board of Directors

![](images-md/divider-decoration.svg){width=60px fill=accent-dark}

\newpage

### The disciplinary hearing

Once a property owner has not complied or responded to prior notices, we send the *Notice of hearing*. The hearing may be scheduled separately or concurrent with a regular Board meeting, consistent with due process under our Bylaws and {state} law.

Due process requires:

* Following the notification procedure previously described
* Informing the subject of all complaints in advance—no surprises at the hearing
* Giving the subject the opportunity to examine evidence
* Having witnesses present so the subject may cross-examine them (withholding names risks a successful challenge)

Prepare thoroughly to avoid continuances. Compile all documents, evidence, and witnesses in advance. The President typically prepares and presents the Association's case{ifThen(!hasText(mg_type, "self"), " with the {mg_reference}'s assistance")}, though any designated person may do so. Accommodate reasonable scheduling requests from the owner.

An owner's absence does not cancel the hearing. Continue, consider facts favorable to the absent owner, and make an objective determination. Unless extenuating circumstances are clear, failing to assess a penalty weakens future enforcement. If a violation is confirmed, apply penalties consistent with our fine schedule.

The {ifThen(!hasText(mg_type, "self"), "{mg_reference} or ", "")}Secretary should then notify the owner in writing per Bylaws requirements, levy the assessment, track payments, and add interest charges as provided.

\newpage

# Our {ifThen(!hasText(mg_type, "self"), mg_reference, "Management")}

Self-management works for associations whose members commit the necessary time—but most eventually face membership apathy and turn to a professional {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}. Key benefits of hiring one include:

Hiring a management company can provide these benefits:

* Continuity. A {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} carries an intimate knowledge of the association, its members, governing documents and physical assets year after year and from one Board to the next. This continuity is important in a homeowners association where there is frequent director turnover.

* Helping to keep us legal and current. Although the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} isn't an attorney, a good {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} should alert us to important news circulating within the field of HOA management such as court decisions and new statutes affecting homeowners associations. The {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} also can alert us to other news and resources that can be of value to us.

* Shared resources. Having a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} automatically provides copying, publishing, mailing, accounting, clerical and other necessary services. We share the overhead for these services with other associations.

* Experience. A good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} will have much more experience with homeowner association issues than most of our directors will ever have — experience in working with boards of other associations and dealing with a spectrum of problems and issues similar to those we will face. That’s invaluable.

* Knowledge of services vendors. When getting bids for us, a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} may already know the best companies to contact and also (very importantly) whom *not* to contact.

* Administrative insulation for rules enforcement. A {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} will do much of the routine *dirty work* of rules enforcement, insulating Board members from the wrath of unenlightened violators. A good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} also will have a talent for resolving many problems tactfully and diplomatically, without need for formal enforcement proceedings.

* Off-loading the day-to-day administration such as mailing statements, tracking receivables, paying bills, generating financial statements, preparing budget drafts, handling complaints, and other important services. This is particularly important with associations where apathy is a problem. If members don’t volunteer, how can they expect those who *have * volunteered to assume the added burden of day-to-day management in addition to the burden of running a Board and committees with few volunteers? *Wherever there is an association with members reluctant to volunteer, there can be no valid complaint by an apathetic member about assessment of dues to pay for the services of a *{ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} *.*

## What to expect of {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "an Association Manager")}

A management contract is not a blank check—we're paying for *performance to industry standards* for the duties described in our contract, not perfection for every imaginable task. High standards are still achievable, but they require two things beyond the contract:

**Flexibility** — Subjective standards of performance cannot be in every management contract. Therefore, we should have some flexibility and expect flexibility in return from our {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}. We should be willing to pay for extras not specified in the contract and for additional time to perform certain tasks to unusually high standards. In return, a good {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} should be willing to go the extra mile for us when we need it. The relationship must serve the interests of both parties.

**Homeowner involvement** — by volunteers who are willing to spend the evenings and weekends necessary to write that newsletter or compose that nice enforcement letter or walk through the neighborhood and make those detailed descriptions of problem areas, or attend that City hearing, or edit that handbook, or spearhead a project, or commit to chair a committee, or do whatever else it takes to effect a quality result. * No one, including *{ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "an Association Manager")} *, can represent certain interests of our homeowners better than our homeowners. There is no substitute for homeowner involvement.*

## Normal supervision

The President is the principal liaison with the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}, responsible for direct supervision. The Treasurer will also work directly with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} on financial issues, however, he or she is not a *co-supervisor* and should direct non-routine or special problems to the attention of the President. Other contact with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} for Association business may be authorized by the President or Board and arranged with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} for a specific purpose, but such contact should be minimal.

The President should have at least one or two contacts with the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} between Board meetings to review activity status. Avoid micro-managing—give the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} credit for professional expertise and enough room to use it. If performance requires constant hand-holding, it's time for a new {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}.

{ifThen(!hasText(mg_type, "self"), "our", "the")} {ifThen(!hasText(mg_type, "self"), mg_ref + "'s", "manager's")} supervises {ifThen(!hasText(mg_type, "self"), "our ", "the ")} services contractors. Care must be taken not to undermine the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}'s authority with them. Should a Board member present his or her business card when meeting and welcoming a contractor as part of establishing the initial relationship, there must be no doubt that the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} is the person with whom the contractor is to interface and take direction.

The primary tool used by the President for supervising {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "the Association Manager")} is the Activity Tracking Report (ATR). (See discussion under [*Activity Tracking Report*](#activities_tracking_rep) earlier in this section.) This is a list of tasks and activities assigned to the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} and to others. The ATR is also distributed to Board members at or before every regular Board meeting and should be reviewed by the Board at *every* regular meeting. *The certainty of public review has a way of getting things done.*

## Managing problem performance

Good {ifThen(!hasText(mg_type, "self"), mg_reference + "s", "Association Managers")} are busy—extended thin across multiple accounts. Allow some flexibility on low-priority matters, provided important issues are handled well. But don't let performance problems fester. *The President has a duty to address issues promptly.* A candid conversation almost always clears misunderstandings and restores momentum.

Never withhold payment as a performance remedy unless explicitly permitted by the management contract—doing so may constitute a breach, releasing the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} from obligations and compromising our legal position.

For chronic issues, escalate: increase review frequency, put expectations in writing, and if necessary place the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} on formal probation. If that fails, request a new {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} from the company—or begin a systematic search for a replacement firm.

If the latter is necessary, a Board should try to conduct its search for a new management company before dismissing the existing company and {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}. Otherwise, Board members should be prepared to self-manage between {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}s. Unless a management disaster has taken place, a Board may even consider including the existing {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} in a search to gauge the quality of candidates. It may be that the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} survives the screening as the best candidate. (There are a lot of *idiots* out there.)

If a change is necessary, pursue transition with the departing {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}'s cooperation—a smooth handover is worth extra expenditure compared to the cost of audits, cleanup, and lost institutional knowledge. That said, most relationships with a good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} are productive and long-lasting. Approach the relationship with optimism.

## The search for a good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}

Gather names of management companies in the area. Request information and client references, then narrow to four or five candidates. Use the *Prospective Association Management Rating Survey* at the end of this section to call reference HOA Board members and score each candidate. Narrow to three finalists for interviews.

**Critical:** Insist that the specific person who would be *our* {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} attend the interview—not just company principals who won't be managing our account. Space presentations 30–45 minutes apart.

{ifThen(num_homes >= 200, "As an association with {num_homes} {dwelling_type}s, we are an attractive account. ")}Smaller associations may pay more per household, but quality management remains a prudent investment. *This is not an exercise to find the lowest fees.* A single mistake—or failure to act—by an incompetent {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} can cost far more than any fee savings. Select for best *value*.

## Be good to {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "Manager")}

Don't take the relationship for granted. Communicate regularly, treat the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} as a partner—not a servant—and ask for advice often. Address performance issues privately, never publicly. If the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} is unfairly attacked at a meeting, speak up in support.

And don't forget the birthday. A balloon and a silly hat go a long way.

## Prospective association management company rating form

Below is a form that has been used successfully by other homeowners associations in the screening process for a new Association Manager. After obtaining the names of client HOAs from our candidate management companies, contact directors from those associations and use this form to rate the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}s.

---

### Prospective Association Management Rating Survey{.unlisted}

**{formal_name}**

Date: ![](images-md/line_1px.png){width=150px height=1px style="vertical-align:baseline" .inline-icon}

Management company: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

Association: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

Contact name: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

Survey taken by: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

| **Please rate the following from 1 to 5** | **Failed** | **Poor** | **Average** | **Above Average** | **Excellent** |
| :----------- | :--: | :--: | :--: | :--: | :--: |
| **GENERAL:** | | | | | |
| Relationship with Board of Directors and members | 1 | 2 | 3 | 4 | 5 |
| Complaint handling, maintenance | 1 | 2 | 3 | 4 | 5 |
| Administration of contractors and employees | 1 | 2 | 3 | 4 | 5 |
| Obtaining bidding for maintenance, painting, common area repairs, landscape maintenance, etc. | 1 | 2 | 3 | 4 | 5 |
| Response to emergencies | 1 | 2 | 3 | 4 | 5 |
| Response and handling of problems with renters, {docs_abbrev} and {arc_abbrev} violations | 1 | 2 | 3 | 4 | 5 |
| **FISCAL AND ACCOUNTING SERVICES:** | | | | | |
| Assistance with budget preparation | 1 | 2 | 3 | 4 | 5 |
| Monthly financials — accuracy, completeness, timeliness | 1 | 2 | 3 | 4 | 5 |
| Handling of delinquencies, liens and collections | 1 | 2 | 3 | 4 | 5 |
| Assistance and advice for investing reserve funds, etc. | 1 | 2 | 3 | 4 | 5 |
| Follow-up regarding claims for losses, subcontractor billings, damage claims, etc. | 1 | 2 | 3 | 4 | 5 |
| Billing for services in excess of estimate provided | 1 | 2 | 3 | 4 | 5 |
| **BOARD OF DIRECTORS:** | | | | | |
| Attendance at meetings, annual meetings and special meetings | 1 | 2 | 3 | 4 | 5 |
| Timeliness of meeting agendas, minutes, manager’s reports, special reports, etc. | 1 | 2 | 3 | 4 | 5 |
| Quality of records management related to correspondence, file maintenance, ownership, etc. | 1 | 2 | 3 | 4 | 5 |
| Quality of advice and knowledge regarding city and state laws affecting Board actions | 1 | 2 | 3 | 4 | 5 |
| Overall opinion of management company | 1 | 2 | 3 | 4 | 5 |
| | | | | | |
| TOTALS: | | | | | |
| | | | | **GRAND TOTAL:** | |

---

### Specific Questions{.unlisted}

In your opinion, is your dues schedule adequate to cover your...

Operating and maintenance costs? &nbsp; 

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; Reserves for replacement? &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes ![](images-md/checkbox-24.png){width=12px .inline-icon} No

In your opinion, are the grounds and common area maintained in such condition as to enhance the value of your home?  &nbsp; &nbsp; 

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No

Would you favor renewal of their contract at the expiration of its current term?  &nbsp; &nbsp; 

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No

In your opinion, what are the strongest points of the Management Company?  
<br><br>

In your opinion, what are the weakest points of the Management Company?  
<br><br>

Scope of services provided:  
<br><br>

Full service &nbsp; &nbsp; 

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Take meeting minutes &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Full accounting services &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Landscape maintenance &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Common area maintenance &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; 

“Thank you very much for taking the time to help us with our survey. If we can ever help you in a similar way, please don’t hesitate to contact me.”

Interviewer’s overall impressions of responder and response:  
<br><br>

### Other notes:{.unlisted} 

<br><br>

\newpage

# Acknowledgments

This document was the product of countless hours of meetings, research, writing and review by people with many years of experience in common interest management, including some of your neighbors.

Written by George Markle, [include names of additional contributors from your community here].

___

This is the end of our Director's Handbook. Remember, this is a living document. Annotate it, note lessons learned, and pass suggestions to the President or designated editor so the master file can be updated and republished periodically.

![](images-md/divider-decoration.svg){width=100px fill=accent-dark}
