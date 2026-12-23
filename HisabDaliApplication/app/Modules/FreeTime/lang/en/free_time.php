<?php

// M47.01 Hours worked by a freelancer and the team. Added by hand (batch 29).
return [
    'title' => 'Hours',
    'intro' => 'Run the clock while you work, or write the time down later. Only you and whoever approves hours see yours.',
    'h' => ':n h', 'm' => ':n min',
    'fields' => ['project_id' => 'Project', 'on_day' => 'Day', 'hours' => 'How long', 'words' => 'What was done', 'billable' => 'The client pays for it', 'person' => 'Whose hours'],
    'help' => ['hours' => 'For example: 2h 30m, 2:30 or 2.5', 'words' => 'These words may come on the invoice.'],
    'clock' => [
        'title' => 'Clock', 'start' => 'Start the clock', 'stop' => 'Stop and write it down', 'running' => 'Started :time, running for :long', 'help' => 'It goes on when the phone is off. Starting it on another project stops the first and writes its time.', 'drop' => 'Drop the clock, write nothing', 'day_time' => ':date, :time',
        'forgotten' => 'The clock started :time is still running. Perhaps it was forgotten. Write how long you really worked; nothing is added until you do.', 'elsewhere' => 'Running now',
    ],
    'type' => 'Write by hand',
    'week' => ['mine' => 'My week', 'range' => ':from to :to', 'before' => 'Week before', 'after' => 'Next week', 'now' => 'This week', 'sum' => 'All', 'billable' => 'Paid by clients', 'none' => 'Nothing written in this week.'],
    'marks' => ['approved' => 'Approved', 'billed' => 'On an invoice', 'free' => 'Not charged'],
    'edit' => 'Change', 'edit_title' => 'Change hours', 'remove' => 'Remove', 'remove_sure' => 'Remove this entry?',
    'no_projects' => 'No open project. Write a project first.',
    'all' => ['title' => 'Hours of everybody', 'open' => 'See the hours of everybody', 'intro' => 'What everybody wrote, week by week. Once approved, hours cannot be changed.', 'approve' => 'Approve this week', 'unapprove' => 'Take the approval back', 'waiting' => 'Not approved yet: :time', 'none' => 'Nobody wrote anything in this week.', 'write_for' => 'Write the hours of somebody else', 'pick' => 'Pick a person'],
    'notice' => ['title' => 'The clock is still running', 'body' => 'The clock for your work runs for more than 12 hours. Write how long you really worked and stop it.'],
    'done' => ['written' => ':time written.', 'changed' => 'Changed.', 'removed' => 'Removed.', 'started' => 'The clock is running.', 'dropped' => 'The clock was dropped. Nothing was written.', 'approved' => ':n entries approved.', 'unapproved' => 'Approval of :n entries taken back.', 'nothing' => 'There was nothing to change.'],
    'errors' => [
        'hours_read' => 'The time could not be read. Write it like 2h 30m, 2:30 or 2.5', 'minutes' => 'Write between 1 minute and 24 hours for a day.', 'day_full' => ':there are written on that day already. A day has only 24 hours.', 'day_early' => 'For a day more than :n days back, ask whoever approves the hours.', 'forgotten' => 'The clock ran for more than 12 hours. Write how long you really worked.',
        'person' => 'Pick a person from the list.', 'time_fixed' => 'These hours are approved or on an invoice and cannot be changed.', 'time_billed' => 'Some of these hours stand on an invoice, so the approval stays.', 'time_paid' => 'Pay was worked out from some of these hours, so the approval stays.', 'time_gone' => 'This entry is gone. Open the page again.',
    ],
    'audit' => ['time_changed' => ':name: hours of :day changed', 'time_removed' => ':name: hours of :day removed', 'approved' => ':name: :count entries of hours approved', 'unapproved' => ':name: approval of :count entries of hours taken back'],
];
