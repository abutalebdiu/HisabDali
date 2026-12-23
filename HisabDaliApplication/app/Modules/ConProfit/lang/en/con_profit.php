<?php

// M45.06 Profit and loss of projects. Added by hand (batch 28).
return [
    'title' => 'Profit and loss of projects',
    'cols' => ['name' => 'Project', 'client' => 'Client', 'month' => 'Month', 'contract' => 'Contract', 'billed' => 'Billed', 'income' => 'Other income', 'materials' => 'Materials', 'wages' => 'Wages', 'hire' => 'Hire', 'other' => 'Other', 'taken' => 'VAT, tax and securities lost', 'cost' => 'Cost in all', 'profit' => 'Profit', 'margin' => 'Rate of profit'],
    'none' => 'There is no project in this time.',
    'so_far' => 'Profit so far', 'so_far_loss' => 'Loss so far', 'billed' => 'Billed', 'income' => 'Other income', 'cost' => 'Cost in all', 'of_cost' => ':percent of the cost', 'by_kind' => 'What it was spent on', 'by_month' => 'By month',
    'left_to_earn' => 'Contract less the cost so far', 'left_to_earn_help' => 'Contract :contract, cost from the start :cost. What it takes to finish the work comes out of this.', 'above_contract' => 'The cost is above the contract',
    'on_site' => 'Still on the site (materials)', 'on_site_help' => 'These goods are not used yet, so they are not counted as a cost.', 'overheads' => 'Costs without a project', 'overheads_help' => 'Costs with no project written on them, like office rent and salaries, are not shared out among the projects.', 'other_income' => 'Income without a project: :sum',
    'not_counted' => 'Work that is done but not billed is not counted here. So a loss may show before a bill is given.',
];
