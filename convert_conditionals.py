#!/usr/bin/env python3
"""
Convert old Word-style IF conditionals and ternary expressions to ifThen() format
"""
import re

def convert_file(filepath):
    with open(filepath, 'r', encoding='utf-8') as f:
        content = f.read()
    
    original_content = content
    
    # Pattern 1: Simple {IF {variable}= "value" "text"} (missing closing quotes/braces)
    # These are malformed - just remove them or mark as needing manual fix
    
    # Pattern 2: {IF {variable} = "value" "text" ""}
    # Convert to {ifThen(variable == "value", "text", "")}
    content = re.sub(
        r'\{IF \{([^}]+)\}\s*=\s*"([^"]+)"\s+"([^"]+)"\s+""\}',
        r'{ifThen(\1 == "\2", "\3", "")}',
        content
    )
    
    # Pattern 3: {IF {variable} > number "text" ""}
    content = re.sub(
        r'\{IF \{([^}]+)\}\s*>\s*(\d+)\s+"([^"]+)"\s+""\}',
        r'{ifThen(\1 > \2, "\3", "")}',
        content
    )
    
    # Count changes
    if content != original_content:
        changes = content.count('{ifThen') - original_content.count('{ifThen')
        print(f"Converted {changes} IF conditionals")
        
        with open(filepath, 'w', encoding='utf-8') as f:
            f.write(content)
        return True
    else:
        print("No changes made")
        return False

if __name__ == '__main__':
    filepath = '/Users/gbmarkle/Sites/HOADirectorsSurvivalKit/website/docs_factory/authorfiles/1/templates/Directors_Handbook/Directors Handbook core.md'
    convert_file(filepath)
