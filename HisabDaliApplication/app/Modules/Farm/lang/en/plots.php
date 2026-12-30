<?php

// M05.02–M05.04 Plots, lease and borga terms, paper checklist.
// Messages: SRS Part 3b M05.02 §5, M05.03 §5, M05.04 §5.
return [
    'title' => 'Plots',
    'new' => 'New plot',
    'edit' => 'Edit plot',
    'save' => 'Save',
    'back' => 'Back',
    'all' => 'All',
    'code_help' => 'The plot code is given when you save, for example PL-001.',
    'section_land' => 'Land details',
    'search_placeholder' => 'Search by name, code, mouza or dag',
    'sort_label' => 'Sort',
    'export_csv' => 'Download CSV',
    'dag' => 'Dag',
    'gps' => 'GPS',
    'gps_take' => 'I am here (GPS)',
    'as_entered' => 'Entered as: :value :unit',
    'recompute' => 'Work out with the new value',
    'recompute_all' => 'Work all out with the new value',
    'old_factor_count' => ':n plots are worked out with an old value',
    'delete_with_photos' => 'Deleting the plot also deletes its :n photos. OK?',

    'filters' => [
        'own' => 'Own',
        'lease' => 'Leased',
        'borga' => 'Borga',
        'archived' => 'Closed',
        'old_factor' => 'Old value',
    ],

    'sorts' => [
        'code' => 'Code',
        'name' => 'Name',
        'area' => 'Largest first',
    ],

    'fields' => [
        'name' => 'Plot name',
        'area_value' => 'Area',
        'area_unit' => 'Unit',
        'ownership' => 'How you farm it',
        'owner_party_id' => 'Landlord',
        'lat' => 'Latitude',
        'lng' => 'Longitude',
    ],

    'help' => [
        'name' => 'For example: north field, pond-side field',
        'area_unit' => 'Use the unit you measure in; decimals are worked out for you',
        'owner_party_id' => 'Whom you lease or sharecrop it from',
        'gps' => 'Tap while standing on the plot; optional. GPS is not in the CSV.',
    ],

    'ownership_help' => [
        'own' => 'Land in your name',
        'lease' => 'Taken for money for a set time',
        'borga' => 'Farmed for a share of the crop',
    ],

    'empty' => 'No plots yet. Tap "New plot" to add the first one.',
    'old_factor' => 'Old value: worked out at 1 :unit = :old decimals; now 1 :unit = :new decimals',
    'recompute_confirm' => ':n plots will be worked out again with the new value. Running crop cycles keep their area. OK?',
    'recomputed' => ':n plots have been worked out again',
    'area_below_use' => ':used decimals of this plot are under crop now. Making it :new decimals does not change the cycles; fix them later.',
    'over_used' => 'Land under crop is :extra decimals more than this plot. Unless two crops share it, check the plot or the cycle area.',
    'same_dag' => 'Mouza :mouza, dag :dag is also on ":name". Save if this is a different part of the same dag.',
    'land_in_use' => 'Under crop :used · planned :planned · free :free decimals',
    'recompute_skipped' => '":name": its unit has no value now, so the earlier figure stays',
    'unit_no_factor' => 'This unit\'s value is not set',

    'lease' => [
        'title' => 'Lease terms',
        'section_rent' => 'Rent',
        'section_rent_help' => 'With a rent amount you get a reminder before each payment. You can add it later.',
        'add_terms' => 'Add rent terms',
        'change_terms' => 'Change terms',
        'renew' => 'Renew',
        'return' => 'Land returned',
        'history' => 'Earlier terms',
        'next_rent' => 'Next rent: :date',
        'remind' => 'reminds :n days before',
        'period_dates' => 'Rent dates: :dates',
        'not_ready' => 'Rent reminders are not switched on yet',
        'schedule_title' => 'Lease rent – :plot',
        'schedule_title_renewed' => 'Lease rent if renewed – :plot',
        'from_required' => 'Give the lease start date to add rent terms',
        'return_before_start' => 'The return date cannot be before the lease start',

        'fields' => [
            'lease_from' => 'Lease from',
            'lease_to' => 'Lease to',
            'rent_timing' => 'Paid',
            'rent_amount' => 'Rent per payment',
            'rent_freq' => 'How often',
            'next_due_on' => 'Next payment on',
            'remind_before_days' => 'Remind days before',
            'terms_note' => 'Other terms',
            'returned_on' => 'Return date',
        ],

        'help' => [
            'next_due_on' => 'The date of the next payment by the lease periods',
        ],

        'freqs' => [
            'whole_term' => 'Once for the whole term',
            'yearly' => 'Once a year',
            'half_yearly' => 'Every six months',
            'monthly' => 'Every month',
        ],

        'timings' => [
            'advance' => 'In advance',
            'in_arrears' => 'At the end',
        ],

        'states' => [
            'running' => 'Running',
            'ending' => 'Ending',
            'ended' => 'Ended',
        ],

        'end_reasons' => [
            'renewed' => 'Ended on renewal',
            'returned' => 'Land returned',
            'ownership_changed' => 'No longer leased',
            'other' => 'Ended',
        ],

        'terms_saved' => 'Lease terms saved; next rent :date, :amount',
        'no_terms' => 'Rent terms for this plot have not been added yet',
        'due_not_period' => 'The next rent date does not fit the lease periods; choose one of: :dates',
        'ending_soon' => 'Lease ending · :plot: :date',
        'ended' => 'The lease of :plot ended on :date; renew it or return the land',
        'renewed' => 'Lease renewed: :from to :to, :amount',
        'return_confirm' => 'Land returned? Rent reminders will stop; you may archive the plot.',
        'ownership_change_confirm' => '":plot" is no longer leased? Rent reminders will stop; the old terms stay under "Earlier terms".',
        'not_in_books' => 'Leased or borga land is not your asset, so its value is not in the books',
        'whole_term_needs_end' => 'For one payment for the whole term, give the lease end date',
        'returned' => 'Land returned (:date); rent reminders stopped',
    ],

    'borga' => [
        'title' => 'Borga terms',
        'zero_share' => 'With a 0% share the landlord gets no part of the crop. OK?',
        'share_due_later' => 'The landlord\'s share shows on the crop cycle after the harvest.',
    ],

    'papers' => [
        'title' => 'Land papers',
        'missing_count' => ':n papers missing',
        'mark_absent' => 'I don\'t have this paper',
        'unmark' => 'Remove the "not available" mark',
        'absent' => 'not available',
        'absent_verbal' => 'Verbal agreement, no paper',
        'marked_absent' => '":type" marked as not available; you can add it if you get it later',
        'unmarked' => '":type" is back on the missing list',
        'latest_tax' => 'Latest land tax receipt: :date',
    ],

    'export' => [
        'code' => 'Code',
        'name' => 'Name',
        'ownership' => 'Held as',
        'owner_party' => 'Landlord',
        'area_value' => 'Area',
        'area_unit' => 'Unit',
        'area_dec' => 'Decimals',
        'mouza' => 'Mouza',
        'dag_no' => 'Dag',
        'khatian_no' => 'Khatian',
        'land_class' => 'Land level',
        'soil_type' => 'Soil',
        'irrigation_source' => 'Irrigation',
        'lease_from' => 'Lease from',
        'lease_to' => 'Lease to',
        'share_pct' => 'Landlord share (%)',
        'status' => 'Status',
    ],

    'audit' => [
        'papers_absent' => ':code: "not available" mark changed for ":type"',
        'lease_saved' => ':code: rent terms saved',
        'lease_renewed' => ':code: lease renewed',
        'lease_returned' => ':code: land returned',
        'recomputed' => ':code: worked out with the new value',
        'exported' => 'Plot list CSV (:n rows)',
    ],
];
