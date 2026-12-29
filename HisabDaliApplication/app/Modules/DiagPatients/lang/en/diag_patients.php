<?php

// M77 Patients of a diagnostic centre: only the words that differ from those of a chamber (lang chamber_patients; PatientHouses::say), and the choice of a patient on the form of a bill
// ("choose"). By hand (batch 45). consent.text is a draft for a lawyer.

return [
    'intro' => 'Only name and mobile, with the consent of the patient. Which tests stands on the bill. Only who has both permissions sees them together.',
    'none' => 'No name of a patient is written yet. A name can be written while making a bill too.',
    'closed' => 'Names and mobile numbers of patients cannot be kept now, the work goes by bill number only. Who has which test is health data (Personal Data Protection Act 2026), so a lawyer looks at it first.',
    'register' => 'The law (Medical Practice Ordinance 1982, section 6(1)) asks a private laboratory too for a register with names and addresses of patients. Keep it on paper until a lawyer says otherwise.',
    'wiped_words' => 'Name and mobile were taken off on :day. Bills and money stay with the number.',
    'give_bill' => 'New bill',
    'visits' => 'Bills',
    'no_visits' => 'No bill yet.',
    'done' => ['added' => 'The patient is written down.'],
    'wipe' => ['words' => 'Name and mobile go for good and cannot be brought back. Bills and money stay with the number. Papers that still wait are then handed over by the number of the receipt.'],
    'choose' => [
        'title' => 'Patient (can be left out)', 'nobody' => 'Without a name, bill number only', 'none' => 'Nobody was found.', 'search' => 'Mobile, name or patient number',
        'new' => 'New patient', 'add' => 'Write the name down', 'shut' => 'Names of patients cannot be kept now. Bills go by number.',
    ],
    'consent' => [
        'short' => 'Tell the patient: name and mobile are kept for the bill, the receipt and handing over the papers, and the tests on the bill stand beside the name. Only the people of the centre who do this work see them, and the name is taken off on any day the patient asks for it.',
        'yes_data' => 'The patient agrees that name and mobile, and the tests of the bill beside them, are kept', 'yes_sms' => 'Agrees to an SMS when the papers are ready too',
        'kinds' => ['data' => 'Keeping name, mobile and the tests of a bill together', 'sms' => 'SMS that the papers are ready'],
        'sign_office' => 'For the centre',
        'text' => [
            'start' => ':place wants to keep the following for its bills, receipts and the handing over of papers. Read it before you sign and ask when something is not clear.',
            'what' => 'Your name, mobile, a patient number, the days on which you came, the tests on your bills, what you paid, and whether the papers are ready or handed over. Which test you had is health data too. What a test found, an illness, medicine, age or address is not written here.',
            'why' => 'To give a bill and a receipt, to hand your papers to the right person and to call you when needed. For nothing else.',
            'long' => 'Name and mobile go by themselves :n months after the last bill. After that the bills and the accounts stay with a number only, and nobody can tell whose they were.',
            'who' => 'The people of the centre who do this work, nobody else. The doctor who sent you gets neither your name nor your tests in any account. It is kept in the accounting software HisabDali, where name and mobile are encrypted. If you agree to SMS, the mobile number goes to the company that sends them; the name and the tests do not.',
            'back' => 'This consent can be taken back at any time, all of it or only the part on SMS: at the centre, in writing or by phone. What was done before stays right. When the consent to keep the name is taken back, name and mobile are taken off and no bill can be matched to you any more.',
            'rights' => 'You can see what is written and have mistakes put right. You can have your tests without agreeing too; then only a bill number is kept.',
        ],
    ],
    'errors' => ['known' => 'Patient no. :n has this name and mobile already. Search and choose that one. Tick the box if it is another person.'],
];
