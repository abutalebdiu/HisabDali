<?php

// M25.05 pull and push, M31.04 server checks (sync API). Added by hand (batch 8, Agent C).
// Keys match lang/bn/sync.php.

return [
    'errors' => [
        'unauthenticated' => 'Please sign in again',
        'device_revoked' => 'This phone was signed out; please sign in again',
        'forbidden' => 'You do not have permission for this',
        'module_disabled' => 'This feature is switched off for this business',
        'business_suspended' => 'This business is closed or suspended; nothing new can be saved',
        'business_limited' => 'A bill is unpaid, so new entries cannot be sent now',
        'not_found' => 'Not found',
        'id_conflict' => 'Different data came earlier with the same ID',
        'version_conflict' => 'Someone else changed this; please match the changes',
        'invalid_transition' => 'This cannot be done from its current status',
        'period_locked' => 'The accounts for this date are locked',
        'insufficient_stock' => 'There is not that much in stock',
        'dependency_rejected' => 'An earlier change was not saved, so this one was not sent either',
        'validation_failed' => 'Some details are wrong; check and send again',
        'unknown_entity' => 'This kind of data does not sync',
        'unsupported_action' => 'This cannot be done from the phone; use the web',
        'app_version_unsupported' => 'Update the app, then you can send',
        'rate_limited' => 'Please try again in a moment',
        'server_error' => 'Something went wrong on the server; it will be sent again later',
        'bad_cursor' => 'The last sync mark could not be read; everything must be downloaded again',
        'batch_too_big' => 'No more than :n changes can be sent at once',
        'change_shape' => 'This change is not in the right form',
        'changes_list' => 'No list of changes was found',
        'client_uuid' => 'The phone ID is not valid',
        'json_needed' => 'Send the data as JSON',
        'reason_required' => 'Enter a reason',
        'sale_missing' => 'The sale this return is for was not found',
        'status_alone' => 'A status change cannot carry other changes; send them separately',
        'to_required' => 'Give the status to move to',
        'voucher_type' => 'This kind of voucher cannot be made from the phone',
    ],

    // MSG-M25.05-01..05
    'msg' => [
        'resync_running' => 'Some data is being downloaded again; you can keep working',
        'full_resync' => 'It has been a long time since the last sync, so the whole business is being downloaded again',
        'purged_no_access' => 'Your role changed, so some data was removed from this phone',
        'history_online' => 'Data before :date needs internet',
        'local_change_pending' => 'Your change has not been sent yet; it will be matched with the server when it is sent',
        // MSG-M31.04-03
        'hidden_data' => 'This information is hidden because ":module" is switched off',
    ],

    // MSG-M31.04-01, -02 and core.registry.module.disabled (Part 1 §3.0.13)
    'module' => [
        'disabled' => 'This feature is switched off for this business',
        'enabled' => '":module" has been switched on; its data is downloading',
        'not_in_pilot' => 'This feature is only for businesses in the pilot for now',
    ],

    'audit' => [
        'batch' => ':n changes came from a phone, :applied saved',
        'module_blocked' => 'Tried to use the switched-off feature ":module"',
    ],
];
