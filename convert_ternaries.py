#!/usr/bin/env python3
"""
Convert old Word-style ternary expressions to ifThen() functions
in the Directors Handbook core.md file
"""

import re

# Read the file
filepath = "/Users/gbmarkle/Documents/GitHub/HOA-Directors-Survival-Kit/docs_factory/authorfiles/1/templates/Directors_Handbook/Directors Handbook core.md"

with open(filepath, 'r', encoding='utf-8') as f:
    content = f.read()

# Define all the conversions
conversions = [
    # Pattern: {condition ? "true_text" : "false_text"}
    # Convert to: {ifThen(condition, "true_text", "false_text")}
    
    # Simple pattern for single-line ternaries
    (
        r'\{([^}]*?)\s*\?\s*(["\'][^"\']*["\'])\s*:\s*(["\'][^"\']*["\'])\}',
        r'{ifThen(\1, \2, \3)}'
    ),
    
    # Pattern with embedded variables: {!contains(...) ? "text {var} text" : "other"}
    # This is trickier due to nested braces
]

# Manual conversions for complex cases
manual_replacements = [
    # Line 508 - Treasurer section
    (
        '{!contains(mg_type, "self") ? "Once or twice each month, our {mg_reference} will send you vendors\' invoices along with checks already made out to them. Review and sign the checks, then deliver them to the President to review, sign and mail. " : "Once or twice each month, examine each vendor\'s invoice and make out a check for payment. "}',
        '{ifThen(!contains(mg_type, "self"), "Once or twice each month, our " + mg_reference + " will send you vendors\' invoices along with checks already made out to them. Review and sign the checks, then deliver them to the President to review, sign and mail. ", "Once or twice each month, examine each vendor\'s invoice and make out a check for payment. ")}'
    ),
    
    # Line 578 - Double brace malformed expression
    (
        '{{!contains(mg_type, "self"), "- " + mg_ref + "\'s reports\\n"}',
        '{ifThen(!contains(mg_type, "self"), "- " + mg_ref + "\'s reports\\n\\n", "")}'
    ),
    
    # Line 610 - Secretary inventory
    (
        '{!contains(mg_type, "self") ? "Copies of {mg_ref} \'s reports presented at each Board meeting',
        '{ifThen(!contains(mg_type, "self"), "- Copies of " + mg_ref + "\'s reports presented at each Board meeting\\n\\n", "")}'
    ),
    
    # Lines 654 - Approval of minutes (two instances)
    (
        '{!contains(mg_type, "self") ? " {mg_reference}" : "Secretary"}',
        '{ifThen(!contains(mg_type, "self"), mg_reference, "Secretary")}'
    ),
    
    # Line 660 - Manager's report
    (
        '{!contains(mg_type, "self") ? "**Manager\'s report**—Our {mg_reference} reports on all significant management activites, important correspondence and notices, bid results, progress on projects, etc." : ""}',
        '{ifThen(!contains(mg_type, "self"), "**Manager\'s report**—Our " + mg_reference + " reports on all significant management activites, important correspondence and notices, bid results, progress on projects, etc.", "")}'
    ),
    
    # Line 694 - mg_ref report
    (
        '{!contains(mg_type, "self") ? " {mg_ref} report}"',
        '{ifThen(!contains(mg_type, "self"), "- " + mg_ref + " report\\n\\n", "")}'
    ),
    
    # Line 778 - Nominating committee
    (
        '{!contains(mg_type, "self") ? " {mg_ref}" : "secretary"}',
        '{ifThen(!contains(mg_type, "self"), mg_ref, "secretary")}'
    ),
    
    # Line 1390 - Corporate books
    (
        '{!contains(mg_type, "self") ? "{mg_co}, {mg_address1}, {valueExists(mg_address2) ? \', {mg_address2}, \' : \'\'} {mg_city}, {mg_state} {mg_zip}" : " {address1}, {valueExists(address2) ? " {address2}, " : ""} {city}, {state} "}',
        '{ifThen(!contains(mg_type, "self"), mg_co + ", " + mg_address1 + ifThen(valueExists(mg_address2), ", " + mg_address2, "") + ", " + mg_city + ", " + mg_state + " " + mg_zip, address1 + ifThen(valueExists(address2), ", " + address2, "") + ", " + city + ", " + state)}'
    ),
    
    # Line 1491 - Deliberate enforcement schedule
    (
        '{!contains(mg_type, "self") ? "both for the {mg_reference} and for us as Board Members, " : "to follow, "}',
        '{ifThen(!contains(mg_type, "self"), "both for the " + mg_reference + " and for us as Board Members, ", "to follow, ")}'
    ),
    
    # Line 1704 - Section heading
    (
        '{!contains(mg_type, "self") ? " {mg_reference}" : "Association Manager"}',
        '{ifThen(!contains(mg_type, "self"), mg_reference, "Association Manager")}'
    ),
    
    # Line 1708 - Professional manager decision (two instances)
    (
        '{!contains(mg_type, "self") ? " {mg_reference}" : "Association Manager"}',
        '{ifThen(!contains(mg_type, "self"), mg_reference, "Association Manager")}'
    ),
    
    # Line 1712 - Continuity
    (
        '{!contains(mg_type, "self") ? " {mg_reference}" : "Association Manager"}',
        '{ifThen(!contains(mg_type, "self"), mg_reference, "Association Manager")}'
    ),
    
    # Line 1714 - Helping to keep us legal (three instances of mg_ref/manager)
    (
        '{!contains(mg_type, "self") ? " {mg_ref}" : "manager"}',
        '{ifThen(!contains(mg_type, "self"), mg_ref, "manager")}'
    ),
    
    # Line 1748 - supervises contractors (two ternaries)
    (
        '{!contains(mg_type, "self") ? "our " : "the "}',
        '{ifThen(!contains(mg_type, "self"), "our ", "the ")}'
    ),
    (
        '{!contains(mg_type, "self") ? " {mg_ref}" : "manager"}',
        '{ifThen(!contains(mg_type, "self"), mg_ref, "manager")}'
    ),
    
    # Line 1760 - firing manager
    (
        '{!contains(mg_type, "self") ? "our " "the " !contains(mg_type, "self") ? " {mg_ref}" : "manager"}',
        '{ifThen(!contains(mg_type, "self"), "our " + mg_ref, "the manager")}'
    ),
]

# Apply manual replacements
for old, new in manual_replacements:
    if old in content:
        content = content.replace(old, new)
        print(f"✓ Replaced: {old[:50]}...")
    else:
        print(f"✗ Not found: {old[:50]}...")

# Write back
with open(filepath, 'w', encoding='utf-8') as f:
    f.write(content)

print("\n✅ Conversion complete!")
print(f"File saved: {filepath}")
