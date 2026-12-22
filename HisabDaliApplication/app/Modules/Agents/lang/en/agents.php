<?php

// M19.05 Delivery agents: words in English. Added by hand (batch 17).

return [
    'title' => 'Delivery agents',
    'states' => ['waiting' => 'To be checked', 'active' => 'Working', 'paused' => 'Paused', 'stopped' => 'Stopped', 'refused' => 'Not accepted'],
    'link' => ['apply' => 'Earn as a delivery agent', 'applied' => 'My application as a delivery agent', 'work' => 'My delivery work'],
    'papers' => ['photo' => 'Your own photo', 'nid_front' => 'Front of the NID', 'nid_back' => 'Back of the NID'],
    'transports' => ['foot' => 'On foot', 'bicycle' => 'Bicycle', 'motorcycle' => 'Motorcycle', 'van' => 'Rickshaw or van', 'pickup' => 'Pickup truck'],
    'days' => ['sat' => 'Sat', 'sun' => 'Sun', 'mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri'],
    'fields' => [
        'name' => 'Name (as on the NID)', 'nid' => 'NID number', 'birth_date' => 'Date of birth', 'relative_name' => 'Name of somebody close to you', 'relative_mobile' => 'Their mobile', 'transport' => 'How you travel',
        'days' => 'Which days', 'from_time' => 'From', 'to_time' => 'Until', 'district' => 'District', 'zones' => 'Where you will work', 'upazila' => 'Upazila', 'unions' => 'Only these unions', 'note' => 'Anything else to say',
        'reason' => 'Reason', 'cash_limit' => 'Most cash in hand', 'jobs_limit' => 'Most jobs at a time', 'mobile' => 'Mobile', 'applied_at' => 'Applied', 'hours' => 'Hours', 'agree' => 'I have read the rules and will keep them',
    ],
    'apply' => [
        'intro' => 'Fetch goods from shops in your area, hand them to buyers and earn a fee for each order. HisabDali checks who you are and lets you know.',
        'who' => 'Who you are', 'where' => 'Where and when', 'pictures' => 'Pictures',
        'nid_help' => 'Your NID number and pictures are kept private. Sellers and buyers do not see them.',
        'nid_saved' => 'The number ••••:last4 is saved. Leave it empty unless it changes.',
        'relative_help' => 'We call them when we cannot reach you.',
        'picture_help' => 'A clear picture on which the words can be read.', 'picture_have' => 'We have the earlier picture. Leave it empty unless it changes.', 'see' => 'View',
        'zones_help' => 'Choose both the upazilas where you fetch goods and those where you bring them. Leave the unions empty if you go everywhere, else write their names with commas.',
        'rules' => 'Rules for agents', 'send' => 'Send the application', 'again' => 'Send again',
        'waiting' => 'We have your application :number. You will hear when it is checked. If something is wrong, correct it below and send it again.',
        'refused' => 'Your application was not accepted. Reason: :why. You can correct it and send it again.',
    ],
    'me' => ['title' => 'My details', 'intro' => 'Days, hours and transport are yours to change. Ask HisabDali for another area or limit.', 'area' => 'Your area', 'limits' => 'You may have at most :cash in hand and :jobs jobs at a time.'],
    'done' => [
        'applied' => 'The application is sent. You will hear when it is checked.', 'changed' => 'Your details are changed.', 'resting' => 'No new jobs come for now.', 'working' => 'New jobs come from now on.',
        'approved' => 'Accepted as an agent. They have been told.', 'limits' => 'Area and limits are changed.', 'refuse' => 'The application is turned down.', 'pause' => 'The work is paused.', 'resume' => 'They can work again.', 'stop' => 'The agent is stopped.',
    ],
    'errors' => [
        'off' => 'The delivery agent service is off now.', 'already' => 'You are an agent already (:state).', 'state' => 'This cannot be done now. State: :state.', 'photo' => 'The picture cannot be read. Give a JPG or PNG.', 'paper_missing' => 'Give this picture: :paper.',
        'too_young' => 'You must be at least :age years old.', 'nid_used' => 'Another agent works with this NID.', 'no_zone' => 'Choose at least one upazila.', 'too_many_unions' => 'That is too many unions. Leave it empty for all of them.',
        'own_mobile' => 'Give the number of somebody close to you, not your own.', 'same_sides' => 'The same picture was given for the front and the back.', 'nid' => 'An NID number has :lengths digits.', 'agree' => 'Read the rules and tick the box.', 'reason' => 'Write the reason.', 'fee_order' => 'A longer way cannot cost less than a shorter one.',
        'open_job' => 'An agent is already asked for this order or has it.', 'nobody' => 'No agent is free in this area now.', 'not_free' => 'This agent cannot take the job now. Choose somebody else.',
        'job_state' => 'The job is not in this state any more. Open the page again.', 'offer_over' => 'The job is gone. Its time is over or somebody else took it.',
        'more_not_active' => 'Your work is paused now.', 'more_deleting' => 'You asked to delete your account. Cancel that first to take new jobs.', 'more_weight' => 'The goods are too heavy for your transport.', 'more_jobs' => 'Finish the jobs you have first.', 'more_late' => 'You have had sellers\' money too long. Hand it over first.', 'more_cash' => 'You would have more cash than allowed. Hand money over first.',
        'fetch_wrong' => 'The code is not right. Ask the seller again.', 'fetch_locked' => 'The code was wrong too often. Ask the seller to take a new one.', 'photo_needed' => 'Without a code, give a picture of the goods at the door.', 'books' => 'It could not be written in the seller\'s books: :why Please tell the seller.',
        'order_gone' => 'The money of one order is not with you any more, or was written before. Open the page again.', 'pick_orders' => 'Tick the orders the money is of.', 'no_set_off' => 'This seller does not let you take your fee off the money.', 'fee_gone' => 'One fee was counted before. Open the page again.',
        'fee_over_cash' => 'The fees are more than the money. Choose fewer fees.', 'pick_fees' => 'Tick the fees you paid.', 'too_many' => 'At most :max at once.', 'settlement_state' => 'This cannot be changed any more. State: :state.',
        'came_more' => 'It says :said. If you got more, ask the agent to write it again.', 'why_less' => 'Write why it is less.', 'fee_heading' => 'Choose the expense heading for the fees.', 'order_changed' => 'The money of order :number has changed since. Ask the agent to write it again.',
        'no_cash' => 'There is no money to hand over.', 'no_fees' => 'No fee is due.',
    ],
    'admin' => [
        'intro' => 'People who bring sellers\' goods to buyers. Compare name, number and date of birth with the pictures of the NID before you approve.', 'off' => 'The service is off now. Switch it on in the settings.', 'settings' => 'Settings', 'search' => 'Name, number or mobile', 'empty' => 'Nobody here.',
        'columns' => ['agent' => 'Agent', 'area' => 'Area', 'work' => 'Work', 'cash' => 'Cash in hand', 'applied' => 'Applied'], 'work' => 'Delivered :delivered, came back :returned, now :open', 'late' => 'Late',
        'same_nid' => 'Other applications have this NID:', 'papers' => 'Pictures', 'check' => 'Compare name, number and date of birth with the pictures.', 'approve' => 'Approve', 'approve_help' => 'Say where they work and how much money and how many jobs they may have at a time.', 'approve_do' => 'Accept as an agent',
        'limits' => 'Area and limits', 'limits_do' => 'Save', 'decision' => 'Decision', 'decide' => 'Decide', 'decisions' => ['refuse' => 'Turn the application down', 'pause' => 'Pause for a while', 'resume' => 'Let them work again', 'stop' => 'Stop for good'], 'decide_help' => 'The agent reads the reason. Jobs and money in hand can still be finished.',
        'reveal' => 'See the whole NID number', 'history' => 'What happened', 'jobs' => 'Last jobs', 'no_jobs' => 'No job yet.', 'money' => 'Money', 'held' => 'Sellers\' money in hand', 'late_cash' => 'Late of it', 'fees' => 'Fees to get', 'limit' => 'Limit', 'settlements' => 'Money handed over', 'no_settlements' => 'No money was handed over yet.', 'short' => ':amount less',
    ],
    'actions' => ['applied' => 'Applied', 'changed' => 'Changed own details', 'approved' => 'Approved', 'limits' => 'Area and limits changed', 'refuse' => 'Turned down', 'pause' => 'Paused', 'resume' => 'Working again', 'stop' => 'Stopped', 'deleted' => 'Account deleted'],
    'settings' => [
        'title' => 'Settings for delivery agents', 'intro' => 'While it is off nobody can apply and sellers cannot choose an agent; jobs and money already begun can be finished. After how many days cash is late is in the settings for money with couriers.',
        'on' => 'The service is on', 'start' => 'Starts at :value', 'only_super' => 'Only a super admin can change this.', 'saved' => 'The settings are saved.', 'rules_help' => 'After a change, new applicants agree to the new rules.', 'late_link' => 'When money is late',
        'fields' => [
            'offer_hours' => 'Time to answer an offer (hours)', 'fetch_hours' => 'Time to fetch the goods (hours)', 'cash_limit' => 'Most cash in hand (starting value)', 'jobs_limit' => 'Most jobs at a time (starting value)',
            'fee_union' => 'Fee in the same union (taka)', 'fee_upazila' => 'Fee in the same upazila (taka)', 'fee_district' => 'Fee in the same district (taka)', 'free_kg' => 'No extra up to (kg)', 'per_kg' => 'For each kg above it (taka)', 'back_percent' => 'Percent of the fee when goods come back',
            'confirm_days' => 'Days until a reminder to confirm money', 'min_age' => 'Lowest age', 'max_zones' => 'Most upazilas for one agent', 'rules_bn' => 'Rules (Bangla)', 'rules_en' => 'Rules (English)', 'enabled' => 'The service is on',
        ],
    ],
    'audit' => [
        'settings' => ':count settings for delivery agents changed', 'applied' => 'Application :number as a delivery agent', 'changed' => 'Agent :number changed their details', 'approved' => 'Agent :number approved', 'limits' => 'Area and limits of agent :number changed',
        'refuse' => 'Application of agent :number turned down', 'pause' => 'Agent :number paused', 'resume' => 'Agent :number working again', 'stop' => 'Agent :number stopped', 'deleted' => 'Personal data of agent :number deleted',
        'revealed' => 'The whole NID number of agent :number was seen', 'paper_viewed' => 'A picture of agent :number was seen: :paper', 'photo_viewed' => 'The picture at the door of order :number was seen', 'exported' => 'Agent :number downloaded their income',
    ],
    'rules_start' => <<<'TEXT'
## Goods
- Type the seller's code when you get the goods. From then on you are responsible for them.
- Do not open the packet. Tell the seller at once when it is broken or wet.
- Type the buyer's code after they have the goods in hand. Do not ask for the code by phone.

## Money
- Take only the amount shown on the page from the buyer, nothing more.
- The money is the seller's. Hand it over in time and write it in HisabDali.
- Above your limit, or when money is late, no new jobs come.

## Buyers' data
- A buyer's name, address and mobile are for this job only. Give them to nobody and do not keep them.
- Be polite to buyers and sellers.

If you do not keep the rules, your work can be paused or stopped.
TEXT,
];
