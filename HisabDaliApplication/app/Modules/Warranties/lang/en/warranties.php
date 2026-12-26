<?php

/** Warranties of what was sold (M63.02). Written by hand (batch 38). */
return [
    'title' => 'Warranty',
    'one' => 'Warranty',
    'ask' => 'Is there a warranty?',
    'ask_hint' => 'IMEI, serial, memo number or name of the customer',
    'none' => 'There is no warranty yet. Write the warranty on the page of a good, and it is made with every sale.',
    'not_found' => 'No warranty was found for this number, memo or name.',
    'show' => 'Showing',
    'tabs' => ['all' => 'All', 'runs' => 'Running', 'soon' => 'Ends in 30 days', 'ended' => 'Ended', 'void' => 'Not any more'],
    'standing' => ['runs' => 'Under warranty', 'ended' => 'Warranty has ended', 'void' => 'No warranty any more (goods returned or sale cancelled)'],
    'by' => ['company' => 'The company', 'shop' => 'The shop'],
    'until' => 'Warranty until :day',
    'replace_until' => 'Replaced if it fails until :day',
    'pieces' => 'For :n pieces, returned :back',
    'claim' => 'Take it in under warranty',
    'change' => 'Change the warranty',
    'changed' => 'The warranty is changed.',
    'changed_why' => 'Why it was changed',
    'fields' => ['starts_on' => 'Day of the sale', 'ends_on' => 'Last day', 'replace_until' => 'Last day to be replaced', 'given_by' => 'Given by', 'service_center_id' => 'Service centre', 'words' => 'Not covered', 'note' => 'Why you change it'],
    'columns' => ['name' => 'Good', 'number' => 'Number', 'memo' => 'Memo', 'starts' => 'Sold', 'ends' => 'Last day', 'by' => 'Given by', 'state' => 'State'],
    'card' => ['title' => 'Warranty card', 'memo' => 'Memo', 'print' => 'Print the card', 'copy' => 'Copy and send', 'keep' => 'Please bring this card or the memo when you need the warranty.', 'papers' => ['a6' => 'A6', 'thermal80' => '80 mm']],
    'audit' => ['changed' => 'Warranty changed: :name'],
];
