# Template Debug Test Document

The length of the address1 field, { address1 }, is {lengthOf("address1")}.

## Basic Expressions
- Association Name: {formal_name}
- State: {state}
- City: {city}

## Nested Expressions (Level 1)
- Welcome: {association.name} located in {association.address}
- Board President: {board.president}

## Complex Nested Expressions (Level 2+)
- Full greeting: {"Welcome to " + association.name + " in " + city + ", " + state}
Welcome to {assn_name} in  {city},{state}.
- Meeting info: {"Next meeting: " + meeting.date + " at " + meeting.time + " in " + meeting.location}

## Error Cases for Testing
- Missing variable: {nonexistent_variable}
- Complex nested with error: {"Board info: " + board.president + " and " + board.missing_role}
- Syntax error: {formal_name}

## Conditional Logic
- Manager status: {has_manager === "true" ? "We have a professional manager: " ~ mg_reference : "Self-managed association"}

This template demonstrates various expression complexity levels for testing the enhanced debugging system.
