<?php

// M44.02 Travellers of a travel agency. The first labels come from crud/travellers.php, the rest was added by hand (batch 27).
return [
    'title' => 'Travellers and papers',
    'singular' => 'Traveller',
    'intro' => 'Write only what the journey needs. Passport and visa numbers are kept secret; pages show the last 4 signs only.',
    'new' => 'New traveller', 'edit_title' => ':name: change', 'back' => 'Travellers and papers', 'none' => 'No traveller yet.', 'search' => 'Name, who booked, or last 4 signs of the passport', 'off_mark' => 'Not in the list',
    'filters' => ['all' => 'Everybody', 'ending' => 'Ends within 6 months', 'off' => 'Not in the list', 'old' => 'Papers no longer needed'],
    'of_party' => 'Travellers of :name', 'show_all' => 'Show everybody',
    'years' => ':n years', 'until' => 'until :date', 'ended' => 'ended on :date', 'not_written' => 'Not written', 'there' => 'Written down',
    'fields' => [
        'party_id' => 'Travels with (who books)', 'new_name' => 'Name of the new customer', 'new_mobile' => 'Mobile of the new customer', 'relation' => 'What they are to the person who books',
        'name' => 'Name (as in the passport)', 'name_bn' => 'Name (in Bangla)', 'birth_on' => 'Date of birth', 'age' => 'Age', 'sex' => 'Woman or man, as the passport says', 'nationality' => 'Nationality', 'mobile' => 'Mobile of the traveller', 'emergency_name' => 'Whom to call in need', 'emergency_mobile' => 'Their mobile',
        'passport' => 'Passport number', 'passport_issued_on' => 'Passport issued on', 'passport_until' => 'Passport valid until', 'visa_country' => 'Visa of which country', 'visa_kind' => 'Kind of visa', 'visa' => 'Visa number', 'visa_until' => 'Visa valid until',
        'vaccine_kind' => 'Which vaccine', 'vaccine_on' => 'Vaccine given on', 'vaccine_until' => 'Certificate valid until', 'hajj_prereg' => 'Hajj pre-registration number', 'hajj_tracking' => 'Hajj tracking number', 'health_note' => 'About health', 'health_agreed' => 'The traveller agreed to have this written down', 'active' => 'In the list',
    ],
    'why' => [
        'name' => 'Tickets and visas need this name. Spelt as in the passport, in capital letters.', 'name_bn' => 'To find the person easily in lists. May stay empty.', 'party_id' => 'Bookings and money are in this person\'s name. One person can have a whole family.', 'new_mobile' => 'Write a name and a mobile when the customer is not in the list.', 'relation' => 'For example: wife, father. May stay empty.',
        'birth_on' => 'Needed for tickets, visas and the price of a child. Kept secret.', 'sex' => 'Only when the visa or the ticket asks for it.', 'nationality' => 'Needed on the form of the visa.', 'mobile' => 'To reach the person on the journey. Kept secret.', 'emergency_name' => 'To tell the family when something happens.',
        'passport' => 'For visa and ticket. Kept secret; the same passport cannot be written twice.', 'passport_until' => 'To tell you before the journey when it ends too early.', 'visa' => 'Write it when the visa is there.', 'vaccine' => 'Only for journeys to a country that asks for a certificate.', 'vaccine_until' => 'Write it when it stands on the certificate. Empty means it is counted by your own rule.',
        'hajj' => 'For Hajj pilgrims only, may stay empty. There is no connection to the government\'s system.', 'health_note' => 'May stay empty. Only what a guide has to know, such as a wheelchair or medicine, and only when the traveller agrees.', 'keep' => 'Written down: :last. Leave it empty to keep it.', 'keep_plain' => 'Written down. Leave it empty to keep it.', 'drop' => 'Take the old one away', 'again' => 'For safety the numbers have to be written again.',
        'active' => 'Without the tick the person is not in lists or bookings, and nobody is reminded of the papers.',
    ],
    'sexes' => ['m' => 'M (man)', 'f' => 'F (woman)', 'x' => 'X (other)'],
    'vaccines' => ['conjugate' => 'Meningitis ACYW (conjugate)', 'polysaccharide' => 'Meningitis ACYW (polysaccharide)', 'unknown' => 'The certificate does not say which kind'],
    'sections' => ['who' => 'Who travels', 'passport' => 'Passport', 'visa' => 'Visa', 'vaccine' => 'Vaccine', 'hajj' => 'Hajj numbers', 'contact' => 'Contact', 'health' => 'Health'],
    'journeys' => ['title' => 'Papers for the journeys ahead', 'none' => 'No booking ahead. Choose a group below to see whether the papers are in order for it.', 'check' => 'For which group', 'look' => 'Look', 'no_need' => 'This journey needs no papers.', 'rule' => 'Shown by the rules you wrote. It only warns; compare with what the embassy or the airline asks now.'],
    'states' => ['ok' => 'In order', 'missing' => 'To come', 'short' => 'Look at it', 'unknown' => 'No date'],
    'papers' => [
        'names' => ['passport' => 'Passport', 'visa' => 'Visa', 'vaccine' => 'Vaccine'],
        'passport' => ['ok' => 'The passport is valid until :date.', 'missing' => 'Nothing is written about the passport. It has to be valid until :need at least.', 'short' => 'The passport is valid until :date; it should be valid until :need at least.', 'unknown' => 'The last day of the passport is not written. It has to be valid until :need at least.'],
        'visa' => ['ok' => 'The visa is valid until :date.', 'missing' => 'Nothing is written about the visa.', 'short' => 'The visa is valid until :date; the group leaves on :need.', 'unknown' => 'The last day of the visa is not written.'],
        'vaccine' => ['ok' => 'The vaccine certificate counts until :date.', 'missing' => 'Nothing is written about the vaccine. It has to be given by :need.', 'late' => 'The vaccine has to be given by :need; the day written is later.', 'short' => 'The vaccine certificate counts until :date; the group is back on :back.', 'unknown' => 'The day of the vaccine is not written.'],
    ],
    'numbers' => ['title' => 'Whole numbers', 'open' => 'See the whole numbers', 'help' => 'Each time this page is opened, who opened it and when is written down. Do not keep the numbers anywhere else.', 'agreed' => 'Agreed on :date'],
    'clear' => [
        'title' => 'Delete papers and numbers', 'help' => 'Passport, visa, vaccine, date of birth, mobiles, health and the pictures of papers are deleted for good and cannot be brought back. The name, bookings and money stay.', 'button' => 'Delete papers and numbers', 'delete' => 'Delete the traveller', 'delete_help' => 'Somebody who is in no booking and on no ticket can be deleted with the name.',
        'ahead' => 'There is a journey ahead, so the papers cannot be deleted now.', 'cleared' => 'Papers and numbers were deleted on :date.',
    ],
    'old' => ['title' => 'Papers no longer needed', 'help' => ':n months have passed since the last journey. For people without a journey it counts from the last change. Nothing is deleted by itself.', 'none' => 'There is nothing to delete now.', 'last' => 'Last journey :date', 'no_journey' => 'No journey, last change :date'],
    'done' => ['created' => ':name is saved.', 'updated' => ':name is changed.', 'cleared' => 'Papers and numbers of :name are deleted.', 'deleted' => ':name is deleted.'],
    'errors' => [
        'passport_used' => 'This passport is written down already: :name. Open that page instead of writing it again.', 'party' => 'The customer was not found. Choose again.', 'health_yes' => 'To keep something about health, tick that the traveller agreed.', 'travels_ahead' => ':name has a journey ahead. It can be deleted after the journey, or when the name is taken out of the booking.',
        'in_use' => ':name is in a booking or on a ticket, so the person cannot be deleted. You can delete the papers and numbers.', 'number' => 'Only letters and digits, please.', 'mobile' => 'Look at the number again. Write a foreign number with +.',
    ],
    'audit' => ['created' => 'Traveller added: :name', 'updated' => 'Traveller changed: :name', 'seen' => 'Whole numbers of a traveller seen: :name', 'cleared' => 'Papers and numbers of a traveller deleted: :name', 'deleted' => 'Traveller deleted: :name'],
];
