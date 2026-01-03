{let("mo_fiscal_start", monthNum(month_fiscal_start))}
{let("month_fiscal_end", monthify(mo_fiscal_start - 1, true))}
{let("mo_budget_start", monthify(mo_fiscal_start - 4))}
{let("month_budget_start", monthify(mo_budget_start, true))}
{let("month_budget_start_plus_1", monthify(mo_budget_start + 1, true))}
{let("mo_budget_due", mo_fiscal_start - 2)}
{let("month_budget_due", monthify(mo_budget_due, true))}
{let("month_budget_due_minus_1", monthify(mo_budget_due - 1, true))}
{let("mo_annual_meeting", monthNum(month_annual_meeting))}
{let("month_annual_meeting_minus_1", monthify(mo_annual_meeting - 1, true))}
{let("mo_term_start", monthNum(month_annual_meeting))}
{let("month_term_start", monthify(mo_term_start, true))}
{let("mo_an_meeting_prep", mo_annual_meeting - 2)}
{let("mo_awards_committee", mo_annual_meeting - 2)}
{let("ballot_counters", round(num_homes / 100))}
{let("home_or_townhome", hasText(dwelling_type, "home"))}
{let("amount_taxes_inc", budget_annual)}
{let("amount_insur_inc", budget_annual)}
{let("amount_util_red", budget_annual)}
{let("amount_asphalt", budget_annual)}
{let("acting_secretary", ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary"))}
{let("edu_org_logo", ifThen(valueExists(edu_org_abbrev), "images-md/logo-" + edu_org_abbrev + ".png", ""))}
