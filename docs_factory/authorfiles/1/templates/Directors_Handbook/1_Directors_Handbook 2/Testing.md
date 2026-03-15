{requireOnce("calculated_values.md")}

# Template Expression Testing Document

This document tests various types of template expressions to verify error detection and reporting.

## Valid Expressions (Should work)

1. Simple variable: {assn_name}
2. Function call: {upperCase(state)}
3. Conditional: {ifThen(state === "California", "CA", "Other")}
4. Math: {yearsSince(yr_built) + 5}
5. String concat: {"Hello " ~ formal_name}

## Error Cases (Should be flagged)

### 1. Legacy IF Syntax (Old format - should error)
{IF {assn_type}= "Planned Development" "This is legacy syntax" ""}

### 2. Undefined Variable
{this_variable_does_not_exist}

### 3. Undefined Function
{nonExistentFunction(assn_name)}

### 4. Syntax Error - Missing Parenthesis
{ifThen(state === "California", "CA"}

### 5. Syntax Error - Unmatched Quotes
{ifThen(state === "California, "CA", "Other")}

### 6. Type Error - Invalid Operation
{assn_name + 5}

### 7. Nested Legacy IF (More complex)
Text before {IF {maint_yard_assn}= "FALSE" "maintenance obligations, " ""} text after.

### 8. Legacy IF in Ternary
{state === "California" ? "before purchasing {IF {assn_type}= "Planned Development" "entitled" ""}" : "when purchasing"}

## End of Test
