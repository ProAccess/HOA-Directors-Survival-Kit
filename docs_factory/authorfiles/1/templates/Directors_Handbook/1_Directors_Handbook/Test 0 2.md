{requireOnce("calculated_values.md")}
typeof mo_budget_start: {typeof mo_budget_start}
month_fiscal_start: {month_fiscal_start}
month_fiscal_end: {month_fiscal_end}
mo_fiscal_start: {mo_fiscal_start}
mo_budget_start: {mo_budget_start}
month_budget_start: {month_budget_start}
month_budget_due: {month_budget_due}
dwelling_type: {dwelling_type}
is_home: {hasText(dwelling_type, "condo")}
Address: {ifThen(home_or_townhome, " Windmill Lane", "nada")}
ballot_counters: {ballot_counters}
Test line 0: {ifThen(num_homes > 100, 'medium-sized ' + {dwelling_type}, 'small')} 

Test line 1: {ifThen(num_homes > 100, "We live in a " + ifThen(hasText(assn_type, "home"), assn_type + " of " + num_homes + " " + dwelling_type + "s.")}

Test line 2: {ifThen(home_or_townhome, "We live in a {ifThen(num_homes > 100, 'medium-sized', 'small')} {assn_type}.")}

## {formal_name}

##### You are an author of this handbook

This is a living document. So that we can build upon what we’ve learned rather than keep reinventing the wheel, as a Board member you are encouraged to write-in additions and changes as you learn new lessons. Periodically, please give a copy of your suggested changes to the President or other designated editor for consideration of integrating into an updated version of this document. Text for this handbook is in a computer file so it is easily changed.
