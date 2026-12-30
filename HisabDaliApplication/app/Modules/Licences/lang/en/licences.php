<?php

/** The usual papers of a feed shop, rice mill or cold storage (M60.05, M61.05) or brick kiln (M72.05, batch 43), or vet clinic (M78, batch 45). What a source says is looked up on 26 December 2026; nothing here is legal advice. Written by hand (batch 37). */
return [
    'title' => 'Licences and papers',
    'intro' => 'Papers that work like yours usually has. Keep the picture and the last day, and the app reminds you in time.',
    'states' => ['ok' => 'There', 'soon' => 'Ends soon', 'ended' => 'Has ended', 'no_date' => 'No last day written', 'missing' => 'Not kept yet', 'not_needed' => 'Not needed'],
    'number' => 'Number',
    'until' => 'Good until',
    'left' => ':n days left',
    'over' => 'ended :n days ago',
    'today' => 'today is the last day',
    'no_date' => 'The last day is not written. Write it on the page of the paper and you will be reminded.',
    'renew_from' => 'Renewal can be asked for from :day.',
    'renew_by' => 'By the act renewal is to be asked for by :day.',
    'open' => 'See the paper',
    'add' => 'Add',
    'renew' => 'Renew',
    'not_needed' => 'I do not need it',
    'need_it' => 'I need it',
    'away' => 'Those you said you do not need',
    'put_away' => ':paper is no longer shown. You can bring it back from the list below.',
    'needed_again' => ':paper is on the list again.',
    'reminders' => 'The app sends a word before a paper ends.',
    'all_papers' => 'Last days of all papers',
    'confirm' => 'Source: bdlaws.minlaw.gov.bd and the government rules, looked up on 26 December 2026. Please ask a lawyer or the office what the rule means for you.',
    'confirm_kiln' => 'Source: the act on bdlaws.minlaw.gov.bd and the rules on a copy, docs.sayed.app/ecr/rules (not the gazette), looked up on 29 December 2026. Please ask a lawyer or the office what the rule means for your kiln.',
    'confirm_fish' => 'Source: the hatchery act on bdlaws.minlaw.gov.bd and the act of 2020 on faolex.fao.org, looked up on 30 December 2026. Please check it: ask the district fisheries office or a lawyer what the rule means for you.',
    'law' => [
        'drug_license' => ['feed' => 'Drugs and Cosmetics Act 2023 (sections 2, 14, 15): it speaks of a licence for selling medicine, keeping it for sale or showing it; medicine for animals, birds, fish and bees is medicine too. A licence runs two years, and renewal can be asked for from 90 days before the end.',
            'clinic' => 'Drugs and Cosmetics Act 2023 (sections 2, 14, 15): it speaks of a licence for selling medicine, keeping it for sale or showing it; medicine for animals, birds, fish and bees is medicine too. If your clinic sells medicine, please ask first what you need. If it does not, press "I do not need it". A licence runs two years, and renewal can be asked for from 90 days before the end.',
            'pharmacy' => 'Drugs and Cosmetics Act 2023 (sections 2, 14, 15): it speaks of a licence for selling medicine, keeping it for sale or showing it. A licence runs two years, and renewal can be asked for from 90 days before the end.'],
        'feed_license' => ['feed' => 'Fish Feed and Animal Feed Act 2010 (section 4) and Animal Feed Rules 2013: a licence of the feed trade runs one year from the day it is given. Which kind a small retail shop needs, please ask at the Upazila Livestock Office.'],
        'agri_market_license' => [
            'mill' => 'Agricultural Marketing Act 2018 (section 7): it speaks of a licence for millers; a miller in this act is a mill with at least 10 workers. How long it runs and what it costs, please ask at the office of the Department of Agricultural Marketing.',
            'storage' => 'Agricultural Marketing Act 2018 (sections 6, 13): it speaks of a licence for running a store or cold storage as a business, asked for from the Director General of the Department of Agricultural Marketing, and shown at an inspection. How long it runs and what it costs, please ask at the office.',
        ],
        'kiln_license' => ['kiln' => 'Brick Manufacturing and Brick Kilns Establishment (Control) Act 2013 (sections 4, 9): it speaks of a licence of the Deputy Commissioner for a kiln, and of an environmental clearance before it is asked for. A licence runs three years from the day it is given; renewal is to be asked for at least 30 days before the end. To leave time, the app sends its first word 60 days before.'],
        'environment_clearance' => ['kiln' => 'Write the date that stands on the clearance. By the Environment Conservation Rules 2023 (rule 20) a clearance runs one year in the orange and red classes, two in the yellow and five in the green, from the day it is given. In which class a kiln stands, please ask at the office of the Department of Environment.'],
        // Batch 47 (M85.05).
        'fish_hatchery_registration' => ['hatchery' => 'Fish Hatchery Act 2010: nobody may set up or run a hatchery for business without registration (section 5). The district fisheries officer gives the registration (section 4(1)). It has to be renewed every year, at least 30 days before a year from the day of registration is over (section 4(4)). No fry other than those approved in the registration certificate may be made (section 9). No hybridising without permission (section 6), and no inbreeding in induced breeding (section 7). The hatchery must be able to say which substances it uses and where they came from (section 12(2)); the page of each round has that list.'],
        'fish_farm_registration' => ['fish_farm' => 'Fish and Fish Products (Inspection and Quality Control) Act 2020: the owner of a fish farm takes a registration of the farm (section 15); fish of a farm without it may not be exported (section 15(2)). Medicines and chemicals that are banned may not be used in a fish farm (section 16); which ones they are, please ask at the fisheries office.'],
    ],
    // Batch 46 (M83.05): selling medicine online, on the page of a pharmacy.
    'online' => [
        'shut' => 'Selling medicine online is shut for now', 'open' => 'The way to offer medicine online is open',
        'why' => 'Selling in the shop is not touched by this. Medicine can be put on the market of HisabDali only when both of these are there.',
        'legal' => ['no' => 'HisabDali opens this part after the legal permission has been checked. It is not open yet.', 'yes' => 'HisabDali has opened this part.'],
        'licence' => ['no' => 'Your drug licence has to be handed in and checked by HisabDali.', 'yes' => 'Your checked drug licence is in force.'],
        'send' => 'Licences of the online shop', 'name' => 'Medicine does not go online under another name or in another category either. To offer a thing like a thermometer online, first write on the medicine list that it is no medicine.',
    ],
    'audit' => ['not_needed' => 'Said that a paper is not needed: :paper', 'needed' => 'A paper is on the list again: :paper'],
];
