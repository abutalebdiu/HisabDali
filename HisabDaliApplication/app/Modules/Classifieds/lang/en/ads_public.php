<?php

// M80.04, M80.05, M80.16 The public pages of personal ads. English. Added by hand (batch 20).
return [
    'sample' => 'Sample',
    'sample_long' => 'This is a sample, not a real ad. It is here to show what the page of an ad looks like. Nobody can be contacted here.',

    'place' => [
        'label' => 'Place', 'whole' => 'All of Bangladesh', 'division' => ':name division', 'whole_division' => 'All of :name division', 'upazila' => 'Upazila or thana', 'any_upazila' => 'All upazilas',
        'here' => 'You are looking at: :place', 'own' => 'taken from your address', 'see_all' => 'See the whole country', 'more' => ':count in the whole country',
    ],

    'filter' => [
        'by' => 'Who gives it', 'person' => 'A person', 'business' => 'A business', 'verified' => 'Only verified sellers', 'showroom' => 'Showrooms and shops', 'brand' => 'Brand', 'model' => 'Model',
        'from' => 'At least', 'to' => 'At most', 'year_from' => 'From year', 'year_to' => 'To year', 'category' => 'Category', 'all' => 'All categories', 'clear' => 'Clear all', 'on' => 'On',
        'yes' => 'Yes', 'no' => 'No', 'model_after' => 'Choose a brand and press "Show" to see its models.', 'upazila_after' => 'Choose a district and press "Show" to see its upazilas.',
    ],

    'list' => [
        'title' => 'All ads', 'see_all' => 'See all', 'kinds' => 'Narrow it down', 'empty' => 'There are no ads here now.', 'empty_filters' => 'No ads match what you chose. Take away a choice or two.',
        'latest_here' => 'Newest ads: :place', 'number' => ':count',
        'describe' => ':category: ads for new and used things, straight from the seller.',
    ],

    'card' => ['highlight' => 'Highlighted', 'showroom' => 'Showroom or shop', 'exchange' => 'Exchange possible'],

    'vehicles' => [
        'note' => 'People\'s own vehicles and those of showrooms and shops stand here together. Each one says whose it is.',
        'shop_link' => 'See only those of shops and showrooms',
        'people_title' => 'See people\'s own vehicles too',
        'people_text' => 'Only vehicles of showrooms and shops are here. People sell their own in the ads.',
        'people_link' => 'Vehicles of people (:count)', 'both_link' => 'Both together',
    ],

    'show' => [
        'photo_n' => 'Photo :n of :title', 'photo_open' => 'See photo :n bigger', 'photos' => 'Photos', 'details' => 'Details', 'given' => 'Posted: :age',
        'number' => 'Ad number :number', 'yours' => 'This is your ad. Buyers see exactly this.', 'yours_link' => 'Go to my ads',
        'share' => 'Show it to others', 'share_link' => 'Address of this ad', 'share_facebook' => 'Put it on Facebook', 'share_button' => 'Send', 'copied' => 'The address is copied',
    ],

    'seller' => [
        'title' => 'Seller', 'giver' => 'Who posted it', 'person' => 'A person', 'business' => 'Business: :name', 'since' => 'On HisabDali since :year', 'all' => 'See all ads of this seller (:count)',
        'online' => ['today' => 'Was online today', 'week' => 'Was online this week', 'earlier' => 'Last online more than a week ago'],
        'page' => 'Ads of :name', 'count' => ':count ads on show now', 'unproved' => 'The mobile number of this person is proved, their identity is not. Look well before you buy.',
        'proved' => 'HisabDali compared the NID and the face of this person, but has not seen the goods. Look well before you buy.',
    ],

    'market' => [
        'title' => 'What people ask for it',
        'range' => ':low to :high', 'middle' => 'middle :middle',
        'of' => ['model' => 'From :count ads for the same model', 'brand' => 'From :count ads of the same brand', 'place' => 'From :count ads much like it in the same district', 'category' => 'From :count ads of the same kind'],
        'note' => 'These are the prices people asked, not what the things were sold for.',
        'low' => 'This price is well below the others. Ask why, and pay nothing before you have seen it.',
    ],

    'gone' => [
        'title' => 'This ad is no longer here', 'sold' => 'It has been sold.', 'over' => 'The ad is not running any more.', 'similar' => 'Other ads like it', 'none' => 'There are no other ads like it now.', 'back' => 'See :category',
    ],

    'safety' => [
        'title' => 'Buy and sell safely', 'read' => 'Everything about buying and selling safely', 'intro' => 'What you buy through an ad is between you and the other person. HisabDali does not hold the money, so it cannot bring it back when you are cheated. Keep a few things in mind.',
        'tips' => [
            'Send no money before you have seen it, not even a delivery charge.',
            'Meet where there are people around.',
            'Check the thing against its papers.',
            'See that what you looked at is what gets packed.',
            'Give your OTP or PIN to nobody.',
        ],
        'parts' => [
            ['Before you buy', ['Be careful when the price is far below the others.', 'Look at the seller\'s page: since when they are here, and what else they sell.', 'Talk in the HisabDali chat. There is a record of what was said, and your number stays hidden.', 'Do not follow a link to another site to pay or to give your details.']],
            ['When you meet', ['Meet by day, in a market or a shop. Take somebody with you.', 'Switch it on, open it, measure it.', 'Pay once the thing is in your hands.']],
            ['Mobile phones', ['Check the IMEI number against the box and the receipt.', 'See whether an account or a lock of the person before is still on it.']],
            ['Cars and motorcycles', ['Look at the registration, fitness and tax token. Check the owner\'s name and the engine and chassis numbers against the vehicle.', 'Change the owner at BRTA, not only by word of mouth.']],
            ['Homes and land', ['Check the deed, the mutation and the land tax receipts yourself or with a lawyer.', 'Pay no advance for a home to rent that you have not seen. Make a written agreement.']],
            ['When you are the seller', ['When somebody shows you an SMS that the money was sent, look in your own account.', 'Nobody needs your OTP, PIN or a code to pay you. Whoever asks wants to cheat you.', 'Leave your full home address out of the ad.']],
        ],
        'help_title' => 'When something is wrong', 'help' => 'Report it from the page of the ad, and we look at it. If you lost money, tell the police without delay.', 'contact' => 'Tell us', 'rules' => 'Ad rules',
    ],
];
