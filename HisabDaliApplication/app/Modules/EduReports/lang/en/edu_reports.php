<?php

// M73.06 Income and dues by class or batch: labels in English. Added by hand (batch 43).

return [
    'show' => 'Show',
    'by' => [
        'class' => ['school' => 'By class', 'coaching' => 'By batch', 'tutor' => 'By place'],
        'month' => ['school' => 'By month', 'coaching' => 'By month', 'tutor' => 'By month'],
        'kind' => ['school' => 'By kind of fee', 'coaching' => 'By kind of fee', 'tutor' => 'By what it was for'],
        'student' => ['school' => 'Students of one class', 'coaching' => 'Students of one batch', 'tutor' => 'By student of one place'],
    ],
    'columns' => [
        'class' => ['school' => 'Class', 'coaching' => 'Batch', 'tutor' => 'Place'], 'month' => 'Month', 'kind' => 'Kind of fee', 'student' => 'Student',
        'students' => 'Students', 'asked' => 'Asked', 'discount' => 'Discount', 'let_off' => 'Let off', 'taken' => 'Came in', 'owed' => 'Owed now', 'late' => 'Of it past its date', 'percent' => 'Part that came in',
    ],
    'kinds' => ['monthly' => 'Monthly fee', 'admission' => 'Admission fee', 'exam' => 'Exam fee', 'other' => 'Other fees'],
    'no_class' => ['school' => 'No class written', 'coaching' => 'No batch written', 'tutor' => 'No place written'],
    'none' => ['school' => 'No class and no fee yet. Write your classes, admit students, then set the fees.', 'coaching' => 'No batch and no fee yet. Open a batch, admit students, then set the fees.', 'tutor' => 'There is no student and no fee yet. Write the student, the days and the fee first.'],
    'roll' => 'Roll :roll · :name',
    'help' => '"Asked" means fees whose last day of paying lies in this time. "Came in" means money received in this time, also for older dues. "Owed now" is everything owed up to today, whatever time you look at, also fees whose date has not come yet. "Part that came in" is how much of what was asked in this time has been paid until today. The number of students is that of the last day of this time.',
    'aside' => 'The whole institution, in this time', 'aside_help' => 'These are not shared out over the classes.', 'gifts' => 'Donations received', 'costs' => 'Costs (without pay)', 'pay' => 'Pay of teachers and staff',
    'card' => ['taken' => 'Came in this month', 'owed' => 'Owed in all', 'late' => 'Past its date'],
    // Batch 44 (M75): a private tutor (Houses::say).
    'tutor' => ['columns' => ['kind' => 'What for'], 'kinds' => ['admission' => 'At the start', 'exam' => 'Exam', 'other' => 'Other money'], 'aside' => 'Yours, in this time', 'aside_help' => 'These are not shared out to places.',
        'help' => '"Asked" means fees whose date lies in this time. "Came in" is the money you got in this time, also for older dues. "Owed now" is everything until today, also fees whose date is still to come. The number of students is that of the last day.'],
];
