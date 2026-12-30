<?php

// M41.01-03 Operations, shared texts: statuses and messages (SRS R1 Part 3a MSG-M41.01..03). Written by hand.
return [
    'status' => [
        'planned' => 'Planned',
        'active' => 'Active',
        'harvesting' => 'Harvesting',
        'returned' => 'Vehicle is back',
        'completed' => 'Completed',
        'abandoned' => 'Abandoned',
        'cancelled' => 'Cancelled',
        'closed' => 'Closed',
        // Batch 28 (M45.01).
        'contract_project' => ['planned' => 'Not started', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Handed over', 'closed' => 'Finished', 'cancelled' => 'Cancelled'],
        // Batch 29 (M47.01).
        'freelance_project' => ['planned' => 'Being agreed', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Handed over', 'cancelled' => 'Cancelled'],
        'mosque_project' => ['planned' => 'Planned', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Finished', 'cancelled' => 'Cancelled'],
        'building_work' => ['planned' => 'Planned', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Finished', 'cancelled' => 'Cancelled'],
        'club_program' => ['planned' => 'Planned', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Finished', 'cancelled' => 'Cancelled'],
        'home_saving' => ['active' => 'Running', 'completed' => 'Finished', 'cancelled' => 'Dropped'],
        'crop_cycle' => [
            'planned' => 'Planned',
            'active' => 'Active',
            'harvesting' => 'Harvesting',
            'completed' => 'Completed',
            'abandoned' => 'Abandoned',
        ],
    ],
    'moves' => [
        'active' => 'Start',
        'harvesting' => 'Start harvest',
        'completed' => 'Complete',
        'abandoned' => 'Abandon',
        'cancelled' => 'Cancel',
        'reopen' => 'Reopen',
    ],
    'msg' => [
        'saved' => '":name" (:code) saved',
        'status_changed' => '":name" is now :status',
        'transition_not_allowed' => 'Cannot move from ":from" to ":to"',
        'delete_blocked' => 'It has :n entries, so it cannot be deleted. Abandon it instead if needed.',
        'closed' => '":name" is completed or abandoned; reopen it before adding entries',
        'closed_flag' => 'Entry made after ":name" was completed; the cost stays with the cycle',
        'reopen_confirm' => 'Reopening ":name" cancels its closing cost adjustment. Write the reason.',
        'abandon_confirm' => 'Abandoning ":name" keeps its cost as a loss and stops its remaining tasks. Write the reason.',
        'reason_needed' => 'Write the reason (:min to :max characters)',
        'future_date' => 'A date after today is not allowed',
        'end_before_start' => 'The end date cannot be before the start date (:date)',
        'deleted' => 'Deleted',
        'occurrence_not_open' => 'This task is no longer open; pick another',
        'activity_cancelled' => 'A cancelled entry cannot be changed',
        'plot_must_match' => 'This work must be on the cycle\'s plot; only a seedbed may be on another plot',
        'no_accounts' => 'The expense heading or payment account was not found; check the account list',
        'edit_reverse_reason' => 'Field work entry changed; earlier posting reversed',
        'not_allowed' => 'You do not have permission to do this',
    ],

    // Batch 51: a project of somebody else, for who sees only the own ones.
    'not_yours' => 'Somebody else\'s work or site',
];
