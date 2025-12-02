/**
 * Word Field Cleanup Utility
 * Post-processes converted Word documents to fix remaining field patterns
 * that weren't properly converted by the initial conversion process
 */

class WordFieldCleanup {
    constructor() {
        this.cleanupCount = 0;
        this.patterns = [];
    }

    /**
     * Clean up complex Word field patterns that remain after initial conversion
     * @param {string} content - Content to clean up
     * @returns {string} Cleaned content
     */
    cleanupContent(content) {
        console.log('Starting Word field cleanup...');
        this.cleanupCount = 0;
        this.patterns = [];

        let cleaned = content;

        // Clean up split IF statements: { IF }{ condition }{ = "value" "true" "false" }
        cleaned = this.cleanupSplitIfStatements(cleaned);

        // Clean up complex AND/COMPARE statements
        cleaned = this.cleanupComplexComparisons(cleaned);

        // Clean up page number and MOD functions
        cleaned = this.cleanupPageFunctions(cleaned);

        // Clean up table of contents conditionals
        cleaned = this.cleanupTableOfContentsConditionals(cleaned);

        // Clean up remaining unconverted field patterns
        cleaned = this.cleanupRemainingFields(cleaned);

        // Final whitespace cleanup
        cleaned = this.finalCleanup(cleaned);

        console.log(`Word field cleanup completed. Fixed ${this.cleanupCount} patterns.`);
        return cleaned;
    }

    /**
     * Clean up split IF statements that were broken across multiple field codes
     */
    cleanupSplitIfStatements(content) {
        let cleaned = content;

        // Pattern: { IF }{ condition }{ = "value" "true_text" "false_text" }
        cleaned = cleaned.replace(/\{\s*IF\s*\}\s*\{\s*([^}]+)\s*\}\s*\{\s*=\s*"([^"]*)"?\s*"([^"]*)"?\s*"([^"]*)"?\s*\}/gi,
            (match, condition, value, trueText, falseText) => {
                this.cleanupCount++;
                this.patterns.push(`Split IF statement: ${condition}`);

                const cleanCondition = condition.trim();
                const comparison = value ? `${cleanCondition} === "${value}"` : cleanCondition;
                const cleanTrue = this.convertNestedFields(trueText);
                const cleanFalse = this.convertNestedFields(falseText);

                return `\${${comparison} ? "${cleanTrue}" : "${cleanFalse}"}`;
            });

        return cleaned;
    }

    /**
     * Clean up complex AND/COMPARE statements
     */
    cleanupComplexComparisons(content) {
        let cleaned = content;

        // Pattern: { IF }{ = AND( }{ COMPARE }{ value1 }{ >= value2 }{ 1 }{ , }{ COMPARE }{ value3 }{ <= value4 }{ 1 }{ ) }{ 1 }{ = 1 "text" "" }
        cleaned = cleaned.replace(/\{\s*IF\s*\}\s*\{\s*=\s*AND\(\s*\}\s*\{\s*COMPARE\s*\}\s*\{\s*([^}]+)\s*\}\s*\{\s*([><=]+)\s*([^}]+)\s*\}\s*\{\s*1\s*\}\s*\{\s*,\s*\}\s*\{\s*COMPARE\s*\}\s*\{\s*([^}]+)\s*\}\s*\{\s*([><=]+)\s*([^}]+)\s*\}\s*\{\s*1\s*\}\s*\{\s*\)\s*\}\s*\{\s*1\s*\}\s*\{\s*=\s*1\s*"([^"]*)"?\s*"([^"]*)"?\s*\}/gi,
            (match, val1, op1, val2, val3, op2, val4, trueText, falseText) => {
                this.cleanupCount++;
                this.patterns.push(`Complex AND/COMPARE statement`);

                let jsOp1 = op1.replace('=', '===').replace('<>', '!==');
                let jsOp2 = op2.replace('=', '===').replace('<>', '!==');

                const condition = `(${val1.trim()} ${jsOp1} ${val2.trim()} && ${val3.trim()} ${jsOp2} ${val4.trim()})`;
                const cleanTrue = this.convertNestedFields(trueText);
                const cleanFalse = this.convertNestedFields(falseText);

                return `\${${condition} ? "${cleanTrue}" : "${cleanFalse}"}`;
            });

        return cleaned;
    }

    /**
     * Clean up page number and MOD functions
     */
    cleanupPageFunctions(content) {
        let cleaned = content;

        // Pattern: { IF }{ =MOD( }{ PAGE \* arabic }{ number }{ , 2) }{ result }{ = condition "text" "text" }
        cleaned = cleaned.replace(/\{\s*IF\s*\}\s*\{\s*=MOD\(\s*\}\s*\{\s*PAGE\s*\\\*\s*arabic\s*\}\s*\{\s*([^}]+)\s*\}\s*\{\s*,\s*2\)\s*\}\s*\{\s*([^}]+)\s*\}\s*\{\s*=\s*[^}]*"([^"]*)"?\s*"([^"]*)"?\s*\}/gi,
            (match, number, result, trueText, falseText) => {
                this.cleanupCount++;
                this.patterns.push(`MOD/PAGE function`);
                return `\${/* Page break logic: MOD(${number}, 2) === ${result} */}`;
            });

        return cleaned;
    }

    /**
     * Clean up table of contents conditionals
     */
    cleanupTableOfContentsConditionals(content) {
        let cleaned = content;

        // Pattern: { IF }{ document }{ Directors' Handbook }{ = "Directors' Handbook" "Table of Contents" "" }
        cleaned = cleaned.replace(/\{\s*IF\s*\}\s*\{\s*document\s*\}\s*\{\s*Directors'\s*Handbook\s*\}\s*\{\s*=\s*"Directors'\s*Handbook"\s*"([^"]*)"?\s*"([^"]*)"?\s*\}/gi,
            (match, trueText, falseText) => {
                this.cleanupCount++;
                this.patterns.push(`Table of contents conditional`);
                return `\${document === "Directors' Handbook" ? "${trueText}" : "${falseText}"}`;
            });

        return cleaned;
    }

    /**
     * Clean up remaining unconverted field patterns
     */
    cleanupRemainingFields(content) {
        let cleaned = content;

        // Clean up any remaining { field } patterns that look like simple fields
        cleaned = cleaned.replace(/\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}/g, (match, fieldName) => {
            // Skip if it's part of a complex pattern we haven't handled
            if (fieldName.includes('IF') || fieldName.includes('COMPARE') || fieldName.includes('MOD')) {
                return match;
            }
            this.cleanupCount++;
            this.patterns.push(`Simple field: ${fieldName}`);
            return `\${${fieldName}}`;
        });

        return cleaned;
    }

    /**
     * Convert nested field references within text
     */
    convertNestedFields(text) {
        if (!text) return '';

        let converted = text;

        // Convert field references within the text
        converted = converted.replace(/\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}/g, (match, fieldName) => {
            return fieldName;
        });

        return converted;
    }

    /**
     * Final cleanup of whitespace and formatting
     */
    finalCleanup(content) {
        let cleaned = content;

        // Fix spacing around template expressions
        cleaned = cleaned.replace(/([.!?])(\$\{[^}]+\})/g, '$1 $2');
        cleaned = cleaned.replace(/(\$\{[^}]+\})(\$\{[^}]+\})/g, '$1 $2');

        // Remove excessive whitespace
        cleaned = cleaned.replace(/\n{4,}/g, '\n\n');
        cleaned = cleaned.replace(/[ \t]{3,}/g, ' ');

        return cleaned;
    }

    /**
     * Generate a cleanup report
     */
    generateReport() {
        return {
            patternsFixed: this.cleanupCount,
            patternTypes: [...new Set(this.patterns)],
            timestamp: new Date().toISOString()
        };
    }
}

/**
 * Function to apply cleanup to a content string
 * @param {string} content - Content to clean up
 * @returns {object} Result with cleaned content and report
 */
function cleanupWordFields(content) {
    const cleanup = new WordFieldCleanup();
    const cleanedContent = cleanup.cleanupContent(content);
    const report = cleanup.generateReport();

    return {
        originalContent: content,
        cleanedContent: cleanedContent,
        report: report,
        success: true
    };
}

// Export for use in the main application
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { WordFieldCleanup, cleanupWordFields };
} else {
    // Browser environment - attach to window
    window.WordFieldCleanup = WordFieldCleanup;
    window.cleanupWordFields = cleanupWordFields;
}
