<?php

// M79.03 Leave: words in English. Added by hand (batch 19).

return [
    'title' => 'Leave of employees',
    'intro' => 'Look at requests, approve them, or write leave for an employee yourself. Approved leave goes into the attendance by itself.',
    'new' => 'Write leave',
    'none' => 'There is no leave here.',
    'search' => 'Name or number',
    'away_today' => 'On leave today',
    'nobody_away' => 'Nobody is on leave today.',
    'days' => ':count days',
    'halves' => 'days',
    'span' => ':from to :to',
    'left_job' => 'Left the job',
    'starting' => 'Starting values; set your own rules. This is not legal advice.',
    'start_kinds' => ['casual' => 'Casual leave', 'sick' => 'Sick leave', 'annual' => 'Annual leave', 'maternity' => 'Maternity leave', 'unpaid' => 'Leave without pay'],
    'states' => ['asked' => 'Waiting', 'approved' => 'Approved', 'refused' => 'Not approved', 'withdrawn' => 'Withdrawn', 'cancelled' => 'Cancelled'],
    'parts' => ['first' => 'First half', 'second' => 'Second half'],
    'fields' => [
        'employee_id' => 'Employee', 'kind_id' => 'Kind of leave', 'from' => 'First day', 'to' => 'Last day', 'half_part' => 'Half a day', 'whole_day' => 'Whole day', 'reason' => 'Reason', 'paper' => 'Picture of the paper',
        'approve_now' => 'Approve it now', 'paper_seen' => 'I have seen the paper', 'note' => 'Remark', 'number' => 'Number', 'state' => 'State', 'days' => 'Days', 'asked_by' => 'Written by', 'decided_by' => 'Decided by',
    ],
    'help' => [
        'to' => 'Leave empty for one day.',
        'half_part' => 'For half a day, write only the first day.',
        'reason' => 'You may leave it empty. Only the employee and those with the right to see leave can read it.',
        'paper' => 'A doctor\'s or other paper, if there is one. JPG, PNG or WEBP.',
        'approve_now' => 'Without the tick it waits as a request.',
        'came_back' => 'When they come back earlier, mark that day "Present" in the attendance. It is then not counted as leave.',
    ],
    'show' => [
        'decide' => 'Decide', 'approve' => 'Approve', 'refuse' => 'Do not approve', 'refuse_note' => 'Why it is not approved', 'cancel' => 'Take the leave back', 'cancel_note' => 'Why it is taken back',
        'cancel_help' => 'The attendance says again what it said before. Leave in a closed month cannot be taken back.', 'own' => 'Nobody approves their own leave. The owner or somebody else has to look at it.',
        'balance' => ':kind in :year', 'days' => 'Which days', 'off_out' => 'Days off in between are not counted.', 'others' => 'Who else is on leave at that time', 'paper' => 'See the paper', 'no_paper' => 'No paper was given',
        'look' => 'Look at this before you approve', 'paid' => 'With pay', 'unpaid' => 'Without pay', 'note' => 'Remark', 'cancelled' => 'Taken back by :name, :day', 'by_self' => 'from their own login',
    ],
    'calendar' => ['title' => 'Who is away when', 'intro' => 'Who is not there on which day of the month. Waiting requests are lighter.', 'none' => 'No leave is written in this month.', 'whole' => 'L', 'half' => '½', 'waiting' => 'waiting'],
    'balance' => [
        'title' => 'Leave left', 'intro' => 'How many days each person gets in a year, took and has left. Press a name for the details.', 'year' => 'Year', 'given' => 'Allowance', 'carried' => 'From last year', 'adjusted' => 'Changed by hand', 'used' => 'Taken', 'waiting' => 'Waiting', 'left' => 'Left',
        'no_limit' => 'No limit', 'opens' => 'from :day', 'print' => 'Print', 'none' => 'There was no employee in this year.', 'no_kind' => 'No kind of leave is switched on.',
        'adjust' => 'Change by hand', 'adjust_help' => 'Put in days kept from before the software, or correct a mistake. It counts for this year, and who changed it and why stays written.',
        'way' => 'More or fewer', 'ways' => ['plus' => 'More', 'minus' => 'Fewer'], 'days' => 'Days', 'days_help' => 'Write .5 for half a day, such as 2.5.', 'history' => 'Changed by hand', 'leaves' => 'Leave in this year', 'no_leaves' => 'No leave in this year.',
    ],
    'mine' => [
        'title' => 'My leave', 'left' => 'My leave in :year', 'ask' => 'Ask for leave', 'send' => 'Send the request', 'off' => 'Asking for leave with your own login is not switched on. Talk to the owner when you need leave.',
        'list' => 'List of my leave', 'none' => 'No leave yet.', 'withdraw' => 'Withdraw', 'wrong' => 'To change approved leave, talk to the owner.',
    ],
    'settings' => [
        'title' => 'Rules about leave', 'intro' => 'Set the kinds of leave and how it is asked for.', 'kinds' => 'Kinds of leave', 'change' => 'Add or change kinds',
        'fields' => ['self_request' => 'Employees ask with their own login', 'over' => 'When somebody wants more than is left', 'unnamed_paid' => 'Days marked "Leave" in the attendance without a leave written here'],
        'help' => ['self_request' => 'Their login has to be linked on the page of the employee.', 'over' => 'The rules on months of service and most days at once work the same way.', 'unnamed_paid' => 'This is used when the salary is worked out.'],
        'over' => ['warn' => 'Say so; the one who approves decides', 'refuse' => 'Do not take the request'],
        'unnamed_paid' => ['1' => 'Count as leave with pay', '0' => 'Count as leave without pay'],
    ],
    'done' => [
        'asked' => 'The request was sent.', 'written' => 'The leave request of :name is written.', 'approved' => 'The leave of :name is approved and stands in the attendance.', 'refused' => 'The request was not approved.', 'withdrawn' => 'The request was withdrawn.',
        'cancelled' => 'The leave was taken back and the attendance is as before.', 'adjusted' => 'The leave was changed.', 'settings' => 'The rules about leave were saved.',
    ],
    'errors' => [
        'self_off' => 'Asking for leave with your own login is not switched on.', 'too_many_waiting' => 'Several of your requests are still waiting. Wait for an answer first.', 'kind_off' => ':kind is switched off.',
        'no_half' => ':kind cannot be taken in half days.', 'half_one_day' => 'Half a day is only for leave of one day.', 'too_far' => 'Look at the two dates. Leave so long ago, so far ahead or so long cannot be written.',
        'no_days' => 'There is no working day in these dates, so no leave is needed.', 'overlap' => 'There is leave in this time already: :number, :from to :to.', 'month_closed' => 'The attendance of :month is closed, so leave cannot change.',
        'not_asked' => 'This request is not waiting any more. State: :state.', 'not_approved' => 'Only approved leave can be taken back. State: :state.', 'own' => 'Nobody approves their own leave.',
        'paper_needed' => 'This leave needs a paper when it is longer than :days days. Tick the box if you have seen it.', 'not_yet' => ':kind can be taken from :day.', 'too_long' => ':kind is at most :days days at once.',
        'more_than_left' => ':kind in :year: :left days are left, :need are needed.', 'photo' => 'The picture cannot be read. Give a JPG or PNG.', 'nothing_changed' => 'Write how many days.', 'no_limit' => ':kind has no limit, so there is nothing to change.',
        'half_steps' => 'Write whole or half days, such as 2 or 2.5.', 'one_way' => 'Give either the days a year or the days of work that earn one, not both.', 'carry_needs' => 'To keep days, tick "Days not taken go to the next year" and give an allowance.',
    ],
    'notice' => [
        'asked' => ['title' => 'A request for leave', 'body' => ':name asks for leave from :from to :to.'],
        'withdrawn' => ['title' => 'A request for leave was withdrawn', 'body' => ':name withdrew the request for leave from :from to :to.'],
        'approved' => ['title' => 'Your leave is approved', 'body' => 'Your leave from :from to :to is approved.'],
        'refused' => ['title' => 'Your leave is not approved', 'body' => 'Your request for leave from :from to :to was not approved. Open it to see why.'],
        'cancelled' => ['title' => 'Your leave was taken back', 'body' => 'Your leave from :from to :to was taken back. Open it to see why.'],
    ],
    'audit' => [
        'asked' => 'Leave asked for :number: :name', 'approved' => 'Leave approved :number: :name', 'refused' => 'Leave not approved :number: :name', 'withdrawn' => 'Leave request withdrawn :number: :name', 'cancelled' => 'Leave cancelled :number: :name',
        'shortened' => 'Leave shortened, left the job :number: :name', 'adjusted' => 'Leave changed by hand: :name', 'settings' => 'Rules about leave changed (:count)', 'exported' => 'Leave downloaded: :year', 'kind' => 'Kind of leave: :name',
    ],
];
