<?php

// M01.05 Delete account: English. Added by hand. Messages MSG-M01.05-04 to -07; NTF-07 texts (stand-in, not sent yet).

return [
    'title' => 'Delete account',
    'public_title' => 'Delete a HisabDali account',
    'intro' => 'Before you delete your account, please read this.',
    'public_intro' => 'Besides the app, you can ask to delete your account here. A code is sent to the number.',
    'effects_title' => 'What happens',
    'effects' => [
        'Your own businesses close.',
        'Staff in those businesses lose access.',
        'Records the law requires are kept, without your name or number.',
        'You have :days days after the request to cancel it.',
    ],
    'owner_warning' => 'Your business ":business" has :n staff members. They will lose access when your account is deleted.',
    'no_transfer' => 'A business cannot be handed to another owner yet.',
    'step_code' => '1. Get a code on your number',
    'step_confirm' => '2. Confirm',
    'code_to' => 'The code goes to :mobile',
    'fields' => [
        'mobile' => 'Mobile number',
        'code' => '6-digit code',
        'reason' => 'Why delete?',
        'confirm_text' => 'Type "delete" to confirm',
    ],
    'options' => [
        'reason' => [
            'not_useful' => 'Not useful to me',
            'privacy' => 'Worried about privacy',
            'other_app' => 'Moving to another app',
            'other' => 'Another reason',
        ],
        'status' => [
            'requested' => 'Waiting',
            'cancelled' => 'Cancelled',
            'completed' => 'Deleted',
        ],
        'channel' => [
            'app' => 'App',
            'web' => 'Website',
        ],
    ],
    'submit' => 'Ask to delete the account',
    'open_title' => 'Your account will be deleted',
    'banner' => 'Your account will be deleted on :date',
    'cancel' => 'Cancel',
    'cancel_confirm' => 'Cancel the account deletion?',
    'cancel_needs_login' => 'To cancel, log in and come back to this page.',
    'export_first' => 'Before deleting you can ask for a copy of your data: see the My consents page.',
    'audit_label' => 'Account deletion request',
    'msg' => [
        'requested' => 'Your account will be deleted on :date. You can cancel before then.',
        'requested_public' => 'The account will be deleted on :date. To cancel, log in before then.',
        'cancelled' => 'Account deletion has been cancelled',
        'confirm_text' => 'Type "delete" to confirm',
        'no_account' => 'No account uses this number',
        'nothing_open' => 'There is no open deletion request',
    ],
    'agent' => [
        'first' => 'You are a delivery agent. Before your account can be deleted, hand all goods and money in your hands over to the sellers.',
        'goods' => 'Goods you have: :count orders.',
        'cash' => 'Money of sellers you have: :amount (:count orders). It counts until the seller confirms it.',
        'go' => 'See my delivery work',
    ],
    'notice' => [
        'requested_sms' => 'HisabDali: your account will be deleted on :date. If you did not ask for this, log in to the app and cancel.',
        'cancelled_sms' => 'HisabDali: the account deletion has been cancelled.',
        'completed_sms' => 'HisabDali: your account has been deleted.',
        'members_title' => 'News of the owner of the business',
        'members_requested' => ':name asked to delete their account. After :date this business can no longer be opened.',
        'members_cancelled' => ':name cancelled the account deletion. The business carries on as before.',
    ],
    'audit' => [
        'requested' => ':name asked to delete their account',
        'cancelled' => ':name cancelled the account deletion',
        'completed' => 'Account deletion completed (number ending :last4)',
        'anonymized' => "The person's name and number were erased (ending :last4)",
        'business_closed' => '":business" closed because its owner deleted the account',
    ],
];
