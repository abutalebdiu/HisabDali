<?php

namespace App\Modules\DataRetention\Database\Seeders;

use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\DataClassChange;
use App\Support\Privacy\Retention;
use Illuminate\Database\Seeder;

/**
 * M26.06 The starting list of data classes, taken from the SRS: Part 1 §5.9
 * (classes and retention), Part 2b BR-M26.06-02 (retention policies) and
 * BR-M26.06-05 (processor register). Periods in months: 30 days = 1, 90
 * days = 3, 1 year = 12, 6 years = 72 (the exact days are in the legal
 * basis text). Hosting waits for gate G2 (OI-03), so it says so.
 * Runs again safely: a class that exists is left as the admin set it.
 */
class DataClassSeeder extends Seeder
{
    private const G2 = 'এখনো ঠিক হয়নি (G2 সিদ্ধান্তের অপেক্ষায়); তার আগে কোথাও আসল ব্যক্তিগত ডাটা রাখা হয় না';

    public function run(): void
    {
        $rows = [
            ['account', 'অ্যাকাউন্ট ও প্রোফাইল', 'Account and profile', 'personal', 'users, businesses, breach_incident_subjects, my_papers, my_days, my_tasks, party_links, party_statement_links, seller_stores, user_devices, user_photos, sessions, password_reset_tokens, account_security_requests, consents, data_requests, deletion_requests, feedback, market_prices, price_reporters, price_markets, memberships, platform_admins, user_addresses, wishlist_items, shop_reviews, seller_ratings, delivery_agents, agent_zones, agent_papers, agent_steps, ads, ad_photos, ad_photo_matches, ad_decisions, ad_reports, ad_sanctions, ad_searches, price_watches, ad_search_hits, ad_ratings, ad_rating_versions, ad_rating_sums, ad_rating_asks, retention_holds', self::G2, null, 'anonymise',
                'অ্যাকাউন্ট চালাতে দরকার। অ্যাকাউন্ট মুছলে নাম-পরিচয় মুছে ফেলা হয় (M01.05), শুধু আইন যা রাখতে বলে তা থাকে।', ['sms_provider', 'backup_storage'], 10],
            ['mobile_numbers', 'মোবাইল, NID ও ব্যাংক নম্বর', 'Mobile, NID and bank numbers', 'sensitive_personal', 'users, garage_vehicles, garage_vehicle_owners, garage_jobs, garage_job_consents, vet_animals, vet_visits, vet_visit_animals, vet_visit_medicines, chamber_patients, chamber_consents, chamber_serials, diag_bills, diag_bill_lines, edu_students, edu_enrolments, edu_consents, edu_sessions, edu_presences, factory_buyer_orders, factory_buyer_moves, furniture_orders, furniture_order_photos, bake_orders, gate_visits, hotel_guests, hotel_guest_papers, used_phone_papers, used_phones, sale_plans, warranty_claims, repair_tickets, repair_consents, repair_messages, mess_meals, mess_turns, mess_days, mess_day_counts, free_clients, free_times, free_clocks, press_estimates, press_jobs, press_proofs, press_deliveries, laundry_claims, laundry_consents, laundry_messages, vet_vaccines, vet_consents, vet_messages, garage_reminders, garage_consents, garage_messages, garage_warranties, travel_consents, travel_messages, travel_bookings, travel_booking_lines, seller_profiles, couriers, cod_blocks, big_listings, pos_outlets, print_templates, stock_locations, document_reminders, parties, memberships, accounts, travellers, community_people, family_members, family_marks, mess_members, mess_stays, mess_rooms, mess_seats, mess_seat_rents, mess_managers, flat_people, flats, rent_repairs, rent_repair_costs, rent_repair_photos, rent_taxes, rent_tax_parts, rent_houses, rent_units, rent_tenancies, rent_sms_yes, rent_agreements, rent_agreement_rents, rent_tenant_papers, coop_members, coop_groups, mosque_donations, mosque_things, school_gifts, club_gifts, club_things, committees, committee_people, meetings, meeting_points, meeting_people, meeting_decisions, mosque_public_accounts, flat_month_accounts, flat_asks, flat_meter_dues, salon_staff, salon_staff_offs, laundry_trips, salon_commission_rules, salon_commission_months, salon_commission_sheets, salon_commission_lines, salon_commission_changes, salon_commission_payments, appointments, appointment_lines, employees, employee_steps, pay_structures, pay_bonuses, pay_runs, pay_lines, pay_changes, hr_attendances, hr_attendance_changes, hr_months, hr_leaves, hr_leave_days, hr_leave_adjusts, zakat_sheets, zakat_payments, zakat_reminders, home_savings, family_year_plans, family_year_alerts, family_remits, family_remit_uses, family_month_words, home_tax_sheets, home_receipts, staff_advances, staff_advance_entries, staff_advance_changes, staff_payments, staff_payment_runs, staff_leavings, staff_leaving_lines, staff_certificates, staff_tax_cards, staff_tax_rows, staff_tax_deposits, staff_pf_members, staff_pf_rows, asset_assignments, delivery_agents, drivers, driver_guarantors, driver_papers, vehicle_duties, vehicle_incidents, vehicle_incident_photos, salon_customers, salon_customer_notes, rental_handovers, rental_handover_photos, identity_checks, identity_papers, laundry_orders, laundry_order_lines, laundry_pieces, laundry_photos, tailor_measures, tailor_orders, tailor_order_lines, tailor_pieces, tailor_consents, tailor_messages, schools, customer_sites, event_bookings, gear_hires, hotel_stays, site_deliveries, brick_sardars, brick_deals', self::G2, null, 'anonymise',
                'এনক্রিপ্ট করে রাখা হয় (M26.01); খোঁজা হয় hash দিয়ে, পর্দা আর লগে শুধু শেষ ৪ অঙ্ক। মালিক যতদিন রাখে ততদিন।', ['sms_provider', 'backup_storage'], 20],
            ['financial_records', 'হিসাবের খাতা ও স্টক', 'Books and stock', 'business_confidential', 'vouchers, voucher_lines, hatch_broods, hatch_brood_moves, hatch_runs, hatch_costs, hatch_lots, hatch_moves, hatch_sales, hatch_sale_lines, garage_vehicle_readings, garage_works, garage_job_problems, garage_job_lines, garage_job_moves, garage_bills, garage_bill_lines, garage_outside_parts, rest_sections, rest_dishes, rest_dish_sizes, rest_uses, rest_use_lines, rest_use_crumbs, rest_tables, rest_waiters, garage_mechanics, garage_job_mechanics, garage_line_mechanics, garage_commission_rules, garage_commissions, rest_orders, rest_order_lines, rest_line_bills, rest_bills, rest_bill_lines, rest_order_presses, rest_slips, rest_slip_lines, rest_markets, rest_buy_rows, rest_wastes, diag_referrers, diag_referrer_rates, diag_referrals, diag_referral_lines, diag_referral_pays, diag_reagents, diag_test_supplies, diag_reagent_uses, diag_reagent_use_lines, vet_fees, vet_bills, vet_bill_lines, diag_tests, diag_test_prices, diag_bill_money, chamber_places, edu_pay_rates, edu_pay_slips, edu_pay_lines, edu_pay_payments, edu_batches, edu_teachers, edu_days_off, edu_groups, brick_goods, brick_sortings, brick_sorting_lines, brick_sales, brick_seasons, brick_raws, brick_lots, brick_outs, furniture_goods, furniture_tallies, furniture_makes, factory_buyer_makes, furniture_order_pieces, furniture_order_changes, factory_goods, factory_boms, factory_bom_lines, factory_orders, factory_order_lines, factory_runs, factory_run_wastes, book_seasons, book_season_lines, publisher_terms, book_returns, book_return_vouchers, event_halls, event_shifts, event_hall_rents, event_packages, event_package_items, bake_goods, bake_recipes, bake_recipe_lines, bake_batches, bake_day_lines, bake_order_moves, bake_outlets, bake_outlet_prices, bake_supplies, bake_supply_papers, bake_takings, event_booking_lines, event_booking_changes, hotel_room_types, hotel_rates, hotel_rooms, hotel_room_shuts, hotel_stay_nights, hotel_stay_changes, hotel_agents, hotel_agent_stays, mfs_floats, mfs_drawers, mfs_entries, mfs_days, mfs_day_lines, mfs_commission_rates, mfs_float_rules, mfs_commissions, recharge_loads, used_phone_exchanges, sale_plan_rows, sale_plan_changes, price_changes, price_change_lines, build_quotes, build_goods, book_goods, med_details, med_returns, med_return_lines, med_return_answers, med_return_answer_lines, small_keys, book_lists, book_list_lines, school_orders, school_order_lines, school_order_moves, site_sales, phone_goods, service_centers, serial_units, serial_numbers, serial_moves, warranties, repair_faults, repair_parts, repair_moves, repair_bills, mess_costs, mess_months, rent_bills, rent_charges, flat_receipts, coop_loans, coop_loan_guarantors, coop_loan_lets, coop_loan_permits, sack_advances, sack_advance_lots, sack_advance_steps, sack_advance_permits, hotel_paper_gates, cloth_goods, cloth_variants, club_grants, club_foreign_checks, club_foreign_papers, funds, mosque_projects, community_works, club_years, free_projects, free_project_people, free_milestones, free_price_changes, free_team_people, free_team_works, free_team_earnings, free_team_runs, free_team_payments, mosque_staff, mosque_staff_rates, mosque_wages, mosque_pay_runs, mosque_payments, mosque_assets, coop_profit_shares, coop_profit_parts, coop_share_moves, coop_saving_sheets, coop_saving_rows, coop_saving_backs, free_renewals, free_renewal_steps, free_wallets, free_wallet_moves, free_withdrawals, free_rates, free_invoices, free_invoice_lines, free_receipts, free_receipt_rows, press_papers, press_machines, press_finishes, press_steps, press_job_steps, press_goods, press_uses, press_use_lines, press_outside_works, press_outside_rows, press_outside_backs, press_outside_bills, press_outside_bill_rows, con_material_papers, con_material_lines, con_cost_rows, con_bills, con_bill_lines, con_money_entries, con_bill_payments, con_deductions, con_securities, con_gang_jobs, con_gang_works, con_attendance_details, con_labour_rates, con_labour_sheets, con_wage_runs, con_wage_run_rows, con_labour_advances, laundry_bills, laundry_bill_lines, tailor_garments, tailor_bills, tailor_moves, tailor_wage_rates, tailor_wage_parts, tailor_wage_runs, tailor_wage_lines, tailor_wage_payments, work_wage_rates, work_entries, work_wage_runs, work_wage_lines, work_wage_payments, baker_wage_rates, baker_wage_shares, baker_wage_runs, baker_wage_lines, baker_wage_payments, event_teams, event_team_jobs, event_hires, event_buy_rows, event_gears, event_gear_counts, event_gear_uses, gear_hire_lines, gear_hire_backs, eid_seasons, eid_discounts, laundry_claim_payments, travel_dues, laundry_moves, laundry_move_pieces, laundry_trip_receipts, laundry_areas, quotations, challans, payment_claims, invoice_payments, ai_credit_payments, con_projects, con_project_changes, con_progress, travel_packages, travel_groups, travel_prices, travel_costs, travel_cost_backs, travel_cost_plans, travel_cost_dones, airlines, air_ticket_sales, air_tickets, air_ticket_events, livestock_units, livestock_batches, poultry_flocks, poultry_farms, fish_ponds, fish_leases, fish_lease_ponds, fish_cycles, fish_stockings, fish_stocking_rows, fish_moves, fish_move_rows, fish_choices, fish_before_links, fish_profit_choices, fish_arots, fish_sales, fish_sale_rows, fish_sale_slips, fish_sale_slip_rows, fish_sale_trades, fish_sale_costs, livestock_batch_kinds, livestock_records, livestock_trades, livestock_trade_lines, poultry_egg_moves, poultry_sales, dairy_cows, dairy_cow_photos, fat_lots, fat_buys, fat_animals, dairy_milk_days, milk_customers, milk_prices, milk_pauses, milk_deliveries, milk_round_days, milk_bills, livestock_milk_kept, care_plans, care_plan_steps, care_tasks, dairy_feedings, feed_dealers, feed_goods, mill_goods, paddy_buys, mill_runs, company_terms, company_targets, company_bonuses, dairy_breedings, farmer_farms, farmer_batches, farmer_batch_days, farmer_batch_sales, fat_sales, cold_rooms, cold_seasons, cold_rates, cold_lots, cold_places, cold_moves, cold_counts, cold_outs, cold_out_lines, cold_bills, cold_rent_lines, buyer_advances, buyer_advance_moves, ledger_entries, rentals, rental_charges, rental_rates, daily_deposit_days, daily_deposits, daily_let_offs, trips, trip_loads, trip_entries, bus_routes, bus_sheets, bus_rounds, bus_tickets, bus_costs, bus_terms, bus_owners, bus_shares, bus_share_parts, vehicle_incident_money, asset_books, asset_depreciation_terms, asset_depreciation_runs, asset_depreciation_lines, asset_disposals, asset_services, asset_service_logs, asset_readings, vehicle_jobs, vehicle_job_lines, fuel_fills, fuel_tanks, charging_vehicles, charging_rates, charging_logs, charging_bills, charging_power_bills, instalment_plans, instalment_rows, instalment_changes, stock_movements, seller_orders, shop_orders, shop_offers, coupons, coupon_uses, price_offers, price_offer_lines, qr_codes, qr_show_settings, qr_consents, qr_scans, price_talks, order_returns, order_changes, cod_records, cod_remits, cod_remit_lines, parcels, parcel_steps, seller_couriers, agent_jobs, agent_offers, agent_settlements, agent_settlement_lines, order_sms, seller_ledger_entries, seller_payments, big_listing_fees, featured_listings, featured_days, ad_orders, ad_order_payments, ad_package_orders, ad_package_payments, service_memberships, service_membership_payments, commission_invoices, year_closes, year_late_seen, bank_recons, bank_recon_lines, dues_promises, complaints, disputes, dispute_messages, online_payments, payment_holds, payment_refunds, seller_payouts, seller_payout_accounts, safe_deals, safe_deal_steps, safe_deal_holds, safe_deal_payouts, safe_deal_accounts, gateway_statements, gateway_statement_lines, service_bills, service_bill_lines, service_bill_payments, service_month_fees, service_job_books, service_book_entries, salon_plans, salon_plan_services, salon_packages, salon_package_lines, salon_package_uses, salon_cards, salon_card_terms, salon_plan_events, salon_bills, salon_bill_lines, salon_service_supplies, salon_uses, salon_use_lines, budgets, budget_alerts, book_warnings, book_warning_mutes, book_warning_looks, brick_dadons, brick_settlings, edu_fee_heads, edu_fee_rates, edu_fee_terms, edu_fee_months, edu_charges, edu_receipts, edu_receipt_lines, chamber_fee_rates, chamber_fees', self::G2, 72, 'keep_for_law',
                'লেনদেনের পরে অন্তত ৬ বছর রাখা হয় (ধরে নেওয়া, OI-20)। চালু ব্যবসার খাতা কখনো মোছা হয় না (FR-M26.06-05)।', ['backup_storage'], 30],
            ['closed_business', 'বন্ধ ব্যবসার সব ডাটা', 'All data of a closed business', 'business_confidential', null, self::G2, 72, 'delete',
                'শেষ এন্ট্রির ৬ বছর পরে, সুপার অ্যাডমিন তালিকা অনুমোদন করলে পুরো ব্যবসা একসাথে মোছা হয়। আইনি সংরক্ষণ থাকলে বাদ যায়।', ['backup_storage'], 40],
            ['location_gps', 'জমি ও খামারের GPS', 'Plot and farm GPS', 'personal', 'assets, villages', self::G2, null, 'anonymise',
                'অ্যাপ যে স্থানাঙ্ক নেয় তা শুধু হিসাবডালির নিজের ডাটাবেসে থাকে। R1-এ কোনো GPS পার্টনার নেই (FR-M26.06-09)।', [], 50],
            ['messages', 'SMS ও নোটিফিকেশন', 'SMS and notifications', 'log', 'notifications, sms_messages, mess_messages, rent_messages, chamber_messages, diag_messages, edu_messages, flat_messages, flat_notices, meeting_messages, coop_statements, coop_saving_reminders, crop_alerts, crop_alert_people, crop_alert_sms, salon_reminder_rules, salon_reminders, area_messages, area_message_people, area_message_stops, listing_viewings, shop_chats, shop_chat_messages, shop_chat_photos, ad_chats, ad_chat_messages, ad_chat_photos, safe_deal_troubles, safe_deal_photos, ad_offers, ad_chat_blocks, ad_chat_reports, ad_calls, ad_looks, ad_saves, site_messages, site_message_notes, qr_messages, qr_message_lines, qr_message_blocks, qr_message_reports, crop_photos, crop_photo_files, farm_cases, farm_case_messages, farm_case_entries, farm_case_photos, farm_knowledge_reports, driver_views, driver_notes', self::G2, 12, 'delete',
                '১ বছর পরে মোছা হয়। ফোনের লক স্ক্রিনে টাকার অঙ্ক বা ব্যক্তিগত তথ্য দেখায় না (FR-M26.06-10)।', ['sms_provider', 'push_service'], 60],
            ['otp', 'OTP কোড', 'OTP codes', 'secret', 'otp_requests', self::G2, 1, 'delete',
                'শুধু সাইন-ইন যাচাইয়ের জন্য; hash করে রাখা হয়, ৩০ দিন পরে প্রতি রাতে মোছা হয়।', ['sms_provider'], 70],
            ['ai_inputs', 'AI-তে পাঠানো লেখা ও খসড়া', 'AI inputs and drafts', 'log', 'ai_calls, ai_person_usage, ai_drafts, ai_review_items, ai_questions, ad_ai_drafts', 'সম্ভবত বাংলাদেশের বাইরে (AI সেবাদাতা); G2 সিদ্ধান্তের অপেক্ষায়', 3, 'anonymise',
                '৯০ দিন পরে লেখা আর খসড়া মুছে শুধু সংখ্যা ও খরচ রাখা হয়। শুধু মাস্ক করা লেখা যায়, শুধু পাইলট ব্যবসা আর সম্মতি দেওয়া ব্যবহারকারীর (FR-M26.06-08)।', ['ai_provider'], 80],
            ['audit_log', 'অডিট লগ', 'Audit log', 'log', 'audit_logs', self::G2, 72, 'delete',
                '৬ বছর রাখা হয়; তারপর মাসের পুরনো ভাগ মোছা হয়। মোবাইল নম্বর শুধু শেষ ৪ অঙ্কে।', ['backup_storage'], 90],
            ['sync_results', 'সিঙ্কের ফল', 'Sync results', 'log', 'sync_receipts, sync_failures, sync_conflicts, sync_device_states', self::G2, 1, 'delete',
                '৩০ দিন পরে মোছা হয়। ফোনে পাঠানো এন্ট্রির ফল মেলাতে লাগে।', [], 100],
            ['sync_changes', 'সিঙ্কের পরিবর্তনের তালিকা', 'Sync change feed', 'log', 'sync_changes, sync_tombstones', self::G2, 3, 'delete',
                '৯০ দিন পরে মোছা হয়; এর চেয়ে পুরনো ফোন পুরো ডাটা আবার নামায়।', [], 110],
            ['documents', 'ছবি ও কাগজপত্র', 'Photos and documents', 'personal', 'documents, seller_papers, imports, ai_draft_photos', self::G2, null, 'delete',
                'যে রেকর্ডের ফাইল, সেটা যতদিন আছে ততদিন; রেকর্ড মুছলে ফাইলও মোছা হয়। ব্যাকআপ থেকে যায় ব্যাকআপের মেয়াদ শেষে (M26.02)।', ['object_storage', 'backup_storage'], 120],
            // Batch 22: booking of services (M81), the providers and what buyers wrote; the shop's own words of a package of ads (M80.12).
            ['service_bookings', 'সেবা বুকিং ও সেবাদাতা', 'Service bookings and providers', 'personal', 'service_providers, service_provider_areas, service_offers, service_prices, service_rates, service_days_off, service_bookings, service_booking_asks, service_booking_photos, service_booking_steps, service_sms, service_moves, service_job_codes, service_quotes, service_quote_lines, service_provider_papers, service_provider_skills, service_board_notes, service_warranty_claims, service_warranty_photos, service_goods_lists, service_goods_lines, service_compensations, service_ratings, service_marks, service_standing_steps, service_contracts, service_contract_units, service_contract_visits, service_contract_payments, service_plans, service_offices, service_office_places, service_office_people, service_office_requests, service_office_terms, service_office_payments, service_office_entries, ad_shops', self::G2, null, 'anonymise',
                'ঠিকানা আর নম্বর সেবাদাতা দেখেন শুধু নিশ্চিত করার পরে। সমস্যার ছবি কাজের দিনের ৬ মাস পরে মোছা হয়; অ্যাকাউন্ট মুছলে ক্রেতার নাম, নম্বর, ঠিকানা আর ছবি মুছে ফেলা হয়।', ['sms_provider'], 125],
            ['export_files', 'এক্সপোর্ট ফাইল', 'Export files', 'personal', 'data_exports', self::G2, 1, 'delete',
                'ফাইল ৭ দিন পরে মোছা হয় (অ্যাডমিনের CSV ২৪ ঘণ্টা পরে); কে কখন নিল তার সারি থাকে।', ['object_storage'], 130],
            ['system_logs', 'অ্যাপের লগ ও ভুলের রিপোর্ট', 'Application logs and error reports', 'log', 'system_alerts', 'ডাটাবেস সার্ভারের বাইরে; সেবাদাতা এখনো ঠিক হয়নি (OI-140, G2)', 12, 'delete',
                'অ্যাপের লগ ৩০ দিন, অনুরোধের লগ আর ভুলের রিপোর্ট ৯০ দিন, সতর্কবার্তা ১ বছর। ব্যক্তিগত তথ্য মুছে পাঠানো হয় (FR-M26.06-11)।', ['log_store', 'error_tracking'], 140],
            ['public_lists', 'সবার জন্য খোলা তালিকা', 'Public lists', 'public', 'divisions, districts, upazilas, unions, crops, units, product_categories, location_links, location_imports', self::G2, null, 'keep_for_law',
                'এলাকা, ফসল, একক আর নীতিমালা: কারো ব্যক্তিগত তথ্য নয়, সব সময় রাখা হয়।', [], 150],
        ];

        foreach ($rows as [$key, $bn, $en, $sensitivity, $tables, $hosting, $months, $end, $basis, $partners, $sort]) {
            if ($have = DataClass::query()->where('key', $key)->first()) {
                $this->newTables($have, $tables);

                continue;
            }

            $class = DataClass::create([
                'key' => $key,
                'name_bn' => $bn,
                'name_en' => $en,
                'sensitivity' => $sensitivity,
                'tables' => $tables,
                'hosting_location' => $hosting,
                'retention_months' => $months,
                'end_action' => $end,
                'legal_basis' => $basis,
                'partners' => $partners,
                'sort' => $sort,
            ]);

            $change = new DataClassChange;
            $change->forceFill([
                'data_class_id' => $class->getKey(),
                'action' => 'created',
                'reason' => 'SRS থেকে শুরুর তালিকা (M26.06, §5.9)',
                'before' => null,
                'after' => $class->only(DataClass::TRACKED),
            ])->save();
        }

        Retention::flush();
    }

    /**
     * Tables that came with a later batch join the list of a class that is
     * there already (batch 25; before, only a new install knew them). Names
     * are only added, so what an admin wrote stays.
     */
    private function newTables(DataClass $class, ?string $tables): void
    {
        $names = fn (?string $list) => array_values(array_filter(array_map('trim', explode(',', (string) $list))));
        $missing = array_diff($names($tables), $names($class->tables));

        if ($missing === []) {
            return;
        }

        $before = $class->only(DataClass::TRACKED);
        $class->forceFill(['tables' => implode(', ', [...$names($class->tables), ...$missing])])->save();
        (new DataClassChange)->forceFill([
            'data_class_id' => $class->getKey(), 'action' => 'updated', 'reason' => 'সফটওয়্যারের নতুন অংশের টেবিল যোগ হলো', 'before' => $before, 'after' => $class->only(DataClass::TRACKED),
        ])->save();
    }
}
