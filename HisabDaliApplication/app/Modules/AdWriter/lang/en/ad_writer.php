<?php

// M80.17 Help with writing ads and answers. Added by hand (batch 48).

return [
    'title' => 'Write it from the pictures',
    'how' => 'If you do not like to write, the AI writes it for you',
    'again' => 'Write it once more',
    'intro' => 'The AI looks at the pictures and fills in the title, the description and what else can be seen. You read and correct it, and you send it. Nothing you wrote is changed.',
    'pick' => 'First add pictures of the thing',
    'words' => 'A few words, if you like',
    'words_help' => 'For example: used for 2 years, a scratch on the right side. You can leave it empty. No names or mobile numbers.',
    'notice' => 'Up to the first :count pictures of the ad and what you wrote go to the company of the AI service. Keep people, papers and numbers out of the pictures. Where they were taken is removed before.',
    'button' => 'Write it from the pictures',
    'done' => 'It is written. Read it, change what you want, then keep the draft.',
    'on_form' => 'The AI wrote the fields marked in violet. They are not kept yet and were not sent anywhere. The AI can be wrong, so read them.',
    'still_open' => 'Fields written by the AI that you have not looked at yet: :count. Tick or change them, then the ad can be sent.',
    'drop' => 'I do not want this',
    'sample' => 'A sample text: no real AI is connected here.',
    'check' => 'Written by AI, please check',
    'unsure' => 'The AI is not sure either.',
    'seen' => 'Seen, it is right',
    'all_seen' => 'I read every field the AI wrote, and they are right',
    'all_seen_help' => 'You answer for what your ad says, so correct mistakes first.',
    'offer' => 'Written by the AI (yours stays as it is):',
    'take' => 'Use this instead of mine',
    'to_consents' => 'Consent page',
    'log_text' => 'The person wrote nothing more.',

    'payer' => [
        'title' => 'Paid from',
        'free' => ':name: 1 of the free AI drafts of this month (:left left)',
        'credit' => ':name: :cost AI credits (you have :have)',
        'short' => ':name: the free ones are used, :cost AI credits are needed (you have :have)',
        'platform' => 'HisabDali pays, it costs you nothing (:left more times this month)',
    ],

    'price' => [
        'take' => 'Use the middle price :price',
        'note' => 'This is what others ask, not a guess of the AI. It does not mean that it sells for this.',
        'done' => 'The middle price is filled in. Change it if you like.',
        'none' => 'There are still too few ads for things like this, so no price can be suggested. Write your own price.',
    ],

    'start' => [
        'title' => 'Begin with pictures',
        'text' => 'Add pictures of the thing. On the next page the AI can write the ad from them, if you like.',
        'button' => 'Go on with pictures',
    ],

    'words_of_ai' => [
        'own' => 'Part of the text was written by AI',
        'admin' => 'Part of the text was written by AI; the poster read and sent it',
        'buyer' => 'AI helped to write this text',
    ],

    'auto' => [
        'title' => 'Answer "Is it still there?" by itself',
        'help' => 'When somebody asks in a talk whether it is still there, "Yes, it is." goes out once, as long as the ad is live. It says nothing more, and both of you see that it is an automatic answer. Once you write in that talk, none goes any more. It needs no AI and costs nothing.',
        'mark' => 'Automatic answer',
        'is_on' => 'It is on',
        'is_off' => 'It is off',
        'on' => 'Switch on',
        'off' => 'Switch off',
        'done_on' => 'Switched on. "Is it still there?" is now answered by itself.',
        'done_off' => 'Switched off. You give all answers yourself now.',
    ],

    'quick' => [
        'there' => 'They ask whether it is still there. One press sends the answer:',
        'price' => 'They ask about a lower price. One press sends the answer:',
        'see' => 'They ask where it can be seen. One press sends the answer:',
    ],
    'answers' => [
        'yes_area' => 'Yes, it is. You can see it in :area.',
        'see_area' => 'It is in the area :area. When do you want to see it?',
        'reserved' => 'It is kept for somebody now.',
        'name_price' => 'Tell me what you would pay: send a price offer.',
    ],
    'mark_sold' => 'You wrote that it is sold, but the ad does not say so yet.',
    'mark_sold_link' => 'Say that it is sold',

    'reply' => [
        'open' => 'Write an answer for me (AI)',
        'notice' => 'The facts of the ad and the last few messages of this talk go to the company of the AI service, with names and numbers hidden. The answer only fills the box below; you send it.',
        'button' => 'Write an answer',
        'filled' => 'The AI wrote an answer in the box below. Read and correct it, then send it.',
    ],

    'no_number' => 'To switch it on, write 1 or more here.',

    'no_ai' => [
        'off' => 'Writing with AI is off now. Please write it yourself.',
        'age' => 'Please tell us first whether you are 18 or older. The question comes when you open My account.',
        'minor' => 'AI cannot be used under the age of 18.',
        'consent' => 'You have not agreed to the use of AI, so nothing is sent. You can agree if you like; you can also write the ad yourself.',
        'nobody_pays' => 'AI is not on for you now. Please write it yourself.',
        'photos' => 'Add at least one picture first.',
        'payer' => 'Please pick again which business pays.',
        'banned' => 'Ads about ":word" are not allowed, so it was not shown to the AI either.',
        'forbidden' => 'From the pictures this may be something that cannot be advertised. Please look at the rules; if that is wrong, write the ad yourself and we will look at it.',
        'unclear' => 'Nothing could be written from the pictures. Take one more from near, in good light, or write it yourself.',
        'failed' => 'It could not be written now. Please try again a little later, or write it yourself. Nothing was taken for this try.',
        'waits' => 'It is being written. Open this page again in a moment.',
        'nothing' => 'No answer could be written from the facts of the ad. Please write it yourself.',
        'other_minor' => 'The words of this talk are not shown to the AI. Please write the answer yourself.',
        'shut' => 'Nothing can be written in this talk now.',
        'no_question' => 'There is no new question.',
        'business_limit' => 'The free AI drafts of this month are used, and there is not enough AI credit. Please write it yourself.',
        'user_day_limit' => 'You reached your AI limit of today. Try again tomorrow.',
        'user_minute_limit' => 'Please try again in a moment.',
        'platform_budget' => 'AI is off for this month for now. Please write it yourself.',
        'person_month' => 'Your share of this month is used. You have it again next month, or write it yourself.',
        'platform_day' => 'Everybody\'s share of today is used. Try again tomorrow, or write it yourself.',
    ],
];
