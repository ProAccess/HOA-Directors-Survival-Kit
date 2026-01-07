# Test Progressive Error Discovery

{requireOnce("calculated_values.md")}

## Error 1: Invalid Function Name

{invalidFunction(assn_name)}

## Error 2: Orphaned Expression (BLOCKING)

This expression is missing a closing brace:
{ifThen(assn_name == "Test", "This will block evaluation")}

## Error 3: Wrong Number of Arguments

This will be revealed after fixing Error 2:
{ifThen(assn_name)}

## Error 4: Undefined Variable

{nonExistentVariable}

## Valid Content

This should work fine:
{assn_name}

End of test document.
