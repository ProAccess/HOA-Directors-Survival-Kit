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
{let("budget_base_example", ifThen(valueExists(budget_annual), budget_annual, num_homes * dues_monthly * 12))}
{let("override_total_pct", ifThen(pub_override_enabled, pub_override_budget_operating_pct + pub_override_budget_reserves_pct, 100))}
{let("operating_share", ifThen(pub_override_enabled, ifThen(override_total_pct > 0, pub_override_budget_operating_pct / override_total_pct, 0.67), 0.67))}
{let("reserves_share", ifThen(pub_override_enabled, ifThen(override_total_pct > 0, pub_override_budget_reserves_pct / override_total_pct, 0.33), 0.33))}
{let("util_mix_total", ifThen(pub_override_enabled, pub_override_util_electricity_pct + pub_override_util_water_pct + pub_override_util_sewer_pct + pub_override_util_garbage_pct + pub_override_util_gas_pct + pub_override_util_telecom_pct, 100))}
{let("util_electricity_share", ifThen(pub_override_enabled, ifThen(util_mix_total > 0, pub_override_util_electricity_pct / util_mix_total, (6 / 34)), (6 / 34)))}
{let("util_water_share", ifThen(pub_override_enabled, ifThen(util_mix_total > 0, pub_override_util_water_pct / util_mix_total, (10 / 34)), (10 / 34)))}
{let("util_sewer_share", ifThen(pub_override_enabled, ifThen(util_mix_total > 0, pub_override_util_sewer_pct / util_mix_total, (8 / 34)), (8 / 34)))}
{let("util_garbage_share", ifThen(pub_override_enabled, ifThen(util_mix_total > 0, pub_override_util_garbage_pct / util_mix_total, (6 / 34)), (6 / 34)))}
{let("util_gas_share", ifThen(pub_override_enabled, ifThen(util_mix_total > 0, pub_override_util_gas_pct / util_mix_total, (3 / 34)), (3 / 34)))}
{let("util_telecom_share", ifThen(pub_override_enabled, ifThen(util_mix_total > 0, pub_override_util_telecom_pct / util_mix_total, (1 / 34)), (1 / 34)))}
{let("fixed_maint_denom", 0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0))}
{let("repairs_denom", 0.065 + ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015))}
{let("operating_pct_display", operating_share * 100)}
{let("reserves_pct_display", reserves_share * 100)}
{let("pct_corporate", operating_pct_display * (12 / 67))}
{let("pct_utilities", operating_pct_display * (34 / 67))}
{let("pct_fixed_maintenance", operating_pct_display * (15 / 67))}
{let("pct_repairs", operating_pct_display * (6 / 67))}
{let("pct_util_electricity", pct_utilities * util_electricity_share)}
{let("pct_util_gas", pct_utilities * util_gas_share)}
{let("pct_util_water", pct_utilities * util_water_share)}
{let("pct_util_garbage", pct_utilities * util_garbage_share)}
{let("pct_util_sewer", pct_utilities * util_sewer_share)}
{let("pct_util_telecom", pct_utilities * util_telecom_share)}
{let("pct_fixed_landscape", pct_fixed_maintenance * (0.06 / fixed_maint_denom))}
{let("pct_fixed_tree", pct_fixed_maintenance * (0.03 / fixed_maint_denom))}
{let("pct_fixed_pest", pct_fixed_maintenance * (0.03 / fixed_maint_denom))}
{let("pct_fixed_pool", pct_fixed_maintenance * (ifThen((pools + hot_tubs) > 0, 0.02, 0) / fixed_maint_denom))}
{let("pct_fixed_courts", pct_fixed_maintenance * (ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) / fixed_maint_denom))}
{let("pct_fixed_security", pct_fixed_maintenance * (0.015 / fixed_maint_denom))}
{let("pct_repairs_roof", pct_repairs * (0.018 / repairs_denom))}
{let("pct_repairs_plumbing", pct_repairs * (0.03 / repairs_denom))}
{let("pct_repairs_electrical", pct_repairs * (0.015 / repairs_denom))}
{let("pct_repairs_general", pct_repairs * (ifThen((streets + driveways + parking_lots) > 0, 0.025, 0.015) / repairs_denom))}
{let("pct_repairs_recreation", pct_repairs * (0.002 / repairs_denom))}
{let("reserve_multi_unit_type_example", hasText(assn_type, "Condominium") || hasText(assn_type, "Co-op") || hasText(assn_type, "Coop") || hasText(assn_type, "Mixed"))}
{let("reserve_units_per_building_example", ifThen(valueExists(num_homes_bldg), num_homes_bldg, 8))}
{let("reserve_building_count_example", ifThen(reserve_multi_unit_type_example, max(1, ceil(num_homes / reserve_units_per_building_example)), max(1, ifThen(valueExists(clubhouses), clubhouses, 1))))}
{let("reserve_transfer_annual_example", budget_base_example * (0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)))}
{let("reserve_transfer_monthly_example", reserve_transfer_annual_example / 12)}
{let("reserve_transfer_monthly_per_home_example", reserve_transfer_monthly_example / num_homes)}
{let("reserve_has_building_component_example", reserve_multi_unit_type_example || clubhouses > 0)}
{let("reserve_has_pavement_component_example", (streets + driveways + parking_lots) > 0)}
{let("reserve_has_recreation_component_example", (pools + hot_tubs + tennis_courts + pickle_ball_courts) > 0)}
{let("reserve_has_service_component_example", (elevators + laundry_rooms) > 0)}
{let("reserve_weight_building_example", ifThen(reserve_has_building_component_example, 35, 0))}
{let("reserve_weight_pavement_example", ifThen(reserve_has_pavement_component_example, 25, 0))}
{let("reserve_weight_recreation_example", ifThen(reserve_has_recreation_component_example, 20, 0))}
{let("reserve_weight_service_example", ifThen(reserve_has_service_component_example, 10, 0))}
{let("reserve_weight_site_example", 10)}
{let("reserve_weight_total_example", reserve_weight_building_example + reserve_weight_pavement_example + reserve_weight_recreation_example + reserve_weight_service_example + reserve_weight_site_example)}
{let("reserve_building_component_label_example", ifThen(reserve_multi_unit_type_example, "Residential building exteriors", "Common building exteriors"))}
{let("reserve_building_basis_example", ifThen(reserve_multi_unit_type_example, commafy(reserve_building_count_example) + " residential building(s)", commafy(max(1, ifThen(valueExists(clubhouses), clubhouses, 1))) + " " + ifThen(valueExists(clubhouse_ref), clubhouse_ref, "common building") + ifThen(max(1, ifThen(valueExists(clubhouses), clubhouses, 1)) > 1, "s", "")))}
{let("reserve_pavement_basis_example", "Association-owned pavement, drives, parking, and walkways")}
{let("reserve_recreation_basis_example", ifThen((pools + hot_tubs) > 0 && (tennis_courts + pickle_ball_courts) > 0, "Pool/spa and court amenities", ifThen((pools + hot_tubs) > 0, "Pool and spa facilities", "Court amenities")))}
{let("reserve_service_basis_example", ifThen(elevators > 0 && laundry_rooms > 0, "Elevators and laundry equipment", ifThen(elevators > 0, "Elevator systems", "Laundry room equipment")))}
{let("reserve_site_basis_example", "Lighting, irrigation, hardscape, and other common-area infrastructure")}
{let("reserve_building_remaining_life_example", 18)}
{let("reserve_pavement_remaining_life_example", 12)}
{let("reserve_recreation_remaining_life_example", 10)}
{let("reserve_service_remaining_life_example", 14)}
{let("reserve_site_remaining_life_example", 9)}
{let("reserve_building_annual_example", reserve_transfer_annual_example * (reserve_weight_building_example / reserve_weight_total_example))}
{let("reserve_pavement_annual_example", reserve_transfer_annual_example * (reserve_weight_pavement_example / reserve_weight_total_example))}
{let("reserve_recreation_annual_example", reserve_transfer_annual_example * (reserve_weight_recreation_example / reserve_weight_total_example))}
{let("reserve_service_annual_example", reserve_transfer_annual_example * (reserve_weight_service_example / reserve_weight_total_example))}
{let("reserve_site_annual_example", reserve_transfer_annual_example * (reserve_weight_site_example / reserve_weight_total_example))}
{let("reserve_building_pct_example", reserve_building_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_pavement_pct_example", reserve_pavement_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_recreation_pct_example", reserve_recreation_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_service_pct_example", reserve_service_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_site_pct_example", reserve_site_annual_example / reserve_transfer_annual_example * 100)}
{let("acting_secretary", ifThen(!hasText(mg_type, "self"), mg_reference, "Secretary"))}
{let("edu_org_logo", ifThen(valueExists(edu_org_abbrev), "images-md/logo-" + edu_org_abbrev + ".png", ""))}
