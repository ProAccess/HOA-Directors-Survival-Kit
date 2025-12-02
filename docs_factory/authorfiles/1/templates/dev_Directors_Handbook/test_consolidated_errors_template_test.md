---
title: "Enhanced Error Detection & Fix Suggestions Test"
output: html_document
---
{yr_assn < 15 ? "young" : assn_name + " is mature"}
{yr_assn < 15 ? "young" : assn_name + " is mature"}
{yr_assn < 15 ? "young" : assn_name + " is" + " quite" + " mature"}
# Test Template for Enhanced Error Detection

This template demonstrates our elevated error presentation with actionable fix suggestions:



## Double Wrapper Issues (Auto-fixable)

1. **Simple double wrapper**: {numberToWords(yearsSince("yr_assn"))}
2. **Complex nested double wrapper**: {state_abbr == "CA" ? "California law" : "Other law {numberToWords({yearsSince("yr_assn")})} applies"}

## Bracket Mismatches (Pattern-detected)

3. **Missing closing parenthesis**: {numberToWords(yearsSince("yr_assn"))}
4. **Extra closing brace**: {yearsSince("yr_assn")}}

## Quote Problems (Analyzed)

5. **Unmatched quotes**: {state_abbr == "CA" ? "The Davis-Stirling Act" : "Other Law"}
6. **Empty string issue**: {state_abbr == "" ? "Unknown" : "Known"}

## Function Issues (Identified)

7. **Unknown function**: [ERROR: nonExistentFunction("test") - The function name is not recognized or available. Check spelling and verify the function exists.]

## Valid Examples (For comparison)

8. **Proper nesting**: {yearsSince("yr_assn") < 5 ? "New association" : "Established association"}
9. **Field reference**: {assn_name}

**Expected Results:**

- Sub-expressions elevated above Context
- Fix Suggestions with specific guidance
- Apply Fix buttons for auto-fixable issues
- Clear error type identification