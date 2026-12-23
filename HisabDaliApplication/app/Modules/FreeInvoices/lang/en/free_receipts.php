<?php

/* M47.02 Money of clients (batch 29). What is refused stands in free_invoices.errors. */

return [
    'title' => 'Money of clients',
    'intro' => 'What came from which client, where it went, and whether you have the paper of the bank.',
    'kinds' => ['payment' => 'Money received', 'use' => 'Paid from an advance', 'release' => 'From an invoice to the advance', 'refund' => 'Given back to the client'],
    'none' => 'No money is written down yet.',
    'no_paper' => 'Paper of the bank missing',
    'only_missing' => 'Only those with a missing paper',
    'reversed' => 'Taken back',
    'pick' => ['title' => 'Whose money has come?', 'refund' => 'Who gets money back?', 'due' => ':amount to come', 'none' => 'First write down a client.', 'none_refund' => 'No client has paid ahead, so there is nothing to give back.', 'ahead' => ':amount ahead'],
    'fields' => [
        'party_id' => 'Client', 'currency' => 'Currency', 'to' => 'Where it came to', 'from' => 'Where it went from', 'minor' => 'Settled in all, :currency', 'minor_plain' => 'In all', 'fee' => 'Kept by the marketplace, :currency', 'fee_plain' => 'Fee of the marketplace', 'transfer' => 'Cost of the transfer, :currency', 'transfer_plain' => 'Cost of the transfer', 'rate' => 'Today 1 :currency = how many taka', 'rate_plain' => 'Rate',
        'got' => 'Taka that came', 'tax' => 'Tax the bank took, in taka', 'day' => 'On which day', 'invoice_ids' => 'For which invoices', 'advance' => 'This is an advance, for no invoice', 'project_id' => 'Project of the advance', 'certificate_no' => 'Number of the bank\'s certificate', 'certificate_on' => 'Date of the certificate', 'certificate_got' => 'I have the paper', 'note' => 'Note',
        'refund_minor' => 'How much goes back, :currency', 'refund_plain' => 'How much goes back', 'paid' => 'Taka that left',
    ],
    'groups' => ['wallets' => 'Marketplaces and wallets', 'accounts' => 'Bank, bKash, cash'],
    'form' => [
        'from' => 'Money of :client', 'other_currency' => 'Another currency', 'minor_help' => 'The whole sum before fees: that much comes off the invoice.', 'fee_help' => 'For example what Upwork or Fiverr keeps. Leave it empty when there is none.', 'usual_fee' => 'With the usual fee of :percent% it is :amount',
        'wallet_help' => 'Into a wallet: type the rate of today.', 'account_help' => 'In taka: type what came, the rate follows from it.', 'rate_last' => 'Last rate written: :rate (:day)', 'tax_help' => 'Type what the paper of the bank says. The software works out no tax.',
        'taka_help' => 'The money that came, the fees and the tax together come off the invoice.',
        'oldest' => 'When none is ticked, the oldest is paid first.', 'none_due' => 'This client has no open invoice in this currency. The money is kept as an advance.', 'rest_ahead' => 'Keep what is over as an advance', 'paper' => 'Paper of the bank', 'paper_help' => 'Keep the certificate of foreign money safe. A tax adviser needs it when there are questions on tax.',
        'no_wallet' => 'If money stands at a marketplace, add a wallet first.', 'to_wallets' => 'Page of wallets', 'save' => 'Write it down',
    ],
    'one' => ['net' => 'Came in', 'net_wallet' => 'Into the wallet', 'back' => 'Went back', 'fee' => 'Fee of the marketplace', 'transfer' => 'Cost of the transfer', 'tax' => 'Tax the bank took', 'rate' => 'Rate', 'rows' => 'What it was used for', 'ahead' => 'Kept as an advance', 'ahead_used' => 'Out of the advance', 'off_invoice' => 'Taken off the invoice', 'paper_save' => 'Keep the paper', 'take_back' => 'Take this back', 'take_back_help' => 'The books, the invoices and the wallet will be as before.'],
    'refund' => ['title' => 'Give an advance back', 'button' => 'Give the advance back', 'left' => ':amount was paid ahead', 'help' => 'This only writes it down. You send the money yourself.', 'wallet_help' => 'Out of a wallet: leave the taka empty.', 'save' => 'Write it down'],
    'done' => ['saved' => 'The money is written down.', 'refunded' => 'The money given back is written down.', 'paper' => 'The paper is written down.', 'reversed' => 'It is taken back.'],
    'audit' => ['paper' => 'Paper of the bank changed for :number'],
];
