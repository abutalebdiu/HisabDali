<?php

// M80.12 Packages of ads: buying one, what the shop does with it, its page among the ads, the finance admin's part. The words of the
// package form stand in ad_packages.php, many words about orders in ad_boosts.php. Added by hand (batch 22).
return [
    'title' => 'Package of ads',
    'singular' => 'Package of ads',
    'intro' => 'By the month, for shops and dealers who give ads all the time. Without one the free ads stay as they are.',
    'nav' => ['index' => 'Packages', 'ads' => 'Ads and TOP', 'stats' => 'How many looked', 'shop' => 'Page of the shop'],
    'months' => '{1} :count month|[2,*] :count months',
    'a_month' => 'a month',
    'a_month_label' => 'One month',
    'of' => ':used of :all',
    'now' => 'Running now',
    'until' => 'Until :date.',
    'paid_until' => 'The months after that are paid too, until :date.',
    'none' => 'No package yet.',
    'no_running' => 'No package is running now.',
    'see' => 'See the packages',
    'off' => 'Packages are not sold at the moment.',
    'buy_title' => 'Pick a package',
    'more_title' => 'Take more months',
    'after' => 'What you buy now begins on :date, when the one before is over.',
    'ask_owner' => 'You may not buy packages. Please ask the owner.',
    'orders' => 'Orders so far',
    'places' => 'Ads of the package',
    'tops' => 'On top now',
    'look' => 'This ad takes a place of the package ":name" and none of the free ones. Places left in the package: :count.',
    'why_taken' => 'Why it was stopped: :why',
    'back_closed' => 'The business was closed before the money came',

    'mine' => 'Do you give ads for a shop or business all the time? There are packages by the month: more ads, going up by themselves, and TOP.',

    'gives' => [
        'ads' => ':count more ads in :days days, beside the free ones', 'lift' => 'Ads go to the top of the list by themselves, every :hours hours', 'top' => 'TOP for :count of your ads at once, you pick which',
        'stats' => 'How many people looked at all ads of the shop', 'shop' => 'A page of its own for the shop with all its ads',
        'everywhere' => 'In every category and district', 'only' => 'Only for: :category, :district',
    ],

    'terms' => [
        'The months begin when we have found the money, or after the ones that still run.',
        'Nothing is ever charged by itself. We remind you with a notification before the end, and you buy again if you want to.',
        'The price and what you get do not change for months you have paid.',
        'When the months are over, TOP and going up by itself stop. Ads that are live stay until their own last day; only new ones above the free number are not taken.',
        'Pick the shop under "Whose ad" when you give an ad, or it does not take a place of the package.',
        'No ad is lifted at night.',
        'If we stop the package, you get the money for the days that were left. If you stop using it yourself, nothing goes back.',
        'We do not promise that things will sell.',
    ],

    'stages' => ['open' => 'Not paid', 'checking' => 'Checking the money', 'cancelled' => 'Cancelled', 'later' => 'Begins later', 'running' => 'Running', 'over' => 'Over', 'back' => 'Money goes back', 'given_back' => 'Money given back', 'stopped' => 'Stopped'],
    'stage_note' => [
        'open' => 'Please pay. If no money has come by :date, the order is cancelled by itself.',
        'checking' => 'We are comparing what you sent. We tell you when it is done.',
        'cancelled' => 'The order is cancelled. No money was taken.',
        'later' => 'We have the money. It begins on :from and runs until :until.',
        'running' => 'It runs until :until.',
        'over' => 'These months are over.',
        'back' => 'The package was stopped. You get :back back, the way you paid.',
        'given_back' => 'The package was stopped. :back was given back. Number: :note',
        'stopped' => 'The package was stopped. No money goes back, because: :note',
    ],
    'cancel_why' => ['owner' => 'Cancelled by who ordered it', 'expired' => 'No money came in time'],

    'ads' => [
        'title' => 'Ads of the shop', 'intro' => 'All ads in the name of the shop. Pick here which ones stand on top of the lists as TOP; one press puts an ad there, one press takes it down.',
        'empty' => 'There is no ad in the name of the shop here. Pick the shop under "Whose ad" when you give an ad.',
        'by' => 'given by :name', 'not_live' => 'Not live now', 'on' => 'TOP until :date', 'bought' => 'TOP bought until :date', 'place' => 'On a place of the package', 'put' => 'Put on top', 'take' => 'Take from the top',
    ],
    'stats' => [
        'title' => 'How many looked', 'span' => 'How many days', 'last' => 'Last :days days', 'by_ad' => 'By ad', 'by_day' => 'By day',
        'without' => 'The package that runs now has no such figures. The figures of each single ad stand under "My ads" for free.',
    ],
    'shop' => [
        'title' => 'Page of the shop among the ads', 'intro' => 'All ads of the shop at one address. You can put it on your card or on Facebook.', 'without' => 'The package that runs now has no page for the shop.',
        'address' => 'Address of the page', 'open' => 'See the page', 'about' => 'A few words about the shop', 'about_help' => 'What you sell, for how many years, what you are good at. Up to 600 letters. No phone number or link; those belong in the contact part of an ad.',
        'removed' => 'We took the last text down. Reason: :reason. You can write a new one.',
    ],
    'site' => [
        'link' => 'Page of :name', 'kind' => 'Ads of a shop', 'search' => 'Search in this shop', 'empty' => 'This shop has no ads at the moment.', 'describe' => ':name, :place. All ads of the shop in one place.',
        'careful' => 'The shop pays for this page. That does not mean that HisabDali has checked the shop. Never pay in advance, and look at things first.',
    ],

    'errors' => [
        'not_offered' => 'This package cannot be bought now. Please look at the page again.',
        'business' => 'The business is not active now, so no package can be bought.',
        'banned' => 'The ads of the owner are hidden or shut because of the rules, so no package can be bought.',
        'price_changed' => 'The price has changed, it is :amount now. No money was taken. Pick again if you like.',
        'checking' => 'We are still checking the money of the last order. Please try again after that.',
        'no_payment_now' => 'No payment can be told for this order now.',
        'txn_used' => 'This transaction ID was used before.',
        'decided' => 'This was decided already.',
        'own_order' => 'Nobody decides on an order of their own or of their own business. Another admin does it.',
        'not_open' => 'The order cannot be cancelled now.',
        'not_due' => 'Nothing is left to give back by hand for this order.',
        'nothing_left' => 'Less than a whole day is left, it ends by itself.',
        'none' => 'No package is running now.',
        'top_none' => 'This package has no TOP.',
        'top_full' => 'All places on top are taken (:count). Take one ad down first.',
        'top_state' => 'Not everybody sees this ad now, so it cannot be put on top.',
        'top_fits' => 'The package does not hold for this ad. :for',
        'about_contact' => 'No phone number, e-mail or link can stand here.',
        'about_banned' => '":word" cannot stand here. Please write it another way.',
    ],
    'admin_errors' => [
        'empty' => 'A package has to give at least one thing.', 'last' => 'Packages are being sold and this is the only active one. Stop selling first, or switch another one on.',
        'bought' => 'This package was ordered, so it cannot be deleted. Take the tick from "On" instead.', 'none_on' => 'Make at least one active package before you start to sell.', 'hours' => 'The last hour has to be after the first.',
    ],

    'done' => [
        'sent' => 'We have it. We compare it and tell you.', 'cancelled' => 'The order is cancelled.', 'top_on' => 'The ad is on top now.', 'top_off' => 'The ad is no longer on top.', 'words' => 'The words are kept.',
        'approved' => 'The money is there and the package is on.', 'rejected' => 'They were told that the money was not found.', 'revoked' => 'The package is stopped and the reason was told.', 'given_back' => 'Written down as given back.', 'waived' => 'Nothing goes back, and the reason was told.', 'words_down' => 'The words of the shop were taken down.',
    ],

    'overview' => 'Money for packages of ads, this month',

    'admin' => [
        'title' => 'Orders of packages',
        'intro' => 'Packages bought by shops and dealers. Compare money that was sent by hand with bKash, Nagad or the bank before you approve it. Money paid online is compared by itself.',
        'nav' => ['packages' => 'Packages', 'orders' => 'Orders'],
        'tabs' => ['check' => 'To compare', 'back' => 'To give back', 'running' => 'Running', 'paid' => 'Paid', 'open' => 'Not paid', 'cancelled' => 'Cancelled', 'all' => 'All'],
        'search' => 'Order, transaction ID or business', 'business' => 'Business', 'by' => 'Ordered by', 'not_active' => 'not active now', 'shops' => 'Shops that have it now',
        'selling' => 'Packages are being sold.', 'not_selling' => 'Packages are not sold now, shops cannot buy them. Set the packages and prices, then switch it on in the settings.',
        'approve_help' => 'Write how much really came. The months begin now, or after the ones that still run.',
        'runs_now' => 'This business has now: :name, until :date. Ads on places of the package: :used.',
        'revoke_title' => 'Stop the package', 'revoke_help' => 'TOP and going up by itself stop now, live ads stay. The money for the whole days that are left has to go back: :amount.', 'revoke_reason' => 'Reason (the shop reads it)', 'revoke_button' => 'Stop the package',
        'words_title' => 'Words on the page of the shop', 'words_reason' => 'Why you take them down (the shop reads it)', 'words_button' => 'Take the words down', 'others' => 'More orders of this business',
    ],

    'notice' => [
        'running' => ['title' => 'We have the money, the package is on', 'body' => ':what runs now, until :until. Pick which ads stand on top. Order :number.'],
        'later' => ['title' => 'We have the money', 'body' => ':what begins on :from and runs until :until. Order :number.'],
        'refused' => ['title' => 'We did not find the money', 'body' => 'Order :number of a package. Reason: :reason. Please send the right details.'],
        'ending' => ['title' => 'Your package of ads is ending', 'body' => ':name runs until :until. Take more months before that if you want to keep it. Nothing is charged by itself.'],
        'over' => ['title' => 'Your package of ads is over', 'body' => ':name is over. Live ads stay until their own last day. TOP and going up by itself have stopped.'],
        'revoked' => ['title' => 'Your package of ads was stopped', 'body' => ':name. Reason: :reason. You get :back back for the days that were left. Order :number.'],
        'back_done' => ['title' => ':back was sent back', 'body' => 'Order :number of a package. Number of the transfer: :note'],
        'back_waived' => ['title' => 'No money goes back for order :number', 'body' => 'Reason: :note'],
        'words' => ['title' => 'The words on the page of your shop were taken down', 'body' => 'Reason: :reason. You can write new ones.'],
        'admin_sent' => ['title' => 'Money of a package to compare', 'body' => 'Order :number of a package of ads, :amount.'],
        'admin_back' => ['title' => 'Money of a package to give back', 'body' => 'Order :number of a package of ads, :back to give back.'],
    ],

    'audit' => [
        'placed' => 'Package of ads ordered: :number', 'payment_sent' => 'Payment told for package order :number', 'paid' => 'Package order :number paid', 'payment_refused' => 'Payment of package order :number not found',
        'cancelled' => 'Package order :number cancelled', 'revoked' => 'Package order :number stopped, money to give back', 'back_done' => 'Money of package order :number given back', 'back_waived' => 'No money goes back for package order :number',
        'top_on' => 'Ad :number put on top by the package', 'top_off' => 'Ad :number taken from the top of the package', 'shop_words' => 'Words on the page of the shop among the ads changed', 'shop_words_down' => ':name: words on the page of the shop taken down',
        'package_created' => 'Package of ads added: :name', 'package_updated' => 'Package of ads changed: :name', 'package_deleted' => 'Package of ads deleted: :name',
    ],
];
