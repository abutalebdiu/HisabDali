<?php

// M76.01 May chambers keep the name and mobile of a patient: the page of the admin. By hand (batch 44).

return [
    'title' => 'Names of patients in chambers',
    'intro' => 'Here it is decided whether the chambers of doctors may keep the name and mobile of a patient. That somebody comes to a doctor at all is health data. So it is shut for everybody at the start and a chamber works with serial numbers only. To open it the opinion of a lawyer has to be written down. Also when it is open no name is written without the consent of the patient; name and mobile are encrypted, seen only with a permission of its own, and go by themselves when the months are over. There is no field for an illness, a medicine, an age or an address.',
    'sources' => 'Ask the lawyer: what the Personal Data Protection Act 2026 (bdlaws, act 1692), sections 2(21), 2(22), 5, 7, 9(1), 13(1), 17(3) and 18(1), asks of a chamber, whether the text of the consent is right, and for how many months after the last visit a name may be kept (we did not find the time in the regulations). Also whether the register with names and addresses of section 6(1) of the Medical Practice Ordinance 1982 (bdlaws, act 620) can be kept with the names here; until somebody says so the pages say that it is kept on paper.',
    'now' => 'Now',
    'state' => ['open' => 'Open', 'shut' => 'Shut'],
    'none' => 'No opinion of a lawyer is written down. So no chamber can keep a name or mobile of a patient, only serial numbers.',
    'kept' => 'Names of :n patients are kept now, all chambers together.',
    'form' => 'Write the opinion down and open',
    'form_new' => 'Write a new opinion (in place of this one)',
    'button' => 'Write it and open',
    'history' => 'All opinions so far',
    'fields' => ['lawyer' => 'Name of the lawyer', 'opinion_on' => 'Day of the opinion', 'words' => 'What it says, in your own words', 'keep_months' => 'Months after the last visit until a name is taken off', 'reason' => 'Why it is shut'],
    'help' => ['words' => 'Write no name of a patient or a chamber.', 'keep_months' => 'As many as the lawyer said. We propose no number. It counts for names that are kept already too.'],
    'shut' => ['title' => 'Shut it', 'button' => 'Shut it now', 'help' => 'No chamber can write a new name then, the names before are not shown, and no SMS goes. Names that are kept are taken off in their month, and a chamber can take them off before.'],
    'row' => ['on' => 'Opinion of :day', 'keep' => 'A name is taken off :n months after the last visit.', 'opened' => ':time, opened by :who', 'was_shut' => ':time, shut by :who: :why', 'somebody' => 'an admin'],
    'replaced' => 'A new opinion was written down',
    'done' => ['opened' => 'The opinion is written down. It is open.', 'shut' => 'It is shut.'],
    'errors' => ['needed' => 'Write ":field". It cannot be opened without it.', 'future' => 'The day of the opinion cannot be ahead.', 'months' => 'The number of months is not right.', 'reason' => 'Write a few words on why it is shut.', 'not_you' => 'You do not have the permission for this.'],
    'audit' => ['opened' => 'Names of patients in chambers opened with the opinion of a lawyer', 'shut' => 'Names of patients in chambers shut'],
    // Batch 45: a diagnostic centre has an opinion of its own; what is not here is said as above. "page" is the name of the whole page.
    'page' => 'Names of patients',
    'page_intro' => 'Chambers of doctors and diagnostic centres each need an opinion of their own. Opening one does not open the other.',
    'diagnostic' => [
        'title' => 'Names of patients in diagnostic centres',
        'intro' => 'Here the names of the tests of a bill stand beside the name of the patient, and which test it was can itself tell of an illness. So the opinion of the lawyer has to speak of that; one written for chambers does not count here. While it is shut a centre works with bill numbers only and no SMS goes. When it is open a name is written only with the consent of the patient, name and mobile are encrypted, and only who has both permissions sees tests and name together. There is no field for what a test found, an illness, an age or an address.',
        'sources' => 'Ask the lawyer: whether under the Personal Data Protection Act 2026 (bdlaws, act 1692), sections 2(21), 2(22), 5, 7, 9(1), 13(1), 17(3) and 18(1), the names of tests may be kept beside a name, whether the text of the consent of a centre is right, and for how many months after the last bill a name may be kept. Also whether the register of section 6(1) of the Medical Practice Ordinance 1982 (bdlaws, act 620), which a private laboratory has to keep too, can be kept with the names here; until somebody says so the pages say that it is kept on paper.',
        'none' => 'No opinion of a lawyer is written down. So no centre can keep a name or mobile of a patient, only bill numbers.',
        'kept' => 'Names of :n patients are kept now, all centres together.',
        'fields' => ['keep_months' => 'Months after the last bill until a name is taken off'],
        'help' => ['words' => 'Write too what it says on keeping the names of tests beside the name of a patient. Write no name of a patient or a centre.'],
        'shut' => ['help' => 'No centre can write a new name then, the names before are not shown, and no SMS goes. Names that are kept are taken off in their month, and a centre can take them off before.'],
        'row' => ['keep' => 'A name is taken off :n months after the last bill.'],
        'audit' => ['opened' => 'Names of patients in diagnostic centres opened with the opinion of a lawyer', 'shut' => 'Names of patients in diagnostic centres shut'],
    ],
];
