{let("reserve_multi_unit_type_example", hasText(assn_type, "Condominium") || hasText(assn_type, "Co-op") || hasText(assn_type, "Coop") || hasText(assn_type, "Mixed"))}
{let("reserve_units_per_building_example", ifThen(valueExists(num_homes_bldg), num_homes_bldg, 8))}
{let("reserve_building_count_example", ifThen(reserve_multi_unit_type_example, max(1, ceil(num_homes / reserve_units_per_building_example)), max(1, ifThen(valueExists(clubhouses), clubhouses, 1))))}
{let("reserve_clubhouse_term_example", titleCase(ifThen(valueExists(clubhouse_ref), clubhouse_ref, "Clubhouse")))}
{let("reserve_transfer_annual_example", budget_base_example * (0.33 - ifThen((pools + hot_tubs) > 0, 0.02, 0) - ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0) - ifThen((streets + driveways + parking_lots) > 0, 0.01, 0)))}
{let("reserve_transfer_monthly_example", reserve_transfer_annual_example / 12)}
{let("reserve_transfer_monthly_per_home_example", reserve_transfer_monthly_example / num_homes)}
{let("reserve_has_building_component_example", reserve_multi_unit_type_example || clubhouses > 0)}
{let("reserve_has_pavement_component_example", (streets + driveways + parking_lots) > 0)}
{let("reserve_roofs_basis_example", ifThen(reserve_has_building_component_example, ifThen(reserve_multi_unit_type_example, commafy(reserve_building_count_example) + " residential building envelope(s)", commafy(max(1, ifThen(valueExists(clubhouses), clubhouses, 1))) + " common building envelope(s)"), "Not applicable for this profile"))}
{let("reserve_siding_basis_example", reserve_roofs_basis_example)}
{let("reserve_balconies_basis_example", ifThen(reserve_multi_unit_type_example, commafy(num_homes) + " dwelling-facing balcony/deck structures", "Not applicable for this profile"))}
{let("reserve_asphalt_basis_example", ifThen(reserve_has_pavement_component_example, "Streets, drives, and parking", "Not applicable for this profile"))}
{let("reserve_sidewalks_basis_example", ifThen(reserve_has_pavement_component_example, "Sidewalks and paths", "Not applicable for this profile"))}
{let("reserve_underground_pipes_basis_example", "Common-area underground water, sewer, and drainage lines")}
{let("reserve_pool_pump_basis_example", ifThen(pools > 0, commafy(pools) + " pool circulation pump assembly(ies)", "Not applicable for this profile"))}
{let("reserve_pool_filter_basis_example", ifThen(pools > 0, commafy(pools) + " pool filtration vessel(s)", "Not applicable for this profile"))}
{let("reserve_pool_furniture_basis_example", ifThen(pools > 0, "Pool deck furniture, shade fixtures, and accessories", "Not applicable for this profile"))}
{let("reserve_pool_replaster_basis_example", ifThen(pools > 0, commafy(pools) + " pool shell finish/plaster cycle(s)", "Not applicable for this profile"))}
{let("reserve_tennis_resurfacing_basis_example", ifThen(tennis_courts > 0, commafy(tennis_courts) + " tennis court(s)", "Not applicable for this profile"))}
{let("reserve_tennis_replacement_basis_example", reserve_tennis_resurfacing_basis_example)}
{let("reserve_clubhouse_roof_basis_example", ifThen(clubhouses > 0, commafy(clubhouses) + " " + reserve_clubhouse_term_example + " roof system(s)", "Not applicable for this profile"))}
{let("reserve_clubhouse_windows_siding_basis_example", ifThen(clubhouses > 0, commafy(clubhouses) + " " + reserve_clubhouse_term_example + " window and siding assembly(ies)", "Not applicable for this profile"))}
{let("reserve_clubhouse_refurbishment_basis_example", ifThen(clubhouses > 0, commafy(clubhouses) + " " + reserve_clubhouse_term_example + " facility(ies)", "Not applicable for this profile"))}
{let("reserve_fences_gates_basis_example", "Perimeter fencing, pedestrian gates, and vehicle gates")}
{let("reserve_elevators_basis_example", ifThen(elevators > 0, commafy(elevators) + " elevator system(s)", "Not applicable for this profile"))}
{let("reserve_laundry_basis_example", ifThen(laundry_rooms > 0, commafy(laundry_rooms) + " laundry room(s)", "Not applicable for this profile"))}
{let("reserve_lighting_basis_example", "Common-area poles, bollards, fixtures, and control components")}
{let("reserve_irrigation_basis_example", "Controllers, valves, mains/laterals, and irrigation appurtenances")}
{let("reserve_signage_basis_example", "Monument, directional, and regulatory sign assemblies")}

{let("reserve_roofs_estimated_life_example", 25)}
{let("reserve_siding_estimated_life_example", 30)}
{let("reserve_balconies_estimated_life_example", 25)}
{let("reserve_asphalt_estimated_life_example", 20)}
{let("reserve_sidewalks_estimated_life_example", 35)}
{let("reserve_underground_pipes_estimated_life_example", 40)}
{let("reserve_pool_pump_estimated_life_example", 15)}
{let("reserve_pool_filter_estimated_life_example", 12)}
{let("reserve_pool_furniture_estimated_life_example", 12)}
{let("reserve_pool_replaster_estimated_life_example", 15)}
{let("reserve_tennis_resurfacing_estimated_life_example", 10)}
{let("reserve_tennis_replacement_estimated_life_example", 30)}
{let("reserve_clubhouse_roof_estimated_life_example", 30)}
{let("reserve_clubhouse_windows_siding_estimated_life_example", 25)}
{let("reserve_clubhouse_refurbishment_estimated_life_example", 20)}
{let("reserve_fences_gates_estimated_life_example", 25)}
{let("reserve_elevators_estimated_life_example", 30)}
{let("reserve_laundry_estimated_life_example", 15)}
{let("reserve_lighting_estimated_life_example", 20)}
{let("reserve_irrigation_estimated_life_example", 25)}
{let("reserve_signage_estimated_life_example", 20)}

{let("reserve_roofs_remaining_life_example", 18)}
{let("reserve_siding_remaining_life_example", 20)}
{let("reserve_balconies_remaining_life_example", 16)}
{let("reserve_asphalt_remaining_life_example", 12)}
{let("reserve_sidewalks_remaining_life_example", 25)}
{let("reserve_underground_pipes_remaining_life_example", 30)}
{let("reserve_pool_pump_remaining_life_example", 10)}
{let("reserve_pool_filter_remaining_life_example", 8)}
{let("reserve_pool_furniture_remaining_life_example", 7)}
{let("reserve_pool_replaster_remaining_life_example", 12)}
{let("reserve_tennis_resurfacing_remaining_life_example", 6)}
{let("reserve_tennis_replacement_remaining_life_example", 20)}
{let("reserve_clubhouse_roof_remaining_life_example", 20)}
{let("reserve_clubhouse_windows_siding_remaining_life_example", 15)}
{let("reserve_clubhouse_refurbishment_remaining_life_example", 15)}
{let("reserve_fences_gates_remaining_life_example", 18)}
{let("reserve_elevators_remaining_life_example", 20)}
{let("reserve_laundry_remaining_life_example", 10)}
{let("reserve_lighting_remaining_life_example", 12)}
{let("reserve_irrigation_remaining_life_example", 15)}
{let("reserve_signage_remaining_life_example", 12)}

{let("reserve_weight_roofs_example", ifThen(reserve_has_building_component_example, 14, 0))}
{let("reserve_weight_siding_example", ifThen(reserve_has_building_component_example, 10, 0))}
{let("reserve_weight_balconies_example", ifThen(reserve_multi_unit_type_example, 6, 0))}
{let("reserve_weight_asphalt_example", ifThen(reserve_has_pavement_component_example, 10, 0))}
{let("reserve_weight_sidewalks_example", ifThen(reserve_has_pavement_component_example, 8, 0))}
{let("reserve_weight_underground_pipes_example", 8)}
{let("reserve_weight_pool_pump_example", ifThen(pools > 0, 4, 0))}
{let("reserve_weight_pool_filter_example", ifThen(pools > 0, 3, 0))}
{let("reserve_weight_pool_furniture_example", ifThen(pools > 0, 2, 0))}
{let("reserve_weight_pool_replaster_example", ifThen(pools > 0, 6, 0))}
{let("reserve_weight_tennis_resurfacing_example", ifThen(tennis_courts > 0, 4, 0))}
{let("reserve_weight_tennis_replacement_example", ifThen(tennis_courts > 0, 3, 0))}
{let("reserve_weight_clubhouse_roof_example", ifThen(clubhouses > 0, 5, 0))}
{let("reserve_weight_clubhouse_windows_siding_example", ifThen(clubhouses > 0, 4, 0))}
{let("reserve_weight_clubhouse_refurbishment_example", ifThen(clubhouses > 0, 6, 0))}
{let("reserve_weight_fences_gates_example", 7)}
{let("reserve_weight_elevators_example", ifThen(elevators > 0, 6, 0))}
{let("reserve_weight_laundry_example", ifThen(laundry_rooms > 0, 4, 0))}
{let("reserve_weight_lighting_example", 6)}
{let("reserve_weight_irrigation_example", 8)}
{let("reserve_weight_signage_example", 4)}

{let("reserve_weight_total_example", reserve_weight_roofs_example + reserve_weight_siding_example + reserve_weight_balconies_example + reserve_weight_asphalt_example + reserve_weight_sidewalks_example + reserve_weight_underground_pipes_example + reserve_weight_pool_pump_example + reserve_weight_pool_filter_example + reserve_weight_pool_furniture_example + reserve_weight_pool_replaster_example + reserve_weight_tennis_resurfacing_example + reserve_weight_tennis_replacement_example + reserve_weight_clubhouse_roof_example + reserve_weight_clubhouse_windows_siding_example + reserve_weight_clubhouse_refurbishment_example + reserve_weight_fences_gates_example + reserve_weight_elevators_example + reserve_weight_laundry_example + reserve_weight_lighting_example + reserve_weight_irrigation_example + reserve_weight_signage_example)}

{let("reserve_roofs_annual_example", reserve_transfer_annual_example * (reserve_weight_roofs_example / reserve_weight_total_example))}
{let("reserve_siding_annual_example", reserve_transfer_annual_example * (reserve_weight_siding_example / reserve_weight_total_example))}
{let("reserve_balconies_annual_example", reserve_transfer_annual_example * (reserve_weight_balconies_example / reserve_weight_total_example))}
{let("reserve_asphalt_annual_example", reserve_transfer_annual_example * (reserve_weight_asphalt_example / reserve_weight_total_example))}
{let("reserve_sidewalks_annual_example", reserve_transfer_annual_example * (reserve_weight_sidewalks_example / reserve_weight_total_example))}
{let("reserve_underground_pipes_annual_example", reserve_transfer_annual_example * (reserve_weight_underground_pipes_example / reserve_weight_total_example))}
{let("reserve_pool_pump_annual_example", reserve_transfer_annual_example * (reserve_weight_pool_pump_example / reserve_weight_total_example))}
{let("reserve_pool_filter_annual_example", reserve_transfer_annual_example * (reserve_weight_pool_filter_example / reserve_weight_total_example))}
{let("reserve_pool_furniture_annual_example", reserve_transfer_annual_example * (reserve_weight_pool_furniture_example / reserve_weight_total_example))}
{let("reserve_pool_replaster_annual_example", reserve_transfer_annual_example * (reserve_weight_pool_replaster_example / reserve_weight_total_example))}
{let("reserve_tennis_resurfacing_annual_example", reserve_transfer_annual_example * (reserve_weight_tennis_resurfacing_example / reserve_weight_total_example))}
{let("reserve_tennis_replacement_annual_example", reserve_transfer_annual_example * (reserve_weight_tennis_replacement_example / reserve_weight_total_example))}
{let("reserve_clubhouse_roof_annual_example", reserve_transfer_annual_example * (reserve_weight_clubhouse_roof_example / reserve_weight_total_example))}
{let("reserve_clubhouse_windows_siding_annual_example", reserve_transfer_annual_example * (reserve_weight_clubhouse_windows_siding_example / reserve_weight_total_example))}
{let("reserve_clubhouse_refurbishment_annual_example", reserve_transfer_annual_example * (reserve_weight_clubhouse_refurbishment_example / reserve_weight_total_example))}
{let("reserve_fences_gates_annual_example", reserve_transfer_annual_example * (reserve_weight_fences_gates_example / reserve_weight_total_example))}
{let("reserve_elevators_annual_example", reserve_transfer_annual_example * (reserve_weight_elevators_example / reserve_weight_total_example))}
{let("reserve_laundry_annual_example", reserve_transfer_annual_example * (reserve_weight_laundry_example / reserve_weight_total_example))}
{let("reserve_lighting_annual_example", reserve_transfer_annual_example * (reserve_weight_lighting_example / reserve_weight_total_example))}
{let("reserve_irrigation_annual_example", reserve_transfer_annual_example * (reserve_weight_irrigation_example / reserve_weight_total_example))}
{let("reserve_signage_annual_example", reserve_transfer_annual_example * (reserve_weight_signage_example / reserve_weight_total_example))}

{let("reserve_roofs_pct_example", reserve_roofs_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_siding_pct_example", reserve_siding_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_balconies_pct_example", reserve_balconies_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_asphalt_pct_example", reserve_asphalt_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_sidewalks_pct_example", reserve_sidewalks_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_underground_pipes_pct_example", reserve_underground_pipes_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_pool_pump_pct_example", reserve_pool_pump_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_pool_filter_pct_example", reserve_pool_filter_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_pool_furniture_pct_example", reserve_pool_furniture_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_pool_replaster_pct_example", reserve_pool_replaster_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_tennis_resurfacing_pct_example", reserve_tennis_resurfacing_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_tennis_replacement_pct_example", reserve_tennis_replacement_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_clubhouse_roof_pct_example", reserve_clubhouse_roof_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_clubhouse_windows_siding_pct_example", reserve_clubhouse_windows_siding_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_clubhouse_refurbishment_pct_example", reserve_clubhouse_refurbishment_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_fences_gates_pct_example", reserve_fences_gates_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_elevators_pct_example", reserve_elevators_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_laundry_pct_example", reserve_laundry_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_lighting_pct_example", reserve_lighting_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_irrigation_pct_example", reserve_irrigation_annual_example / reserve_transfer_annual_example * 100)}
{let("reserve_signage_pct_example", reserve_signage_annual_example / reserve_transfer_annual_example * 100)}

{let("reserve_roofs_replacement_cost_example", reserve_roofs_annual_example * reserve_roofs_estimated_life_example)}
{let("reserve_siding_replacement_cost_example", reserve_siding_annual_example * reserve_siding_estimated_life_example)}
{let("reserve_balconies_replacement_cost_example", reserve_balconies_annual_example * reserve_balconies_estimated_life_example)}
{let("reserve_asphalt_replacement_cost_example", reserve_asphalt_annual_example * reserve_asphalt_estimated_life_example)}
{let("reserve_sidewalks_replacement_cost_example", reserve_sidewalks_annual_example * reserve_sidewalks_estimated_life_example)}
{let("reserve_underground_pipes_replacement_cost_example", reserve_underground_pipes_annual_example * reserve_underground_pipes_estimated_life_example)}
{let("reserve_pool_pump_replacement_cost_example", reserve_pool_pump_annual_example * reserve_pool_pump_estimated_life_example)}
{let("reserve_pool_filter_replacement_cost_example", reserve_pool_filter_annual_example * reserve_pool_filter_estimated_life_example)}
{let("reserve_pool_furniture_replacement_cost_example", reserve_pool_furniture_annual_example * reserve_pool_furniture_estimated_life_example)}
{let("reserve_pool_replaster_replacement_cost_example", reserve_pool_replaster_annual_example * reserve_pool_replaster_estimated_life_example)}
{let("reserve_tennis_resurfacing_replacement_cost_example", reserve_tennis_resurfacing_annual_example * reserve_tennis_resurfacing_estimated_life_example)}
{let("reserve_tennis_replacement_replacement_cost_example", reserve_tennis_replacement_annual_example * reserve_tennis_replacement_estimated_life_example)}
{let("reserve_clubhouse_roof_replacement_cost_example", reserve_clubhouse_roof_annual_example * reserve_clubhouse_roof_estimated_life_example)}
{let("reserve_clubhouse_windows_siding_replacement_cost_example", reserve_clubhouse_windows_siding_annual_example * reserve_clubhouse_windows_siding_estimated_life_example)}
{let("reserve_clubhouse_refurbishment_replacement_cost_example", reserve_clubhouse_refurbishment_annual_example * reserve_clubhouse_refurbishment_estimated_life_example)}
{let("reserve_fences_gates_replacement_cost_example", reserve_fences_gates_annual_example * reserve_fences_gates_estimated_life_example)}
{let("reserve_elevators_replacement_cost_example", reserve_elevators_annual_example * reserve_elevators_estimated_life_example)}
{let("reserve_laundry_replacement_cost_example", reserve_laundry_annual_example * reserve_laundry_estimated_life_example)}
{let("reserve_lighting_replacement_cost_example", reserve_lighting_annual_example * reserve_lighting_estimated_life_example)}
{let("reserve_irrigation_replacement_cost_example", reserve_irrigation_annual_example * reserve_irrigation_estimated_life_example)}
{let("reserve_signage_replacement_cost_example", reserve_signage_annual_example * reserve_signage_estimated_life_example)}

{let("reserve_roofs_percent_funded_example", ((reserve_roofs_estimated_life_example - reserve_roofs_remaining_life_example) / reserve_roofs_estimated_life_example) * 100)}
{let("reserve_siding_percent_funded_example", ((reserve_siding_estimated_life_example - reserve_siding_remaining_life_example) / reserve_siding_estimated_life_example) * 100)}
{let("reserve_balconies_percent_funded_example", ((reserve_balconies_estimated_life_example - reserve_balconies_remaining_life_example) / reserve_balconies_estimated_life_example) * 100)}
{let("reserve_asphalt_percent_funded_example", ((reserve_asphalt_estimated_life_example - reserve_asphalt_remaining_life_example) / reserve_asphalt_estimated_life_example) * 100)}
{let("reserve_sidewalks_percent_funded_example", ((reserve_sidewalks_estimated_life_example - reserve_sidewalks_remaining_life_example) / reserve_sidewalks_estimated_life_example) * 100)}
{let("reserve_underground_pipes_percent_funded_example", ((reserve_underground_pipes_estimated_life_example - reserve_underground_pipes_remaining_life_example) / reserve_underground_pipes_estimated_life_example) * 100)}
{let("reserve_pool_pump_percent_funded_example", ((reserve_pool_pump_estimated_life_example - reserve_pool_pump_remaining_life_example) / reserve_pool_pump_estimated_life_example) * 100)}
{let("reserve_pool_filter_percent_funded_example", ((reserve_pool_filter_estimated_life_example - reserve_pool_filter_remaining_life_example) / reserve_pool_filter_estimated_life_example) * 100)}
{let("reserve_pool_furniture_percent_funded_example", ((reserve_pool_furniture_estimated_life_example - reserve_pool_furniture_remaining_life_example) / reserve_pool_furniture_estimated_life_example) * 100)}
{let("reserve_pool_replaster_percent_funded_example", ((reserve_pool_replaster_estimated_life_example - reserve_pool_replaster_remaining_life_example) / reserve_pool_replaster_estimated_life_example) * 100)}
{let("reserve_tennis_resurfacing_percent_funded_example", ((reserve_tennis_resurfacing_estimated_life_example - reserve_tennis_resurfacing_remaining_life_example) / reserve_tennis_resurfacing_estimated_life_example) * 100)}
{let("reserve_tennis_replacement_percent_funded_example", ((reserve_tennis_replacement_estimated_life_example - reserve_tennis_replacement_remaining_life_example) / reserve_tennis_replacement_estimated_life_example) * 100)}
{let("reserve_clubhouse_roof_percent_funded_example", ((reserve_clubhouse_roof_estimated_life_example - reserve_clubhouse_roof_remaining_life_example) / reserve_clubhouse_roof_estimated_life_example) * 100)}
{let("reserve_clubhouse_windows_siding_percent_funded_example", ((reserve_clubhouse_windows_siding_estimated_life_example - reserve_clubhouse_windows_siding_remaining_life_example) / reserve_clubhouse_windows_siding_estimated_life_example) * 100)}
{let("reserve_clubhouse_refurbishment_percent_funded_example", ((reserve_clubhouse_refurbishment_estimated_life_example - reserve_clubhouse_refurbishment_remaining_life_example) / reserve_clubhouse_refurbishment_estimated_life_example) * 100)}
{let("reserve_fences_gates_percent_funded_example", ((reserve_fences_gates_estimated_life_example - reserve_fences_gates_remaining_life_example) / reserve_fences_gates_estimated_life_example) * 100)}
{let("reserve_elevators_percent_funded_example", ((reserve_elevators_estimated_life_example - reserve_elevators_remaining_life_example) / reserve_elevators_estimated_life_example) * 100)}
{let("reserve_laundry_percent_funded_example", ((reserve_laundry_estimated_life_example - reserve_laundry_remaining_life_example) / reserve_laundry_estimated_life_example) * 100)}
{let("reserve_lighting_percent_funded_example", ((reserve_lighting_estimated_life_example - reserve_lighting_remaining_life_example) / reserve_lighting_estimated_life_example) * 100)}
{let("reserve_irrigation_percent_funded_example", ((reserve_irrigation_estimated_life_example - reserve_irrigation_remaining_life_example) / reserve_irrigation_estimated_life_example) * 100)}
{let("reserve_signage_percent_funded_example", ((reserve_signage_estimated_life_example - reserve_signage_remaining_life_example) / reserve_signage_estimated_life_example) * 100)}
