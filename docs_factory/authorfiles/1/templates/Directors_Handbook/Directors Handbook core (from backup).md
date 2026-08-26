{requireOnce("calculated_values.md")}

<hr>

\newpage

## You are an author of this handbook

This is a living document. So that we can build upon what we’ve learned rather than keep reinventing the wheel, as a Board member you are encouraged to write-in additions and changes as you learn new lessons. Periodically, please give a copy of your suggested changes to the President or other designated editor for consideration of integrating into an updated version of this document. Text for this handbook is in a computer file so is easily changed.

## You are responsible for maintaining your Director’s Binder

While serving on the Board, please place final versions of policies and important resolutions into the *Policies* section after they are passed to ensure they become part of our permanent record and observed by future Boards. Please, *do not* file other documents of a transient nature into the binder, such as minutes, agendas or manager’s reports; our {ifThen(!hasText(mg_type, "self"), "Secretary and " + mg_reference + " keep", "Secretary keeps")} sets of those records.

## Please return it when you leave the Board

Please keep your Director’s binder in good order and return it to the President or Secretary when you retire from the Board for use by a future director.

## Why it’s important that you read this

![](images-md/Kit case 750 transparent.png){width=40% position=float-right cap_text_style=italic}

Every successful business has documented policies, guidelines, rules, and procedures. Without them, there is confusion. Then decline. Then failure. You may regard this handbook and other key documents as your homeowners association *Directors' Survival Kit*.

As with any business, many disciplines are involved in running a community association, including project management, accounting, construction, horticulture, pest control, government, and law. A broad range of skills is needed—planning, problem-solving, facilitating, organizing, delegating, motivating, diplomacy, human resources, negotiating, and many others. Therefore, this Directors’ Handbook is not intended to be a comprehensive *everything-you-need-to-know* source for successfully managing an association. What it *does* provide is a practical orientation for directors and a framework for applying the required disciplines and skills.

## Keeping up with industry developments

![Keeping apprised of developments in the industry via membership in a CID educational organization like this is essential for director fiduciaries.]({edu_org_logo}){position=float-right width=45% cap_text_style=italic}
Membership in an educational organization serving the common interest development industry is essential. Without it, you and other directors may never become aware of changes in the legal and HOA industry landscape. Such membership typically includes articles, invitations to seminars and events, and access to a range of publications on specific aspects of community association management. {ifThen(valueExists(edu_org_abbrev), "Examples of such organizations include the highly respected " + edu_org_abbrev + ", (" + edu_org + "). There may be other similar organizations in your area.")}

The support these organizations provide is essential for fiduciaries like yourself, who are obligated to exercise informed oversight across multiple disciplines. Their periodicals will help you stay apprised of accepted standards and practices in homeowners association management and of new laws affecting us. (If you do not start receiving such periodicals soon after joining the Board, ask our {ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary") + " to ensure we remain members and that the organization has contact information for our directors.)"}

A tabbed section is included in this Director’s Binder for such material, entitled *CID/HOA Industry.*

## Conflicts in authority

The contents of this document are subordinate to the {docs_abbrev} ({docs_name} ), Bylaws and other governing documents of {formal_name} and codes and ordinances of the City of {city} and laws of the State of {state}. Any inconsistencies between this document and those authorities defer to the latter. Because laws may change, we should have this handbook reviewed every two-to-four years by our attorney or whenever we plan a substantive change.

## Important notice of reliance

This handbook and these materials are intended to provide benefits of experience of current and former Board and committee members of {assn_name} and other organizations, as lay participants in community association management. No such contributor has acted in a legal, accounting, or other professional capacity in providing material. Such professionals should be consulted in the normal course of operating our association and we were advised to do so before publishing this handbook.

## Acknowledgments

This document was the product of countless hours of meetings, research, writing and review by people with many years of experience in common interest management, including some of your neighbors.

Written by George Markle, [include names of additional contributors from your community here].

![](images-md/divider-decoration.svg){width=100px fill=accent-dark}

<hr>

\newpage

# Welcome to our Board of Directors

You are about to have a remarkable experience — with opportunities to affect your community in important ways and substantially influence the quality of life at {assn_name}. And you will learn many new things about managing a business, bookkeeping and financial statements, construction, painting, roofing, plumbing, lighting, horticulture, diplomacy, negotiating, dispute resolution, publicity, organizing, delegating, motivating, problem solving, facilitating, …take a breath, there’s more! …regulations, statutes, case law, bits of administrative law relating to common interest developments, local ordinances and how they affect our neighborhood, working with City of {city} officials and, perhaps, other neighborhood associations, projects tracking, planning and management techniques and a host of other areas. It’ll be an adventure you will never forget.

![You may even see politicians in a new light!](images-md/politician.png){width=1.75in position=float-right cap_text_style=italic}
If you have never before served in *public office, * after a term on our Board you will view government at every level in a new way. (You may even see politicians in a new light!)

Experiencing the *adventure* with other Board members will evolve relationships with them not unlike that of a family. You will share the mix of successes and conflicts, personal and collective victories and defeats in dealing with a spectrum of issues — some challenging, some trivial and quite humorous. In the end, the best memories will remain with you, as will new acquaintances and friendships you will treasure as long as you live at {assn_name}.

# Our mission

{formal_name} is a business, recognized by the State of {state} as a *Non-Profit {ifThen(state === "California", "Mutual Benefit Corporation", "organization")}.* As with any business, we have a stated mission: *to preserve, protect and enhance our investment.*

The value of our investment — the most significant component of which is our *property values*  — is determined and impacted by many internal and external factors. We can manage most of the internal factors and can even influence many of the external ones.

## Managing internal factors

We spend most of our time managing the internal factors: our assets and living environment.

### Managing our assets

Our assets include physical assets like {ifThen(valueExists(streets), pluralize(streets, "street") + ", ")} {ifThen(valueExists(streets), " curbs, ") + "sidewalks, "}{conditionalPlural(driveways, 2, "driveway", ", ")}{conditionalPlural(parking_lots, 2, "parking area", ", ")}{ifThen(assn_type !== "Planned Development", "buildings, ")}{conditionalPlural(pools, 2, "pool", ", ")}{conditionalPlural(tennis_courts, 2, "tennis court", ", ")}{conditionalPlural(hot_tubs, 2, "hot tub", ", ")}{conditionalPlural(clubhouses > 0, 2, clubhouse_ref, ", ")}exterior lighting, children’s play equipment, trees and landscaping and other physical assets. Assets also include operating and reserve funds in bank savings and checking accounts and in Certificates of Deposit (CD’s).

![](images-md/hoa-finances-homes-piggybank.jpg){width=45% position=float-left cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=italic cap_label_style=plain}

To help us *keep score* in managing our assets, we use a budget to track income and expenses, assets and liabilities. We develop our budget beginning in {month_budget_start}, and approve and mail it to homeowners in {month_budget_due}. In preparing the budget, we estimate next year’s expenses. We also estimate remaining life for our physical assets and update our projections of their eventual replacement costs. This helps us to determine how much money must be set aside that year for reserves for future repair and replacement. Once we’ve estimated next year’s expenses and contributions to reserves, we can calculate dues.

At each Board meeting, we make decisions affecting maintenance of physical assets such as painting, sealing, cleaning, repairs and landscape maintenance. We also decide about funds transfers and CD investments and terms. To help us to stay on track, we review our financial condition; we look at our latest income statement, which describes our income and expenses, and our balance sheet, which describes the state of our assets and liabilities. Our treasurer {ifThen(!hasText(mg_type, "self"), "or " + mg_reference, "")} reports on our condition described in those financial documents relative to our budget.

### Managing our living environment

At meetings we also manage issues relating to our living environment, such as rules, architectural controls, and social events.

We create and enforce rules to protect members’ interests and rights to quiet enjoyment of their properties. Respect for and protection of each others’ rights is necessary to maintain the pleasantness of our environment, very important in how we perceive the value of our properties.

We have a class of rules relating to architectural control that protect us from the impact that uncontrolled exterior changes could have on our property values. Our {arc_name} oversees the process by which homeowners wishing to construct improvements apply to that committee for approval. The Board may be involved should it be asked to grant a variance (exception) for an application that has been rejected by the committee or when considering an amendment to our architectural standards.

![Neighborhood events provide numerous benefits!](images-md/neighborhood-picnic.png){position=float-right width=45% adjust_frame_ht=10 close_frame=true}
Occasional social events, such as a summer picnic, holiday social, and the social we have following our Annual Meeting, provide a number of dividends. Homeowners tend to feel more responsible to neighbors they have met and know personally. This may mean fewer conflicts and more cooperation — neighbor-to-neighbor and neighbor-to-association. Knowing each other also helps us to be aware of good candidates to tap for future Boards, committees and special projects.

## Managing external factors

As a Board member, please keep your eyes and ears open for issues outside of our development that may affect our property values and alert other Board members so that we can consider participation. Occasionally, we even ally ourselves with one or more neighboring homeowners associations to combine our numbers and amplify our influence with the City or other authority. Keep an eye on city council agenda items that might affect your association.

We can also affect our legal environment. By supporting HOA educational organizations {ifThen(valueExists(edu_org_abbrev), "such as " + edu_org_abbrev + " (" + edu_org + ")", "in our area, ")}, we can influence laws affecting us. And interested volunteers may contact our elected representatives about pending legislation that would us.

# The environment

As a member of our Board of Directors you will operate in a complex and interesting environment with business, legal, political and social aspects.

## The business environment

Unlike most other businesses, few HOA Board and Committee members are experienced business managers. Therefore, there can be a tendency for new directors to manage our collective affairs as they manage their personal affairs. But the variety and complexity and nature of issues are different and the legal environment and fiduciary responsibilities require a very different approach.

As a business, we are expected to apply generally accepted business practices and to comply with accepted standards and practices of the common interest community association management field. Having at least one or more members with business management experience and demonstrated skills on our Board can help greatly. Learning about managing a homeowners association by reading your {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev, "HOA industry")} periodicals will also be of great help.

## The legal environment

### We are not a *neighborhood club*

![HOAs are highly regulated.](images-md/hammer-and-gavel-600.jpg){width=35% position=float-left cap_text_style=italic}
Our Board is not simply a group of neighbors getting together to make decisions about their neighborhood as neighbors sometimes do in a social context. A homeowners association is a legal construct and almost everything we do as a Board is driven by or affected by our Bylaws, {docs_abbrev}, rules, policies, {state} statutes, case law and recognized standards and practices of the common interest community association management industry.

Inherent in our roles as directors is the reconciling of the familiar social context of friendships with neighbors, with the less familiar requirements of our duties to uniformly apply rules, standards and prescribed procedures that affect our neighbors. Some methods we use to do this are described below under *The Social Environment*.

### We’re a hybrid of both a *Government* and a *Corporation*

There are important differences between how we may operate vs. the way many other types of businesses may operate.

![We are a hybrid of a corporation and a government.](images-md/Law book collection.png){width=35%  position=float-right cap_text_style=italic}
{ifThen(state === "California", "Although we are a Non-Profit, Mutual-Benefit *Corporation*, it is imperative we understand the legislature intended we be operated as a *mini-government*. A California Appeals Court and the California Supreme Court have determined homeowners associations are *quasi-governments, * like small, democratic, municipal governments with mandated transparency and freedom of speech.\n\nThis is very different from most *businesses* and the legislature provided separate Corporations Code and Civil Code to ensure this difference. For example, some policies frequently employed by businesses that tightly control information to protect the Board’s and organization’s *image* to its stockholders and public would be illegal for us. Should a homeowners association Board impose some such restrictions, it may, in effect, inhibit the valid exercise of the constitutional rights of freedom of speech in connection with a public issue and violate provisions of the Davis Sterling Act mandating openness and transparency. Should the Board make decisions by e-mail or otherwise deliberate on issues without a proper meeting with notice, this too may violate the Open Meeting Act other businesses aren’t subject to.", "Although we are a Non-Profit business, it is imperative we understand we are also a *mini-government*, like a small, democratic, municipal government with mandated transparency and freedom of speech.\n\nThis is very different from most corporations and the legislature has passed laws to ensure this difference. For example, some policies frequently employed by businesses that tightly control information to protect the Board’s and organization’s *image* to its stockholders and public would be illegal for us. Should a homeowners association Board impose some such restrictions, it may, in effect, inhibit the valid exercise of the constitutional rights of freedom of speech in connection with a public issue and violate statutes mandating openness and transparency. Should the Board make decisions by e-mail or otherwise deliberate on issues without a proper meeting with notice, this too may violate transparency laws.")}

Our business/government hybrid manifests a complex environment, making a relationship with an attorney specializing in common interest law particularly important.

### You are now a fiduciary

When we become Board members, we acquire the responsibilities described in {ifThen(state === "California", "California Corporations Code for directors of a non-profit mutual benefit corporation.", state + " Corporations Code for directors.")} This means that we are obligated to duties it imposes as well as those of our {docs_abbrev} and Bylaws and rules and architectural controls—or incur liabilities if we do not. If we’ve been too casual about adherence or enforcement, we may find ourselves on the losing end of a lawsuit—or barred from enforcement through estoppel (by previous neglect of proper enforcement). And if we lose enforcement remedies we are charged with protecting, we could be sued for that too.

If the Board and/or members feel that a rule or a particular provision of our Bylaws or {docs_abbrev} is unfair, not in our members’ interest and not otherwise justified or required by our lenders or city or the law, we can change it. Both our Bylaws and {docs_abbrev} have provisions for amendment. But we do not have the option of non-enforcement, or of inconsistent, arbitrary or capricious enforcement.

Being fiduciaries means we must remain focused on serving the interests of all homeowners, divorcing ourselves from our own personal interests. Each of us must avoid any conflict of interest or appearance thereof. From time-to-time, there may be a vote on an issue affecting you personally from which you should recuse yourself.

As fiduciaries, we also have a duty to exercise *due diligence* in the conduct of our members’ business. This means we are not allowed to treat our collective business as casually as some of us may conduct our personal business. We must exercise good care, as a reasonable person would in protecting others’ interests, applying generally accepted standards and practices of prudent business management.

### You are obligated to study and investigate to ensure decisions are informed

![](images-md/due-diligence.png){width=50% position=float-left cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=plain cap_label_style=plain}

Making important decisions based simply upon impressions, intuition or personal sensibilities or values is insufficient. {ifThen(state == "California", "California Corporations Code Section 7231 mandates d", "D")}irectors must demonstrate *due diligence* through reasonable investigation in their decision making. Failure to do so may expose a director to personal liability.

When dealing with an issue we are unfamiliar with, we may find among our own members those with particular education or experience in business management, accounting, construction, employee supervision or other relevant discipline. We can demonstrate exercise of due diligence by relying upon advice from a committee comprised of such individuals or by consulting with an appropriate professional, such as an attorney, accountant or construction expert.

### You are obligated to inform yourself of our documents and applicable laws

Failure to meet any of our obligations may get us into trouble. Lawsuits are not uncommon in homeowners associations, particularly if poorly run or neglected. We do carry liability insurance for board members but a suit may impact premiums and be quite costly in other ways, and there are exclusions in our policy.

When in doubt about your obligations as a Board member, consult our {docs_abbrev} or Bylaws or applicable laws easily assessable online. {ifThen(state === "California", "By the end of their fourth year, Directors are expected to have read and be familiar with the Davis-Stirling Act (beginning at Civil Code Section 4000) and Corporations Code for non-profit mutual benefit corporations beginning at Corporations Code Section 7210. ", "")}

Occasionally, there may be uncertainty about the treatment of a significant legal issue, in which case the President, or other person authorized by our Board, should consult with our attorney. Normally, following the meeting with the attorney, the member or members who attended should produce and distribute a report of the conference to Board members. (For conferences relating to some unusually sensitive issues, our attorney may advise against us keeping a written record of such a conference inasmuch as records not in possession of our attorney can be subject to subpoena and can be misinterpreted to the detriment of the Association.)

The Board should ensure it has money budgeted for such conferences. It may be listed in the budget as *Legal Services* or simply as *Professional Services*.

## The social environment

### The mini-government dilemma

As discussed above, some homeowners may imagine the Board to be simply neighbors meeting somewhat informally to resolve problems and deal with common issues, arriving at a consensus of what seems fair in our customary democratic style. Unfortunately, this misconception sometimes results in misunderstandings between Boards and homeowners regarding directors’ obligations for uniform enforcement. So enforcing rules compliance by neighbors and friends can seem extremely awkward. We have these means of dealing with this:

* fairness
* education
  {ifThen(!hasText(mg_type, "self"), "- administrative insulation")}
* participation

### Fairness

Board members must always remain sensitive to issues of fairness — in a legal sense, political sense and social sense.

*Legally*, what we do must be defensible and consistent with the law. It must be reasonable and not unnecessarily restrictive. Enforcement must be able to withstand the test of being uniform, that is, being applicable to any or all members under the same circumstances. HOA attorneys recommend that associations have *written and published* rules, standards and policies to strengthen their positions. That is one reason why we have produced the binder you are reading, which includes our rules and standards (in our Residents’ Handbook) and our Rules Creation and Enforcement procedures (later in this Directors’ binder).

Also, laws continue to evolve and it is quite possible for our governing documents to be superseded by them. Therefore, we should have an attorney review our rules, rules creation and modification policies and our enforcement procedure (see Rules Creation and Enforcement later in this binder) to ensure they comply with {state} state laws.

*Politically, * enforcement procedures should be crafted and administered in consideration of the need to maintain a healthy Board/homeowner relationship. Collectively we carry a big stick. Waiving it unnecessarily can aggravate, alienate and harm the important Board/homeowner relationship. Remember, *from time to time the Board will need to call upon our members for support* — perhaps for support in a lawsuit or for passing an important amendment or for resisting a challenge, or simply to solicit participation on committees or the Board. When that time comes, that relationship will be extremely important to us.

Our homeowners had to prove a track record of responsibility in order to purchase their {dwelling_type}s. Most are intelligent, rational people who occasionally may step over a line, whether by not paying attention to what our rules are or by being careless or, perhaps, testing limits a little. Most quickly cooperate with a gentle, informative reminder. We are well-equipped to deal with the exceptions so we can be secure in a gentle initial approach.

*Socially*, as Board members we should create rules, procedures and policies that we, personally, can accept as being fair — as shaping the kind of environment in which we would choose to live as individuals while remaining true to our collective obligations.

### Member education

Every Board occasionally encounters a resident who became very upset with Board members about a Board decision or notice to abide by a rule, imagining that his or her rights are being violated. The individual’s wrath may be expressed at a meeting or in a threatening letter, perhaps one written by an attorney. It can be frustrating trying to deal constructively with homeowners uninformed of their rights and obligations, or a renter who believes the Association has neither the duty nor right to do what it is doing.

Yes, the association does have considerable powers to make decisions and to enforce and compel with legal action. But usually much time, money and grief can be spared by dealing patiently with irate homeowners, listening to their arguments and diplomatically reconciling their arguments with the realities of a homeowners association. Assuming the Board has done its homework and is absolutely secure in its decision or in requesting a homeowner to do something, a homeowner will usually be irate only as long as he or she has misconceptions about the association’s or his or her own rights and obligations.

We can educate our members about rights and obligations with emphasis on the *why’s* rather than simply on the *what’s.* By helping our members to understand that our Bylaws and {docs_abbrev} are tools to balance individual and collective interests — that help us and protect us, rather than unnecessarily burden, restrict and control us — we can often gain their cooperation.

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

Getting members to participate means getting them to attend meetings, volunteer for projects, join a committee or run for the Board. Homeowner participation has many benefits:

* By becoming involved and being recognized and reinforced for that participation, a homeowner will feel more a part of the association. Seeing first-hand how and why our association operates as it does makes misunderstandings less likely.
* Often, a homeowner attending a meeting will have a valuable suggestion or important information that helps us to solve a problem.
* Attending homeowners can be a good source of volunteers for special projects or ad-hoc committees. The more volunteers, the less the burden upon everyone.
* By participating and learning more about how we operate, a homeowner becomes better prepared to assume a future role on our Board or a committee.
* The more who participate, the more members we get to know and the better handle we’ll have on future Board and committee candidates when we need to tap someone.

As a director, and even after your term is over, it is important to keep promoting participation by our neighbors. Encourage those who haven’t yet volunteered. Support those currently serving. And show your appreciation as volunteers retire.

Recognition and Thanks are the only currencies we have. *Ensure plenty is paid.* Traditionally, at our Annual Meeting we have presented a modest award, perhaps a plaque or framed certificate of appreciation or gift certificate to a nice restaurant to retiring Board or committee members and to volunteers with notable contributions. Such tangible reminders memorialize individuals’ contributions (upon which we greatly depend) and may encourage future participation as well.

# Getting started

## Preparing to serve

Although makeup of our Board and committees may change somewhat after every year’s {month_annual_meeting} election, our Association’s business is ongoing. Projects are in various stages of progress. New directors should be prepared to take up business initiated by previous participants and departing Board members must plan for continuity when they themselves leave.

For one to be a productive Board member from the outset, one should

* attend *at least* a few Board meetings *before * being seated to become oriented to the issues being dealt with and how we operate.
* review the Board minutes for the previous year.
* attend at least a couple of neighborhood walk-throughs. (Ask the President about the schedule of walk-throughs.) You will learn more about the physical assets that you will be responsible for managing.

There are several things you should do, at minimum, to prepare yourself to serve on our Board of Directors:

* **Read this short Director’s Orientation** -- what you are reading now. Then scan the remainder. It isn’t very long. Directors who have come before you have tried to distill the essential information into this orientation section.
* **Become familiar with our Bylaws and {docs_abbrev}.** It may not be realistic to expect new Directors to be intimate with every page of these documents right away, but at least you should scan them to get a sense of content and learn to reference them easily. As a director, you are responsible to see they are followed. *Directors should read and be familiar with these documents by the end of their first year on the Board.*

Review each issue of the {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev + " periodical. " + edu_org_abbrev + " is *" + edu_org + "*, an organization of HOAs, management companies, attorneys and other HOA services providers who share essential information about HOA oversight. Its periodicals contain many helpful *how to* articles and will help you to keep apprised of accepted standards and practices and new laws affecting us. (If you don't start receiving these publications soon after joining the Board, ask our " + acting_secretary + ".)", "directors' educational publications kept by the president.")}

Also very helpful is attending at least one of their programs, seminars or webinars. These are held periodically and announced via their website and publication. Attending one may really open your eyes to the complexity of good HOA management and make you curious for more. Even the most experienced Board members will be impressed with the volume of information presented and you will get a lot of practical *how-to* knowledge you can immediately apply.

## Board meetings

### Prepare

Before coming to a meeting, review any information you’ve received since the previous meeting. You should be ready to approve minutes of previous meetings and to vote on pending issues. And if you have important questions that must be answered before you vote on an issue, if possible, try to conduct your research and get them answered before the meeting.

If you have a topic you would like to discuss at the meeting, contact the President to have it placed onto the agenda. If your topic is important, distribute a proposal or other written analysis to other board members at least a few days prior to the meeting to give them an opportunity to review it.

Such preparation helps to keep meetings shorter and more productive.

### Attend!

Once you’re on the Board, please try to attend all Board meetings. Occasionally you may have to miss one, but missing Board meetings handicaps us, limits your effectiveness, and may preclude a quorum and thus nullify a Board meeting. It isn’t fair to other Board members or to the membership at large.

### At the meeting

Keep to the agenda. By law, we cannot act on any matter not placed on the agenda.

We maintain a collegial environment—including a healthy sense of humor—while conducting business meetings. But you should remember that this *is* a business meeting of directors, not a *club* meeting. Because we work with neighbors in a social, non-business setting, many new directors tend to make whatever compromises are necessary to satisfy all participants and ensure no one’s feelings are hurt. But we must remember that we are in a business setting with fiduciary obligations to protect the investment and serve the best interests of our members. *Sometimes a bad idea is simply a bad idea.* Don’t second a motion you believe is not in the best interests of our members just because you fear someone’s feelings might be hurt. First, make sure you understand what is being proposed. Then, in your most diplomatic and constructive way, explain why you disagree and why another idea would be better. If you feel compromise would be too detrimental, call for a vote. That is what voting is for.

After the final gavel, consider having a few friendly words for anyone with whom your position appeared to be in conflict — to assure that person that any disagreements were purely on a business level. And if you feel that someone intended something personally against you in the *heat of the debate*, ensure you talk about your concerns with that person. Particularly for those relatively inexperienced in serving on a Board and not yet able to discriminate advocacy for a business position from personal attack, failing to resolve conflicts and misunderstandings can translate into serious damage to our ability to conduct business objectively. Communicate!

It is okay to be an animated advocate and meetings may have some lively debate, but such discussion is most productive when you

* **know what you are talking about.** If you don’t, then educate yourself about the issue being discussed or listen to someone who does know. Sometimes making a decision at a meeting, especially when contingencies are significant, should be deferred to allow time for such reasonable inquiry. Our obligation for *due diligence* requires taking the time to gather information to enable *informed* decisions.
* **advocate responsibly.** In fairness to other directors, try to be conscious of the coherency of your arguments.  Understand that having a vote on our Board means being *responsible* for your vote. That means each of us must be willing to have our proposal or position scrutinized for soundness by others — without taking it personally.
* **participate in the spirit of cooperation.** Ultimately, we’re all on the same side. The objective is to come out on top collectively, not individually.
* **listen.** Each directors tends to have areas of focus and specialty and can provide insightful contributions. However, we can’t all be experts in everything and, hopefully, some strengths will complement others. Listen to the ideas of others carefully. With the President as facilitator, we should be able to weave the best ideas together for some spectacular results.

### Meetings must be *open* and our business *transparent*

*Light of Day* and *Open Meeting* laws require that no meeting may be held by directors to discuss or conduct association business without notice to members as specified in our Bylaws. {ifThen(state === "California", "California Civil Code 4935", "State laws")} and our Bylaws may permit certain kinds of issues to be discussed in closed executive session. However, general descriptions of topics discussed must be published.

Directors are *not* free to decide what issues will be confined to such closed executive sessions; only those issues specifically described by statute and/or our Bylaws may be considered in such meetings. {ifThen(state === "California", "In " + state + " this includes litigation, formation of contracts, member discipline, personnel matters or to meet with a member, upon the member's request, regarding payment of assessments. Then, any matter discussed in executive session shall be generally noted in its minutes.", " ")}

Minutes of *all* open meetings must be recorded and, except for closed executive sessions, must be available for inspection by any member as described in our Bylaws.

### Support each other

Supporting, encouraging and commending each other for work well-done helps us to sustain our energy and productivity.

As you take your turn on the Board, you’ll soon learn how important the support of Board members can be, especially when facing external challenges. From time to time, a Board member may be the subject of an unreasonable verbal attack by a frustrated, under-informed homeowner. We’re each volunteering our time to do the best job we can. Although we must always remain open for legitimate criticism, it is not our duty to accept abuse. A polite correction of a misstated fact, by someone other than the victim, has a welcome credibility and effectiveness to quiet an unfair assault. Don’t be afraid to speak up in support of other Board members in such instances. You may be in a position to appreciate such support someday yourself.

Support and encourage other Board and committee members when facing other challenges and tasks. A task can seem less burdensome when one feels others are participating and being supportive.

Expressing a deserved commendation costs you nothing and yet can be so effective in sustaining the energy level and prolonging a volunteer’s service upon which we depend so much. *Look for those opportunities to congratulate and to thank.*

### Electing officers

Normally, Board officers will be decided following announcement of Board election results. However, it also is a good idea to consider having officer elections any time there has been a significant change to the Board’s makeup, as when directors come and go. To illustrate why this may be desirable, consider a situation where the Treasurer’s position has just been vacated. Perhaps directors feel that the person serving as secretary would make the best new Treasurer. If that is so, it would make more sense to elect that person as Treasurer, rather than to choose another director simply because he or she wasn’t yet an officer. And, with the former Secretary now being the Treasurer, someone else may be elected as Secretary, which may result in yet another vacancy, and so on. Though perhaps not appropriate in all cases, whenever there has been a significant change, the Board should consider opening all officers’ positions for reelection in order to optimize director roles.

Some large organizations traditionally elect the Vice President as President. This may work in social organizations where members serve for a number of years, are well known and are expected to *progress through ranks.* However, such a tradition does not necessarily work well for a business organization like a homeowners association Board, the constitution of which changes frequently. There should be no expectation of automatic progression. It is in our members’ best interests that we try to elect those best-equipped for the respective offices, regardless of previous status.

## Our Management Assets

### Our written management tools

In the course of managing our affairs, Board and Committee members face many tasks and challenges. To deal with them, over time we will have had talented, experienced Board members expend tremendous amounts of time in constructing management tools intended to address those challenges for the long term. Examples may include designing of reserves projection spreadsheets, crafting and implementing task management and control procedures, drafting and advocating for Bylaws and {docs_abbrev} amendments, publishing our newsletter and website, and committee work. Over time this can represent the equivalent of tens of thousands of dollars of consulting and labor for our invaluable bank of institutional knowledge.

These are all important management *assets.* Discarding or ignoring them would be to mismanage them. Maintaining them means using them, periodically reevaluating them and revising as needed.

Maintaining these assets means using them, periodically reevaluating them and revising them if necessary.

* **Directors’ Handbook** — This is the document you are reading. It is a distillation of the *must-know* information for Board members.
* **Activity Tracking Report** — This is a very important [control document](#activities_tracking_rep) used to ensure that tasks assigned to volunteers and management are accomplished and objectives and projects are followed-up on. It is a list that includes maintenance items, projects assigned to individuals and committees, and management tasks to be completed. It includes the status for each activity such as priority, who’s responsible for completing, date entered onto the list, and objective completion date, if appropriate. Items on the list are marked-off as completed. Completed items are moved under a “Completed” heading, until the following update, as positive feedback on our progress down the list. An example [Activity Tracking Report](#activities_tracking_rep) can be found under [*Directors’ Topics*](#directors_topics) later in this section.
* **Periodic Events Calendar** — This is a list that helps to ensure we don’t forget activities that should happen on a regular basis, such as beginning our annual budget preparation or appointing our Nominating Committee. The [Periodic Events Calendar]{#example_calendar} is located in its own section of this Directors’ Binder. If you think of any such activity that isn’t yet on the Periodic Events Calendar, write it in.
* **Residents’ Handbook** — This is our primary orientation tool for all members about their Association. It includes an orientation, general information about who to call for what, answers to frequently asked questions, rules, architectural standards and other useful information.
* **Newsletter** — This is the primary tool for communicating regularly with membership. For many, this is the *face* of our association. It includes notices, announcements, contact information and articles to educate our members about our association and how it works. (See the charter for the Newsletter & Website Committee.)
* **Website** — This, also, is the *face* of our association. In addition to duplicating some of the newsletter functions, it lets us provide convenient access to forms, policies, architectural standards, our governing documents and other resources. (See the charter for the Newsletter & Website Committee.)
* **Written policies** — Written policies allow us to establish and uniformly apply the standards and manner in which we regulate our affairs. Having *written and published* policies helps to ensure consistency, fairness and make our actions more legally defensible.
* **Committee Handbook and Charters** — Located within this Directors’ Binder, committee charters define and describe the purpose of each committee. *Every* significant committee should have a charter. A charter may also suggest activities; this can be very helpful when a new committee is formed and to orient new committee members who may find example activities helpful.
  {ifThen(valueExists(edu_org_abbrev), "- **" + edu_org_abbrev + " periodicals and directors' guides** — The " + edu_org_abbrev  + " periodicals contain interesting, valuable articles on managing a homeowners association. As a director, you should receive this. If you do not soon after joining the Board, let our " + acting_secretary + " know.\n\n")}
* **Reserves Funding Analysis** — Our Reserves Funding Analysis helps us to track remaining life for our common assets physical components, giving us visibility into future funding requirements and helping us to properly allocate to reserves accounts when preparing our annual budget.
* **Preventive Maintenance Plan** — This is a plan, prepared and overseen by our Grounds and Maintenance Committee, for maintaining our common physical assets. This may include preparing an inventory of the major physical components and development of checklists describing maintenance tasks and required attention frequencies, to be used by our maintenance contractors. Periodically, we may engage outside professionals to study our physical assets and to assist in the development of such a plan.
* **Various forms and letter templates** — These include the set of {arc_name} forms, *Courtesy Reminder* and *Vehicle Violation* notices, the *Request to correct condition*, and various letter and notice templates. Most all of these are available in computer files for easy modification and maintenance. Examples of some of these appear under [*Directors’ Topics*](#directors_topics) toward the back of this section. Although the content of a form or letter template may not *appear* to be particularly important, many were very carefully crafted to include information that we learned was necessary. Some include very subtle, yet important language or information that protects us legally. If you change a letter or form, keep this in mind.

### Our experience resources — institutional knowledge

#### Former Directors

We also have a wealth of experience in our former Board and committee members. This, also, is an asset that we shouldn’t waste. We created a charter for a Board Advisory Committee (described in the Committee Handbook section) to include former Directors and enable us to draw upon their experience. Typically, there will be members of that committee present at a Board meeting as well as other former Board and committee members and long-time residents with valuable experience to draw upon.

{ifThen(!hasText(mg_type, "self"), "#### Our " + mg_reference + "\n\nOne of our foremost experience resources is our " + mg_reference + ". A primary reason we contract with a " + mg_ref + " is for the continuity their knowledge provides — Board-to-Board, year after year. Failing to draw upon the experience of a professional whose business is to know how to manage homeowner association affairs, who may have managed the Association longer than anyone has been on the Board, and who has worked through many more issues and solutions in this and other associations than any of our Board members will ever see, is a waste. Ask the opinion of our " + mg_ref + " often.")}

#### Our committee resources

With our {num_homes} {dwelling_type}s, {assn_name} has much talent we can draw upon for special projects and committees. As Board members, we should be alert for such talent and not be afraid to knock on doors to tap this resource.

Appointing volunteers onto committees isn’t enough and won’t, by itself, accomplish tasks or solve problems effectively. As with any business enterprise, talent must be *managed* if we expect to keep it. Managing committees includes

* providing committees with a written charter that gives clear purpose, direction and authority.
* ensuring each committee has the resources it needs to accomplish its charter.
* appointing a Board member liaison for each committee to ensure good Board/committee communications. (In the absence of such an appointment, the President should fulfill this function.)
* providing visibility of committee activities through the newsletter and website and the committee’s presentation at our Annual Meeting.
* thanking committee members publicly through the newsletter and website and through our awards program at our Annual Meeting. (See the charter for our Awards Committee in the Committees Handbook section.)

Helping volunteers serve successfully on committees benefits all of us by their direct contributions, their education about how {assn_name} operates and by making them better prepared as possible future Board members.

A more complete discussion on getting and keeping committee volunteers, as well as committee charters, is located in the Committees’ Handbook section of this Directors’ Binder.

### Use these assets!

Every Director should be aware of this wealth of management assets — written tools as well as our experienced members. Use them! The President has the primary responsibility to be familiar with what and where they are. Most are documented here in the Directors’ binders and in computer files, convenient for periodic updating and republishing.

*Let’s build upon what we have rather than keep reinventing the wheel — to keep {assn_name} moving forward rather than in circles. Let’s make constructive use of our written management tools and experience resources.*

![](images-md/divider-decoration.svg){width=100px fill=accent-dark}

<hr>

\newpage

[]{#directors_topics}

{style size=24pt weight=bold}Directors’ Topics

# Directors' topics introduction

In the previous orientation section, you read an overview of our responsibilities as directors.

In this section you will learn about some of the *specific* ways that we, as a Board, manage {assn_name}. This section is our way of passing on to succeeding Boards the actual *how-to* information — the nuts n’ bolts methods we’ve developed and refined over the years. Some topics discussed include

* Duties of officers and directors
* Regular meeting agenda
* Activities Tracking Report
* Annual meeting
* Annual report
* Financial management and reserves
* Insurance
* Ethics and conflicts of interest
* Rules enforcement
* Our {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}

We can add additional topics to this section as we learn new lessons.

\newpage

# Directors’ Duties

This is one allocation of duties that has worked well with other associations. Based on our own experience, we may change these duties from time to time.

## President — CEO

### General

Someone must be responsible for seeing that it all works. That’s the President. The President sets the course and, more than any other individual, influences the success of the Association. Duties of the President include:

* {ifThen(!hasText(mg_type, "self"), "Be principal liaison with the " + mg_reference + " and communicate with him or her as necessary between Board meetings.")}
* Ensure committees are appointed as needed and ensure each has a charter, objectives and the resources to meet them. Coordinate people and resources. Encourage the volunteers and monitor their progress toward objectives.
* Anticipate and plan for upcoming issues and activities.
* Monitor Association activities and ensure follow-up to completion.
* Identify problem areas and coordinate resources and processes for solution.
* Identify ways to improve our condition — to make things better than they were before.
* Promote the association within the neighborhood. Make residents feel good in being part of and participating in it.
* Enhance the image of the association outside of the neighborhood — to the city, real estate professionals and others.
* Be a team builder. The quality of the team determines our success — at problem-solving, maintaining and improving our condition and the quality of life here. Keep new blood flowing. Encourage people with exceptional talents to run for the Board and participate on committees. And when it comes time to appoint committee members or get Board candidates, do whatever is necessary to get those exceptional people to say “Yes.” *Providing the best possible Board candidates before an election is one of the most important activities you will participate in.*
* Identify future leaders. One of them is a future president. Work with them; include them in some of your activities so they can see how it works and how things are done.
* Set an example for the kind of leadership you want for the future of {assn_name}. Performance of future presidents will be influenced by your example.
* Foster a team spirit. Individuals working together, supporting each other, depending upon each other, encouraging and commending each other build constructive momentum — anything can be done and any obstacle overcome.
* Recognize performance. Ultimately, committees and Boards don’t *do things.* Individuals do. *Recognition and Thanks are our only currencies. Ensure plenty is paid.*

### Monthly

Facilitate meetings. Board meetings are pivotal; this is where our course is set and most activity initiated. The tenor of your leadership is apparent here. For many who attend, how you run the meetings is an indication of the quality of your leadership in all association activities.

These are some things you can do to keep meetings moving and productive:

* Meetings are more productive and streamlined when you have prepared an agenda that includes specific topics — not just “Call to Order, Unfinished Business, New Business, ” etc. (An [example agenda](#example_agenda) is included in this Directors’ binder under [Directors’ Topics](#directors_topics).) Prepare an agenda before each meeting, drawing from previous agenda items, the Activities Tracking Report, Periodic Events Calendar, issues that have arisen since the last meeting, projects-in-progress, items that others have requested be placed onto the agenda, and so on. {ifThen(!hasText(mg_type, "self"), "You should also consult the {mg_reference} for agenda items. ")} It is usually handy to keep a working list you add-to between meetings as other items occur to you.
* Identify those topics that may require special study or inordinate periods of time — those that would be better considered by a committee or at a separate meeting — and delegate or schedule that meeting if appropriate.
* When placing an item onto the agenda, compile material that can be provided to Board members days before the meeting that may help them to prepare for dealing with the item quickly at the meeting.
* When placing a problem item onto the agenda, also try to develop a proposal for its solution. Encourage other Board members to do likewise when broaching problems. Even if the proposal isn’t accepted, having a document to seed discussion will provide an important head start. Some of the finer issues will have already been addressed and you’ll be closer to a solution. Waiting until you’re at the meeting and then hurriedly attempting to craft a solution, policy, rule or letter on the spot often leads to a poor product and an unnecessarily long meeting.
* Be familiar with rules of procedure we have adopted for meetings. {ifThen(state === "California", "California", "We are required by a 1992 California statute to adopt such rules.")} Occasionally, it may be necessary to invoke a rule to resolve a procedural question or to help maintain control of a meeting.
* {ifThen(!hasText(mg_type, "self"), "Have regular meetings with the " + mg_ref + " to review the status and follow-up of activities on the Activities Tracking Report and others. You should probably meet approximately mid-way between Board meetings and have telephone contact as needed, ", "Review the status and follow-up on activities of the Activities Tracking Report")} at least once {ifThen(num_homes < 20, "each month", ifThen(num_homes > 450, "each week", "every 2-3 weeks"))}.
* Maintain the Periodic Events Calendar. Bring events upcoming on the calendar to the attention of the Board as necessary. Have upcoming calendar entries placed onto the Activities Tracking Report if appropriate.
* Review the newsletter before publishing. From time to time, the newsletter may contain references to (sometimes legally) sensitive issues. Since it is the communications arm of the Board, we are responsible for its contents; the President should review it to ensure that it treats those issues carefully.
* Be familiar with the content of our website.

### Quarterly

Review the escrow file disclosure letter and ensure it is up to date. This is the letter we send to prospective {dwelling_type} buyers in which we meet any legal obligations for disclosure {state} requires, such as litigation or major problems with our facilities. If necessary, make any necessary changes {ifThen(!hasText(mg_type, "self"), "and forward to the {mg_reference} ")} for the escrow materials duplication file.

Below is a month-by-month description of activities usually requiring particular attention by the President.

### As Needed

* Represent the association when working with outside parties, such as contractors, the city and our attorney.
* Ensure standing and ad-hoc committees are appointed as necessary. Draft volunteers onto those committees or for special projects. From time to time it also may be necessary for the Board to remove volunteers from committee positions.
* Visit and welcome new homeowners. Make them feel welcome, explain how everyone contributes to managing {assn_name}, provide them with a copy of the Residents’ Handbook if they don’t already have one and invite them to attend meetings. A warm, favorable first impression may have lasting impact on their relationship with the association and their willingness to contribute.
* There will be occasion where a resident complains about another resident, usually alleging some nuisance or rules violation. An informal, private visit with each party will often reveal a solution without having to take the matter to the Board for official consideration; the latter can result in more unpleasantness, expend considerable time, and risk Board liabilities and undesirable precedents. Therefore, it can be advantageous for the President, or someone he or she designates with a sensitivity and talent in resolving interpersonal differences, to tactfully handle minor conflicts in this way.

### President’s Inventory

The following items should be transferred from an outgoing President to an incoming one:

* Records: {ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " is responsible for maintaining a complete set of Association records off site. For backup as well as for convenience for on-site access and analysis, our president is responsible for maintaining a set of records as well.", "The President is responsible for maintaining a complete set of Association financial records.")} The President will probably compile a large number of document files while in office, including correspondence, financial statements, reports, etc. To work effectively, he or she must have these records at hand, thus, many of these won’t be transferred to the Secretary while issues they relate to are still active. When a new President takes over, some of the outgoing President’s active records may be transferred to the new President and the inactive records transferred to the Secretary for archiving.
  {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev + " periodicals and directors' guides. While any Director may borrow it, the President is likely to refer to it most often and, therefore, is the keeper of it.\n\n")}
* Master key ring with keys to all common area facilities.
* Key to irrigation control box.
* Key to padlocks on the common area breaker boxes.

## Vice President

The Vice President runs meetings in the absence of the President.

The Vice President should also be prepared to assume the duties of the President whenever the President is unable or unavailable.

As a Board member, the Vice President should also expect to volunteer for other tasks and projects as they arise. Distributing the load among all Board members and other volunteers helps keep tasks manageable for everyone.

## Treasurer — CFO

The Treasurer oversees the financial affairs of the Association:

### General

{ifThen(!hasText(mg_type, "self"), "Once or twice each month, our " + mg_reference + " will send you vendors' invoices along with checks already made out to them. Review and sign the checks, then deliver them to the President to review, sign and mail. ", "Once or twice each month, examine each vendor's invoice and make out a check for payment. ")} In reviewing each invoice:

* Verify that the check amount is the same as the invoice amount, or reconcile any difference.
* Verify that the invoice amount is in line with what we agreed upon or expected from the vendor, or reconcile any difference.
* Verify the check amount is being posted to the correct account, for example, if we are paying to replace an outdoor light, ensure it is being posted to our Lighting Repairs account rather than to an account like Office Supplies.
* Verify that we haven’t been double-billed and that a check hasn’t already been paid.
* {ifThen(!hasText(mg_type, "self"), "If you note a problem with a check or bill that you can’t figure out, contact the " + mg_reference)}
* If you note a problem with a check or bill that you can’t figure out, contact the {mg_reference} for an explanation.
* Provide financial control by reviewing monthly statements and cash journal for correct allocation to accounts, double billings, and other discrepancies. {ifThen(!hasText(mg_type, "self"), "Work with the {mg_ref} to resolve any problems.")}
* Provide analysis of trends in expense and reserve accounts activity and keep an eye on budget versus actual.
* Initiate and ensure completion of annual budgeting process.
* Review audit report.
* Provide visibility of our financial affairs through newsletter and website articles and reports at Board meetings and the Annual Meeting in {month_annual_meeting}.
  As a Board member, the Treasurer should also expect to volunteer for some other tasks and projects as they come up. Distributing the load among all Board members and other volunteers helps to keep tasks manageable for everyone.

### Monthly

* Ensure copies of paid bills, financial statements, audits, and other important financial documents are filed in the Treasurer’s records and that the files remain up-to-date.
* Review current statements and cash journals for discrepancies.
* Report on these affairs at regular meetings.

### Treasurer’s Inventory

{ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " is responsible for maintaining a complete set of Association records off site. For backup as well as for convenience for on-site access and analysis, the Treasurer is responsible for maintaining a set of records as well.", "The Treasurer is responsible for maintaining a complete set of Association financial records.")} If you become our Treasurer, please coordinate with the outgoing Treasurer to transfer to you one or more boxes of records, which include:

* Our budget
* Financial statements
* Disbursements journals
* Copies of vendors’ invoices
* Copies of CD and other bank statements
* Other records relevant to our finances.

Monthly, you will receive {ifThen(!hasText(mg_type, "self"), "from our {mg_ref} the latest journals, ")} statements and invoices. File them in the appropriate folders. Annually, or as they fill up, start new folders. Please keep them neat and organized for our next Treasurer!

## Secretary

### General

* Take notes and produce meeting minutes for meetings in the absence of the property manger.
* Be responsible for recording and archiving all important association documents such as rules, policies, resolutions and ballots.
* You may be asked by the President to maintain the [Activity Tracking Report](#activities_tracking_rep).
  {ifThen(has_seal, "- Be the keeper of our " + formal_name + " corporate seal.")}

As a Board member, the Secretary should also expect to volunteer for other tasks and projects as they come up. Distributing the load among all Board members and other volunteers helps to keep tasks manageable for everyone.

### Bimonthly

Ensure that copies of each of the following and other important documents are placed into the Secretary’s files and that those files are kept up-to-date:

* regular meeting minutes
  {ifThen(!hasText(mg_type, "self"), "- " + mg_ref + "'s reports\n\n", "")}
* the current [activity tracking reports](#activities_tracking_rep)
* resolutions
* policies
* copies of all newsletters. (We should have a copy of every newsletter we’ve ever published.)
* a copy of every Association mailing, including letters, ballots, etc.
* other important documents

As each important new resolution and policy is passed and printed in final form, provide copies to Board member and instruct them to place them into the Policies section of this Directors’ Binder. This will ensure that important policies will not become lost and forgotten by future Boards.

**If requested by the President:** Maintain the Activities Tracking Report. This is a very important control document used to ensure that tasks assigned to volunteers, committees and management are accomplished, progress on projects is tracked and other matters are followed-up on. Prepare an updated report monthly, sorted by priority, and bring copies to Board meeting for review by Board members. Mark-off items on the list as
completed.

### As-Needed

* Prepare and help distribute announcements and notices.

- Take minutes at meetings{ifThen(!hasText(mg_type, "self"), " when the {mg_ref} isn’t present")}.

### Secretary’s Inventory

{ifThen(!hasText(mg_type, "self"), "Our " + mg_reference + " is responsible for maintaining a complete set of Association records off site. For backup as well as for convenience for on-site access and analysis, the Secretary is responsible for maintaining a set of records as well.", "Our Secretary is responsible for maintaining a complete set of Association records.")} Should you become our Secretary, please coordinate with the outgoing Secretary to transfer to you these items and records:

* Minutes of Board meetings
  {ifThen(!hasText(mg_type, "self"), "- Copies of " + mg_ref + "’s reports presented at each Board meeting")}
* All newsletters we have ever published
* Copies of all letters and notices we have ever sent to members
* Copies of some correspondence. This may include letters to individual members, vendors, etc. This may not be a complete file inasmuch as the President{ifThen(!hasText(mg_type, "self"), " and {mg_reference}")} will also have files. Occasionally, a letter may be given to the secretary to file.
* The {assn_name} corporate seal (if we have one). You may wish to use this to emboss important documents, such as amendments or ballot tally sheets. You may also wish to emboss gold foil seals to place on certificates of appreciation that an awards committee prepares for valued volunteers. We present such certificates at our Annual Meeting in {month_annual_meeting}.

Some of these records, particularly newsletters, correspondence and notices, are kept as a form of insurance — to establish that we have met legal requirements of notice for certain issues that we may be compelled to prove some day.

Please keep records and folders neat and organized for the next Secretary.

## All directors

Every Board position is an important one. A director not serving as an officer may chair or serve on one or more committees and volunteer for special tasks and projects as they come up. Distributing the load among all directors and other volunteers helps to keep tasks manageable for everyone.

Any director may be asked by the President or Board to serve as a liaison for one of our committees. (See the Committees Handbook section of this binder.) This is a very important function; the success of a committee may depend upon you.

As liaison with a committee, you will be its principal contact with the Board. You will be responsible to

* ensure the committee has a copy of its charter.
* ensure it has the resources it needs.
* ensure Board requests for committee action are relayed to the committee and that its requests are brought back to the Board.
* energize and encourage the committee and demonstrate Board support for their activities.
* make the Board and Awards Committee and the Newsletter & Website Committee aware of special contributors deserving acknowledgment and recognition in the newsletter and on the website and at the Annual Meeting.

\newpage

# Regular meeting agenda

Our regular Board meeting is the core direction-setting activity of our association. It is important that we keep the meeting moving, on track and that we conduct business efficiently. It is also useful to remember that homeowners’ impressions of how well we are doing our jobs may be shaped by our efficiency and effectiveness at this meeting.

Another reason to make the best use of our time is that, once we’ve succeeded in getting the best directors we can onto the Board, we owe it to ourselves and to fellow Board members not to waste time.

The President conducts the meeting on a previously mapped course — the agenda. Keeping to the agenda and minimizing introduction of new topics not already on the agenda promotes efficiency and prevents valuable time being wasted in answering questions and examining issues that should have been studied before the meeting.

Included below is an example agenda. Parts of it include

**Call to order** — Calling the meeting to order at the scheduled time (or as soon as a quorum is present) establishes to everyone that meetings will start on time. Otherwise Board members may learn it is okay to arrive late, and meetings will tend to start later and later.

**Approval of minutes** — Minutes should be sent to Board members by the {ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary")} within two weeks following a meeting. We should have read those minutes and sent suggested changes to the {ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary")} within a week of receiving them. By the time of the next meeting, we should have read the revised minutes returned to us in the Board packet and be ready to approve them with few, if any, changes. We should *not* wait until the meeting to read the minutes for the first time.

**Open forum** — Including this section reinforces our image as being open and interested in participation by members at our meetings, while strictly limiting such discussion to five minutes, thus protecting meeting continuity.

**Treasurer’s report** — Our treasurer highlights any significant operating expenses and reserves draw, any unusual conditions or trends and the status of our finances.

{ifThen(!hasText(mg_type, "self"), "**Manager's report** — Our " + mg_reference + " reports on all significant management activites, important correspondence and notices, bid results, progress on projects, etc.")}

**Other committee reports** — This is where other committees report on their activities. Identify each reporting committee on the agenda by name. We try to give their participants visibility, thank them and validate their contributions.

**Activities Tracking report** — Sometimes referred to as an Action List, this is the very important [control document](#activities_tracking_rep) used to ensure that tasks assigned to volunteers {ifThen(!hasText(mg_type, "self"), "and our {mg_ref}")} are accomplished and objectives and projects are followed-up on. It ensures that no important tasks drop through the cracks. It is a list that includes maintenance items, projects assigned to individuals and committees, and management tasks to be completed. It includes the status for each activity such as priority, who’s responsible for completing, date put on list, and objective completion date, if appropriate. Items on the list are marked-off as completed. Ensuring the Activities Tracking Report remains on the written agenda ensures the report will always be reviewed at every meeting. The certainty of public review has a way of getting things done.

**Unfinished business** — Historically this has been referred to as *Old* business. Much unfinished business may already have been addressed under {ifThen(!hasText(mg_type, "self"), mg_reference + "s and ", "")} other committee reports earlier. Remaining unfinished business items may be discussed at this point.

**New business** — Some new business items may already have been addressed in earlier reports. Remaining new business items may be discussed at this point.

**Adjournment**

**Policy of member participation at Board meetings** — It helps to have our policy explicitly stated for the benefit of attending members, as in the example that follows. This should help prevent misunderstandings about limits on homeowner participation at Board meetings that sometimes may be necessary{ifThen(num_homes > 150, " for an association of " + num_homes + " " + dwelling_type + "s")}. {ifThen(num_homes < 75, "Since we have only " + num_homes + " " + dwelling_type + "s, and particularly for meetings with few attending homeowners, o", "O")}ur President may use discretion to allow some homeowners to discuss items not already on the agenda, with the understanding that the Board may not make decisions on the same evening a matter is first introduced. It may be a good idea to publish our Board meeting member participation policy on our website and in our newsletter from time to time.

We may wish to include on the agenda, either regularly or occasionally, a reminder of refreshments after the meeting. (See charter for our Social Committee.) This provides an opportunity for attending members to visit with us and other neighbors afterwards in a more relaxed, social setting.

---

\newpage

## Agenda

![](images-md/Example-sticker-200.png){width=80px position=float-right}\

**Agenda — Regular Meeting of Board of Directors**{#agenda_reg_mtg style align=center size=1.2em}

{formal_name}{style align=center}
[Date and Time]
[Address of meeting or meeting site login information]

<br>

1. Call to Order
2. Approval of Minutes
3. Open Forum (for visiting members with a brief item of 5 min. or less. Other items should be submitted for inclusion onto the meeting agenda by one week prior to a meeting.
4. Treasurer’s Report
5. [Other committee reports go here]

{ifThen(!hasText(mg_type, "self"), "1. " + mg_reference + "s Report")}

1. Activities Tracking Report Review
2. Unfinished Business
3. New Business
4. Summarize pending Website/Newsletter announcements
5. Adjournment

---


Attendees:  Welcome to a meeting of our Board of Directors! An *open forum* will take place at the beginning of our meetiing to provide an opportunity for any attendee to speak for up to 3 minutes on any association-related topic. Please understand, by {state} statute, directors are not allowed to make decisions upon a topic not already on the agenda. Once the open forum portion is over, only directors may participate unless the president calls upon a non-director, for example, a committee member, former director or other volunteer with specific knowledge relevant to the topic being discussed.

---

\newpage

# Activities Tracking Report

This very important control document is used to ensure tasks assigned to volunteers and management are accomplished and objectives and projects are followed-up on.

The Activities Tracking Report is a list that includes maintenance items, projects assigned to individuals and committees, and management tasks to be completed. It includes the status for each activity such as priority, who’s responsible for completing, date first entered onto list, and objective completion date, if appropriate. Items on the list are marked-off as completed.

As each item is completed, it is moved under a “Completed” heading, until the report is again updated the following month. This has the effect of providing positive feedback on progress down the list. It provides some visibility and recognition for those who have completed assigned projects and tasks.

The example report included here may be shorter than what we can normally expect.

An updated copy of the Activities Tracking Report should be distributed before every Board meeting and should be reviewed at *every* Board meeting. The certainty of public review has a way of getting things done.

---

\newpage

## Example Activities Tracking Report

![](images-md/Example-sticker-200.png){width=70px position=float-right}\

**{assn_name} Activities Tracking Report — [Date]**{style align=center}\


| ***#*** | ***Priority*** | ***Orig.***             | ***Target***            | ***Who***  | ***Description***                                                                                                                                                                                                                   |
| :-------------- | :--------------------: | :------------------------------ | :------------------------------ | :----------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
|                 |     1=high 10=low     |                                 |                                 |                    |                                                                                                                                                                                                                                             |
|                 |                        |                                 |                                 |                    | ***Current***                                                                                                                                                                                                                       |
| 1               |           3           | 5/13/{new Date().getFullYear()} | 6/15/{new Date().getFullYear()} | Sarah              | Have exterior light fixtures and electrical boxes painted                                                                                                                                                                                   |
| 2               |           3           | 5/13/{new Date().getFullYear()} | 6/15/{new Date().getFullYear()} | Jim & Kevin        | Locate source of replacement mailboxes to fit current mailbox standards.                                                                                                                                                                    |
| 4               |           4           | 5/13/{new Date().getFullYear()} | 5/22/{new Date().getFullYear()} | Sarah              | Send "Final notice to correct condition" to 417{ifThen(home_or_townhome === true, " Windmill Lane", "")}                                                                                                                                    |
| 6               |           4           | 5/13/{new Date().getFullYear()} | 7/8/{new Date().getFullYear()}  | Sarah              | Establish budget expense account for {ifThen(valueExists(edu_org_abbrev), edu_org_abbrev + " membership dues plus nominal amounts for educational events and publications.", "directors' educational publications and events attendance.")} |
|                 |                        |                                 |                                 |                    |                                                                                                                                                                                                                                             |
|                 |                        |                                 |                                 |                    | ***Standing***                                                                                                                                                                                                                      |
| 19              |           3           |                                 | 1 wk prior to ea. mtg.          | Sarah              | Need to deliver board packets by weekend prior to meetings.                                                                                                                                                                                 |
| 20              |           5           |                                 | as needed                       | Sarah              | Follow-up on at least 60-day basis for all unanswered demand/request letters.                                                                                                                                                               |
| 21              |           5           |                                 | monthly                         | Sarah + G&M Cmtee. | Walk-through inspection of neighborhood                                                                                                                                                                                                     |
|                 |                        |                                 |                                 |                    |                                                                                                                                                                                                                                             |
|                 |                        |                                 |                                 |                    | ***Completed***                                                                                                                                                                                                                     |
| 22              |           5           |                                 |                                 | Sarah              | Deck constructed without {arc_abbrev} application. Get {arc_abbrev} application from 340{ifThen(dwelling_type === "home"                                                                                                                    |
| 23              |           5           |                                 | 3/10/{new Date().getFullYear()} | Sarah              | Lamps 28, 29, 34 out. Replace.                                                                                                                                                                                                              |
| 24              |           3           |                                 | 5/1/{new Date().getFullYear()}  | Sarah              | Dead plants at 147{ifThen(home_or_townhome === "true", " Wildflower Lane ", "")} still not removed or replaced. Send notice if not corrected by 5/31.                                                                                       |
| 24              |           3           |                                 | 5/1/{new Date().getFullYear()}  | Sarah              | Dead plants at 147{ifThen(home_or_townhome === "true", " Wildflower Lane ", "")} still not removed or replaced. Send notice if not corrected by 5/31.                                                                                       |

---

\newpage

# Financial management and reserves

Sound financial management is among the most important responsibilities of a Board of Directors. The financial health of {assn_name} directly affects the condition of our common areas, our ability to fulfill legal obligations, and ultimately the property values of every {dwelling_type} in our community. This chapter provides an overview of our financial structure and the key practices we use to manage it well.

## Our financial structure

![](images-md/dues-to-operations-and-reserves.jpg){width=50% position=float-right cap_position=above cap_h_position=center cap_text_size=normal cap_text_style=plain cap_label_style=plain}

Our finances are divided into two distinct pools, each serving a different purpose.

**Operating funds** cover the recurring costs of running the Association: landscaping, utilities, insurance, {ifThen(!hasText(mg_type, "self"), "management fees, ")}administrative expenses, and routine maintenance. Operating funds are replenished each month by the regular assessments collected from members.

**Reserve funds** cover the cost of repairing, replacing, or restoring major components of our common areas — pavement, fencing, roofing, irrigation systems, lighting, and so on — that wear out over time and require periodic large-scale expenditure. Reserves are funded by a portion of the monthly assessment *set aside specifically for this purpose*.

It is tempting — and legally questionable in many states — to treat reserve funds as a surplus or a buffer for operating shortfalls. They are not. Failing to fund reserves adequately is one of the most serious fiduciary failures a Board can make, and it is a condition that lenders and buyers scrutinize carefully when {dwelling_type}s change hands.

## Our annual budget

Each year, the Board must adopt a budget for the coming fiscal year. The Treasurer is primarily responsible for this process, {ifThen(!hasText(mg_type, "self"), "working closely with our " + mg_reference + ", ")} and preparation should begin early enough to allow time for Board review, any required member notice period, and adoption before the new fiscal year begins.

{ifThen(state === "California", "California Civil Code § 5300 requires that our annual budget disclosure package — including the pro forma operating budget, the current reserve funding plan summary, and the required Level I or Level II reserves summary — be distributed to all members at least 30 to 60 days before the start of each fiscal year.")}

A sound budget process includes:

* **Review of actuals** — Compare each prior-year budget line against actual expenditures. Unexplained variances should be investigated before rolling numbers forward.
* **Vendor contract review** — Confirm current contract amounts and anticipated increases, and solicit bids where contracts are expiring.
* **Reserve contribution** — Determine the required annual deposit to reserves based on the current reserves study (see below). This is not discretionary; it is the amount necessary to keep reserves on a sound funding trajectory.
* **Assessment calculation** — Divide total projected operating costs plus reserve contributions by {num_homes} {dwelling_type}s to arrive at the required monthly assessment per unit. If an increase results, apply any advance notice requirements under our governing documents and {state} law before the new rate takes effect.

### Annual budget format

You'll notice the main budget table below is followed by two pie charts, important for illustrating at-a-glance breakdown of how money is spent.

Should we ever acquire additional assets such as carports, private roads, gates, elevators, or special mechanical systems, we should add dedicated lines for their recurring operating and repair costs, and ensure corresponding reserve components are included in the reserves study.

(The format below does not contain real data but is illustrative only to show recommended formatting of a real operating budget and reserve transfer schedule. As it is only an example, the data is based upon these assumptions: Homes={num_homes}; Monthly dues per home={dues_monthly}; {new Date().getFullYear()}-{new Date().getFullYear()+1} Assessment revenue estimate ={commafy(num_homes * dues_monthly * 12)}; Budget target={commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12))})

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=4}\

{new Date().getFullYear()}-{new Date().getFullYear()+1} Annual Budget{style align=center size=1.2em weight=bold}

| EXPENDITURES                                   |                                                                                                                                                                            Budget Monthly {new Date().getFullYear()-1}-{new Date().getFullYear()} |                                                                                                                                                                           Average Monthly {new Date().getFullYear()-1}-{new Date().getFullYear()} |                                                                                                                                                                                                                   Budget Monthly {new Date().getFullYear()}-{new Date().getFullYear()+1} |                                                                                                                                                                                                                    Budget {new Date().getFullYear()}-{new Date().getFullYear()+1} |                                                                                                                                                                                                                                                                                                                      % Total |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------: | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------: | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------: | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------: | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------: |
| **Corporate**                            |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| Insurance                                      |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05)} |                                                                                                                            {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.05) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Insurance - Earthquake                         |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} |                                                                                                                            {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Legal/Accounting/Audit                         |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.95) / 12))} |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.92) / 12))} |                                                                                                                                                                               {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / 12)} |                                                                                                                                                                               {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)} |                                                                                                                           {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Election/Administration                        |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01)} |                                                                                                                            {round(((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| Management/Admin Services                      | {commafy((((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)) * 0.95) / 12))} | {commafy((((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)) * 0.92) / 12))} |                                                   {commafy((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)) / 12)} |                                                   {commafy(ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015))} | {round((ifThen(!hasText(mg_type, "self"), ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.04, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12)) * 100, 1)}% |
| **Sub-Total Corporate**                  |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.12) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.12)} |                                                                                                                                                                                                                                                                                                      {round(0.12 * 100, 1)}% |
|                                                |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| **Utilities**                            |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| Electricity                                    |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06)} |                                                                                                                                                                                                                                                                                                      {round(0.06 * 100, 1)}% |
| Gas                                            |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} |                                                                                                                                                                                                                                                                                                      {round(0.03 * 100, 1)}% |
| Water                                          |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.10)} |                                                                                                                                                                                                                                                                                                      {round(0.10 * 100, 1)}% |
| Garbage                                        |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06)} |                                                                                                                                                                                                                                                                                                      {round(0.06 * 100, 1)}% |
| Sewer                                          |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.08)} |                                                                                                                                                                                                                                                                                                      {round(0.08 * 100, 1)}% |
| Telephone/Internet                             |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.01)} |                                                                                                                                                                                                                                                                                                      {round(0.01 * 100, 1)}% |
| **Sub-Total Utilities**                  |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.34) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.34)} |                                                                                                                                                                                                                                                                                                      {round(0.34 * 100, 1)}% |
|                                                |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| **Fixed Maintenance**                    |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| Landscape/Grounds                              |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.06)} |                                                                                                                                                                                                                                                                                                      {round(0.06 * 100, 1)}% |
| Additional Landscape/Tree Care                 |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} |                                                                                                                                                                                                                                                                                                      {round(0.03 * 100, 1)}% |
| Pest Control/Janitorial                        |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} |                                                                                                                                                                                                                                                                                                      {round(0.03 * 100, 1)}% |
| Pool Service (if applicable)                   |                                                                                           {commafy((((ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0)) * 0.95) / 12))} |                                                                                           {commafy((((ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0)) * 0.92) / 12))} |                                                                                                                                             {commafy((ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0)) / 12)} |                                                                                                                                             {commafy(ifThen((pools + hot_tubs) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.02, 0))} |                                                                                                                                                                                                                                                                 {round((ifThen((pools + hot_tubs) > 0, 0.02, 0)) * 100, 1)}% |
| Tennis/Pickleball Surface Care (if applicable) |                                                                        {commafy((((ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0)) * 0.95) / 12))} |                                                                        {commafy((((ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0)) * 0.92) / 12))} |                                                                                                                          {commafy((ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0)) / 12)} |                                                                                                                          {commafy(ifThen((tennis_courts + pickle_ball_courts) > 0, ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.005, 0))} |                                                                                                                                                                                                                                              {round((ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)) * 100, 1)}% |
| Security/Fire/Life Safety                      |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.95) / 12))} |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.92) / 12))} |                                                                                                                                                                               {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / 12)} |                                                                                                                                                                               {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)} |                                                                                                                                                                                                                                                                                                     {round(0.015 * 100, 1)}% |
| **Sub-Total Fixed Maintenance**          |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                      {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0))) / 12)} |                                                                      {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)))} |                                                                                                                                                                                            {round((0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)) * 100, 1)}% |
|                                                |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| **Repairs/Supplies**                     |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| Roof/Gutters                                   |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018) * 0.95) / 12))} |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018) * 0.92) / 12))} |                                                                                                                                                                               {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018) / 12)} |                                                                                                                                                                               {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.018)} |                                                                                                                                                                                                                                                                                                     {round(0.018 * 100, 1)}% |
| Irrigation/Plumbing/Sewer Repairs              |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.95) / 12))} |                                                                                                                              {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) * 0.92) / 12))} |                                                                                                                                                                                {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03) / 12)} |                                                                                                                                                                                {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.03)} |                                                                                                                                                                                                                                                                                                      {round(0.03 * 100, 1)}% |
| Electrical/Signs/Paint                         |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.95) / 12))} |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) * 0.92) / 12))} |                                                                                                                                                                               {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015) / 12)} |                                                                                                                                                                               {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.015)} |                                                                                                                                                                                                                                                                                                     {round(0.015 * 100, 1)}% |
| General Repairs (streets/parking/common areas) |                                                                    {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 0.95) / 12))} |                                                                    {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 0.92) / 12))} |                                                                                                                      {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) / 12)} |                                                                                                                      {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015))} |                                                                                                                                                                                                                                          {round((ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 100, 1)}% |
| Recreation/Community Program                   |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002) * 0.95) / 12))} |                                                                                                                             {commafy((((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002) * 0.92) / 12))} |                                                                                                                                                                               {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002) / 12)} |                                                                                                                                                                               {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * 0.002)} |                                                                                                                                                                                                                                                                                                     {round(0.002 * 100, 1)}% |
| **Sub-Total Repairs/Supplies**           |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                            {commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015))) / 12)} |                                                                                                            {commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)))} |                                                                                                                                                                                                                                  {round((0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015)) * 100, 1)}% |
|                                                |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                          |                                                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                                                                                              |
| **TOTAL OPERATING**                      |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   | **{commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.67 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) + ifThen((streets + driveways + parking_lots) > 0, 0.01, 0))) / 12)}** | **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.67 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) + ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)))}** |                                                                                                                       **{round((0.67 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) + ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)) * 100, 1)}%** |
| Monthly Reserve Transfer                       |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   | **{commafy((ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0))) / 12)}** | **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) * (0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)))}** |                                                                                                                       **{round((0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)) * 100, 1)}%** |
| **TOTAL EXPENSES**                       |                                                                                                                                                                                                                                                   |                                                                                                                                                                                                                                                   |                                                                                                                                                                               **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12) / 12)}** |                                                                                                                                                                             **{commafy(ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12))}** |                                                                                                                                                                                                                                                                                                               **100%** |

The pie chart below illustrates the approximate percentage distribution across major budget categories for {assn_name}:

```{r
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

```{r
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

### What reserves cover

Reserves are set aside for components with a finite useful life and a replacement or restoration cost high enough to justify dedicated long-term saving: paving, concrete, and walkways; perimeter and common area fencing; exterior painting of common structures; irrigation systems and landscape hardscape; exterior and pathway lighting; mailbox structures; {ifThen(valueExists(pools), "pool/spa equipment, surfaces, and mechanical systems, ")}and any other major component our Association is responsible for maintaining.

### The reserves study

A reserves study is a professional assessment of each major component's current condition, estimated remaining useful life, and projected replacement cost. From these inputs, the study calculates how much the Association should currently have in reserves — expressed as a *percent funded* — and how much should be contributed each year to remain on a fully funded trajectory.

We should commission a professional reserves study at least every {ifThen(state === "California", "three years, as required by California Civil Code § 5550. A paper (Type II) update may be substituted in intervening years provided a full on-site study was completed within the prior three-year window.", "three to five years, or sooner if significant common-area work has been completed or is anticipated.")} The Treasurer is responsible for ensuring the study is scheduled on time and that its funding recommendations are incorporated into the budget.

### Reserve funding summary

The summary below is derived from our profile and allocates the **same annual reserve contribution used in the budget's Reserve Transfer line** across major reserve components suggested by our assets and maintenance responsibilities.

For a **{assn_type}**, that distinction matters. In a condominium, co-op, or mixed-use community, reserve components commonly include residential building exteriors because those elements are part of the Association's maintenance responsibility. In a planned development, residential roofs and siding are usually the owners' responsibility, so the reserve study would ordinarily focus instead on common buildings and common-area infrastructure.

For this profile, the budgeted reserve transfer equals **{commafy(reserve_transfer_annual_example)} annually**, or about **{commafy(reserve_transfer_monthly_example)} per month** total, which is approximately **{commafy(reserve_transfer_monthly_per_home_example)} per home per month**.

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=4}\

{new Date().getFullYear()}-{new Date().getFullYear()+1} Reserve Funding Summary{style align=center size=1.2em weight=bold}

| Component / Basis                                                                                            |                                                 Est. Life |                                         Est. Remain. Life |                                                               Replacement Cost |                                                             % Funded |                                             Annual Funding |                                                % Transfer |
| ------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------: | --------------------------------------------------------: | -----------------------------------------------------------------------------: | -------------------------------------------------------------------: | ---------------------------------------------------------: | --------------------------------------------------------: |
| **Roofs** - {reserve_roofs_basis_example}                                                              |                    {reserve_roofs_estimated_life_example} |                    {reserve_roofs_remaining_life_example} |                    {commafy(round(reserve_roofs_replacement_cost_example, 0))} |                    {round(reserve_roofs_percent_funded_example, 1)}% |                    {commafy(reserve_roofs_annual_example)} |                    {round(reserve_roofs_pct_example, 1)}% |
| **Siding** - {reserve_siding_basis_example}                                                            |                   {reserve_siding_estimated_life_example} |                   {reserve_siding_remaining_life_example} |                   {commafy(round(reserve_siding_replacement_cost_example, 0))} |                   {round(reserve_siding_percent_funded_example, 1)}% |                   {commafy(reserve_siding_annual_example)} |                   {round(reserve_siding_pct_example, 1)}% |
| **Balconies** - {reserve_balconies_basis_example}                                                      |                {reserve_balconies_estimated_life_example} |                {reserve_balconies_remaining_life_example} |                {commafy(round(reserve_balconies_replacement_cost_example, 0))} |                {round(reserve_balconies_percent_funded_example, 1)}% |                {commafy(reserve_balconies_annual_example)} |                {round(reserve_balconies_pct_example, 1)}% |
| **Asphalt** - {reserve_asphalt_basis_example}                                                          |                  {reserve_asphalt_estimated_life_example} |                  {reserve_asphalt_remaining_life_example} |                  {commafy(round(reserve_asphalt_replacement_cost_example, 0))} |                  {round(reserve_asphalt_percent_funded_example, 1)}% |                  {commafy(reserve_asphalt_annual_example)} |                  {round(reserve_asphalt_pct_example, 1)}% |
| **Sidewalks** - {reserve_sidewalks_basis_example}                                                      |                {reserve_sidewalks_estimated_life_example} |                {reserve_sidewalks_remaining_life_example} |                {commafy(round(reserve_sidewalks_replacement_cost_example, 0))} |                {round(reserve_sidewalks_percent_funded_example, 1)}% |                {commafy(reserve_sidewalks_annual_example)} |                {round(reserve_sidewalks_pct_example, 1)}% |
| **Underground Pipes** - {reserve_underground_pipes_basis_example}                                      |        {reserve_underground_pipes_estimated_life_example} |        {reserve_underground_pipes_remaining_life_example} |        {commafy(round(reserve_underground_pipes_replacement_cost_example, 0))} |        {round(reserve_underground_pipes_percent_funded_example, 1)}% |        {commafy(reserve_underground_pipes_annual_example)} |        {round(reserve_underground_pipes_pct_example, 1)}% |
| **Pool Pump** - {reserve_pool_pump_basis_example}                                                      |                {reserve_pool_pump_estimated_life_example} |                {reserve_pool_pump_remaining_life_example} |                {commafy(round(reserve_pool_pump_replacement_cost_example, 0))} |                {round(reserve_pool_pump_percent_funded_example, 1)}% |                {commafy(reserve_pool_pump_annual_example)} |                {round(reserve_pool_pump_pct_example, 1)}% |
| **Pool Filter** - {reserve_pool_filter_basis_example}                                                  |              {reserve_pool_filter_estimated_life_example} |              {reserve_pool_filter_remaining_life_example} |              {commafy(round(reserve_pool_filter_replacement_cost_example, 0))} |              {round(reserve_pool_filter_percent_funded_example, 1)}% |              {commafy(reserve_pool_filter_annual_example)} |              {round(reserve_pool_filter_pct_example, 1)}% |
| **Pool Furniture** - {reserve_pool_furniture_basis_example}                                            |           {reserve_pool_furniture_estimated_life_example} |           {reserve_pool_furniture_remaining_life_example} |           {commafy(round(reserve_pool_furniture_replacement_cost_example, 0))} |           {round(reserve_pool_furniture_percent_funded_example, 1)}% |           {commafy(reserve_pool_furniture_annual_example)} |           {round(reserve_pool_furniture_pct_example, 1)}% |
| **Pool Replaster** - {reserve_pool_replaster_basis_example}                                            |           {reserve_pool_replaster_estimated_life_example} |           {reserve_pool_replaster_remaining_life_example} |           {commafy(round(reserve_pool_replaster_replacement_cost_example, 0))} |           {round(reserve_pool_replaster_percent_funded_example, 1)}% |           {commafy(reserve_pool_replaster_annual_example)} |           {round(reserve_pool_replaster_pct_example, 1)}% |
| **Tennis Court Resurfacing** - {reserve_tennis_resurfacing_basis_example}                              |       {reserve_tennis_resurfacing_estimated_life_example} |       {reserve_tennis_resurfacing_remaining_life_example} |       {commafy(round(reserve_tennis_resurfacing_replacement_cost_example, 0))} |       {round(reserve_tennis_resurfacing_percent_funded_example, 1)}% |       {commafy(reserve_tennis_resurfacing_annual_example)} |       {round(reserve_tennis_resurfacing_pct_example, 1)}% |
| **Tennis Court Replacement** - {reserve_tennis_replacement_basis_example}                              |       {reserve_tennis_replacement_estimated_life_example} |       {reserve_tennis_replacement_remaining_life_example} |       {commafy(round(reserve_tennis_replacement_replacement_cost_example, 0))} |       {round(reserve_tennis_replacement_percent_funded_example, 1)}% |       {commafy(reserve_tennis_replacement_annual_example)} |       {round(reserve_tennis_replacement_pct_example, 1)}% |
| **{reserve_clubhouse_term_example} Roof** - {reserve_clubhouse_roof_basis_example}                     |           {reserve_clubhouse_roof_estimated_life_example} |           {reserve_clubhouse_roof_remaining_life_example} |           {commafy(round(reserve_clubhouse_roof_replacement_cost_example, 0))} |           {round(reserve_clubhouse_roof_percent_funded_example, 1)}% |           {commafy(reserve_clubhouse_roof_annual_example)} |           {round(reserve_clubhouse_roof_pct_example, 1)}% |
| **{reserve_clubhouse_term_example} Windows/Siding** - {reserve_clubhouse_windows_siding_basis_example} | {reserve_clubhouse_windows_siding_estimated_life_example} | {reserve_clubhouse_windows_siding_remaining_life_example} | {commafy(round(reserve_clubhouse_windows_siding_replacement_cost_example, 0))} | {round(reserve_clubhouse_windows_siding_percent_funded_example, 1)}% | {commafy(reserve_clubhouse_windows_siding_annual_example)} | {round(reserve_clubhouse_windows_siding_pct_example, 1)}% |
| **{reserve_clubhouse_term_example} Refurbishment** - {reserve_clubhouse_refurbishment_basis_example}   |  {reserve_clubhouse_refurbishment_estimated_life_example} |  {reserve_clubhouse_refurbishment_remaining_life_example} |  {commafy(round(reserve_clubhouse_refurbishment_replacement_cost_example, 0))} |  {round(reserve_clubhouse_refurbishment_percent_funded_example, 1)}% |  {commafy(reserve_clubhouse_refurbishment_annual_example)} |  {round(reserve_clubhouse_refurbishment_pct_example, 1)}% |
| **Fences & Gates** - {reserve_fences_gates_basis_example}                                              |             {reserve_fences_gates_estimated_life_example} |             {reserve_fences_gates_remaining_life_example} |             {commafy(round(reserve_fences_gates_replacement_cost_example, 0))} |             {round(reserve_fences_gates_percent_funded_example, 1)}% |             {commafy(reserve_fences_gates_annual_example)} |             {round(reserve_fences_gates_pct_example, 1)}% |
| **Elevator Systems** - {reserve_elevators_basis_example}                                               |                {reserve_elevators_estimated_life_example} |                {reserve_elevators_remaining_life_example} |                {commafy(round(reserve_elevators_replacement_cost_example, 0))} |                {round(reserve_elevators_percent_funded_example, 1)}% |                {commafy(reserve_elevators_annual_example)} |                {round(reserve_elevators_pct_example, 1)}% |
| **Laundry Equipment** - {reserve_laundry_basis_example}                                                |                  {reserve_laundry_estimated_life_example} |                  {reserve_laundry_remaining_life_example} |                  {commafy(round(reserve_laundry_replacement_cost_example, 0))} |                  {round(reserve_laundry_percent_funded_example, 1)}% |                  {commafy(reserve_laundry_annual_example)} |                  {round(reserve_laundry_pct_example, 1)}% |
| **Lighting** - {reserve_lighting_basis_example}                                                        |                 {reserve_lighting_estimated_life_example} |                 {reserve_lighting_remaining_life_example} |                 {commafy(round(reserve_lighting_replacement_cost_example, 0))} |                 {round(reserve_lighting_percent_funded_example, 1)}% |                 {commafy(reserve_lighting_annual_example)} |                 {round(reserve_lighting_pct_example, 1)}% |
| **Irrigation** - {reserve_irrigation_basis_example}                                                    |               {reserve_irrigation_estimated_life_example} |               {reserve_irrigation_remaining_life_example} |               {commafy(round(reserve_irrigation_replacement_cost_example, 0))} |               {round(reserve_irrigation_percent_funded_example, 1)}% |               {commafy(reserve_irrigation_annual_example)} |               {round(reserve_irrigation_pct_example, 1)}% |
| **Signage** - {reserve_signage_basis_example}                                                          |                  {reserve_signage_estimated_life_example} |                  {reserve_signage_remaining_life_example} |                  {commafy(round(reserve_signage_replacement_cost_example, 0))} |                  {round(reserve_signage_percent_funded_example, 1)}% |                  {commafy(reserve_signage_annual_example)} |                  {round(reserve_signage_pct_example, 1)}% |
| **Total annual reserve contribution**                                                                  |                                                           |                                                           |                                                                                |                                                                      |       **{commafy(reserve_transfer_annual_example)}** |                                            **100%** |

This example is **not** a complete reserve study and it is **not** limited to one or two components such as roofs or siding. It is simply a short funding summary showing how a professional study's annual contribution might be distributed across the kinds of assets our Association is actually responsible to maintain. A real study should include all major reserve components, current condition data, and current replacement pricing.

A fully funded reserves position means the Association has accumulated, at this moment, the proportionate share of the total lifetime cost of each component based on how much of its useful life has already elapsed. Most associations are not at 100% funded — a position above 70% is generally considered healthy. Below 50% is a warning sign deserving immediate Board attention and a written plan to improve the funding trajectory.

{ifThen(state === "California", "California Civil Code § 5565 defines percent funded and requires disclosure of this figure in the annual budget disclosure package mailed to members.")}

### Special assessments

When reserves are underfunded and a major repair cannot be deferred, the Board may be forced to levy a **special assessment** — a one-time charge against all members over and above regular assessments. Special assessments are among the most unpopular actions a Board can take and are almost always a consequence of years of inadequate reserve funding. Keeping reserves properly funded is the most effective way to ensure we never need one.

{ifThen(state === "California", "Under California Civil Code § 5605, a special assessment exceeding 5% of the current fiscal year's budgeted gross expenses requires *member approval by majority vote* before it may be levied. Consult our attorney before proceeding with any special assessment.")}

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

---

\newpage

# Insurance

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

---

\newpage

# Ethics — Conflict of interest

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

1. **Disclose early**: disclose the relationship or interest before discussion begins.
2. **Record disclosure**: ensure the disclosure is documented in meeting minutes.
3. **Recuse from deliberation**: do not advocate, debate, or steer discussion on the item.
4. **Recuse from vote**: do not vote on the item.
5. **Leave during deliberation when appropriate**: if counsel recommends, step out during discussion and vote to avoid undue influence.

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

After annual elections  and after officers have been elected, the Board should:

* Review this conflict protocol and any applicable state-law conflict rules.
* Confirm each director has disclosed material relationships that could create conflicts.
* Reaffirm our policy for recusals, confidentiality, and vendor interactions.

If uncertainty exists on a specific conflict question, consult Association counsel before action is taken.

---

\newpage

# Our Annual Meeting and Elections

Our Annual Meeting and Elections are *the big event*. For many homeowners, their impression of how well our Board manages Association business is shaped at this important meeting, which our Bylaws require us to hold in {month_annual_meeting}. It may be the only meeting many homeowners ever attend.

Regarding the elections component, some larger community associations may wish to engage an *elections service* that can prepare and distribute ballots and required notifications, perform the duties of an *Elections Inspector, * and conduct the election, thereby saving time and reducing burden. If you choose to do this, contact such a service *at least* 4–6 months before the election; earlier is better.

## Preparation checklist for our Annual Meeting and Elections

Preparation begins a couple of months before the meeting, as documented in the Periodic Calendar section of our Directors’ Binders. These preparation activities are also scheduled in the discussion of [Directors Duties](#directors_duties).

Preparation includes the following:

### At least three months before the meeting

An ad hoc Nominating Committee is appointed to develop a list of qualified candidates — one for each opening. (See the Nominating Committee charter described in our Committees’ Handbook.)

A notice is sent to our members announcing Board openings and requesting that any interested members submit their names and a brief biographical and/or campaign statement of up to (for example) 200 words.

### Two months before the meeting

An Awards Committee is appointed. (See the charter for the Awards Committee described in our Committees’ Handbook.)

Either one or three Election Inspectors must be appointed to oversee fairness of the elections. An Election Inspector may be a member or non-member but should be an independent third party, unrelated to a candidate or Board member. Additionally, an independent third party may not be a person or part of a business entity who is currently employed or under contract to the association for any paid services unless expressly authorized and deemed neutral and without conflict of interest by the Board of Directors. {ifThen(state === "California", "The Election Inspector(s) are to receive and count the ballots and perform other duties as described under California Civil Code section 5110. ", "")} We provide the Election Inspector(s) with a [list of duties](#page_election_inspectors).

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

A vulnerability for the Annual Meeting is that some members who never attend regular Board meetings may regard the Annual Meeting as the place to come to *let it all out*, venting their criticisms and gripes about every little problem, including problems that affect only them. Should that happen, meetings can lose direction, interest of the attendees, become unproductive and run very late. This potential problem can be addressed in the following ways:

* The President should be aware of this vulnerability, know how to channel discussion and to table items, and resolve to keep the meeting moving and productive.
* The notice described above, requiring business items to be placed onto the agenda by a deadline, should be published in the Annual Meeting and ballot announcement and in the newsletter and on the website preceding the meeting.
* In the newsletter preceding the meeting and in the agenda mailed with the Annual Meeting and ballot announcement and on the website, we should invite all members with questions about the budget or finances or with any other concerns to the *regular* Board meeting on a date preceding the Annual Meeting where their “questions and problems can be given the time and consideration they require.”
* The President should remind attendees about that invitation again at the start of the Annual Meeting, indicating that we have a full agenda and requesting that additional items of business be brought to the next regular Board meeting. Again, the President may allow some topics to be broached, but should use discretion and be prepared to re-channel any that threaten meeting progress.

### We present awards

This may be the single most important event of the evening in terms of return on our time investment. The recognition we provide to hardworking volunteers—and to those whose efforts we celebrate with a modest award—is often repaid many times over through the equivalent of thousands of dollars of donated time and effort. As a volunteer-driven organization, our awards program is vital.

Traditionally, toward the end of our Annual Meeting we have presented awards to

* retiring Board and committee volunteers who have contributed at least a full {numberToWords(yrs_dir_term)} year term of service with good effort.
* volunteers who have made especially notable contributions.
* homeowners with the best landscape maintenance (our *beautification* awards).

You may wish to read the charter for our Awards Committee in the Committees Handbook section of this Directors’ binder. (And don’t forget, if someone on the Awards Committee deserves an award, ensure he or she is taken care of by an *unofficial* awards committee!)

Awards don’t have to be expensive—perhaps a nice pen, a small plaque, a certificate, or a bouquet. It is the recognition and public acknowledgment that count. In the charter for the Awards Committee in the Committees Handbook section of this binder, there is an example of a certificate of appreciation produced with a personal computer. {ifThen(has_seal, "We can emboss a gold seal on the certificate with our corporate seal, kept by our Secretary. ")} Having the certificate signed by the President and/or Secretary and placed in a frame can complete the effect—a memorable expression of thanks for little more than the cost of the frame.

### Ballots are counted

The/an Election Inspector announces that the counting and tabulation of ballots will begin and that any member is welcome to observe the process.

By this point the Election Inspector(s) should have removed all inner ballot envelopes from any mailing envelopes containing voter identification information. Additionally, the inner ballot envelopes already may have been divided up into piles for any ballot counters the Election Inspector(s) wish to use.

{ifThen(ballot_counters > 1, "For an association our size, the Election Inspector(s) may find it useful to have " + numberToWords(ballot_counters) + " pairs of ballot counters to assist in counting ballots. These should be independent third parties, unrelated to candidates or Board members; additionally, they should not be a person or part of a business entity who is currently employed or under contract to the association for any paid services unless expressly authorized and deemed neutral and without conflict of interest by the Board of Directors. In pairs, one person can open and read ballots to the other, who tallies the votes onto a [Ballots Tabulation Worksheet](#ballot_tab_worksheet).", "")} {ifThen(ballot_counters > 2, "Results from multiple worksheets can then be aggregated onto a single summary sheet.", "")}

The President may announce that, while ballots are being counted, we will recess for refreshments. This allows members to witness the counting—important for demonstrating transparency—and/or socialize, making good use of the time.

Upon completion of the tabulation, the/an Election Inspector informs the President of the results, who then announces the results to the Board and membership, adjourns the meeting and invites members to continue the post-meeting social.

### After the meeting we have a social

This has always been a good way to end the evening. The Social Committee can arrange refreshments such as coffee, soft drinks, various munchies and perhaps a cake with a *Thank you* message with the names of retiring volunteers or special contributors. The social also is an opportunity for us to become better acquainted with neighbors and identify those with potential for future committee or Board involvement.

## Our Annual Meeting and ballot announcement

This is our official notification of our Annual Meeting and elections.

At least 30-days before we mail this announcement, we should send members a notice, via our newsletter or a letter, requesting those interested in running for the Board to inform the Board and provide a brief personal statement by no later than 45-days before the Annual Meeting. This allows us to include their names on the ballot and their statements with our Annual Meeting and ballot announcement.

{ifThen(state === "California", "California Civil Code 5115 requires that — for an association that conducts elections at its annual meeting — we must mail our Annual Meeting and ballot announcement at least 30-days before the elections.", "Our Bylaws lists specific requirements for mailing the meeting notice. In any event, to give our members sufficient notice to attend, we should try to mail it at least 30-days before the meeting.")}

### Annual Meeting and ballot announcement mailer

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

---

\newpage

### Annual Meeting & Ballot Announcement

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=2}\

**{formal_name}**{style align=center size=1.2em}

{ifThen(!hasText(mg_type, "self"), "c/o " + mg_co + ", " + mg_address1 + ifThen(valueExists(mg_address2), ", " + mg_address2) + "; " + mg_city + ", " + mg_state + " " + mg_zip, address1 + " " + ifThen(valueExists(address2), ", " + address2) + "; " + city + ", " + state + " " + zip)}\

<br>

**Re: Our Annual Meeting, Board Elections and Social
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

---

\newpage

### Agenda

\

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=2}\

**Agenda**{style align=center size=1.2em}

Annual Meeting — {formal_name}{style align=center}
{month_annual_meeting} [day], [year]
[Address of meeting]
[Online meeting login information]

<br>

1. Call to Order
2. Final candidate nominations from the floor
3. Statements from candidates and issues advocates(3 minute limit)
4. Submission of remaining ballots, closing of polls
5. Introductions of current Board and Committee members
6. Treasurer’s report
7. Committee reports
8. President’s report
9. Unfinished business
10. New business
11. [Any special programs can go here]
12. Awards presentation
13. Recess for refreshments and counting of Ballots
14. Election results are announced if quorum represented
15. Adjournment

---

\newpage

### Statements by Candidates for Board of Directors

\

![](images-md/Example-sticker-200.png){width=80px position=float-right}\

**Statements by Candidates for Board of Directors**{style align=center size=1.2em}

Annual Meeting and Elections{style align=center}
{formal_name}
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

---

\newpage

### Secret Ballot

![](images-md/Example-sticker-200.png){width=80px position=float-right adjust_frame_ht=3}\

**Secret Ballot**{style align=center size=1.2em}

Annual Meeting — {formal_name}{style align=center}
{month_annual_meeting} [day], [year]
[Meeting location]

**Instructions**: Record your vote below. We use a *cumulative* system of voting for candidates. This means each household has a total of [Number of Board openings this election] votes that may be allocated as the homeowner(s) chooses. For example, you may cast one vote for each candidate, or all votes for a single candidate, or any other combination you choose so long as the total number of votes you cast does not exceed the total allowed.

* Seal your ballot within the envelope marked *Ballot*
* Seal the ballot envelope within the enclosed mailing envelope. Include no identifying information.
* Enter your name, address and signature on the mailing envelope to qualify your ballot for counting.
* Either mail the enclosed mailing envelope at least five days before the meeting or hand-deliver to the Election Inspector before ballots are counted at the meeting.

**I/We hereby cast our [Number of openings] votes for Board of Directors candidates as follows:**

|                 | **Number of votes** |                                         | **Candidate**                                    |
| :-------------- | :-----------------------: | --------------------------------------: | :----------------------------------------------------- |
|                 |           ____           |                                         | [ Pre-announced candidate name ]                       |
|                 |           ____           |                                         | [Pre-announced candidate name]                         |
|                 |           ____           |                                         | [Pre-announced candidate name]                         |
|                 |           ____           |                                         | Write-in:                                              |
|                 |           ____           |                                         | Write-in:                                              |
|                 |           ____           |                                         | Write-in:                                              |
| **Total** |           ____           | <span style='font-size:14px; '> </span> | Total must not be more than [number of Board openings] |

---

**I/We hereby cast my/our votes for issues as follows:**

| **Issues**       |                                                                    |                                                                   |
| :--------------------- | ------------------------------------------------------------------ | ----------------------------------------------------------------- |
| [Issue 1 description ] | ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} Yes | ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} No |
| [Issue 2 description ] | ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} Yes | ![](images-md/Checkbox-24.png){width=12px class="inline-icon"} No |

<hr>

Seal your ballot within the envelope marked *Ballot*. Either return in the enclosed mailing envelope or hand-deliver to the Election Inspector at the Annual Meeting. *It must be received before the polls are closed at the Annual Meeting to be counted.*

---

\newpage

### Ballot Envelope

To meet requirements for a *secret* ballot, an envelope must be provided to each member for *sealing* their ballot. This ballot envelope must not contain a return address or any information or markings that would enable identification of the voter. #9-size envelope is suggested.

### Return Envelope for Ballot Envelope or Proxy

An envelope must be enclosed to enable members to return the Ballot Envelope or proxy by mail. This envelope should be addressed to the *Election Inspector* at the association’s mailing address. #10-size envelope is suggested.

### Mailing envelope for entire election *package*

This is the largest of the envelopes, for mailing out the annual election components. #11-size envelope is suggested.

## The Election Inspector(s)

To ensure fair elections, our Board appoints an Election Inspector{ifThen(state == "California", " in accordance with California Civil Code § 5105, which applies to\n\n- board elections.\n- any required voting for assessments.\n- voting required by the governing documents for amendments to the governing documents.\n- voting on granting exclusive use for any common area.", ".")}

### Election Inspector(s) must be an independent third party

An Election Inspector must be an *independent third party, * defined as a member or non-member who is not a member of the board of directors or a candidate for the board or related to a member of the board or a candidate for the board. Additionally, an independent third party may not be a person or part of a business entity who is currently employed or under contract to the association for any paid services unless expressly authorized and deemed neutral and without conflict of interest by the Board of Directors.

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
* Decisions or acts of a majority of Elections Insectors will be deemed the decisions or acts of all.
* Any report made by the Election Inspector is prima facie evidence of the facts stated in the report.

---

\newpage

### Ballots Receipt Log

\

![](images-md/Example-sticker-200.png){width=80px position=float-right adjust_frame_ht=3}\

**Ballots Receipt Log**{style align=center size=1.2em}

Annual Meeting Elections — {formal_name}{style align=center}
{month_annual_meeting} [day], [year]

Using a prepared list of eligible voters helps to ensure only one vote is received from each eligible voting interest.

&nbsp;

| Date Received (before meeting) | Rcvd at Annual Meeting (checkmark) | Eligible Members                                                 | Property Address |
| ------------------------------ | ---------------------------------- | ---------------------------------------------------------------- | ---------------- |
|                                |                                    | [Pre-populate this list with our eligible members and addresses] |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |
| &nbsp;                         |                                    |                                                                  |                  |

---

\newpage

### Ballots Tabulation Worksheet

![](images-md/Example-sticker-200.png){width=80px position=float-right adjust_frame_ht=3}\

**Ballots Tabulation Worksheet**{style align=center size=1.2em}

Annual Meeting Elections for {formal_name}{style align=center}
{month_annual_meeting} [day], [year]

&nbsp;

Hint: To expedite counting, use tick marks to tally votes, e.g., 12 = ![](images-md/tally-marks-12.png){height=13px class="inline-icon"}

| **Candidates**      | **Votes** | **Total** |
| :------------------------ | :-------------: | :-------------: |
| [Pre-announced candidate] |                |                |
| [Pre-announced candidate] |                |                |
| [Pre-announced candidate] |                |                |
| Write-in:                 |                |                |
| Write-in:                 |                |                |
| Write-in:                 |                |                |

&nbsp;

| **Issues** (if any)                                                           |                    Yes                    |                    No                    |
| :---------------------------------------------------------------------------------- | :---------------------------------------: | :---------------------------------------: |
| Issue 1&nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; | &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; | &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; |
| Issue 2                                                                             |                                          |                                          |
| Issue 3                                                                             |                                          |                                          |
| **Totals**                                                                    |                                          |                                          |

---

\newpage

# Annual report

Most work invested by valued Board and committee volunteers is never known about outside of the Board and committees. Distributing an annual report can

* provide important visibility into volunteers’ contributions.
* enhance the important Board/homeowner relationship, allowing members to know how they have benefited by those contributions.
* help us to meet state reporting requirements.

{ifThen(state === "California", "Note, California Corporate Code § 8321 specifically requires that an incorporated association, with more than $10, 000 in gross revenues or receipts during the fiscal year, prepare an Annual Report not later than 120 days after the close of the corporation’s fiscal year. It requires that the report include\n\n- a balance sheet as of the end of the fiscal year.\n- an income statement for the fiscal year.\n- a statement of changes in financial position for the fiscal year.\n- any report by independent accountants or, if there is no report, the certificate of an officer that such statements were prepared without audit from the books and records of the corporation.\n- the address of where the names and addresses of the current members are located.")}

---

\newpage

##  Annual Report

\

![](images-md/Example-sticker-200.png){width=80px position=float-right}

Completing our {yearsSince(yr_assn)} year as an Association closes a busy period for us. Our most significant accomplish ments for {new Date().getFullYear()} describe what is mostly involved in restructuring a business — and the product reflects the quality time some of our neighbors have given to make it happen.

### Our new look

No matter how well run, almost any organization can benefit periodically by taking a fresh look at the way it manages itself. This year we reviewed some management tools developed and used by other associations and compared them with our own. Thanks to the talent we’ve been fortunate to have had on previous Boards and committees, we found our practices and procedures compared quite favorably and were far superior to many. Nonetheless, we were determined to undertake a healthy checkup. The result is some new policies and further improvements in the ways we manage our as sociation.

As part of our organizational refurbishment, we’ve crafted a new Directors’ Handbook. It includes an orientation for new Board members, descriptions of directors’ duties, charters for our current commit tees and those we may appoint in the future, management tools, forms and letters, control documents such as our periodic events calendar and activities tracking report, and reference sections for our policies, rules, architectural standards, Bylaws and {docs_abbrev}.

You may have seen some changes as a result of our efforts. A few of them are described below.

We are especially appreciative to Marge Bates who volunteered as chief editor of our Directors’ Handbook. We are also grateful to Gary Kiel for lending his digital expertise to our project and for the time he spent interviewing our committee chairs and revising committee charters.

We have already received healthy returns for our time investment in this project!

### Board Advisory Committee Chartered

Each year, a homeowners association loses Board members as their terms expire or as they retire. Losing a valued director after a two year term, perhaps just when making his or her most valuable contributions, is difficult. Last May, we chartered a Board Advisory Committee to which we can appoint outstanding former Board members whose experience we would regret losing to retirement. It provides standing for their continued participation in meetings and on projects, but without the burden of an active directorship. Since our appointments of Jeff Dean, JoAnne Minor and Bill Gossett, this committee proven invaluable.

### Volunteers Recognition

We very much depend upon volunteers in our organization. At our {new Date().getFullYear()} Annual Meeting we inaugurated our annual awards program to recognize volunteers who have made notable contributions of time and talent.

### Adopted Guidelines for Rules Creation

In May, we drafted and approved a set of guidelines for Rules Creation and Modification. These guidelines ensure for openness and member participa tion in creating or modifying our rules. Following those guidelines, we drafted, published, held hearings for, and passed a set of rules we feel are fair and should address many of the problems common for a community like ours.

### Amendments to

In January we passed much-needed amendments to our Bylaws and {docs_abbrev}. As a result, we have *plugged some loopholes, * eliminated a couple of unfair provisions and brought it more up to date with {state} state law as well as contemporary life styles:

1. An application for approval by the {arc_name} now needn’t be mailed to the official address of the Association — one may simply give it directly to the {arc_abbrev} chair person or Board President.
2. The provision allowing the chair the power to approve an architectural application has been eliminated. Now, applications will always be acted upon by the {arc_name}, better ensuring balanced and fair consideration of each application.
3. It is no longer a violation of the {docs_abbrev} for a writer, artist, computer programmer, consultant, or other person whose work is completely unobtrusive — to work at home.
4. We may now appoint non-directors to committees.
5. The loophole allowing residents to park their vehicles in guest parking places has been closed, enabling us to greatly improve our parking situation.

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

---

## Treasurer's Report

### Closing Out

Included in the back of this report you will find an income statement and a balance sheet as of the end of the fiscal year and a statement of changes in financial position for the fiscal year.

During {new Date().getFullYear()}, our Board worked hard to maintain the sound financial position of the Association. As a {numberToWords(yearsSince(yr_built))} year-old development, our cash outlays have been primarily to pay for maintenance, common area utilities and administrative expenses of the Association. However, it is crucial to our long term property values that we also continue to accumulate adequate reserves. Over the last {numberToWords(yearsSince(yr_built))} years we have steadily added to our reserves so we will have funds available when needed to replace or make substantial repairs to our common areas. As we close new {new Date().getFullYear()}, we carry forward substantial assets, key components of which break down as illustrated in figure “Our Assets.”

In developing the budget for {new Date().getFullYear() + 1}, a copy of which members received in {month_budget_due}, our Board focused upon two principal goals:

1. Ensure that expenses of the current period are well-considered, giving our Association the best value for the dollar; and
2. Ensure creation of adequate reserves to fund future replacements and repairs of our common areas.

The new budget requires a monthly assessment increase of $24 which is needed primarily as a reserves adjustment to ensure that reserves will be adequate to preserve the value of our common areas.

### Expenses

The budget was prepared using actual cost information from the Association’s financial statements through {month_fiscal_end}, {new Date().getFullYear()}. Expenses for {new Date().getFullYear() + 1} are expected to increase by about 4% for each homeowner. The most significant increases are {amount_taxes_inc} to cover state and federal taxes on interest earned on cash balances held in our reserve accounts, $3, 500 for professional fees and an estimated {amount_insur_inc} increase in insurance costs. These increases, fortunately, are partially offset by a {amount_util_red} reduction in utility costs re-estimated for {new Date().getFullYear() + 1} based on actual {new Date().getFullYear()} costs which we have been able to hold down to a level significantly below that originally budgeted.

### Reserves

Healthy reserve balances play a crucial role in maintaining the property values of a {assn_type}. In addition to maintaining the appearance of our individual {dwelling_type}s, property appraisers and lenders demand careful planning for long term maintenance of common areas and accumulation of adequate funds in reserves to carry out these plans. The Board’s responsibility in managing your funds is to have funds available when needed — without accumulating excessive amounts of members’ money in reserves.

We use a two-step process in determining the budget allocation for a particular reserve fund item, such as asphalt or lighting. First, the total amount needed for an item is calculated using the average of actual quotation information presented by companies that repair, replace or service the particular reserve fund item. Next, the incremental annual budget is determined by dividing the unfunded balance of the reserve needed by the number of years remaining prior to the planned repair, replacement or service.

At our Annual Meeting in {month_annual_meeting}, homeowners were presented an overview of the problems we have had with some of our physical as sets and our plans to deal with them. As a part of this plan, our {new Date().getFullYear() + 1} budget supplements our existing reserve for asphalt slurry seal on a five year cycle with a new reserve for a complete asphalt resurfacing. {new Date().getFullYear() + 1} funding for the new reserve will be {amount_asphalt} equating to about $6.25 monthly for each homeowner.

The Board welcomes any and all comments and sug gestions that will help us manage your money more effectively. Please join us at board meetings and make your thoughts known.

William Bonner
Treasurer

[Here, include income statement and balance sheet as of the end of the fiscal year, and a statement of changes in financial position for the fiscal year.{ifThen(state === "California", " If we received $10, 000 or more in gross revenues or receipts during the fiscal year, we must accompany our statements with any report by an independent accountant or, if there is no such report, the certificate of an authorized officer that such statements were prepared without audit from the books and records of the association.", "")} ]

---

### Statement of Records Location

Corporate books and records, including names and addresses of our current members, are located at {ifThen(!hasText(mg_type, "self"), mg_co + ", " + mg_address1 + ifThen(valueExists(mg_address2), ", " + mg_address2, "") + ", " + mg_city + ", " + mg_state + " " + mg_zip, address1 + ifThen(valueExists(address2), ", " + address2, "") + ", " + city + ", " + state + " " + zip)}. They may be examined by members by appointment during normal business hours.

---

\newpage

# Rules creation and enforcement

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

Before enforcement can take place, *rules must be published!* If enforcement is challenged, a judge will require proof that a rule has been well publicized—and the more thoroughly, the better. This is one reason why the description of our Secretary’s duties includes archiving every copy of every newsletter and notice mailed to owners. It is also why our procedure requires so many notices to be delivered before a disciplinary hearing can be scheduled. Enforcement takes longer this way, but the foundation for enforcement is strengthened considerably.

### Enforcement must be uniform

We are required to be uniform in administering enforcement. This usually means we cannot treat one member differently from another — even a director. Consistency is a test that may be applied should enforcement be challenged and inconsistency may compromise the association’s case. We must not allow ourselves to be in a position wherein a judge rules a certain rule is not enforceable because the administrative authority was *arbitrary or capricious* in its enforcement.

### Enforcement must be careful and deliberate

Just as occasionally we may need to remind ourselves that enforcement is our obligation, we also must be careful in not allowing emotions to influence enforcement. Sometimes aggressive enforcement is necessary, as for an imminent threat to property or safety. However, pursuing a patient, deliberate schedule involving repeated warnings before action, has these advantages:

Most violators will come into compliance once given notice. None of us wants to feel as though we’re living in a neighborhood where our association is waiting to pounce upon us for the slightest infraction. Most of us are responsible people who may step over a line occasionally, whether by accident or, perhaps, testing limits a little. Gentle reminders that provide the benefit of the doubt usually resolve the problem without disturbing the important Board/Homeowner relationship. And gentle reminders that are ignored will be followed by more direct language.

An established enforcement schedule is, administratively, more realistic. It is easier {ifThen(!hasText(mg_type, "self"), "both for the " + mg_reference + " and for us as Board Members, ", "to follow, ")} making it more likely to be followed consistently and uniformly.

If you’ve been the director chosen to defend the Association in a courtroom pursuant to a contested enforcement action, you know how much time, expense, and emotional strain can be caused by neglecting even the smallest enforcement detail—such as the inability to produce sufficient evidence of a rule’s notice or publication, failure by the Association to properly deliver a notice, or inability to provide evidence of consistent enforcement. Many judges have a bias in favor of the *little guy* and against a bureaucracy like a *homeowners association* whose directors are frequently ignorant of defensible rules creation or enforcement. The thoroughness of our enforcement procedure may seem unnecessary at first, and some members may think the Board too lenient in not towing a vehicle or assessing a fine, but you will be thankful that we observed the procedure should you find yourself at the defendant’s table being sued for unfair enforcement. (You will find examples of enforcement notices intended to bolster enforcement standing below under *Enforcement tools.*)

### Our enforcement procedure

The {assn_name} Bylaws and {docs_abbrev} describe requirements for due process and rules enforcement. Due process may also be regulated by state law. We have designed a procedure to implement those requirements with practical, *how-to-do-it* steps. That enforcement procedure is described below in our flowchart entitled *Guidelines for Rules Enforcement.*

Having a flowchart provides a concise, graphically illustrated, easily copied and distributed, convenient reference to our procedure. A procedure easily referenced is more likely to be followed, consistent with the requirement that our enforcement be uniform.

Further discussion about our procedure follows the flowchart in descriptions of our *Enforcement tools, * documents referred to in the chart (see below).

## Guidelines for Rules Enforcement —

### Enforcement tools

Our enforcement flowchart refers to the following tools we use to enforce our rules:

**Courtesy reminder** and **Vehicle violation** forms — to notify those who violate vehicle rules. (These forms are located with the charter for the *Parking and Vehicles Committee* in the *Committees’ Handbook*.)

**Request to correct condition**  — to notify those who violate other rules.

**Final notice to correct condition**  — final warning to comply with a rule.

**Final notice to submit application**  — final warning to submit an Architectural Application for an improvement constructed without committee approval.

**Notice of hearing**  — to notify violators who have not complied or responded to earlier notices to attend a disciplinary hearing.

\newpage

### Courtesy Reminder and Vehicle Violation forms

Parking and vehicle violations are among the most common types of rules violations that we experience. Because they are so common and because of the need to notify violators quickly, we have these two notices for posting on windshields of offending vehicles.

Copies of the Courtesy Reminder and Vehicle Violation notices are located in the charter for the *Parking and Vehicles Committee* in the *Committees Handbook*. Take these forms to any printer and have them printed as two-part “NCR” forms. Recording a violation on such a form will produce a copy for our records, necessary should an offense be repeated and warrant further action.

The two notices are our *Courtesy Reminder* and *Vehicle Violation* forms:

**Courtesy Reminder** — for use by residents as well as directors and management, this form has at least three important benefits:

1. It provides a courteous way to inform a visitor or a first-time or infrequent offender about what our rules are. This usually resolves the problem.
2. Residents may become extremely frustrated by certain vehicle-rule violations, such as vehicles parked where they should not be. Providing residents with Courtesy Reminder forms both relieves frustration—by allowing residents to take constructive action with the support of the association—and educates offenders about our rules. Because these are simply notices about what our rules are, rather than real *tickets* carrying actual fines, any member may post them.
3. Because the two-part NCR forms produce copies for our records, those copies help document the offenses and strengthen our position should enforcement become necessary.

**Vehicle Violation** — for use only by Board members and management, or others specifically authorized by the Board, such as a Parking and Vehicles Committee. (See charter for that committee.) We use this form under these circumstances: 1. Typically, we will use it for all vehicle violations occurring after we have collected three Courtesy Reminders documenting vehicle violations by the same offender. Should the offense happen a fourth time (or more), a member of the Parking and Vehicles Committee, a Board member {ifThen(!hasText(mg_type, "self"), "or the {mg_reference} ")} or other party specifically authorized by the Board may be contacted either to place a Vehicle Violation notice upon a windshield or to send it to the responsible property owner, if known. 1. This form may be used without previous Courtesy Reminder notices for blatant violations of well-known city vehicle ordinances or state vehicle code or association rules where there is risk to property or safety, for example, parking in a fire lane.

After a Vehicle Violation notice has been issued, another form entitled *Notice of hearing* should also be sent to the property owner, pursuant to our Bylaws and Rules Enforcement Policy requirements for such notice, notifying the owner of a hearing for consideration of levying a fine. (That form and the disciplinary hearing are discussed later in this section.) The form also provides the option that the violator may elect not to contest the violation and not to attend the hearing by paying a fine as listed under *Fine Schedules * in the Policies section of the Directors’ Binder. This has the benefit of allowing uncontested violations to be resolved easily and without a hearing while informing the alleged violator of the right to a hearing.

A common misconception is that vehicles in violation of *any* vehicle rule may be towed. For example, as a director, a resident may ask you to have a vehicle towed simply because it has been parked in the wrong place. Towing may not be used as a *penalty* for a vehicle violation. It may only be used to *remedy* a hazardous or obstructive or prolonged nuisance condition and then only in accordance with state law and local ordinances where no other recourse is practical or available. {ifThen(state === "California", "For example, a vehicle may be towed if parked in a fire lane, parked in a handicapped space without a proper permit, is blocking an access or parked within fifteen feet of a fire hydrant, in accordance with California Vehicle Code 22658.", "")}

The reason for the towing notice on the Courtesy Reminder and Vehicle Violation forms is to help protect us should we have to have the vehicle towed for good reason — not necessarily to indicate that a vehicle will be towed for any violation.

If a vehicle is parked in a fire lane, and the car owner is either not known or cannot easily be located, towing may be justified inasmuch as the vehicle may represent a threat to property or safety. If a vehicle is parked in an inappropriate space, but not where it is a threat to property or safety, or should some other vehicle violation occur, then implementation of our rules enforcement process involving notices and fines is more appropriate.

Our Courtesy Reminder and Vehicle Violation forms are located with the charter for the Parking and Vehicles Committee in the Committees Handbook.

\newpage

### Request to Correct Condition

We use this form to notify homeowners about apparent violations of all other types of rules. It takes an educational approach, presenting the premise of protection and requesting compliance.

As described on the enforcement flowchart, if this form is ignored or if an owner still does not comply after receiving it, we send it a second time. When used as the second notice, we mark it somewhere as “2nd notice” as a reminder that the matter will be followed through. We do not include a “second notice” checkbox on the form because we do not wish to suggest to the recipient, upon receipt of the first notice, that prompt compliance is unnecessary because another notice will follow.

\newpage

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=4}\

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

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=4}\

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

![](images-md/Example-sticker-200.png){width=80px position=float-right adjust_frame_ht=4}\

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

![](images-md/Example-sticker-200.png){width=80px pdf.width=80px position=float-right adjust_frame_ht=4}\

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

Once we have determined that a property owner has not complied or responded satisfactorily to notices described in the enforcement procedure, we send the *Notice of hearing*. The hearing may be scheduled either separately or, for the convenience of the Board, at the same time as a regular Board meeting. In either case, scheduling must be consistent with due process as described in our Bylaws and applicable {state} state law.

Remember, we *must* be able to demonstrate that we provided due process as part of our disciplinary procedure. This means that

* the notification procedure previously described must be observed.
* the subject must be informed of all basic complaints for which action is being considered, that is, he or she must not be surprised at the hearing by complaints previously undisclosed and for which a defense could not be adequately prepared.
* the subject must be given the opportunity to examine evidence.
* witnesses must be present at the hearing so that the individual may cross-examine them. Names of complaining witnesses may not be withheld without risk that the hearing may be subject to later challenge.

Every effort should be made to hear all relevant facts at the hearing in order to avoid a continuance that could prolong the process. Therefore, before the hearing care should be taken to prepare arguments on behalf of the association and to compile all documents that are material to the violation. *All* documents, evidence and witnesses should be ready and available at the hearing.

Normally, the President will prepare the arguments and materials{ifThen(!hasText(mg_type, "self"), ", with the assistance of the {mg_reference}")}. Normally, the President will present the association’s case at the hearing though {ifThen(!hasText(mg_type, "self"), "the {mg_ref} or ")} any other person may be designated to do this.

If, after having been given notice of a hearing, an owner asks that another hearing date be selected because of a conflict or hardship, we should attempt to accommodate a credible request within reason.

An owner given notice may decide not to appear at a hearing. However, absence of the owner is not a valid reason to cancel the hearing. We should continue with the hearing, consider any facts known to us that support that owner’s interests and make our best objective assessment as to whether a violation occurred and what, if any, fine or other disciplinary action is appropriate. Unless there are clear extenuating circumstances, failing to assess a penalty may compromise future enforcement. If a rule has been violated, disciplinary action should be taken consistent with our policies on fines. (See the Policies section of this Directors’ binder.)

Should penalties be assessed, our {ifThen(!hasText(mg_type, "self"), " {mg_reference} or ")} Secretary should write a letter informing the owner, pursuant to our Bylaws requirements for such notice. The assessment should be levied, payments tracked and interest charges added as provided by our Bylaws.

\newpage

# Our

Some associations manage themselves without engaging the services of a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}. Self-management can be very successful for associations whose members understand the importance of participation and support and are willing to commit the required time and resources. However, over time many associations develop apathy among their members and have difficulty maintaining the level of commitment necessary for good management. Therefore, at some point most associations face the decision of whether to engage the services of a professional association management company or {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}. Here are some considerations:

Hiring a management company can provide these benefits:

* Continuity. A {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} carries an intimate knowledge of the association, its members, governing documents and physical assets year after year and from one Board to the next. This continuity is important in a homeowners association where there is frequent director turnover.
* Helping to keep us legal and current. Although the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} isn't an attorney, a good {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} should alert us to important news circulating within the field of HOA management such as court decisions and new statutes affecting homeowners associations. The {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} also can alert us to other news and resources that can be of value to us.
* Shared resources. Having a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} automatically provides copying, publishing, mailing, accounting, clerical and other necessary services. We share the overhead for these services with other associations.
* Experience. A good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} will have much more experience with homeowner association issues than most of our directors will ever have — experience in working with boards of other associations and dealing with a spectrum of problems and issues similar to those we will face. That’s invaluable.
* Knowledge of services vendors. When getting bids for us, a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} may already know the best companies to contact and also (very importantly) whom *not* to contact.
* Administrative insulation for rules enforcement. A {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} will do much of the routine *dirty work* of rules enforcement, insulating Board members from the wrath of unenlightened violators. A good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} also will have a talent for resolving many problems tactfully and diplomatically, without need for formal enforcement proceedings.
* Off-loading the day-to-day administration such as mailing statements, tracking receivables, paying bills, generating financial statements, preparing budget drafts, handling complaints, and other important services. This is particularly important with associations where apathy is a problem. If members don’t volunteer, how can they expect those who *have * volunteered to assume the added burden of day-to-day management in addition to the burden of running a Board and committees with few volunteers? *Wherever there is an association with members reluctant to volunteer, there can be no valid complaint by an apathetic member about assessment of dues to pay for the services of a *{ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} *.*

## What to expect of

A common mistake is for Board members to imagine that signing a contract and paying a monthly management fee means we can sit back and expect *flawless* management of our Association, with the burden of all management functions lifted from our backs. That won’t happen.

First, a management contract is not a blank check for a {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}'s time. We are not paying for *perfection* or for every task we might wish to assign to our {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}. What we are really paying for is *performance to industry standards* for the duties described in our management contract. Failing to understand this may result in unrealistic expectations of the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}.

While, admittedly, somewhat subjective, *industry standards* means completion of tasks in a workman-like, competent manner as a reasonable worker or professional in the trade would accomplish them.

This does not mean we should not have high standards or be very particular about how our business is managed. We should. But high standards require two additional things: flexibility and homeowner involvement.

**Flexibility** — Subjective standards of performance cannot be in every management contract. Therefore, we should have some flexibility and expect flexibility in return from our {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}. We should be willing to pay for extras not specified in the contract and for additional time to perform certain tasks to unusually high standards. In return, a good {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} should be willing to go the extra mile for us when we need it. The relationship must serve the interests of both parties.

**Homeowner involvement** — by volunteers who are willing to spend the evenings and weekends necessary to write that newsletter or compose that nice enforcement letter or walk through the neighborhood and make those detailed descriptions of problem areas, or attend that City hearing, or edit that handbook, or spearhead a project, or commit to chair a committee, or do whatever else it takes to effect a quality result. * No one, including *{ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "an Association Manager")} *, can represent certain interests of our homeowners better than our homeowners. There is no substitute for homeowner involvement.*

## Normal supervision

The President is the principal liaison with the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}, responsible for direct supervision. The Treasurer will also work directly with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} on financial issues, however, he or she is not a *co-supervisor* and should direct non-routine or special problems to the attention of the President. Other contact with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} for Association business may be authorized by the President or Board and arranged with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} for a specific purpose, but such contact should be minimal.

Effective management requires that the President have regular meetings and/or e-mail or telephone contact with the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} to review the status and follow-up of activities. There should be at least one or two such contacts between regular Board meetings — or more if required.

Imagine having a new boss—someone far less experienced than you, yet determined to direct or supervise your every action. How would you feel? This is what some {ifThen(!hasText(mg_type, "self"), mg_reference + "s", "Association Managers")} have to deal with: board members who, in most cases, have been directors for only a few years and are making the same mistakes all of us make in a new field. The message is that we must be careful not to *micro-manage* the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}. Give {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "the manager")} some credit for knowing the job and enough leeway to do it. If {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "the manager")} is so incompetent as to require constant micro-management, then we should get a new {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}.

{ifThen(!hasText(mg_type, "self"), "our", "the")} {ifThen(!hasText(mg_type, "self"), mg_ref + "'s", "manager's")} supervises {ifThen(!hasText(mg_type, "self"), "our ", "the ")} services contractors. Care must be taken not to undermine the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}'s authority with them. Should a Board member present his or her business card when meeting and welcoming a contractor as part of establishing the initial relationship, there must be no doubt that the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} is the person with whom the contractor is to interface and take direction.

The primary tool used by the President for supervising {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "the Association Manager")} is the Activity Tracking Report (ATR). (See discussion under [*Activity Tracking Report*](#activities_tracking_rep) earlier in this section.) This is a list of tasks and activities assigned to the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} and to others. The ATR is also distributed to Board members at or before every regular Board meeting and should be reviewed by the Board at *every* regular meeting. *The certainty of public review has a way of getting things done.*

## Managing problem performance

Realistically, performance of any contractor, including a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}, may vary. Consider that competitive {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}s must manage a fair number of associations in order to generate a fair income. Also, good {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}s are very much in demand. Consequently, they can be stretched rather thin. At the busiest times a {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} may find him- or herself overworked and unable to adequately perform all tasks for all associations he or she is managing. The Board and President should understand this and have some flexibility for performance variation on low-priority matters, the contingencies of which are minimal. This assumes, of course, that important matters are being handled well.

Repeated lapses on important matters, and even failure to handle lower-priority matters over time, can be very frustrating for a Board. The longer a performance problem continues without discussing it with the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}, the more frustrated the Board likely will become. As with any problem, *the President should waste no time in meeting with the *{ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} * to discuss problem performance.*

Because homeowner association boards often have members inexperienced in personnel management, sometimes a President without such experience is reluctant to engage the {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} about performance. He or she may have anxiety in anticipation of an unpleasant confrontation and rationalize why a meeting probably wouldn’t work. However, this avoidance can be very damaging to the Association. *The President has a duty to supervise.*

Good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}s are hard to find! We cannot simply look in the yellow pages or go down the street to the next management office and expect to find someone who won’t disappoint us after a few months. And firing {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "the manager")} destroys the continuity asset described above from which it may take years to recover.

A good {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} knows the score and will respond positively to feedback on performance. The President may also learn something that will help him or her and the Board to understand the reason for the lapses and if there was a misunderstanding it will likely be cleared up. Such a meeting almost always results in relief from frustration and a new understanding. Frequent communication is *vital * to maintaining a healthy relationship with {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "the Association Manager")}.

Withholding payment from a {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} for failure to perform to certain standards is *never* acceptable, unless explicitly provided-for in a management contract. Withholding payment may be deemed a significant breach of contract, releasing the contractor from further obligation to perform. and/or compromising our position should a legal contest develop. Specific lapses or failures by a {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} who otherwise has substantially performed other duties does not release us from our primary obligation to pay. Also, it would be a substantial breach of faith from which recovery may be difficult without a Board turnover.

For chronic problems, the President should reassess the diligence with which he or she has supervised the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} as described above, and then increase the frequency of performance reviews and make clear to the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} the importance with which the Board regards performance improvement. Finally, the President may place the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} on probation for a period, putting the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} on notice that his relationship with our association is on the line. If this fails to improve the situation, then our Board either should request that the current management company assign a new {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} to us or we should engage in a careful, systematic search and screening for a new management company.

If the latter is necessary, a Board should try to conduct its search for a new management company before dismissing the existing company and {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}. Otherwise, Board members should be prepared to self-manage between {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}s. Unless a management disaster has taken place, a Board may even consider including the existing {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} in a search to gauge the quality of candidates. It may be that the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} survives the screening as the best candidate. (There are a lot of *idiots* out there.)

If a management change is warranted, our Board should try to make the transition with the cooperation of the existing {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}. A smooth transition with the goodwill of the departing {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} intact is in the interest of those we represent and may even be worth some extra expenditure. The alternative could mean expensive audits, situation cleanup and fixes, and a lot of wasted emotional energy — or worse.

This discussion about {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} termination and transition shouldn’t be taken to mean that we should expect it will happen. We should be optimistic and positive in {ifThen(!hasText(mg_type, "self"), "our", "a")} relationship with {ifThen(!hasText(mg_type, "self"), "our " + mg_reference, "an Association Manager")}. But should a transition be necessary, it can be nightmarish if the above isn’t taken into account.

## The search for a good

Should you be on a Board that decides to look for a new {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}, if possible obtain the names of at least 10 association management companies in our area. Contact them and tell them about our Association. Request information from them, including client references. Screen them down to a list of four or five likely candidates. Then, using a form like the one entitled *Prospective Association Management Rating Survey*, at the end of this section, call Board members of the homeowners associations listed as references and ask questions like those on the form. The form provides a means of rating and comparing various aspects of a {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}'s performance. Tally the scores on the forms, discuss the results, and screen the candidates down to the final three.

When arranging for an interview with the three management candidate finalists, ask that the person who would be our {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} attend the interview. Often a management company will send the company heavyweights out for the interview and to close the deal, but then assign a less-experienced {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} to the account. It is okay to have a principle come but ensure that the manager who would be assigned to our association is there too.

When arranging the presentations by the management companies, don’t ask all to come at the same time; space interviews appropriately, for example, every 30-45 minutes, so they aren’t all present at the same time.

During the interview, ask whatever questions of the prospective {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} that you must to ensure your confidence in him or her as our next {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}.

Be aware that management companies may find the larger associations to be the more desirable accounts. There is a certain amount of overhead for each association and, of course, the monthly income from the larger association is greater. {ifThen(num_homes >= 200, "As an association with {num_homes} {dwelling_type}s, this can work to our advantage. ")} Smaller associations {ifThen(num_homes <= 50), "like ours may find that we ", "may find that they "} have to pay more per household for a good {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")}. But, again, this still may be a prudent investment if it better ensures quality management and helps in fulfilling {ifThen(num_homes <= 50, "our Board’s mission to preserve, protect and enhance our investment.", "the Board’s mission to preserve, protect and enhance the investment.")}

Remember, *this is not an exercise to discover which candidate has the lowest fees*. Selecting management talent who may considerably affect the value of the most important investments many of our members will ever make is not an occasion to fall into a trap of false economy. A single action by an inexperienced or incompetent {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} or a failure to act, can cost us *far* more than the apparent savings in management fees. As fiduciaries we must use our best judgment to find the management talent that provides the best *value* — even if that means spending more for the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}

## Be good to

Any long-term relationship must be managed, be it a contract, employment or a marriage. We should never take the relationship we have with our manager for granted.

The President should meet regularly with {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "the manager")} as described above; keep communication lines wide open.

Treat {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "a manager")} as a partner service provider, not a servant.

Frequently ask the advice of our {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}. How else can we benefit from his or her experience?

Don't berate our {ifThen(!hasText(mg_type, "self"), mg_reference, "Association Manager")} in public. (Imagine how you would feel if your employer upbraided you in front of those you worked for and with.) The President should discuss any performance problems with our manager privately.

As the *point* person, {ifThen(!hasText(mg_type, "self"), "our " + mg_ref, "the manager")} occasionally may be assailed at a meeting by an irate homeowner. If that happens unfairly, support him or her; don’t leave him or her *hanging*.

Be especially good to our {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")} on his or her birthday; give him or her a balloon and a silly hat.

## Prospective association management company rating form

Below is a form that has been used successfully by other homeowners associations in the screening process for a new Association Manager. After obtaining the names of client HOAs from our candidate management companies, contact directors from those associations and use this form to rate the {ifThen(!hasText(mg_type, "self"), mg_ref, "manager")}s.

---

### Prospective Association Management Rating Survey

**{formal_name}**

Date: ![](images-md/line_1px.png){width=150px height=1px style="vertical-align:baseline" .inline-icon}

Management company: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

Association: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

Contact name: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

Survey taken by: ![](images-md/line_1px.png){width=400px height=1px style="vertical-align:baseline" .inline-icon}

| **Please rate the following from 1 to 5**                                               | **Failed** | **Poor** | **Average** | **Above Average** | **Excellent** |
| :-------------------------------------------------------------------------------------------- | :--------------: | :------------: | :---------------: | :---------------------: | :-----------------: |
| **GENERAL:**                                                                            |                  |                |                  |                        |                    |
| Relationship with Board of Directors and members                                              |        1        |       2       |         3         |            4            |          5          |
| Complaint handling, maintenance                                                               |        1        |       2       |         3         |            4            |          5          |
| Administration of contractors and employees                                                   |        1        |       2       |         3         |            4            |          5          |
| Obtaining bidding for maintenance, painting, common area repairs, landscape maintenance, etc. |        1        |       2       |         3         |            4            |          5          |
| Response to emergencies                                                                       |        1        |       2       |         3         |            4            |          5          |
| Response and handling of problems with renters, {docs_abbrev} and {arc_abbrev} violations     |        1        |       2       |         3         |            4            |          5          |
| **FISCAL AND ACCOUNTING SERVICES:**                                                     |                  |                |                  |                        |                    |
| Assistance with budget preparation                                                            |        1        |       2       |         3         |            4            |          5          |
| Monthly financials — accuracy, completeness, timeliness                                      |        1        |       2       |         3         |            4            |          5          |
| Handling of delinquencies, liens and collections                                              |        1        |       2       |         3         |            4            |          5          |
| Assistance and advice for investing reserve funds, etc.                                       |        1        |       2       |         3         |            4            |          5          |
| Follow-up regarding claims for losses, subcontractor billings, damage claims, etc.            |        1        |       2       |         3         |            4            |          5          |
| Billing for services in excess of estimate provided                                           |        1        |       2       |         3         |            4            |          5          |
| **BOARD OF DIRECTORS:**                                                                 |                  |                |                  |                        |                    |
| Attendance at meetings, annual meetings and special meetings                                  |        1        |       2       |         3         |            4            |          5          |
| Timeliness of meeting agendas, minutes, manager’s reports, special reports, etc.             |        1        |       2       |         3         |            4            |          5          |
| Quality of records management related to correspondence, file maintenance, ownership, etc.    |        1        |       2       |         3         |            4            |          5          |
| Quality of advice and knowledge regarding city and state laws affecting Board actions         |        1        |       2       |         3         |            4            |          5          |
| Overall opinion of management company                                                         |        1        |       2       |         3         |            4            |          5          |
|                                                                                               |                  |                |                  |                        |                    |
| TOTALS:                                                                                       |                  |                |                  |                        |                    |
|                                                                                               |                  |                |                  | **GRAND TOTAL:** |                    |

---

### Specific Questions

In your opinion, is your dues schedule adequate to cover your...

Operating and maintenance costs? &nbsp;

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; Reserves for replacement? &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes ![](images-md/checkbox-24.png){width=12px .inline-icon} No

In your opinion, are the grounds and common area maintained in such condition as to enhance the value of your home?  &nbsp; &nbsp;

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No

Would you favor renewal of their contract at the expiration of its current term?  &nbsp; &nbsp;

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No

In your opinion, what are the strongest points of the Management Company?

In your opinion, what are the weakest points of the Management Company?

Scope of services provided:

Full service &nbsp; &nbsp;

![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Take meeting minutes &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Full accounting services &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Landscape maintenance &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp; Common area maintenance &nbsp; &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} Yes &nbsp; ![](images-md/checkbox-24.png){width=12px .inline-icon} No &nbsp; &nbsp; &nbsp;

“Thank you very much for taking the time to help us with our survey. If we can ever help you in a similar way, please don’t hesitate to contact me.”

Interviewer’s overall impression of responder:

### Other notes:


This is the end of our Director’s Handbook. Remember, this is intended to be updated and refined as we learn new lessons. Annotate this or write your ideas as they occur to you and give to the President or designated editor so our master file can be updated and republished periodically.

![](images-md/divider-decoration.svg){width=100px fill=accent-dark}
