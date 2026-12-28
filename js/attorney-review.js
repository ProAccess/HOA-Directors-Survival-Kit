/** The page that marks a new document as a draft until the association's attorney approves it. Shared by Create Documents and Publish. */
(function (global) {
    'use strict';

    const HEADING = 'DRAFT: ATTORNEY REVIEW REQUIRED';
    const NOTICE = [
        '\\newpage',
        '',
        `## ${HEADING}`,
        '',
        '**DO NOT REMOVE THIS PAGE UNTIL THE ASSOCIATION’S ATTORNEY HAS REVIEWED THIS DOCUMENT AND APPROVED ITS FINAL LANGUAGE.**',
        '',
        'This draft was prepared with the help of an AI system and is not legal advice.',
        '',
        'Give your attorney this draft and the separate *Report For Attorney*, which lists possible conflicts between your governing documents and state law. To get the report, open **Publish Documents** and select **Report For Attorney** beside this document.',
        '',
        'These are two separate reviews. Approving the language of this document does not resolve a conflict in the governing documents themselves.',
        '',
        '<hr />',
        ''
    ].join('\n');

    global.HOAAttorneyReview = {
        isIn(markdown) {
            return String(markdown || '').includes(HEADING);
        },
        /** Puts the notice first, after any front matter, on a page of its own. */
        addTo(markdown) {
            const text = String(markdown || '');
            if (this.isIn(text)) return text;
            const [frontMatter] = /^---[ \t]*\r?\n[\s\S]*?\r?\n---[ \t]*(?:\r?\n|$)/.exec(text) || [''];
            const body = text.slice(frontMatter.length).trimStart();
            return `${frontMatter}${NOTICE}${body.startsWith('\\newpage') ? '' : '\\newpage\n\n'}${body}`;
        }
    };
})(window);
