<?php

// M51.01 Members, donors and subscriptions of a club, NGO or trust. By hand (batch 31). Words that a mosque and a club share are in community_people and mosque_donations.subs.
return [
    'intro' => [
        'member' => 'The members of the club or organisation. They are people of your "Parties" list; nobody is written twice.',
        'donor' => 'Who gives donations or grants: people, companies or organisations. Who is a donor is shown only to those with the permission.',
    ],
    'kinds' => ['general' => 'General member', 'life' => 'Life member', 'donor' => 'Donor member', 'own' => 'Other, in your own words'],
    'abroad' => ['none' => 'From Bangladesh', 'government' => 'A foreign government', 'organisation' => 'A foreign organisation', 'person' => 'A foreign citizen', 'expatriate' => 'A Bangladeshi living abroad'],
    'fields' => [
        'member_kind' => 'Kind of member', 'member_kind_words' => 'In your own words', 'donor_from' => 'Gives from', 'donor_country' => 'Country',
        'members' => 'Members', 'amount' => 'Amount in taka', 'freq' => 'How often', 'from' => 'From when', 'opening' => 'Open from before', 'last_day' => 'Last day', 'due_day' => 'Which month or year', 'why' => 'Why', 'due' => 'Usual subscription', 'due_freq' => 'How often', 'fee' => 'Admission fee',
    ],
    'help' => [
        'member_kind' => 'Not needed. A life member is not asked for a monthly or yearly subscription.', 'member_kind_words' => 'Write it when you chose "Other" above, for example: student member.',
        'donor_from' => 'Choose it when the donor is foreign or lives abroad. Such money is not written as a donation of the country; foreign grants have rules of their own.', 'donor_country' => 'Only for a donor from abroad.',
    ],
    'dues' => [
        'title' => 'Subscriptions of members', 'intro' => 'How much each member pays and until which month or year it is paid. Nobody gets a message from here.',
        'tabs' => ['all' => 'Everybody', 'missing' => 'Something is open', 'ended' => 'Ended'], 'none' => 'No subscription is set yet.', 'none_here' => 'Nobody is here.', 'search' => 'Name, area or member number',
        'no_members' => 'No member is written yet. Add members first.', 'without' => 'No subscription is set yet for :n members.', 'has_none' => 'No subscription is set.', 'life' => 'Life member, no subscription is asked for.',
        'not_come' => 'Open: :sum', 'ahead' => 'Paid ahead: :sum', 'before' => 'from before', 'all_come' => 'Nothing is open', 'missing_sum' => 'Open from everybody together: :sum',
        'set_title' => 'Set subscriptions', 'set_help' => 'Write the sum, tick the members it is for, and press once. A member who has a subscription already gets the new sum when ticked. Life members are not listed here.', 'tick_all' => 'Everybody without a subscription', 'set_button' => 'Set',
        'from_help' => 'The first one on this day, then regularly.', 'opening_help' => 'If something from before this software is open. Else zero.',
        'take' => 'Take a subscription', 'days' => 'Month by month or year by year', 'state' => ['come' => 'Paid', 'part' => 'Part is paid, :sum more', 'not' => 'Open', 'off' => 'Let off: :why'], 'off_title' => 'Let one month or year off', 'off_help' => 'It is then not counted any more. No entry of money changes.', 'off_button' => 'Let off', 'off_back' => 'Count it again', 'gifts' => 'What was paid', 'no_gifts' => 'Nothing is written yet.',
        'change' => 'Change the sum', 'change_help' => 'The new sum counts from the first subscription on or after this day. Those before stay as they are.', 'change_button' => 'Change', 'stop' => 'End the subscription', 'stop_help' => 'Nothing is counted after this day. What is open from before stays written.', 'stop_button' => 'End', 'ended' => 'Ended on :day', 'again' => 'Begin again', 'next_rate' => 'From :day :rate',
        'member_page' => 'Page of the member', 'reminder' => 'A text to remind kindly', 'reminder_help' => 'Copy it and send it yourself if you wish. The software sends nothing by itself.',
        'reminder_text' => 'Dear :name, I hope you are well. In the book of :club the subscription for :months is not written yet. If you have paid it, please tell me and I will write it down. If not, it would be kind to pay it when it suits you. Thank you.',
        'thanks_text' => 'Dear :name, your subscription for :club comes regularly. Thank you.',
        'sheet_title' => 'Collect subscriptions', 'sheet_help' => 'Write a sum only beside those who paid, or tick "All of it". Leave the others empty. Press "Save" once at the end.', 'sheet_none' => 'There is nobody to collect from. Set a subscription first.', 'full' => 'All of it', 'next_one' => 'The next one', 'sheet_receipts' => 'Print the receipts just written', 'paper' => 'Print the list for collecting', 'paper_title' => 'List for collecting subscriptions', 'by' => 'Collected by: ..............................', 'page_hint' => 'Save the sums of this page before you go to the next one.',
        'columns' => ['no' => 'Number', 'name' => 'Name', 'village' => 'Area', 'rate' => 'Subscription', 'until' => 'Paid until', 'not_come' => 'Open', 'got' => 'Paid today', 'sign' => 'Signature'],
        'settings' => 'Usual subscription and admission fee', 'settings_help' => 'These sums are filled in on the forms and can be changed there each time. Leave them empty and nothing is filled in. No subscription begins by itself from here.',
    ],
    'done' => ['set' => 'The subscriptions are set. New: :new, sum changed: :changed.', 'changed' => 'The subscription of :name is changed.', 'opening' => 'What was open from before is written.', 'stopped' => 'The subscription of :name has ended.', 'let_off' => 'Let off.', 'let_off_back' => 'It counts again.', 'sheet' => 'Written for :n members, :sum in all.', 'settings' => 'Saved.'],
    'errors' => [
        'home_country' => 'Choose "From Bangladesh" above when the donor gives from Bangladesh.', 'nobody' => 'Tick at least one member.', 'not_member' => 'Somebody you ticked is not a member any more. Open the page again.', 'life' => ':name is a life member and is not asked for a subscription.',
        'no_plan' => 'No subscription of :name is set yet.', 'no_plan_row' => 'No subscription is set for this name.', 'day' => 'There is no subscription on this day.', 'changed_meanwhile' => 'Money was written for this name after the page was opened. Please look and write it again.', 'sheet_some' => 'The money of :n people was not written. The reason stands beside their names.',
    ],
    'audit' => ['settings' => 'Usual subscription or admission fee changed',
        'dues' => ['started' => 'Subscription set: :name', 'changed' => 'Subscription changed: :name', 'opening' => 'Open subscription from before written: :name', 'stopped' => 'Subscription ended: :name', 'let_off' => 'One subscription let off: :name', 'let_off_back' => 'Let-off of a subscription taken back: :name']],
];
