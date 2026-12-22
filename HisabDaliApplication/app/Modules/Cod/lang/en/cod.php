<?php

// M18.01, M18.10 The money of orders paid at the door: words in English. Added by hand (batch 14).

return [
    'title' => 'Who has the money',
    'intro' => 'Money of online orders that has not reached you yet. When it does, press "I have the money" on the order.',
    'tabs' => ['carried' => 'With a courier or your man', 'owed' => 'Owed by the buyer', 'waiting' => 'Goods on the way', 'received' => 'Received'],
    'orders' => ':count orders',
    'holders' => 'How much with whom',
    'since' => 'since :day',
    'search' => 'Order number, buyer or courier',
    'empty' => 'Nothing here.',
    'columns' => ['order' => 'Order', 'buyer' => 'Buyer', 'holder' => 'Who has it', 'since' => 'Since', 'amount' => 'Amount'],
    'who' => ['owed' => 'The buyer', 'received' => 'You'],
    'now' => [
        'waiting' => 'The goods are on the way. :total is to be taken when they are given.',
        'carried' => ':total is with :who.',
        'owed' => 'The buyer pays :total later.',
        'received' => 'You have :total.',
        'nothing' => 'The goods came back, there is no money to take.',
    ],
    'move' => ['part' => 'A part of it came in', 'taken_back' => 'Taken back, it was written by mistake', 'waiting' => 'Goods sent', 'carried' => 'Taken by the one who gave the goods', 'owed' => 'The buyer pays later', 'received' => 'In your account', 'nothing' => 'Goods came back'],
    'history' => [
        'good' => 'In the last :days days this number took :taken orders and none came back.',
        'mixed' => 'In the last :days days this number took :taken, refused :refused and was not there for :away. Call before you send.',
    ],
];
