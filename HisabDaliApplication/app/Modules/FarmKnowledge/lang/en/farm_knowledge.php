<?php

// M27.03 Checked entries about diseases and pests. Added by hand (batch 25).

return [
    'title' => 'Diseases and pests',
    'intro' => 'Compare the signs. Only entries that one person wrote and a farm expert checked are here. The entries themselves are in Bangla.',
    'subjects' => ['crop' => 'Crops', 'animal' => 'Animals and birds', 'fish' => 'Fish'],
    'kinds' => ['disease' => 'Disease', 'pest' => 'Pest', 'nutrient' => 'Lack of nutrients', 'weather_harm' => 'Harm by weather', 'other' => 'Other'],
    'animals' => ['cow' => 'Cow', 'buffalo' => 'Buffalo', 'goat' => 'Goat', 'sheep' => 'Sheep', 'hen' => 'Hen', 'duck' => 'Duck', 'pigeon' => 'Pigeon', 'other' => 'Other animal or bird'],
    'parts' => [
        'leaf' => 'On the leaves', 'stem' => 'On the stem or branches', 'root' => 'On the roots or tubers', 'flower' => 'On the flowers or ears', 'fruit' => 'On the fruit or grain', 'whole' => 'On the whole plant or field',
        'behaviour' => 'Moving and eating', 'mouth' => 'Mouth and nose', 'skin' => 'Skin, feathers or hair', 'leg' => 'Legs and hooves', 'dung' => 'Dung', 'breath' => 'Breathing', 'yield' => 'Milk or eggs',
        'swimming' => 'How they swim', 'body' => 'On the body and fins', 'gill' => 'On the gills', 'water' => 'Water of the pond',
    ],
    'month' => [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'states' => ['draft' => 'Draft', 'in_check' => 'Being checked', 'published' => 'Published', 'due' => 'To be checked again soon', 'outdated' => 'Old, being checked', 'withdrawn' => 'Taken down', 'replaced' => 'Earlier version'],
    'units' => ['ml' => 'ml', 'gram' => 'g', 'kg' => 'kg', 'litre' => 'litres', 'piece' => 'pieces'],
    'per' => [
        'litre_water' => 'litre of water', 'decimal' => 'decimal', 'bigha' => 'bigha (33 decimals)', 'acre' => 'acre', 'hectare' => 'hectare', 'kg_seed' => 'kg of seed',
        'kg_weight' => 'kg of body weight', 'animal' => 'animal or bird', 'kg_feed' => 'kg of feed', 'decimal_foot' => 'decimal and foot of depth',
    ],
    'dose_line' => ':dose :unit per :per',
    'times' => 'At most :count times',
    'gap' => ':days days apart',
    'days' => ':days days',
    'wait_for' => ['wait_harvest' => 'No harvest after it for', 'wait_catch' => 'No catching of fish after it for', 'wait_milk' => 'Milk not to be drunk or sold for', 'wait_meat' => 'Not to be slaughtered for meat for', 'wait_eggs' => 'Eggs not to be eaten or sold for'],
    'when' => 'When it comes most',
    'treatments' => 'Medicine and other treatment',
    'treatments_help' => 'First do what can be done without medicine. Read the packet too; when the dose is not the same, ask the agriculture or livestock office.',
    'dose_hidden' => 'This entry is being checked again, so medicine and doses are not shown now.',
    'not_registered' => 'Known as not registered in the country, so no dose is shown.',
    'no_dose' => 'No dose is written yet.',
    'old' => 'Old entry, being checked again. You can compare the signs, but ask an expert about medicine.',
    'photo_by' => 'Picture: :name',
    'checked_by' => 'Checked by :name, :post, on :date',
    'fields' => [
        'subject' => 'What it is about', 'kind' => 'Kind', 'crop_ids' => 'Which crops', 'animal_kinds' => 'Which animals', 'name_bn' => 'Name (Bangla)', 'name_en' => 'Name (English)', 'local_names' => 'Names used by people',
        'signs' => 'Signs', 'looks_like' => 'What it is mixed up with', 'months' => 'In which months', 'weather' => 'In what weather', 'first_steps' => 'What to do first (without medicine)', 'prevention' => 'So that it does not come again',
        'see_somebody' => 'When to see somebody at once', 'sources' => 'Sources', 'treatments' => 'Medicine and other treatment', 'photos' => 'Pictures', 'crops' => 'Crops', 'change_note' => 'What was changed this time',
    ],
    'source' => ['org' => 'Organisation', 'title' => 'Name of the book, page or guide', 'year' => 'Year', 'url' => 'Link (if any)', 'open' => 'Open'],
    'treatment' => [
        'is_medicine' => 'What it is', 'ingredient' => 'Active ingredient (not the brand)', 'group_name' => 'Group of the medicine', 'dose' => 'Dose', 'dose_from' => 'Dose', 'dose_to' => 'Up to (if any)', 'dose_unit' => 'Unit', 'dose_per' => 'Per what',
        'water_litre' => 'Litres of water for land', 'water_per' => 'For how much land', 'times_max' => 'How often at most', 'gap_days' => 'Days between', 'wait_harvest' => 'Days to wait before harvest or catch', 'wait_milk' => 'Days to wait for milk',
        'wait_meat' => 'Days to wait for meat', 'wait_eggs' => 'Days to wait for eggs', 'safety' => 'Safety', 'registered' => 'Registered in the country',
    ],
    'medicine' => ['1' => 'Medicine', '0' => 'No medicine (such as fertilizer)'],
    'yes_no' => ['1' => 'Yes, registered', '0' => 'No'],
    'photo' => ['photo' => 'Picture', 'caption' => 'What the picture shows', 'taken_by' => 'Who took it', 'right' => 'Right to use it', 'right_note' => 'About the permission or licence'],
    'rights' => ['own' => 'Taken for HisabDali', 'permission' => 'Written permission of whoever took it', 'open' => 'Open licence for everybody'],
    'step' => ['checker_name' => 'Name of the checker', 'checker_post' => 'Post and organisation', 'back_note' => 'What has to be mended', 'reason' => 'Reason', 'sure' => 'box about comparing'],

    'panel' => [
        'mine' => 'Crops on my land', 'crop' => 'Choose another crop', 'all_crops' => 'All crops', 'all_kinds' => 'All kinds', 'all_animals' => 'All animals', 'search' => 'Type a sign or a name', 'search_hint' => 'Such as: brown spots on leaves',
        'none_yet' => 'The experts are still writing. Entries show here once they are checked.', 'none_found' => 'No checked entry fits this choice. Try other words or look at all crops.', 'office' => 'If it is urgent, go to your upazila agriculture office or livestock office.',
        'show_all' => 'Show all', 'open' => 'Compare the signs', 'print' => 'Print', 'ask_title' => 'Still not sure?', 'ask' => 'Ask an expert', 'printed' => 'Printed on :date',
    ],
    'reckon' => [
        'title' => 'How much my land needs', 'plot' => 'My land', 'plot_none' => 'Choose land', 'area' => 'Or type the size of the land (decimals)', 'button' => 'Work it out', 'land' => 'For :area decimals of land', 'medicine' => 'Medicine', 'water' => 'Water', 'sum' => 'The sum',
        'wrong' => 'Type the size of the land in decimals, such as 33 or 12.5.', 'note' => 'Worked out from the checked dose above. Do not give more than this.', 'no_fit' => 'The dose of this treatment is not told for a size of land, so it cannot be worked out.',
    ],
    'report' => ['title' => 'Is something wrong here?', 'help' => 'Write what seems wrong. Those who write the entries will look at it.', 'text' => 'What is wrong', 'send' => 'Tell them', 'note' => 'What was done', 'done' => 'Looked at'],

    'admin' => [
        'title' => 'Farm knowledge', 'intro' => 'One person writes, another checks and publishes. A published entry is changed only by a new version.', 'new' => 'New entry', 'edit' => 'Write the draft', 'nav_list' => 'Entries', 'nav_reports' => 'Told by farmers', 'nav_settings' => 'Rules',
        'empty' => 'Nothing here.', 'version' => 'Version :version', 'check_on' => 'Check again on :date', 'open_reports' => ':count reports of something wrong', 'all_subjects' => 'All subjects',
        'form_help' => 'A draft can be kept at any time. Write a dose only in the table of treatments, not among other words. Do not write what you are not sure of.', 'crop_help' => 'For crops choose at least one.', 'animal_help' => 'For animals choose at least one.',
        'local_help' => 'Put commas between them. A farmer finds the entry by these names too.', 'signs_help' => 'In plain words, what a farmer sees. Leave out the boxes you do not need.', 'signs_for' => 'For :subject', 'rows_help' => 'Empty rows are not kept. For more rows save once and open it again.',
        'treatments_help' => 'Write exactly what the source says. A bigha here is 33 decimals. Leave it empty when there is no treatment.', 'row' => 'Number :number',
        'as_farmer' => 'As the farmer sees it', 'missing' => 'Needed before it can be sent to be checked', 'send' => 'Send to be checked', 'delete' => 'Delete the draft', 'edit_button' => 'Write or change', 'check_title' => 'Check it', 'check_help' => 'Compare every word and dose with the source. Farmers will see your name and post.',
        'sure' => 'I compared it with the source and it is right', 'publish' => 'Checked, publish it', 'own' => 'You wrote in this version, so somebody else has to check it.', 'back' => 'Give it back', 'take_back' => 'Take it back', 'back_note' => 'Given back because: :note',
        'recheck_title' => 'Check again', 'recheck_help' => 'Use this when you compared it again and no word changes. To change something write a new version.', 'recheck' => 'Compared, it is still right', 'new_version' => 'Write a new version', 'withdraw_title' => 'Take it down', 'withdraw_help' => 'It is hidden from farmers at once.',
        'withdraw' => 'Take it down now', 'withdrawn' => 'Taken down by :name on :date. Reason: :reason', 'versions' => 'All versions', 'changed' => 'Changed: :fields', 'written_by' => 'Written by :name', 'photos_help' => 'No pictures in which a person or a home can be recognised, and none without the right to use them.', 'photo_add' => 'Add the picture', 'photo_remove' => 'Remove',
        'reports_new' => 'New', 'reports_done' => 'Looked at', 'reports_empty' => 'Nobody has told of anything wrong.', 'done_by' => ':name, :date', 'view_only' => 'You may not change this.', 'treatment_missing' => 'Missing: :fields',
    ],
    'missing' => ['crops' => 'At least one crop', 'animals' => 'At least one animal or bird', 'signs' => 'At least one sign', 'first_steps' => 'What to do first (without medicine)', 'see_somebody' => 'When to see somebody at once', 'sources' => 'A source with organisation, name and year', 'change_note' => 'What was changed this time', 'treatments' => 'All fields of a treatment: dose, unit, how often, days to wait, safety, registration'],
    'settings' => [
        'title' => 'Rules of the farm knowledge', 'intro' => 'When entries are checked again, and how many pictures and reports are taken.', 'only' => 'Only those who check entries can change these.',
        'fields' => ['check_months' => 'Check again after so many months', 'remind_days' => 'Remind so many days before', 'photos_max' => 'Most pictures of one entry', 'reports_a_day' => 'Reports a day from one business'],
        'help' => ['check_months' => 'After the day the entry says "Old, being checked" and its doses are hidden. A new time counts from the next check.'],
    ],
    'errors' => [
        'not_draft' => 'Only a draft can be changed or deleted. Write a new version of a published entry.', 'changed_meanwhile' => 'Somebody else changed this draft in between. Open the page again and look at their words.', 'missing' => 'Some fields are still missing.', 'not_in_check' => 'It is not waiting to be checked now.',
        'own_entry' => 'Nobody checks what they wrote themselves. Somebody else has to check it.', 'checker' => 'Type the name and post of the checker.', 'not_shown' => 'It is not shown to farmers now.', 'gone' => 'The entry is gone.', 'photo' => 'The picture could not be read. Choose another one (JPG, PNG or WEBP).', 'photos_max' => 'This entry can take no more pictures.',
        'dose_in_words' => 'No dose may be written here. Write it in the table of treatments.', 'dose_order' => 'The second dose must be larger than the first.', 'right_note' => 'Write whose permission or which licence it is.', 'reports_a_day' => 'You have told us :count times today. You can write again tomorrow.',
    ],
    'done' => [
        'created' => 'The draft is kept. Now add pictures, look at it and send it to be checked.', 'saved' => 'The draft is saved.', 'deleted' => 'The draft is deleted.', 'photo' => 'The picture is added.', 'photo_gone' => 'The picture is removed.', 'sent' => 'Sent to be checked.', 'given_back' => 'It is a draft again.', 'published' => 'Published. Farmers can see it now.',
        'rechecked' => 'The new check is written down.', 'withdrawn' => 'Taken down. Farmers cannot see it any more.', 'reported' => 'Thank you. Those who write the entries have been told.', 'report_done' => 'Marked as looked at.', 'settings' => 'The rules are saved.',
    ],
    'audit' => [
        'created' => 'Draft of farm knowledge: :name', 'updated' => 'Draft of farm knowledge changed: :name (version :version)', 'sent' => 'Sent to be checked: :name (version :version)', 'given_back' => 'Back to draft: :name (version :version)', 'published' => 'Checked and published: :name (version :version)', 'rechecked' => 'Checked again: :name (version :version)',
        'withdrawn' => 'Taken down: :name (version :version)', 'version_started' => 'New version started: :name (version :version)', 'deleted' => 'Draft deleted: :name (version :version)', 'outdated' => 'Past the day to check: :name (version :version)', 'report_done' => 'A farmer\'s report was looked at: :name', 'settings' => ':count rules of farm knowledge changed',
    ],
    'notice' => [
        'sent' => ['title' => 'Farm knowledge to be checked', 'body' => ':name: compare it with the source, then publish it or give it back.'],
        'given_back' => ['title' => 'Farm knowledge came back', 'body' => ':name: look what has to be mended and send it again.'],
        'reported' => ['title' => 'A farmer told of something wrong', 'body' => ':name: a farmer says something is wrong.'],
        'soon' => ['title' => 'Farm knowledge to be checked again soon', 'body' => ':count entries have to be checked again soon.'],
        'outdated' => ['title' => 'Farm knowledge is out of date', 'body' => ':count entries are past their day to be checked. Farmers do not see the doses now.'],
    ],
];
