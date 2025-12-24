# Test Progressive Error Discovery

## Error 1: Orphaned Expression (BLOCKING)
This expression is missing a closing brace:
{ifThen(assn_name == "Test", "This will block evaluation"

## Error 2: Invalid Function Name
This will be revealed after fixing Error 1:
{invalidFunction(assn_name)}

## Error 3: Wrong Number of Arguments
This will also be revealed:
{ifThen(assn_name)}

## Error 4: Undefined Variable
And this one too:
{nonExistentVariable}

## Valid Content
This should work fine:
{assn_name}

End of test document.
