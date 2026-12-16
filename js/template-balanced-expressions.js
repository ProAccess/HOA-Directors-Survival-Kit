(function (root) {
    function find(content) {
        const expressions = [];
        let pos = 0;

        const optionToken = '(?:[a-zA-Z_][\\w.-]*\\s*=\\s*[^\\s]+|\\.[a-zA-Z_][\\w-]*|#[a-zA-Z_][\\w-]*|close_frame|pdf_anchor_strict)';
        const markdownOptionsPattern = new RegExp(`^${optionToken}(\\s+${optionToken})*$`);

        while (pos < content.length) {
            // Find the start of an expression - look for simple { pattern, not ${
            const startPos = content.indexOf('{', pos);
            if (startPos === -1) break;

            // Find the matching closing brace
            let braceCount = 0;
            let endPos = startPos + 1; // Start after {
            let inString = false;
            let stringChar = null;

            while (endPos < content.length) {
                const char = content[endPos];
                const prevChar = endPos > 0 ? content[endPos - 1] : '';

                // Handle string literals (ignore braces inside strings)
                if ((char === '"' || char === "'") && prevChar !== '\\') {
                    if (!inString) {
                        inString = true;
                        stringChar = char;
                    } else if (char === stringChar) {
                        inString = false;
                        stringChar = null;
                    }
                }

                // Only count braces when not inside strings
                if (!inString) {
                    if (char === '{') {
                        braceCount++;
                    } else if (char === '}') {
                        if (braceCount === 0) {
                            // Found the matching closing brace
                            break;
                        }
                        braceCount--;
                    }
                }

                endPos++;
            }

            if (endPos < content.length) {
                // Successfully found a complete expression
                const fullMatch = content.substring(startPos, endPos + 1);
                const innerExpression = content.substring(startPos + 1, endPos); // Skip only one { character
                const innerTrim = innerExpression.trim();

                // Skip markdown/pandoc attribute blocks so they remain literal text.
                const prevChar = startPos > 0 ? content[startPos - 1] : '';
                const looksLikeMarkdownOptions = /[=.#]/.test(innerTrim) && markdownOptionsPattern.test(innerTrim);
                const startsLikePandocAttribute = innerTrim.startsWith('#') || innerTrim.startsWith('.');

                if (startsLikePandocAttribute || looksLikeMarkdownOptions ||
                    ((prevChar === ')' || prevChar === ']') && looksLikeMarkdownOptions)) {
                    pos = endPos + 1;
                    continue;
                }

                expressions.push({
                    fullMatch: fullMatch,
                    innerExpression: innerExpression,
                    startIndex: startPos,
                    endIndex: endPos + 1
                });

                pos = endPos + 1;
            } else {
                // Incomplete expression (missing closing brace)
                const fullMatch = content.substring(startPos);
                const innerExpression = content.substring(startPos + 1); // Skip only one { character

                expressions.push({
                    fullMatch: fullMatch,
                    innerExpression: innerExpression,
                    startIndex: startPos,
                    endIndex: content.length,
                    isIncomplete: true
                });

                break; // No more complete expressions possible
            }
        }

        return expressions;
    }

    root.HOATemplateBalancedExpressions = Object.freeze({find});
})(window);
