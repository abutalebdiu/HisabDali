<?php

// M54 Words that every part of a mess uses. Added by hand (batch 33).

return [
    'roles' => ['mess_manager' => 'Manager of the mess', 'mess_member' => 'Member of the mess'],
    'meals' => ['breakfast' => 'Breakfast', 'lunch' => 'Lunch', 'dinner' => 'Dinner'],
    'months' => [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'errors' => [
        'gone' => 'This member has left the mess.',
        'unknown_member' => 'Pick a member from the list.',
        'day_later' => 'A day after today cannot be used.',
        'not_here' => ':name was not in the mess on this day.',
    ],
    'audit' => ['role_made' => 'Role of the mess made: :role', 'settings' => 'Rules of the mess changed'],
];
