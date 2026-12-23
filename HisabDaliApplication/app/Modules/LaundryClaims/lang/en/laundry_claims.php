<?php

// M43.05 Clothes that cannot be found or were spoilt. Added by hand (batch 27).
return [
    'title' => 'Claims for clothes',
    'intro' => 'Write it here when a piece of clothes cannot be found or was spoilt. What was agreed and what was paid stay in one place.',
    'new' => 'New claim',
    'claim' => 'Claim :no',
    'piece' => 'Clothes',
    'nav' => ['list' => 'Claims', 'report' => 'By month', 'rules' => 'Your own rule'],
    'kinds' => ['missing' => 'Cannot be found', 'damaged' => 'Torn or spoilt', 'colour' => 'Colour changed', 'shrunk' => 'Shrunk', 'other' => 'Something else'],
    'states' => ['open' => 'Being talked about', 'agreed' => 'Agreed, not all paid', 'settled' => 'Settled', 'refused' => 'Not paid', 'found' => 'Found'],
    'filter' => ['now' => 'Going on', 'all' => 'All'],
    'none' => 'There are no claims.',
    'fields' => ['kind' => 'What happened', 'seen_on' => 'When it was seen', 'note' => 'Details', 'photo' => 'Picture', 'worth' => 'Worth, as the customer says', 'age_months' => 'How many months old', 'agreed' => 'Sum agreed', 'let_off' => 'Charge for washing', 'on_account' => 'On the account of the customer', 'reason' => 'Reason'],
    'create' => [
        'which' => 'Which clothes',
        'tag' => 'Tag of the piece', 'tag_help' => 'Such as 123-4. Clothes taken in by weight have tags too.', 'find' => 'Find', 'not_found' => 'No clothes with this tag were found.',
        'worth_help' => 'Leave it empty if it is not known. It is what the customer says, not what you accept.',
        'photo_help' => 'Only people of your business can see the picture.',
        'save' => 'Write it down',
    ],
    'show' => [
        'seen' => 'Seen on :date', 'order' => 'Order :n', 'bill' => 'Bill :number', 'work' => 'Charge for washing this piece', 'worth' => 'Worth, as the customer says', 'age' => 'Age', 'months' => ':n months',
        'proposed' => 'Proposed by your rule', 'proposed_how' => ['times' => 'a number of times the charge for washing', 'age' => 'by worth and age'], 'no_rule' => 'No rule of your own is set, or something it needs is not written, so nothing is proposed.',
        'agreed' => 'Agreed', 'letoff' => 'Washing let off', 'letoff_how' => ['bill' => 'will not be on the bill', 'return' => 'taken off the bill', 'claim' => 'paid with the compensation'],
        'paid' => 'Paid', 'left' => 'Still to pay', 'payments' => 'What was paid', 'money' => 'Money :sum', 'credit' => 'On the account of the customer :sum', 'undone' => 'Taken back',
        'made' => 'Written by :name, :time', 'decided' => 'Decided by :name, :time', 'reason' => 'Reason', 'photo' => 'Picture', 'work_page' => 'See where the piece is',
    ],
    'agree' => ['title' => 'What was agreed', 'let_off' => 'Do not charge for washing this piece either (:sum)', 'save' => 'It is agreed', 'help' => 'Write what you agreed with the customer. Write 0 to let off only the washing.'],
    'pay' => ['title' => 'Pay', 'from' => 'Paid from', 'sum' => 'How much', 'on_account' => 'Or take it off the account of the customer', 'on_account_help' => 'No money goes out: the customer owes that much less. If nothing is due, it comes off the next bill. Due now: :sum.', 'help' => 'Leave the sum empty if all that was left was paid.', 'no_account' => 'This customer has no account, so it can only be paid in money.', 'save' => 'It is paid', 'back' => 'Take back', 'back_help' => 'When the customer gave the money back, or it was written by mistake.'],
    'refuse' => ['title' => 'It is not paid', 'help' => 'Write the reason in plain words. Blame nobody.', 'reason' => 'Why it is not paid', 'save' => 'It is not paid'],
    'found' => ['title' => 'The piece was found', 'help' => 'Press here when the piece turned up, then move it on by its tag on the page of the work.', 'back' => 'The customer gave back what was paid (:sum)', 'save' => 'It was found'],
    'reopen' => 'Talk about it again',
    'rules' => [
        'title' => 'Your own rule for compensation', 'intro' => 'What you write here is used to propose a sum on new claims. How much you pay is up to you. There is no rule at the start.',
        'law' => 'We found no sum fixed by a law of Bangladesh for this. If you want the rule in the terms on your receipt, show it to a lawyer first.',
        'times' => 'At most how many times the charge for washing', 'times_help' => 'Leave it empty for no such rule.',
        'ages' => 'By worth and age', 'ages_help' => 'For clothes up to so many months old, so many percent of their worth. Empty rows are left out. With both rules the lower sum is shown.', 'months' => 'Up to how many months', 'percent' => 'Percent of the worth', 'save' => 'Save',
    ],
    'report' => [
        'title' => 'By month', 'month' => 'Month', 'show' => 'Show', 'count' => 'Claims', 'cost' => 'Compensation paid in this month', 'income' => 'Bills of this month (without VAT)', 'share' => ':n% of the bills', 'washing' => 'Washing let off',
        'garment' => 'Clothes', 'kind' => 'What happened', 'n' => 'How many', 'agreed' => 'Sum agreed', 'closed' => 'Closed', 'none' => 'No claim was written in this month.', 'no_garment' => 'No name of clothes',
        'note' => 'A claim counts in the month it was seen, money in the month it was paid. So the two may differ.',
    ],
    'notes' => ['paid' => 'Claim for clothes :no, tag :tag', 'found' => 'Clothes found, claim :no', 'let_off' => 'Washing let off, claim :no', 'let_off_back' => 'Washing charged again, claim :no'],
    'done' => [
        'opened' => 'Claim :no is written down.', 'agreed' => 'What was agreed is written down.', 'paid' => 'Paid: :sum.', 'refused' => 'Written down: it is not paid.', 'found' => 'Written down: the piece was found.', 'reopened' => 'Claim :no is open again.', 'taken_back' => 'The payment is taken back.', 'rules' => 'The rule is saved.',
    ],
    'errors' => [
        'piece' => 'Choose which clothes it is about.', 'there' => 'There is a claim for this piece already (:no).', 'cancelled' => 'The order is cancelled.', 'seen_on' => 'It cannot be before the day the clothes were taken in.', 'photo' => 'The picture could not be read. Choose another one.',
        'state' => 'This cannot be changed now. It is: :state.', 'paid' => 'Some of it is paid already. Take that back first.', 'nothing' => 'Write the sum that was agreed, or let off the washing. If nothing is paid, press "It is not paid".',
        'too_much' => ':left is left to pay, not more.', 'amount' => 'Write how much you paid.', 'credit_party' => 'A customer without an account can only be paid in money.',
        'letoff_billed' => 'The bill was made without the washing already, so this cannot be changed now.', 'same_age' => 'The same age is written twice.',
    ],
    'audit' => ['opened' => 'Claim for clothes :no written: :tag, :what', 'agreed' => 'Claim for clothes :no: ৳:sum agreed', 'refused' => 'Claim for clothes :no: not paid', 'found' => 'Claim for clothes :no: found', 'reopened' => 'Claim for clothes :no opened again'],
];
