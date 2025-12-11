# Bug Report: Template Expression Evaluation Issues
**Date:** December 9, 2024  
**Branch:** HOA-Kit-Development  
**Commit:** b63f5a1 (after revert, with multi-pass changes)

---

## Executive Summary

Template expression evaluation is failing at multiple levels:
1. **Primary Issue:** Symfony evaluation returns empty strings instead of evaluated values
2. **Secondary Issue:** Multi-pass recursive evaluation loop never executes
3. **Symptom:** Output shows `undefined` for all variables instead of actual values
4. **Impact:** Template system completely non-functional

---

## Detailed Analysis

### Issue 1: Symfony Returns Empty `processedContent`

**Evidence from Debug Log:**
```
🔍 Symfony Response: {success: true, processedContent: "", originalContent: "{let(...)}", ...}
```

**What Should Happen:**
- Symfony receives: `{let("mo_fiscal_start", monthNum(month_fiscal_start))}`
- Symfony evaluates and returns: Value stored, returns empty string (correct for let())
- For regular expressions: Should return the evaluated result

**What IS Happening:**
- Symfony returns: `processedContent: ""` for ALL expressions
- JavaScript then uses empty string as the replacement
- Result: All variables become `undefined` or empty

**Root Cause Analysis:**
1. **Symfony IS receiving data correctly:**
   - `formal_name value: "Redwood Acres Homeowners Association"` ✅
   - `mg_type value: "professionally-managed"` ✅
   - Total keys: 81-83 (increasing as let() variables are added) ✅

2. **Symfony IS evaluating successfully:**
   - `success: true` ✅
   - `errorCount: 0` ✅

3. **BUT processedContent is empty:**
   - `processedContent: ""` ❌
   - This suggests Symfony is NOT returning the evaluated result

**Likely Cause:**
- PHP backend (`symfony_expression_processor.php`) may not be setting `processedContent` field
- OR: The response structure changed but JavaScript still expects old field name
- OR: Symfony is evaluating but not populating the response correctly

**File to Check:**
- `/docs_factory/utilities/symfony_expression_processor.php`
- Look for where `processedContent` is set in the response

---

### Issue 2: Multi-Pass Loop Never Executes

**Evidence:**
Debug log shows NO messages from multi-pass code:
- Missing: "🔄 Starting multi-pass recursive evaluation..."
- Missing: "🔄 Pass 1: Checking for nested expressions..."
- Missing: "✅ Multi-pass complete..."

**Location:** 
Lines 7229-7309 in `profiler_form.php`

**Code Analysis:**
```javascript
// 🔄 MULTI-PASS RECURSIVE EVALUATION
console.log(`🔄 Starting multi-pass recursive evaluation on result (${result.length} chars)...`);
```

**Why It Never Runs:**
1. **Most Likely:** Function returns BEFORE reaching this code
2. **Possibility:** An error occurs that stops execution
3. **Possibility:** `result` variable is undefined/null causing early exit

**Investigation Needed:**
- Check if there's an early `return` statement before line 7229
- Check if an exception is thrown during expression evaluation
- Check browser console for JavaScript errors

---

### Issue 3: Variable Values Become `undefined`

**Evidence from Processed Output:**
```
LAWS OF undefined AND OTHER GOVERNMENTAL AUTHORITIES
This is a customized draft of undefined
Since undefined has been in operation for nineteen years
```

**Expected Values:**
```
LAWS OF California AND OTHER GOVERNMENTAL AUTHORITIES
This is a customized draft of Redwood Acres
Since Redwood Acres has been in operation for nineteen years
```

**Why This Happens:**
1. Symfony returns empty `processedContent`
2. JavaScript uses empty string as replacement
3. Empty string gets inserted into document
4. When displayed, empty values appear as `undefined`

---

## Architecture Issues Identified

### 1. **Missing Function Reference**
Multi-pass code calls `evaluateExpression()` which doesn't exist:
```javascript
const evalResult = await evaluateExpression(expr.expression);
```

**Available Functions:**
- `evaluateExpressionViaSymfony()` - Exists
- `evaluateWithJavaScript()` - Exists
- `evaluateExpression()` - **Does NOT exist** ❌

**Fix Required:**
Replace `evaluateExpression()` with the actual evaluation function or create a wrapper.

---

### 2. **Function Scope Issue**
Multi-pass code references `parseBalancedExpressions()`:
```javascript
const remainingExpressions = parseBalancedExpressions(processedText);
```

**Problem:** This function is defined INSIDE `evalExpressions()` at line 6829, so it's NOT available outside that function scope.

**Fix Required:**
Either:
- Move `parseBalancedExpressions()` to global scope
- Use the existing global `findBalancedExpressions()` function instead
- Reference it correctly if already in scope

---

### 3. **Async/Await Issues**
Multi-pass loop uses `await` but may not be in async context:
```javascript
const evalResult = await evaluateExpression(expr.expression);
```

**Current Function Signature:**
```javascript
async function evalExpressions(fld, itemBeingChecked, text, live = false) {
```

✅ Function IS async, so `await` is valid.

---

## Diagnostic Steps Needed

### Step 1: Check Symfony Response Structure
**File:** `/docs_factory/utilities/symfony_expression_processor.php`

**What to Look For:**
```php
// Does response include processedContent field?
$response = [
    'success' => true,
    'processedContent' => $evaluatedResult,  // ← Is this being set?
    'originalContent' => $expression,
    'errorCount' => count($errors),
    'errors' => $errors
];
```

**Action:** Verify response structure matches what JavaScript expects.

---

### Step 2: Check JavaScript Console for Errors
**What to Look For:**
- "ReferenceError: evaluateExpression is not defined"
- "ReferenceError: parseBalancedExpressions is not defined"
- Any unhandled promise rejections
- Any syntax errors preventing multi-pass code execution

**Action:** Open browser console during Test & Debug and capture all errors.

---

### Step 3: Verify evalExpressions Return Path
**What to Check:**
- Are there early `return` statements before line 7229?
- Does the function reach the multi-pass code?
- Is `result` variable defined and not null at line 7229?

**Action:** Add console.log immediately before line 7229 to verify code reaches there.

---

## Proposed Fix Strategy

### Phase 1: Fix Symfony Response Issue (CRITICAL - Blocks Everything)
1. ✅ Verify `symfony_expression_processor.php` sets `processedContent`
2. ✅ Verify JavaScript reads correct field from response
3. ✅ Test with simple expression like `{assn_name}`
4. ✅ Confirm values appear in output instead of `undefined`

**Success Criteria:** Basic expressions evaluate to actual values.

---

### Phase 2: Fix Multi-Pass Function References
1. ✅ Replace `evaluateExpression()` with correct function name
2. ✅ Fix `parseBalancedExpressions()` scope issue
3. ✅ Verify multi-pass loop executes (check for console messages)

**Success Criteria:** See "🔄 Starting multi-pass..." in console.

---

### Phase 3: Test Nested Expression Evaluation
1. ✅ Test: `{ifThen(num_homes >= 200, "We have {num_homes} units")}`
2. ✅ Verify inner `{num_homes}` gets evaluated
3. ✅ Verify multiple passes work correctly

**Success Criteria:** Nested expressions evaluate correctly.

---

### Phase 4: Handle Edge Cases
1. ✅ Test circular references (should stop at maxPasses)
2. ✅ Test deeply nested expressions (3+ levels)
3. ✅ Test error handling in nested expressions

**Success Criteria:** System handles edge cases gracefully.

---

## Immediate Next Steps

### Step 1: Examine symfony_expression_processor.php
```bash
# Open file and check response structure
open /Users/gbmarkle/Documents/GitHub/HOA-Directors-Survival-Kit/docs_factory/utilities/symfony_expression_processor.php
```

**Look for:** Where `$response` array is built and verify `processedContent` field.

---

### Step 2: Add Diagnostic Logging
**Location:** Line 7228 in profiler_form.php  
**Before multi-pass code, add:**
```javascript
console.log(`🔍 DIAGNOSTIC: About to start multi-pass. result length: ${result?.length}, result type: ${typeof result}`);
console.log(`🔍 DIAGNOSTIC: result first 200 chars:`, result?.substring(0, 200));
```

This will confirm:
- Whether code reaches multi-pass section
- What `result` contains at that point

---

### Step 3: Check Browser Console
**During next Test & Debug:**
1. Open browser developer tools
2. Go to Console tab
3. Look for:
   - Red error messages
   - The diagnostic messages from Step 2
   - Whether multi-pass messages appear

---

## Risk Assessment

### Low Risk Changes (Safe to make)
- ✅ Adding console.log diagnostic messages
- ✅ Reading symfony_expression_processor.php to understand response
- ✅ Fixing function name references (evaluateExpression → correct name)

### Medium Risk Changes (Test carefully)
- ⚠️ Modifying Symfony response structure
- ⚠️ Changing how JavaScript processes Symfony response
- ⚠️ Moving parseBalancedExpressions to global scope

### High Risk Changes (Could break more)
- ❌ Rewriting entire evaluation flow
- ❌ Major architectural changes without understanding current flow
- ❌ Modifying Symfony ExpressionLanguage integration

---

## Rollback Plan

### If Issues Worsen:
```bash
# Create save point BEFORE making changes
git add -A
git commit -m "Save point before fixing Symfony response issue"

# If fix fails, revert:
git reset --hard HEAD~1
```

### Safe Testing Approach:
1. Make ONE small change
2. Test immediately
3. If it works: commit
4. If it breaks: revert immediately
5. Repeat

---

## Success Metrics

### System is Working When:
1. ✅ `{assn_name}` evaluates to "Redwood Acres" (not `undefined`)
2. ✅ `{state}` evaluates to "California" (not `undefined`)
3. ✅ Multi-pass console messages appear in debug log
4. ✅ `{ifThen(num_homes >= 200, "We have {num_homes} units")}` evaluates inner expression
5. ✅ Test & Debug shows actual content, not `undefined` everywhere

---

## Additional Notes

### Files Modified Today:
1. `pages/profiler_form.php` - Added multi-pass loop (lines 7229-7309)
2. Template files - Fixed some syntax errors (but template errors are separate issue)

### Files NOT Modified (But Might Need To Be):
1. `docs_factory/utilities/symfony_expression_processor.php` - Response structure
2. `src/TemplateExpressionHandler.php` - Symfony evaluation logic

### Preserved Features (Don't Break These):
1. ✅ Symfony-first evaluation with superior error messages
2. ✅ let() variable storage in window.fields
3. ✅ Error tracking and display
4. ✅ Author mode debugging features
5. ✅ Template expression auto-completion

---

## Conclusion

**Primary Focus:** Fix Symfony `processedContent` empty string issue FIRST.  
**Secondary Focus:** Fix multi-pass function references SECOND.  
**Validation:** Test with simple expressions before complex nested ones.

**Approach:** Small, incremental fixes with immediate testing after each change.

**Expected Outcome:** Template expressions evaluate correctly, including nested expressions in function results.
