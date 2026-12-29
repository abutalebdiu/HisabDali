<?php

/** M74.05 What each batch of a coaching centre leaves over. Added by hand (batch 44). */
return [
    'title' => 'Profit by batch',
    'columns' => ['name' => 'Batch', 'fees' => 'Fees that came in', 'income' => 'Other income', 'pay' => 'Pay of teachers', 'cost' => 'Other costs', 'left' => 'Left over', 'percent' => 'Share', 'share' => 'Part of the common costs', 'after' => 'Left after that part'],
    'share_title' => 'Common costs such as rent',
    'share' => ['no' => 'Do not share them out', 'students' => 'Share by students', 'hours' => 'Share by hours taught'],
    'weight' => ['students' => ':percent% (:n students)', 'hours' => ':percent% (:n hours)'],
    'shared' => [
        'students' => 'Costs that belong to no batch, :sum, are shown shared out by students. When you look at several months, the students of each month are added up. This is only a way to look at it; nothing is written into the books.',
        'hours' => 'Costs that belong to no batch, :sum, are shown shared out by hours taught. A lesson nobody wrote the attendance of counts with the time of the timetable; one written as not held does not count. This is only a way to look at it; nothing is written into the books.',
    ],
    'unshared' => ['students' => 'No batch had a student in this time, so nothing could be shared out.', 'hours' => 'There was no lesson in this time, so nothing could be shared out.'],
    'all' => ['in' => 'Came in', 'pay' => 'Pay of teachers', 'cost' => 'Other costs', 'left' => 'Left over'],
    'whole' => 'The whole centre',
    'none_row' => 'Of no batch',
    'none_title' => 'What belongs to no batch', 'none_help' => 'Costs such as rent, and pay or money without a batch on it.',
    'came' => 'Came in', 'went' => 'Cost', 'to_costs' => 'Open the page of costs',
    'none' => 'No batch is running yet, and no money or cost is written in this time.',
    'no_pay' => 'You may not see the pay of teachers. So the pay is not counted here, and what is left over is not shown either.',
    'note' => 'Fees count on the day the money came. Pay and costs count for the day they are dated, also when still owed. Fees that were asked for and have not come yet are not in here.',
    'card' => ['in' => 'Came in this month', 'out' => 'Costs and pay', 'out_no_pay' => 'Costs (without pay)', 'left' => 'Left over'],
];
