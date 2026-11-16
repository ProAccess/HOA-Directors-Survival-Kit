{let("reserve_multi_unit_type_example", pub_setting_multi_unit)}
{let("reserve_units_per_building_example", ifThen(valueExists(num_homes_bldg), num_homes_bldg, 8))}
{let("reserve_building_count_example", ifThen(reserve_multi_unit_type_example, max(1, ceil(num_homes / reserve_units_per_building_example)), max(1, ifThen(valueExists(clubhouses), clubhouses, 1))))}
{let("reserve_clubhouse_term_example", titleCase(ifThen(valueExists(clubhouse_ref), clubhouse_ref, "Clubhouse")))}
{let("reserve_transfer_annual_example", pub_setting_annual_transfer)}
{let("reserve_transfer_monthly_example", pub_setting_monthly_transfer)}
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
{let("reserve_clubhouse_refurbishment_basis_example", ifThen(clubhouses > 0, commafy(clubhouses) + " clubhouse facility(ies)", "Not applicable for this profile"))}
{let("reserve_fences_gates_basis_example", "Perimeter fencing, pedestrian gates, and vehicle gates")}
{let("reserve_elevators_basis_example", ifThen(elevators > 0, commafy(elevators) + " elevator system(s)", "Not applicable for this profile"))}
{let("reserve_laundry_basis_example", ifThen(laundry_rooms > 0, commafy(laundry_rooms) + " laundry room(s)", "Not applicable for this profile"))}
{let("reserve_lighting_basis_example", "Common-area poles, bollards, fixtures, and control components")}
{let("reserve_irrigation_basis_example", "Controllers, valves, mains/laterals, and irrigation appurtenances")}
{let("reserve_signage_basis_example", "Monument, directional, and regulatory sign assemblies")}

{let("reserve_roofs_estimated_life_example", pub_setting_roofs_life)}
{let("reserve_siding_estimated_life_example", pub_setting_siding_life)}
{let("reserve_balconies_estimated_life_example", pub_setting_balconies_life)}
{let("reserve_asphalt_estimated_life_example", pub_setting_asphalt_life)}
{let("reserve_sidewalks_estimated_life_example", pub_setting_sidewalks_life)}
{let("reserve_underground_pipes_estimated_life_example", pub_setting_pipes_life)}
{let("reserve_pool_pump_estimated_life_example", pub_setting_pool_pump_life)}
{let("reserve_pool_filter_estimated_life_example", pub_setting_pool_filter_life)}
{let("reserve_pool_furniture_estimated_life_example", pub_setting_pool_furniture_life)}
{let("reserve_pool_replaster_estimated_life_example", pub_setting_pool_replaster_life)}
{let("reserve_tennis_resurfacing_estimated_life_example", pub_setting_tennis_surface_life)}
{let("reserve_tennis_replacement_estimated_life_example", pub_setting_tennis_replace_life)}
{let("reserve_clubhouse_roof_estimated_life_example", pub_setting_club_roof_life)}
{let("reserve_clubhouse_windows_siding_estimated_life_example", pub_setting_club_siding_life)}
{let("reserve_clubhouse_refurbishment_estimated_life_example", pub_setting_club_refurbish_life)}
{let("reserve_fences_gates_estimated_life_example", pub_setting_fences_life)}
{let("reserve_elevators_estimated_life_example", pub_setting_elevators_life)}
{let("reserve_laundry_estimated_life_example", pub_setting_laundry_life)}
{let("reserve_lighting_estimated_life_example", pub_setting_lighting_life)}
{let("reserve_irrigation_estimated_life_example", pub_setting_irrigation_life)}
{let("reserve_signage_estimated_life_example", pub_setting_signage_life)}

{let("reserve_roofs_remaining_life_example", pub_setting_roofs_remaining)}
{let("reserve_siding_remaining_life_example", pub_setting_siding_remaining)}
{let("reserve_balconies_remaining_life_example", pub_setting_balconies_remaining)}
{let("reserve_asphalt_remaining_life_example", pub_setting_asphalt_remaining)}
{let("reserve_sidewalks_remaining_life_example", pub_setting_sidewalks_remaining)}
{let("reserve_underground_pipes_remaining_life_example", pub_setting_pipes_remaining)}
{let("reserve_pool_pump_remaining_life_example", pub_setting_pool_pump_remaining)}
{let("reserve_pool_filter_remaining_life_example", pub_setting_pool_filter_remaining)}
{let("reserve_pool_furniture_remaining_life_example", pub_setting_pool_furniture_remaining)}
{let("reserve_pool_replaster_remaining_life_example", pub_setting_pool_replaster_remaining)}
{let("reserve_tennis_resurfacing_remaining_life_example", pub_setting_tennis_surface_remaining)}
{let("reserve_tennis_replacement_remaining_life_example", pub_setting_tennis_replace_remaining)}
{let("reserve_clubhouse_roof_remaining_life_example", pub_setting_club_roof_remaining)}
{let("reserve_clubhouse_windows_siding_remaining_life_example", pub_setting_club_siding_remaining)}
{let("reserve_clubhouse_refurbishment_remaining_life_example", pub_setting_club_refurbish_remaining)}
{let("reserve_fences_gates_remaining_life_example", pub_setting_fences_remaining)}
{let("reserve_elevators_remaining_life_example", pub_setting_elevators_remaining)}
{let("reserve_laundry_remaining_life_example", pub_setting_laundry_remaining)}
{let("reserve_lighting_remaining_life_example", pub_setting_lighting_remaining)}
{let("reserve_irrigation_remaining_life_example", pub_setting_irrigation_remaining)}
{let("reserve_signage_remaining_life_example", pub_setting_signage_remaining)}

{let("reserve_weight_roofs_example", pub_setting_roofs_weight)}
{let("reserve_weight_siding_example", pub_setting_siding_weight)}
{let("reserve_weight_balconies_example", pub_setting_balconies_weight)}
{let("reserve_weight_asphalt_example", pub_setting_asphalt_weight)}
{let("reserve_weight_sidewalks_example", pub_setting_sidewalks_weight)}
{let("reserve_weight_underground_pipes_example", pub_setting_pipes_weight)}
{let("reserve_weight_pool_pump_example", pub_setting_pool_pump_weight)}
{let("reserve_weight_pool_filter_example", pub_setting_pool_filter_weight)}
{let("reserve_weight_pool_furniture_example", pub_setting_pool_furniture_weight)}
{let("reserve_weight_pool_replaster_example", pub_setting_pool_replaster_weight)}
{let("reserve_weight_tennis_resurfacing_example", pub_setting_tennis_surface_weight)}
{let("reserve_weight_tennis_replacement_example", pub_setting_tennis_replace_weight)}
{let("reserve_weight_clubhouse_roof_example", pub_setting_club_roof_weight)}
{let("reserve_weight_clubhouse_windows_siding_example", pub_setting_club_siding_weight)}
{let("reserve_weight_clubhouse_refurbishment_example", pub_setting_club_refurbish_weight)}
{let("reserve_weight_fences_gates_example", pub_setting_fences_weight)}
{let("reserve_weight_elevators_example", pub_setting_elevators_weight)}
{let("reserve_weight_laundry_example", pub_setting_laundry_weight)}
{let("reserve_weight_lighting_example", pub_setting_lighting_weight)}
{let("reserve_weight_irrigation_example", pub_setting_irrigation_weight)}
{let("reserve_weight_signage_example", pub_setting_signage_weight)}

{let("reserve_weight_total_example", pub_setting_total_weight)}

{let("reserve_roofs_annual_example", pub_setting_roofs_annual)}
{let("reserve_siding_annual_example", pub_setting_siding_annual)}
{let("reserve_balconies_annual_example", pub_setting_balconies_annual)}
{let("reserve_asphalt_annual_example", pub_setting_asphalt_annual)}
{let("reserve_sidewalks_annual_example", pub_setting_sidewalks_annual)}
{let("reserve_underground_pipes_annual_example", pub_setting_pipes_annual)}
{let("reserve_pool_pump_annual_example", pub_setting_pool_pump_annual)}
{let("reserve_pool_filter_annual_example", pub_setting_pool_filter_annual)}
{let("reserve_pool_furniture_annual_example", pub_setting_pool_furniture_annual)}
{let("reserve_pool_replaster_annual_example", pub_setting_pool_replaster_annual)}
{let("reserve_tennis_resurfacing_annual_example", pub_setting_tennis_surface_annual)}
{let("reserve_tennis_replacement_annual_example", pub_setting_tennis_replace_annual)}
{let("reserve_clubhouse_roof_annual_example", pub_setting_club_roof_annual)}
{let("reserve_clubhouse_windows_siding_annual_example", pub_setting_club_siding_annual)}
{let("reserve_clubhouse_refurbishment_annual_example", pub_setting_club_refurbish_annual)}
{let("reserve_fences_gates_annual_example", pub_setting_fences_annual)}
{let("reserve_elevators_annual_example", pub_setting_elevators_annual)}
{let("reserve_laundry_annual_example", pub_setting_laundry_annual)}
{let("reserve_lighting_annual_example", pub_setting_lighting_annual)}
{let("reserve_irrigation_annual_example", pub_setting_irrigation_annual)}
{let("reserve_signage_annual_example", pub_setting_signage_annual)}

{let("reserve_roofs_pct_example", pub_setting_roofs_pct)}
{let("reserve_siding_pct_example", pub_setting_siding_pct)}
{let("reserve_balconies_pct_example", pub_setting_balconies_pct)}
{let("reserve_asphalt_pct_example", pub_setting_asphalt_pct)}
{let("reserve_sidewalks_pct_example", pub_setting_sidewalks_pct)}
{let("reserve_underground_pipes_pct_example", pub_setting_pipes_pct)}
{let("reserve_pool_pump_pct_example", pub_setting_pool_pump_pct)}
{let("reserve_pool_filter_pct_example", pub_setting_pool_filter_pct)}
{let("reserve_pool_furniture_pct_example", pub_setting_pool_furniture_pct)}
{let("reserve_pool_replaster_pct_example", pub_setting_pool_replaster_pct)}
{let("reserve_tennis_resurfacing_pct_example", pub_setting_tennis_surface_pct)}
{let("reserve_tennis_replacement_pct_example", pub_setting_tennis_replace_pct)}
{let("reserve_clubhouse_roof_pct_example", pub_setting_club_roof_pct)}
{let("reserve_clubhouse_windows_siding_pct_example", pub_setting_club_siding_pct)}
{let("reserve_clubhouse_refurbishment_pct_example", pub_setting_club_refurbish_pct)}
{let("reserve_fences_gates_pct_example", pub_setting_fences_pct)}
{let("reserve_elevators_pct_example", pub_setting_elevators_pct)}
{let("reserve_laundry_pct_example", pub_setting_laundry_pct)}
{let("reserve_lighting_pct_example", pub_setting_lighting_pct)}
{let("reserve_irrigation_pct_example", pub_setting_irrigation_pct)}
{let("reserve_signage_pct_example", pub_setting_signage_pct)}

{let("reserve_roofs_replacement_cost_example", pub_setting_roofs_cost)}
{let("reserve_siding_replacement_cost_example", pub_setting_siding_cost)}
{let("reserve_balconies_replacement_cost_example", pub_setting_balconies_cost)}
{let("reserve_asphalt_replacement_cost_example", pub_setting_asphalt_cost)}
{let("reserve_sidewalks_replacement_cost_example", pub_setting_sidewalks_cost)}
{let("reserve_underground_pipes_replacement_cost_example", pub_setting_pipes_cost)}
{let("reserve_pool_pump_replacement_cost_example", pub_setting_pool_pump_cost)}
{let("reserve_pool_filter_replacement_cost_example", pub_setting_pool_filter_cost)}
{let("reserve_pool_furniture_replacement_cost_example", pub_setting_pool_furniture_cost)}
{let("reserve_pool_replaster_replacement_cost_example", pub_setting_pool_replaster_cost)}
{let("reserve_tennis_resurfacing_replacement_cost_example", pub_setting_tennis_surface_cost)}
{let("reserve_tennis_replacement_replacement_cost_example", pub_setting_tennis_replace_cost)}
{let("reserve_clubhouse_roof_replacement_cost_example", pub_setting_club_roof_cost)}
{let("reserve_clubhouse_windows_siding_replacement_cost_example", pub_setting_club_siding_cost)}
{let("reserve_clubhouse_refurbishment_replacement_cost_example", pub_setting_club_refurbish_cost)}
{let("reserve_fences_gates_replacement_cost_example", pub_setting_fences_cost)}
{let("reserve_elevators_replacement_cost_example", pub_setting_elevators_cost)}
{let("reserve_laundry_replacement_cost_example", pub_setting_laundry_cost)}
{let("reserve_lighting_replacement_cost_example", pub_setting_lighting_cost)}
{let("reserve_irrigation_replacement_cost_example", pub_setting_irrigation_cost)}
{let("reserve_signage_replacement_cost_example", pub_setting_signage_cost)}

{let("reserve_roofs_percent_funded_example", pub_setting_roofs_age_pct)}
{let("reserve_siding_percent_funded_example", pub_setting_siding_age_pct)}
{let("reserve_balconies_percent_funded_example", pub_setting_balconies_age_pct)}
{let("reserve_asphalt_percent_funded_example", pub_setting_asphalt_age_pct)}
{let("reserve_sidewalks_percent_funded_example", pub_setting_sidewalks_age_pct)}
{let("reserve_underground_pipes_percent_funded_example", pub_setting_pipes_age_pct)}
{let("reserve_pool_pump_percent_funded_example", pub_setting_pool_pump_age_pct)}
{let("reserve_pool_filter_percent_funded_example", pub_setting_pool_filter_age_pct)}
{let("reserve_pool_furniture_percent_funded_example", pub_setting_pool_furniture_age_pct)}
{let("reserve_pool_replaster_percent_funded_example", pub_setting_pool_replaster_age_pct)}
{let("reserve_tennis_resurfacing_percent_funded_example", pub_setting_tennis_surface_age_pct)}
{let("reserve_tennis_replacement_percent_funded_example", pub_setting_tennis_replace_age_pct)}
{let("reserve_clubhouse_roof_percent_funded_example", pub_setting_club_roof_age_pct)}
{let("reserve_clubhouse_windows_siding_percent_funded_example", pub_setting_club_siding_age_pct)}
{let("reserve_clubhouse_refurbishment_percent_funded_example", pub_setting_club_refurbish_age_pct)}
{let("reserve_fences_gates_percent_funded_example", pub_setting_fences_age_pct)}
{let("reserve_elevators_percent_funded_example", pub_setting_elevators_age_pct)}
{let("reserve_laundry_percent_funded_example", pub_setting_laundry_age_pct)}
{let("reserve_lighting_percent_funded_example", pub_setting_lighting_age_pct)}
{let("reserve_irrigation_percent_funded_example", pub_setting_irrigation_age_pct)}
{let("reserve_signage_percent_funded_example", pub_setting_signage_age_pct)}
