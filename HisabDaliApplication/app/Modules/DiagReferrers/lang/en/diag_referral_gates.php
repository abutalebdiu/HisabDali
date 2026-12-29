<?php

// M77.03 May diagnostic centres reckon money for referring doctors: the page of the admin. By hand (batch 45).

return [
    'title' => 'Money of referring doctors',
    'intro' => 'Here it is decided whether a diagnostic centre can keep an account of money given to doctors for sending patients. At the start it is shut for everybody: a centre can only write which doctor sent somebody, and money is not mentioned anywhere. To open it, the opinion of a lawyer has to be written down.',
    'code' => 'The code of the doctors (BMDC, Code of Professional Conduct, Etiquette and Ethics, 4.3.1) says that a doctor shall not offer to, or accept from, anybody money or another benefit for sending patients for advice, tests or treatment. Diagnostic laboratories are named there.',
    'code_link' => 'See the code (BMDC)',
    'law' => 'We did not find whether a law calls it a crime. An opinion piece in the Dhaka Tribune (20 November 2026) says too that no statute expressly makes it one, but that the BMDC code forbids it. Whether this money may be given at all, a lawyer has to say.',
    'ask' => 'Ask the lawyer: may a centre give this money, on which conditions, and has tax to be taken off at the source.',
    'now' => 'Now',
    'state' => ['open' => 'Open', 'shut' => 'Shut'],
    'none' => 'No opinion of a lawyer is written down. So no centre can set a rate or reckon money for a doctor.',
    'centres' => 'So far :n centres have written such an account.',
    'form' => 'Write the opinion of the lawyer and open it',
    'form_new' => 'Write a new opinion (in place of the last one)',
    'button' => 'Write and open',
    'history' => 'All earlier opinions',
    'fields' => ['lawyer' => 'Name of the lawyer', 'opinion_on' => 'Day of the opinion', 'words' => 'What the opinion says, in your own words', 'reason' => 'Why you shut it'],
    'help' => ['words' => 'Do not write the name of a doctor or a centre.'],
    'shut' => ['title' => 'Shut it', 'button' => 'Shut it now', 'help' => 'Then no centre can reckon anything new. What was written as owed before can still be seen, given or taken back.'],
    'row' => ['on' => 'opinion of :day', 'opened' => ':time, opened by :who', 'was_shut' => ':time, shut by :who: :why', 'somebody' => 'an admin'],
    'replaced' => 'A new opinion was written',
    'done' => ['opened' => 'The opinion is written down and it is open.', 'shut' => 'It is shut.'],
    'errors' => ['needed' => '":field" has to be written. It cannot be opened without it.', 'future' => 'The day of the opinion cannot be in the future.', 'reason' => 'Write a few words on why you shut it.', 'not_you' => 'You may not do this.'],
    'audit' => ['opened' => 'Opinion of a lawyer written, money of referring doctors opened', 'shut' => 'Money of referring doctors shut'],
];
