<?php

// M80.18 Safe deals: the admin's pages, the lawyer's opinion and the settings. By hand (batch 48).

return [
    'title' => 'Safe deals',
    'intro' => 'Two people buy and sell a thing of an ad, and a licensed payment company keeps the money meanwhile. HisabDali keeps nobody\'s money.',
    'nav' => ['index' => 'Deals', 'gate' => 'Legal opinion', 'settings' => 'Settings'],
    'state' => ['open' => 'open', 'shut' => 'shut'],
    'tabs' => ['decide' => 'To decide', 'pay' => 'Money to send', 'still' => 'Standing still', 'running' => 'Under way', 'over' => 'Over'],
    'search' => 'Number of the deal or the ad, title',
    'csv' => 'Download CSV',
    'empty' => 'Nothing here.',
    'columns' => ['number' => 'Number', 'ad' => 'Thing', 'people' => 'Seller → buyer', 'price' => 'Price', 'state' => 'State'],
    'file' => ['Number', 'Ad', 'State', 'Why called off', 'Price', 'Buyer has to pay', 'Kept', 'Back', 'Fee', 'Sent to the seller', 'Reference', 'Asked', 'Paid', 'Received', 'Over', 'Money sent'],
    'missing' => [
        'opinion' => 'No legal opinion is written down.', 'company' => 'There is no payment company switched on that itself keeps the money and sends it to the seller. An agreement in which HisabDali sends the money is not enough here.',
        'limits' => 'The smallest and the largest sum of a deal both have to be typed.', 'fee' => 'The fee is on, but its percent or who pays it is missing.',
    ],
    'law' => [
        'act' => 'Payment and Settlement Systems Act 2024, section 4(2): nobody may give payment services without a licence of Bangladesh Bank. Section 6(1)(gha): customers\' money is kept in a trust and settlement account. Section 37(1): breaking section 4 is punished with up to 5 years in prison, up to 50 lakh taka, or both.',
        'act_link' => 'Read the act',
        'circular' => 'Bangladesh Bank, PSD Circular 10/2023 (26 September 2023), Guidelines for Merchant Acquiring and Escrow Services: escrow is given by banks, MFS, PSPs and PSOs under an agreement with the merchant. The merchant gets the money after the buyer has the goods, a refund takes at most three working days, and nothing may be charged for the escrow itself. It speaks of shops and marketplaces. We found nothing in it about two people who are no merchants.',
        'circular_link' => 'Read the circular',
        'commerce' => 'See also PSD Circular 8/2021 (30 June 2021) and PSD Circular Letter 13/2021 (29 August 2021) on customers\' money of digital commerce.',
        'so' => 'So HisabDali may keep nobody\'s money. Whether a licensed company may keep it for two private people, a lawyer or Bangladesh Bank has to say in writing.',
        'check' => 'Looked up on 30 December 2026. A lawyer has to check it.',
    ],
    'gate' => [
        'title' => 'Safe deals: legal opinion',
        'intro' => 'Shut for everybody at the start. Without the opinion and the written answer no button, word or page of it is shown anywhere.',
        'ask' => 'Ask the lawyer: may the payment company keep money for a deal between two private people, what is the part of HisabDali, may a fee be taken, and are the words of the rules right.',
        'now' => 'Now', 'none' => 'No opinion is written down, so nobody can make a safe deal.',
        'not_on' => 'The opinion is there, but safe deals are not on yet. The rest is here:',
        'running' => ':n deals with money are under way.',
        'form' => 'Write down the opinion and the written answer', 'form_new' => 'Write a new opinion (in place of this one)', 'button' => 'Write it down', 'history' => 'Earlier opinions',
        'fields' => ['lawyer' => 'Name of the lawyer', 'opinion_on' => 'Day of the opinion', 'words' => 'What it says, in your words', 'answer_from' => 'Who wrote that the money may be kept', 'answer_ref' => 'Number or date of that writing', 'reason' => 'Why do you shut it'],
        'from' => ['bank' => 'Bangladesh Bank', 'company' => 'The licensed payment company'],
        'help' => ['answer_ref' => 'The letter or agreement which says that money may be kept for private sellers.'],
        'shut' => ['title' => 'Shut it', 'button' => 'Shut it now', 'help' => 'No new deal can be made. Those without money are called off. Those with money are finished as the rules say.'],
        'row' => ['on' => 'opinion of :day', 'opened' => ':time, written down by :who', 'was_shut' => ':time, shut by :who: :why', 'somebody' => 'an admin'],
        'replaced' => 'A new opinion was written down',
    ],
    'settings' => [
        'title' => 'Settings of safe deals', 'intro' => 'Off at the start and without a figure. It can only be on with the opinion, a company that keeps the money, and the limits.', 'card' => 'The buyer\'s money for a thing of an ad stays with the payment company until the thing arrives.',
        'missing' => 'Still needed before it can be on:', 'start' => 'At the start :value',
        'by' => ['buyer' => 'The buyer', 'seller' => 'The seller'],
        'fields' => [
            'on' => 'Safe deals are on', 'min_taka' => 'Smallest price (taka)', 'max_taka' => 'Largest price (taka)', 'verified' => 'Only verified sellers', 'out' => 'Categories without safe deals', 'fee_on' => 'HisabDali takes a fee', 'fee_percent' => 'Fee (percent of the price)', 'fee_by' => 'Who pays the fee',
            'answer_hours' => 'Time for the seller to answer (hours)', 'pay_hours' => 'Time to pay (hours)', 'hand_days' => 'Time to hand over (days)', 'arrive_days' => 'Days with the courier before somebody asks', 'look_hours' => 'Time to look at it (hours)', 'remind_hours' => 'Reminder so many hours before the end',
            'appeal_hours' => 'Time to appeal (hours)', 'return_days' => 'Time to give the thing back (days)', 'change_reason' => 'Why do you change it',
        ],
        'help' => ['on' => 'When switched off, deals without money are called off and those with money are finished.', 'empty' => 'While it is empty it cannot be on.', 'out' => 'At the start homes and land, services, vehicles and animals are out.', 'fee' => 'Off at the start. Circular 10/2023 says that nothing may be charged for the escrow itself. Ask the lawyer before you switch it on.'],
    ],
    'decide' => ['title' => 'Decide', 'last' => 'Decide the appeal for good', 'help' => 'Write how much goes back to the buyer; the seller gets the rest. Both read your words. The money moves only when the time to appeal is over.', 'back' => 'Back to the buyer (taka)', 'words' => 'Why, for both of them', 'button' => 'Write the decision'],
    'look' => ['title' => 'Take this deal into your hands', 'help' => 'For a deal that stands still. The money waits then, and you can decide.', 'words' => 'Why, for both of them', 'button' => 'Take it'],
    'hold' => ['amount' => 'Kept by the company', 'refund' => 'Back to the buyer', 'fee' => 'Fee of HisabDali', 'released' => 'Sent to the seller'],
    'payout' => [
        'title' => 'Money of the seller', 'due' => 'Has to be approved', 'approved' => 'Approved, has to be sent', 'sent' => 'Sent', 'approve' => 'Approve', 'approve_help' => 'Look at the end of the deal and the sum, then approve. Somebody else writes down that it was sent.',
        'sent_help' => 'First have the payment company send it, then write their reference here.', 'sent_button' => 'Write down as sent',
        'moved' => 'The seller changed the account after it was approved. Do not send it now.', 'again' => 'Approve again for the new account', 'again_help' => 'First look at the page of the payment company whether the money has gone. If it has, do not approve again: write it down below.', 'went' => 'The money had gone to the earlier account (••••:last) before it was changed', 'approved_by' => 'Approved by :who, :time', 'sent_by' => 'Written as sent by :who, :time',
    ],
    'done' => ['opened' => 'The opinion is written down. You can switch it on in the settings now.', 'shut' => 'It is shut.', 'settings' => 'The settings are saved.', 'look' => 'The deal is in your hands now.', 'decided' => 'The decision is written down. Both were told.', 'approved' => 'Approved.', 'sent' => 'Written down. The seller was told.'],
    'errors' => [
        'needed' => '":field" is needed. It cannot be opened without it.', 'future' => 'The day of the opinion cannot lie ahead.', 'reason' => 'Please write why you shut it.', 'not_you' => 'You may not do this.', 'not_ready' => 'It cannot be on yet. :missing',
        'own_deal' => 'This is your own deal. Another admin looks at it.', 'other_admin' => 'The first decision was yours. Another admin looks at the appeal.', 'same_person' => 'You approved it. Somebody else writes down that it was sent.', 'no_account' => 'The seller has not written an account yet.',
        'new_account' => 'The account is new and cannot be used yet.', 'account_changed' => 'The seller changed the account meanwhile. If the money has gone already, tick that box and write it down; if not, it has to be approved again.',
    ],
    'notice' => [
        'trouble' => ['title' => 'Problem in a safe deal', 'body' => 'Please look at :number and decide.'], 'appeal' => ['title' => 'Appeal in a safe deal', 'body' => 'Somebody else has to look at :number.'],
        'payout' => ['title' => 'Money of a seller has to be sent', 'body' => ':number is done.'], 'still' => ['title' => 'A deal stands still', 'body' => ':number has not moved for days. Please look.'],
    ],
    'audit' => ['settings' => ':count settings of safe deals changed', 'gate_opened' => 'Legal opinion on safe deals written down', 'gate_shut' => 'Safe deals shut', 'account' => 'Account for money of safe deals: :account', 'deal' => 'Safe deal :number: :what'],
    'did' => [
        'asked' => 'asked for', 'agreed' => 'the seller agrees', 'paid' => 'money kept', 'handed' => 'handed over', 'sent' => 'given to a courier', 'got' => 'the buyer has it', 'off' => 'called off', 'done' => 'done', 'trouble' => 'problem told', 'decided' => 'decision', 'appealed' => 'appeal', 'final' => 'last decision',
        'payout_approved' => 'payout approved', 'payout_sent' => 'money sent',
    ],
];
