# Test Progressive Error Discovery

## Error 1: Orphaned Expression (BLOCKING)
This expression is missing a closing brace:
<span data-error-id="1" id="template-error-1" class="template-error template-error-1" style="background-color: #ffebee; border: 1px solid #f44336; padding: 2px 4px; border-radius: 3px;"><strong style="color: #d32f2f;">ERROR-1:</strong> {ifThen(assn_name == &quot;Test&quot;, &quot;This will block evaluation&quot;</span>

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
