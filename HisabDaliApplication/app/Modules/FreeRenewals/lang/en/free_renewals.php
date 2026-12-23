<?php

// M47.05 Renewals of domains, hosting and the like of clients. Added by hand (batch 29).
return [
    'title' => 'Domain and hosting renewals',
    'intro' => 'The last days of the domains, hosting, SSL or maintenance of your clients in one place, so that none is missed.',
    'kinds' => ['domain' => 'Domain', 'hosting' => 'Hosting', 'ssl' => 'SSL', 'email' => 'E-mail', 'maintenance' => 'Maintenance', 'software' => 'Software', 'other' => 'Something else'],
    'payers' => ['us' => 'We pay', 'client' => 'The client pays'],
    'views' => ['soon' => 'Ending soon', 'over' => 'Already over', 'all' => 'All running', 'ended' => 'Not renewed any more'],
    'states' => ['ended' => 'Not renewed any more'],
    'left' => ['days' => ':n days left', 'today' => 'Last day today', 'over' => 'Over for :n days'],
    'length' => ['years' => '{1} :n year|[2,*] :n years', 'months' => '{1} :n month|[2,*] :n months'],
    'by_itself' => 'Renews by itself', 'every_kind' => 'Every kind', 'every_client' => 'Every client', 'search' => 'Name, client or provider',
    'none' => 'Nothing is written yet. Begin with a domain or the hosting of a client.', 'none_view' => 'Nothing here.', 'none_here' => 'Nothing is written.',
    'twice' => 'A paper of this client has a last day under the same name, so both places will remind you. Switch the reminder of one of them off:',
    'papers' => 'The picture of a bill is kept with the papers of the client; it needs no last day there.',
    'form' => [
        'create' => 'New domain, hosting or service', 'edit' => 'Change details', 'pick' => 'Choose', 'no_project' => 'Of no project', 'no_client' => 'Add a client first.', 'to_clients' => 'Page of clients',
        'no_secret' => 'Never write a password, a code or a key here. This is not the place to keep them.', 'provider_help' => 'The company it was bought from.', 'months_help' => 'How many months one renewal runs. For a year write 12.',
        'sums' => 'Cost and price', 'sums_help' => 'Only if you like. With a price, a draft invoice can be made when you renew.', 'paper_help' => 'A picture or PDF. It is kept with the papers of the client.',
    ],
    'renew' => [
        'title' => 'It was renewed', 'cost_help' => 'What you paid, in taka. It is written as an expense under "Domains, hosting and software". Leave it empty when the expense is written already.', 'wallet' => 'If you paid from a wallet in dollars, write the cost on the page of the wallet, not here.', 'to_wallets' => 'Page of wallets',
        'client_pays' => 'The client pays for it, so no cost is written here.', 'draft' => 'Make a draft invoice of :sum for the client (it is not sent)',
    ],
    'text' => ['title' => 'Tell the client', 'help' => 'Copy it into a mail or a message. The software sends nothing to the client.', 'other' => 'In the other language', 'ends' => 'Your :kind :name ends on :date.', 'ended' => 'Your :kind :name ended on :date.', 'price' => 'Renewing it for :length costs :sum.', 'ask' => 'Please let us know whether we should renew it.'],
    'invoice_line' => ':name, renewal of :kind, :from to :until',
    'history' => ['title' => 'Earlier renewals', 'none' => 'No renewal is written yet.', 'done' => 'done on :date', 'cost' => 'Cost', 'invoice' => 'See the invoice', 'undone' => 'Taken back', 'undo_help' => 'The last day before it comes back, and the expense written with it is reversed. Look at the invoice, if there is one, by itself.'],
    'reminder' => ['title' => 'Set the reminder', 'switch' => 'Remind us in the app when a last day comes near', 'days_help' => 'Write them with commas, for example 30, 7, 1.', 'on' => 'You are reminded in the app :days days before the last day, and when it is over.', 'off' => 'The reminder is off.', 'client' => 'Nothing is sent to the client.'],
    'news' => ['title' => 'Renewals of clients', 'ends' => ':name (:kind) ends on :date, :days days left.', 'today' => ':name (:kind) has its last day today.', 'ended' => ':name (:kind) ended on :date.', 'more' => 'And :n more.'],
    'fields' => [
        'party_id' => 'Client', 'project_id' => 'Project', 'kind' => 'What it is', 'name' => 'Name', 'provider' => 'Provider', 'payer' => 'Who pays', 'ends_on' => 'Last day', 'months' => 'Runs for (months)', 'auto_renew' => 'Renews by itself', 'cost_usual' => 'Usual cost', 'cost_currency' => 'Currency of the cost', 'price' => 'Price for the client', 'price_currency' => 'Currency of the price', 'notes' => 'Notes', 'paper' => 'Picture or PDF of the bill',
        'until' => 'New last day', 'day' => 'Renewed on', 'cost' => 'What it cost (taka)', 'account_id' => 'From which account', 'draft' => 'Invoice', 'note' => 'Note', 'reason' => 'Reason', 'end_reason' => 'Why it is not renewed any more', 'days' => 'How many days before', 'renewal_notice' => 'Reminder', 'form_key' => 'Form', 'end' => 'State',
    ],
    'buttons' => ['add' => 'Add', 'keep' => 'Save', 'edit' => 'Change', 'renew' => 'It was renewed, write it', 'undo' => 'Take back', 'end' => 'Not renewed any more', 'reopen' => 'Take up again'],
    'done' => ['added' => ':name was written.', 'saved' => 'Saved.', 'renewed' => 'The renewal of :name was written, the new last day is :date.', 'undone' => 'The renewal was taken back.', 'undone_invoice' => 'The renewal was taken back. An invoice was made with it, look at that by itself.', 'ended' => ':name is not renewed any more.', 'reopened' => ':name runs again.'],
    'audit' => ['added' => 'Added to the renewals: :name, last day :date', 'changed' => 'Details of a renewal changed: :name', 'renewed' => ':name renewed, new last day :date', 'undone' => 'The renewal of :name was taken back', 'ended' => ':name is not renewed any more', 'reopened' => ':name is back on the list of renewals'],
    'errors' => [
        'client' => 'Choose a client.', 'project' => 'The project does not belong to this client.', 'ended' => 'This is not renewed any more. Take it up again first.', 'not_later' => 'The new last day must be after the old one (:date).', 'client_pays' => 'The client pays for it, so no cost is written here.', 'no_price' => 'Write the price for the client first.',
        'not_last' => 'Only the last renewal can be taken back, and not when the last day was changed after it.', 'secret' => 'A password, a code or a key may not be written here. Leave it out.', 'days' => 'Write numbers from 1 to 365 with commas, at most :max.',
    ],
];
