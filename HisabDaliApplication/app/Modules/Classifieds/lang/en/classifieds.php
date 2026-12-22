<?php

// M80.02, M80.03 Personal ads: the poster's pages, the rules, the admin's list and settings. Added by hand (batch 19).
return [
    'no_title' => 'No title yet',
    'other_of' => ':name: something else',

    'states' => [
        'draft' => 'Draft', 'review' => 'Being checked', 'fix' => 'Needs a change', 'live' => 'Live', 'sold' => 'Sold', 'closed' => 'Closed by you', 'expired' => 'Ended', 'rejected' => 'Taken down',
    ],

    'fields' => [
        'title' => 'What are you offering? (title)', 'category' => 'Category', 'condition' => 'Condition', 'price' => 'Price (Tk)', 'price_type' => 'Kind of price', 'negotiable' => 'The price can be talked about', 'exchange' => 'I would also swap it',
        'brand' => 'Brand', 'model' => 'Model', 'brand_name' => 'Brand not in the list? Write it', 'model_name' => 'Model not in the list? Write it', 'description' => 'Description', 'photos' => 'Photos', 'business' => 'Whose ad is it',
        'district' => 'District', 'upazila' => 'Upazila or thana', 'area' => 'Area', 'name' => 'The name buyers see', 'mobile' => 'Mobile number', 'contact' => 'How buyers reach you',
        'whatsapp' => 'This number is on WhatsApp too, show that to buyers', 'code' => 'The code from the SMS', 'rules' => 'I have read the rules, I am 18 or older, and I post this ad by them', 'reason' => 'Reason',
    ],
    'help' => [
        'title' => 'For example: Walton fridge 252 litres, used for 2 years. 10 to 70 letters. No phone number or link here.',
        'category' => 'You can leave this for now; we suggest a few from the title.',
        'price' => 'Whole taka, for example 25000 or 25,000.',
        'brand_name' => 'Leave this empty if you picked one above.',
        'model' => 'Picking a model fills in what is known about it. Please check it.',
        'description' => '20 to 4000 letters. How long it was used, what comes with it, and any problem it has.',
        'photos' => 'At least :least, at most :most. Up to :mb MB each, JPG, PNG or WebP. You can pick several at once.',
        'photos_private' => 'Where a photo was taken is removed from it. Until the ad is live nobody sees the photos but you and the people here who check ads.',
        'area' => 'The name of the neighbourhood or market. No house number.',
        'place' => 'Filled in from your address. Change it if the thing is somewhere else.',
        'mobile' => 'The number of your account. For another number we send a code to it first.',
    ],

    'contact' => [
        'phone_chat' => 'Phone and chat', 'phone_chat_help' => 'Only buyers who are logged in with a proved number see yours.',
        'chat' => 'Chat only', 'chat_help' => 'Nobody sees your number.',
    ],

    'post' => [
        'title' => 'Post an ad',
        'intro' => 'Used or new things, a home to rent, land, or your work. No business needed.',
        'login_first' => 'Log in to post an ad. No account yet? Open one with your mobile number.',
        'begin' => 'Start',
        'one_thing' => 'One thing in one ad.',
        'drafts' => 'You began these',
        'go_on' => 'Go on',
        'untitled_category' => 'No category yet',
        'step_what' => 'What it is', 'step_details' => 'Details and price', 'step_photos' => 'Photos', 'step_where' => 'Where', 'step_contact' => 'Contact',
        'choose' => 'Choose',
        'suggested' => 'From your title it looks like:',
        'use_category' => 'Use this category',
        'category_first' => 'Pick a category above first; what it needs will then show here.',
        'optional' => 'optional',
        'yes' => 'Yes', 'no' => 'No',
        'person' => 'My own', 'business_help' => 'Posted for your business it says "Business ad".',
        'pick_photos' => 'Choose photos', 'add_photos' => 'Add the photos',
        'main_photo' => 'Main photo', 'make_main' => 'Make it the main one', 'up' => 'Earlier', 'down' => 'Later', 'remove' => 'Remove',
        'photo_n' => 'Photo :n',
        'send_code' => 'Send a code to this number', 'check_code' => 'Check the code', 'code_needed' => 'This is not the number of your account. Prove with a code that it is yours to use.',
        'proved' => 'Number proved',
        'save' => 'Keep as draft', 'look' => 'Look at it, then send',
        'fix_errors' => 'A few things need a change. Everything you wrote is kept.',
        'kept_days' => 'Only you see a draft. It is deleted when you leave it for :days days.',
    ],

    'look' => [
        'title' => 'Look at it before you send it',
        'intro' => 'This is how buyers will see it.',
        'back' => 'Change something',
        'send' => 'Send the ad',
        'left' => ':group: you can post :count more for free (in :days days).',
        'none_left' => ':group: your free ads of these :days days are used up. Close an earlier one to send this; until then it stays a draft.',
        'review_note' => 'We look at every ad first, then it goes live. It stays live for :days days.',
        'not_open_yet' => 'To be plain: the pages where everybody sees the ads are not open yet, so nobody will see this right after you send it. Ads we have checked will show there once they open.',
        'number_hidden' => 'Number hidden, chat only',
    ],

    'mine' => [
        'title' => 'My ads',
        'intro' => 'Your drafts and every ad you sent.',
        'empty' => 'You have no ads yet.',
        'count' => ':count ads',
        'sent_on' => 'Sent :date',
        'touched_on' => 'Last written :date',
        'open' => 'Go on', 'view' => 'View', 'change' => 'Change', 'close' => 'Close', 'delete' => 'Delete', 'reopen' => 'Post again',
        'change_note' => 'When you change an ad it becomes a draft again, and is checked again after you send it.',
        'reason' => 'Reason: :reason',
        'state_note' => [
            'review' => 'We have not looked at it yet. Nobody but you sees it.',
            'fix' => 'Change what we asked for and send it again.',
            'rejected' => 'It cannot go live again.',
        ],
    ],

    'done' => [
        'saved' => 'The draft is kept.', 'photos' => 'The photos are kept.', 'sent' => 'Ad :number was sent. We will look at it; until then nobody else sees it.',
        'changing' => 'The ad is a draft now. Change it and send it again.', 'closed' => 'The ad is closed.', 'deleted' => 'The draft and its photos are deleted.',
        'code_sent' => 'The code was sent. Type it below when the SMS comes.', 'proved' => 'The number is proved.', 'taken_down' => 'Ad :number was taken down and the poster was told why.', 'settings' => 'The rules of ads are saved.',
    ],

    'errors' => [
        'closed' => 'No new ads are taken in right now. Please try again later.',
        'minor' => 'You must be 18 or older to post an ad.',
        'drafts' => 'You have :max drafts already. Finish or delete one before you begin another.',
        'unfinished' => 'The ad is not finished yet. Please fix what is marked in red.',
        'limit' => ':group: :count free ads in :days days, and yours are used up. This one stays a draft. Close an earlier one and send it again.',
        'not_draft' => 'This ad is not a draft any more. To change it, press "Change" under My ads.',
        'moved_on' => 'The ad has moved on meanwhile. Please look at the page again.',
        'down_already' => 'It was taken down already.',
        'rules' => 'Tick the rules to send the ad.',
        'title_contact' => 'The title cannot hold a phone number or a link. Put those in the contact fields.',
        'price' => 'Write whole taka, for example 25000. No decimals.',
        'code' => 'The code has 6 digits.',
    ],

    'need' => [
        'category' => 'Pick a category.', 'category_closed' => 'This category takes no new ads now. Pick another one.',
        'title' => 'The title needs :least to :most letters.', 'title_contact' => 'The title cannot hold a phone number or a link. Put those in the contact fields.',
        'description' => 'The description needs :least to :most letters.', 'description_contact' => 'No phone number, e-mail or link in the description. Put the number in the contact fields.',
        'text_contact' => 'No phone number, e-mail or link here.',
        'banned' => 'Ads about ":word" are not allowed. If you meant something else by it, use other words.',
        'condition' => 'Pick the condition it is in.', 'price' => 'Write the price.', 'price_type' => 'This category does not take that kind of price.',
        'brand' => 'Pick a brand, or write it if it is not in the list.', 'field' => ':field is needed.', 'field_wrong' => ':field is not right yet.',
        'photos' => 'At least :least photos are needed, there are :have.', 'photos_many' => 'At most :most photos can be kept. Remove a few.',
        'district' => 'Pick the district.', 'upazila' => 'Pick the upazila or thana.', 'area' => 'Write the name of the area.',
        'name' => 'Write the name buyers will see.', 'mobile' => 'Give a mobile number, or pick "Chat only".', 'mobile_code' => 'Prove this number with a code.',
        'business' => 'This business is not open in your name now.',
    ],

    'photo' => [
        'too_big' => ':name: the photo is bigger than :mb MB.', 'kind' => ':name: only JPG, PNG or WebP photos.', 'unreadable' => ':name: the photo could not be read, or is far too large.',
        'too_many' => 'At most :max photos can be kept.', 'twice' => ':name: this photo is here already.',
        'warnings' => ['small' => 'The photo is small; buyers will not see much.', 'blurred' => 'The photo looks blurred.', 'screenshot' => 'This looks like a screenshot of a phone. Use a photo you took yourself.'],
    ],

    'rules' => [
        'title' => 'Rules for ads',
        'version' => 'Rules :version, from :date',
        'read' => 'Read the rules for ads',
        'start' => [
            'You must be 18 or older to post an ad.',
            'One thing in one ad. Do not post the same thing again and again.',
            'The thing is your own, or you are allowed to sell it. Nothing stolen, copied or locked.',
            'Write what is true. Say what is wrong with it too. The price is the real price.',
            'Use photos you took yourself. No phone number, logo or mark of others in them, and no screenshots.',
            'No phone number or link in the title, the description or the photos. The number belongs in the contact fields.',
            'No weapons, drugs, medicine, wild animals, gambling, SIMs, bank or mobile accounts, identity papers, or anything the law forbids.',
            'The papers of vehicles, homes and land must be in order. Checking them is up to the buyer.',
            'HisabDali holds no money. The deal is between you and the buyer.',
            'An ad that breaks the rules can be taken down.',
        ],
    ],

    'nothing_yet' => [
        'title' => 'The list of ads is not open yet',
        'text' => 'Ads are being taken in now. Once we have looked at them they will show here. You can write yours already.',
    ],

    'notice' => [
        'taken_down' => ['title' => 'Your ad was taken down', 'body' => 'Ad :number was taken down. Reason: :reason'],
    ],

    'nav' => ['label' => 'Pages of ads', 'ads' => 'Ads', 'categories' => 'Categories', 'fields' => 'Fields', 'conditions' => 'Conditions', 'brands' => 'Brands', 'models' => 'Models', 'settings' => 'Rules and limits'],

    'admin' => [
        'title' => 'Personal ads',
        'intro' => 'Every ad that was sent. Drafts are not here; only their owners see them.',
        'no_approval_yet' => 'The page to approve ads and make them live is not built yet (M80.07, the next batch). For now you can look at them and take one down with a reason. Nobody else sees the ads that were sent.',
        'tabs' => ['review' => 'Being checked', 'marked' => 'Look first', 'live' => 'Live', 'over' => 'Over', 'rejected' => 'Taken down', 'all' => 'All'],
        'search' => 'Number, title or name', 'all_categories' => 'All categories', 'empty' => 'No ads here.',
        'number' => 'Number', 'poster' => 'Posted by', 'state' => 'State', 'sent' => 'Sent', 'marks' => 'What to look at',
        'repeated' => 'A photo is in somebody else\'s ad too', 'word' => 'Word: :word',
        'photo_same' => 'Exactly the same photo:', 'photo_like' => 'Nearly the same photo:',
        'photo_warning' => 'A machine cannot tell whether a phone number, a logo or the mark of another site is in a photo. Please look yourself.',
        'person' => 'Person', 'of_business' => 'Business ad: :name', 'contact' => 'Contact', 'whatsapp' => 'On WhatsApp', 'agreed' => 'Agreed to rules :version on :date',
        'take_down' => 'Take it down', 'take_down_help' => 'The poster reads this reason. An ad that was taken down cannot go live again.',
        'others' => ':count more ads sent by this person',
    ],

    'settings' => [
        'title' => 'Rules and limits of ads',
        'intro' => 'Nothing here costs money. Fees for more ads, TOP and boosts come later (M80.10, M80.11) and start switched off.',
        'start' => 'Starts at :value', 'only' => 'Only a super admin can change these.',
        'fields' => [
            'open' => 'New ads are taken in', 'limits_on' => 'Free ads are counted', 'limit_days' => 'Counted over how many days', 'free_mobile' => 'Mobiles: free ads', 'free_electronics' => 'Electronics: free ads',
            'free_vehicles' => 'Vehicles: free ads', 'free_property' => 'Homes and land: free ads', 'free_services' => 'Services: free ads', 'free_other' => 'Everything else: free ads', 'life_days' => 'Days an ad stays live',
            'max_photos' => 'Most photos in one ad', 'max_drafts' => 'Most drafts of one person', 'draft_days' => 'Days until an untouched draft is deleted',
            'banned_words' => 'Words no ad may hold', 'check_words' => 'Words to look at first', 'rules_bn' => 'Rules for ads (Bangla)', 'rules_en' => 'Rules for ads (English)',
        ],
        'help' => [
            'banned_words' => 'Separate with commas. The blocked products of the shop count here as well, so they need not be written again.',
            'check_words' => 'Separate with commas. Things or work that need a licence. The ad is not stopped, it is only marked in your list.',
            'rules_bn' => 'One rule on each line. Empty: the starting rules. A change gets a new number and date by itself.',
            'rules_en' => 'One rule on each line. Empty: the starting rules.',
        ],
    ],

    'setup' => [
        'in_use' => ':name is in use and cannot be deleted. Take the tick away from "On" instead.',
        'all_categories' => 'All categories', 'all_brands' => 'All brands',
        'follows' => 'Like the one above', 'fields_here' => 'What this category asks for', 'from_above' => 'From the category above', 'effective' => 'What holds now',
        'shop_closed' => '"Ads" is off for this category of the shop, so no new ads are taken in here.',
        'specs' => 'What is known of this model', 'specs_help' => 'Only what you know for certain. Picking the model fills these into the form. Leave empty what you do not know.', 'specs_none' => 'This category has no fields.',
        'errors' => [
            'line' => 'This line is not right: ":line". Write: code | Bangla | English', 'twice' => 'The code ":code" is there twice.', 'options_needed' => 'Write what can be picked.',
            'option_used' => 'There are ads with ":code", so it cannot leave the list.', 'parent' => 'Only a main category can stand above another.', 'has_children' => 'It has sub-categories, so it cannot go under another one.',
            'key_used' => 'This code is there already in this category, or in one above or below it.', 'name_used' => 'This name is there already.',
        ],
    ],

    'audit' => [
        'sent' => 'Ad :number was sent', 'sent_again' => 'Ad :number was changed and sent again', 'changing' => 'Ad :number was taken back to change it', 'closed' => 'Ad :number was closed', 'deleted' => 'Ad :number was deleted',
        'taken_down' => 'Ad :number was taken down', 'settings' => 'The rules of ads were changed (:count)', 'setup_created' => 'Added to the lists of ads: :name', 'setup_updated' => 'Changed in the lists of ads: :name', 'setup_deleted' => 'Deleted from the lists of ads: :name',
    ],
];
