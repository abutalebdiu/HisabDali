<?php

// M81.16 Yearly contracts between a buyer and a provider: words of the pages, notices, refusals. Added by hand (batch 48).

return [
    'title' => 'Yearly contracts',
    'mine' => 'My yearly contracts',
    'one' => 'Yearly contract :number',
    'unit_no' => 'Number :n',
    'account_closed' => 'The account of the customer was closed',

    'fields' => [
        'n' => 'For how many', 'units' => 'Which one is where', 'units.*' => 'Which one is where', 'district' => 'District', 'upazila' => 'Upazila or thana', 'address' => 'House, road, floor', 'wish_month' => 'Month of the first visit', 'words' => 'Anything else to say',
        'agree' => 'The words of the contract', 'when' => 'Day and time', 'day' => 'Day', 'slot' => 'Time', 'amount' => 'How much', 'method' => 'How', 'taken_on' => 'When', 'note' => 'Note', 'reason' => 'Reason', 'back' => 'How much you give back', 'seen' => 'Price',
    ],
    'states' => ['asked' => 'Waiting for an answer', 'active' => 'Running', 'ended' => 'Term is over', 'cancelled' => 'Ended', 'refused' => 'Did not start'],
    'visit_states' => ['due' => 'To come', 'booked' => 'Booked', 'done' => 'Done', 'missed' => 'Its month went by', 'skipped' => 'Will not happen'],
    'methods' => ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad'],

    'terms' => [
        'title' => 'What is in the contract', 'price' => 'Whole price', 'each' => 'Price for one', 'name' => 'Package', 'months' => 'Term', 'months_n' => ':n months', 'visits' => 'Visits in all', 'visits_n' => ':n times', 'work' => 'At each visit', 'not_included' => 'Not in it',
        'pay_parts' => 'Paying', 'at_once' => 'All at once', 'parts_n' => 'At once, or in up to :n parts', 'callouts' => 'Trouble in between', 'callouts_n' => 'Comes :n times for free', 'callouts_none' => 'Needs its own booking',
        'labour_bp' => 'Off labour of other work', 'parts_bp' => 'Off parts', 'none' => 'None', 'per_visit' => ':sum for one visit', 'tier' => 'With :n or more, :sum for each',
    ],

    'text' => [
        'title' => 'The words of the contract',
        'draft' => 'Draft: no lawyer has read these words yet.',
        'lines' => [
            'This contract is between you and the provider; HisabDali is no party of it.',
            'You pay the provider directly. HisabDali keeps no money and takes no commission on this contract.',
            'Pay nothing before the provider has said yes.',
            'A visit whose month went by can still be taken within the term.',
            'If it ends early, the money for visits that were not done is worked out and shown to both. The two of you agree how much goes back.',
            'If something goes wrong, you can complain from the page of the visit.',
        ],
    ],

    'offers' => ['title' => 'Yearly contracts', 'intro' => 'Settle the whole year at once instead of booking each time. Providers set their own prices.', 'for_one' => 'for one, the whole term', 'see' => 'See and ask'],

    'plan' => [
        'by' => 'Provider: :name', 'how_many' => 'For how many?', 'count' => 'Show the price', 'total' => 'In all', 'which' => 'Write which one is where, for example: living room, 1.5 ton', 'where' => 'Where', 'saved' => 'Your saved addresses',
        'agree' => 'I have read the words of the contract and agree', 'send' => 'Ask the provider', 'send_note' => 'Nothing to pay now. The contract begins when the provider says yes.', 'login' => 'Log in to ask', 'shut' => 'No new contracts are taken at the moment.',
    ],

    'list' => ['empty' => 'No contracts yet.', 'find' => 'See services', 'units' => ':n units', 'done' => ':done of :all visits done', 'owed' => ':sum owed', 'until' => 'until :date', 'answer_by' => 'answer by :time'],

    'show' => [
        'waiting_buyer' => 'Waiting for the provider, who answers by :time. Pay nothing now.', 'waiting_provider' => 'Say yes or no by :time.',
        'refused' => 'The provider cannot do it this time. Reason: :why', 'late' => 'No answer came in time. You can look at packages of other providers.', 'taken_back' => 'It was taken back before an answer.',
        'ended' => 'The term ended on :date.', 'ended_early' => ['buyer' => 'The customer ended the contract early. Reason: :why', 'provider' => 'The provider ended the contract early. Reason: :why'],
        'not_done' => ':n visits were not done.', 'units' => 'What the contract is for', 'where' => 'Where', 'buyer' => 'Customer', 'provider' => 'Provider', 'service' => 'Service', 'term' => 'Term', 'term_dates' => ':from to :to', 'wish' => 'First visit wished for', 'words' => 'Words of the customer', 'office' => 'For an office', 'address_later' => 'You see the whole address after a yes.',
        'visits' => 'Visits', 'visit_no' => 'Visit :n', 'callout_no' => 'Call-out :n', 'pick' => 'Pick a day', 'callout' => 'Something is wrong, please come', 'callouts_left' => ':n more free call-outs.', 'month_from' => 'From :month on', 'help' => 'If the provider does not come or the work is not right, say so on the page of the visit.',
        'money' => 'Money', 'price' => 'Whole price', 'paid' => 'Paid', 'owed' => 'Owed', 'no_payments' => 'No money written down yet.', 'undone' => 'Undone: :why', 'receipt' => 'Receipt', 'pay_note' => 'Pay the provider directly. What they write down shows here, with a receipt.', 'taker' => 'written by :name',
        'take' => 'I got money, write it down', 'take_button' => 'Write it down', 'undo' => 'It was a mistake, undo', 'accept' => 'Yes, I take the contract', 'accept_note' => 'With a yes the contract begins, and its terms and price no longer change.', 'refuse' => 'I cannot this time', 'take_back' => 'Take it back', 'print' => 'Print the contract',
        'end' => 'End the contract early', 'end_note' => 'The visits that are left will not happen. The other side reads the reason.', 'end_button' => 'End the contract',
        'renew' => 'Take another term', 'renew_note' => 'The term is coming to its end.', 'renewal' => 'New contract: :number', 'renews' => 'Contract before: :number', 'books' => 'This contract is written into your books. The money of the year is not income at once: with each visit its share becomes income.', 'no_books' => 'Bookings are not written into your books by themselves, so this contract is not there either.',
    ],

    'back' => [
        'title' => 'Settling the money', 'paid' => 'Paid', 'worked' => 'Price of the visits that were done', 'figure' => 'Paid for visits that were not done', 'settled' => 'The money is settled.', 'nothing' => 'Nothing to give back.', 'wait_provider' => 'The provider will write how much goes back.',
        'offered' => 'The provider wants to give back :sum.', 'given' => ':sum was given back (:method).', 'agree' => 'I agree to this', 'disagree' => 'If you do not agree, talk to the provider first. If that does not help', 'complain' => 'complain', 'offer' => 'Write and tell the customer', 'offer_note' => 'Less than the figure needs a yes of the customer.', 'wait_buyer' => 'Less than the figure, so it waits for a yes of the customer.', 'agreed' => 'The customer agrees.', 'give' => 'I gave the money back', 'undo' => 'Giving back was written by mistake',
    ],

    'visit' => ['title' => 'Pick the day of the visit', 'intro' => 'When :provider is free. There is no extra price.', 'none' => 'No free day in this time now. Look again in a few days.', 'from' => 'This visit can be taken from :month on.', 'book' => 'Ask to come then', 'words' => 'What is wrong, or what to keep in mind'],
    'renew' => ['title' => 'Another term', 'same' => 'The same terms and price as before.', 'changed' => 'What is different from the last contract', 'was' => 'Before', 'now' => 'Now', 'button' => 'Ask again', 'note' => 'The same units at the same address. The new term begins when the provider says yes.'],

    'panel' => [
        'intro' => 'Customers who have a contract with you for the whole year.', 'plans' => 'Packages', 'contracts' => 'Contracts', 'none' => 'Nothing here.', 'owed' => 'Customers owe :sum in all',
        'tabs' => ['asked' => 'To answer', 'due' => 'Visits this month', 'late' => 'Month went by', 'ending' => 'End in 30 days', 'owed' => 'Money owed', 'back' => 'To give back', 'running' => 'Running', 'all' => 'All'],
        'no_provider' => 'Fill in your provider page and prices first, then you can make packages.', 'to_provider' => 'Provider page', 'no_prices' => 'First write which services you do and at what price.', 'to_prices' => 'Services and prices', 'plans_intro' => 'Packages to look after something all year. You set every price yourself.', 'plans_none' => 'No packages yet.', 'running_n' => ':n contracts running',
        'stopped' => 'HisabDali has taken this down. Reason: :why', 'used' => 'Somebody asked for this package, so it cannot be deleted. You can switch it off.', 'change_note' => 'A change here does not change contracts that are there already.', 'not_bookable' => 'Your page takes no bookings at the moment, so no package can be switched on.',
    ],
    'admin' => ['title' => 'Yearly contracts', 'intro' => 'Contracts between customers and providers themselves. They can only be looked at here.', 'search' => 'Number of a contract or provider', 'plans' => 'Packages for yearly contracts', 'no_plans' => 'No packages.', 'stop' => 'Take down', 'let_go' => 'Let it go again', 'stopped' => 'Taken down: :why', 'reason_help' => 'The provider reads the reason.', 'link' => 'List of yearly contracts'],

    'job' => ['note' => 'This is a visit of yearly contract :number. The visit has no price of its own.', 'price' => 'Visit of a contract, no price of its own', 'less' => 'By the contract, less for extra work: :what. It comes off the bill by itself. The discount of a member is not added to it.', 'less_provider' => 'Write the full price, not the price after the discount.', 'less_off' => 'The contract does not run on the day of this work, so its discount does not count here.', 'line' => 'Discount by contract :number (:what)', 'less_labour' => ':n% off labour', 'less_parts' => ':n% off parts', 'not_included' => 'Not in the contract: :what'],
    'booking' => ['visit' => 'Visit of yearly contract :number. :units', 'callout' => 'Yearly contract :number, trouble in between. :units'],
    'notes' => ['service_plan' => ':number begins', 'service_plan_pay' => 'Money for :number', 'service_plan_visit' => 'Visit of :number', 'service_plan_end' => ':number is over'],
    'paper' => ['contract' => 'Yearly contract', 'receipt' => 'Receipt', 'for' => 'Customer', 'got' => 'Received', 'number' => 'Contract number', 'left' => 'Owed after this', 'print' => 'Print', 'sign_buyer' => 'Customer', 'sign_provider' => 'Provider'],

    'done' => [
        'asked' => 'The provider has been asked.', 'taken_back' => 'Taken back.', 'accepted' => 'The contract has begun.', 'refused' => 'The customer has been told.', 'taken' => 'The money is written down.', 'undone' => 'Undone.', 'ended' => 'The contract is ended.',
        'back_offered' => 'The customer has been told.', 'back_agreed' => 'The provider has been told.', 'back_given' => 'Giving back is written down.', 'plan_stopped' => 'The package is taken down.', 'plan_let_go' => 'The provider can switch it on again.',
    ],

    'errors' => [
        'no_provider' => 'There is no provider page yet.', 'service' => 'Pick one from your own services.', 'many_visits' => 'No more than 5 visits a month.', 'stopped' => 'HisabDali has taken this package down. Mend it as a draft or switched off, and tell us.',
        'not_bookable' => 'The page of the provider takes no bookings at the moment.', 'not_checked' => 'The check for this kind of work is not finished, so it cannot be switched on.', 'limit' => 'For the price of one visit: :why', 'plan_used' => 'Somebody asked for this package, so it cannot be deleted.', 'own_plan' => 'Nobody decides about a package of their own business.',
        'office_right' => 'You cannot ask for a contract for this office.', 'office_approval' => 'This sum needs a yes in the office. Let somebody who approves ask for it.', 'again' => 'Open the form again and send it.', 'plan_gone' => 'This package is no longer there.', 'units' => 'You can ask for 1 to :most.', 'month' => 'Pick a month from the list.', 'own' => 'Nobody makes a contract with their own business.', 'area' => 'This provider does not work there.', 'moved' => 'The price has changed, it is :price now. Look and send it again.',
        'renewed' => 'This contract cannot be renewed now.', 'prove' => 'Prove your mobile number first.', 'closed' => 'No new contracts are taken at the moment.', 'many_open' => ':count requests still wait for an answer. Let those be answered first.',
        'taken_back' => 'The customer has taken it back.', 'late' => 'The time to answer is over.', 'buyer_gone' => 'The account of the customer is no longer there.', 'state' => 'This cannot be done now. Open the page again and look.', 'visit_waits' => 'A visit is booked. Let it happen or cancel it first.',
        'back_over' => 'At most :most can go back.', 'back_moved' => 'The provider changed the sum. Please look again.', 'back_waits' => 'The customer has to agree first.', 'settled' => 'The money was settled already.', 'undo_first' => 'What goes back was worked out from this money, so it cannot be undone now.',
        'no_service' => 'This service is no longer there. Talk to the provider.', 'outside' => 'The contract runs from :from to :to. Pick a day in that time.', 'visit_state' => 'This visit has a day already.', 'too_early' => 'This visit can be taken from :date on.', 'no_callouts' => 'The free call-outs are used up.',
        'not_yet' => 'No money can be written before the contract begins.', 'nothing_owed' => 'Nothing is owed any more.', 'too_much' => ':most is owed, no more than that can be written.', 'no_account' => 'It is not set where this money goes. Set it on the page of service money.', 'voucher' => 'This was written with a yearly contract. Change it from the page of the contract.',
    ],

    'audit' => [
        'plan' => 'Package ":name" for yearly contracts was written', 'plan_deleted' => 'Package ":name" for yearly contracts was deleted', 'stopped' => 'HisabDali took package ":name" down', 'let_go' => 'HisabDali let package ":name" go again',
        'accepted' => 'Yearly contract :number began', 'refused' => 'Yearly contract :number was not taken', 'ended_early' => 'Yearly contract :number ended early', 'back_offered' => 'Yearly contract :number: how much goes back was written', 'back_agreed' => 'Yearly contract :number: the customer agreed to the sum', 'back_given' => 'Yearly contract :number: money was given back', 'back_undone' => 'Yearly contract :number: giving back was undone', 'paid' => 'Yearly contract :number: money was written down', 'undone' => 'Yearly contract :number: money written down was undone',
    ],

    'notice' => [
        'buyer' => [
            'accepted' => ['title' => 'Your yearly contract has begun', 'body' => ':provider said yes. The term runs until :until. Now pick the day of the first visit.'],
            'refused' => ['title' => 'The provider cannot this time', 'body' => ':provider cannot take the contract. Reason: :why'],
            'late' => ['title' => 'No answer about the contract', 'body' => ':provider did not answer in time. You can look at other packages.'],
            'visit_due' => ['title' => 'A visit is due this month', 'body' => ':plan: visit :no, :month. Pick the day.'],
            'visit_missed' => ['title' => 'A visit has not happened yet', 'body' => ':plan: the visit of :month did not happen. You can take it until :until.'],
            'visit_again' => ['title' => 'Pick another day for the visit', 'body' => ':plan: the visit did not happen. It is still yours by the contract.'],
            'ending' => ['title' => 'Your yearly contract ends soon', 'body' => ':plan: the term runs until :until. Take the visits that are left, or another term if you like.'],
            'ended' => ['title' => 'The term of your contract is over', 'body' => ':plan: it ended on :until. See what was done and what was not.'],
            'ended_early' => ['title' => 'The provider ended the contract', 'body' => ':provider ended it early. See the reason and the money.'],
            'back_offered' => ['title' => 'See how much goes back', 'body' => ':provider wrote how much they give back. Look and answer.'],
            'back_given' => ['title' => 'Giving back was written down', 'body' => ':provider wrote that the money was given back. Please check.'],
            'paid' => ['title' => 'Money was written down', 'body' => ':provider wrote that they got money for the contract. See the receipt.'],
            'undone' => ['title' => 'Money written down was undone', 'body' => ':provider undid something in the contract. Please check the sums.'],
        ],
        'provider' => [
            'asked' => ['title' => 'Somebody asks for a yearly contract', 'body' => ':plan, :units units. Answer by :time.'],
            'asked_again' => ['title' => 'A customer wants another term', 'body' => ':plan, :units units. Answer by :time.'],
            'taken_back' => ['title' => 'A request was taken back', 'body' => ':plan (:number) is no longer needed.'],
            'late' => ['title' => 'The time to answer is over', 'body' => ':plan (:number) was asked for and got no answer.'],
            'visit_due' => ['title' => 'A contract visit is due this month', 'body' => ':number: visit :no, :month. The customer picks the day.'],
            'visit_missed' => ['title' => 'A contract visit did not happen', 'body' => ':number: the visit of :month did not happen. It can be taken within the term.'],
            'ending' => ['title' => 'A contract ends soon', 'body' => ':number: the term runs until :until. Look at the visits and the money that are left.'],
            'ended' => ['title' => 'The term of a contract is over', 'body' => ':number: it ended on :until.'],
            'ended_early' => ['title' => 'A customer ended the contract', 'body' => ':number: see the reason and the money.'],
            'back_agreed' => ['title' => 'The customer agrees to the sum', 'body' => ':number: give the money back and write it down.'],
            'plan_stopped' => ['title' => 'A package was taken down', 'body' => ':plan: HisabDali took it down. Reason: :why'],
            'plan_let_go' => ['title' => 'You can switch a package on again', 'body' => ':plan: look at it and switch it on.'],
        ],
    ],
];
