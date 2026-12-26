<?php

// M63.04 The proof of who sold a used phone: words in English. Added by hand (batch 38).

return [
    'title' => 'Identity papers of the seller',
    'fields' => ['nid' => 'NID number', 'photo' => 'Picture of the NID or the old bill', 'told' => 'I told the seller what is kept and why', 'ask_paper' => 'Keep identity papers', 'paper_months' => 'Keep for how many months'],
    'ask' => ['title' => 'Keep identity papers of sellers?', 'text' => 'Some shops keep the NID number and one picture, to show who sold a phone in case it turns out stolen. HisabDali does not say that this is required. What you keep is hidden, only who has the right sees it, and it goes by itself after :n months.', 'yes' => 'Keep them', 'no' => 'Do not keep them'],
    'form' => ['title' => 'Identity papers (if you like)', 'help' => 'You can buy the phone without them. One picture only: the NID or the old bill. They go by themselves :n months after the buying.'],
    'show' => ['last4' => 'Last 4 digits of the NID', 'whole' => 'Show the whole number', 'whole_help' => 'Who looked and when is written down.', 'photo' => 'Show the picture', 'no_photo' => 'No picture', 'no_nid' => 'No number', 'told' => 'The seller was told on :day', 'goes' => 'Goes by itself on :day.', 'clear' => 'Delete it now', 'yes' => 'Yes, I know that it cannot be brought back'],
    'settings' => ['title' => 'Rules of used phones', 'help' => 'When you stop keeping them, nothing new is kept; the old ones go when their time is over, or now if you like.', 'save' => 'Save'],
    'errors' => ['photo' => 'This picture could not be opened. Take another one.', 'told' => 'Tell the seller first what is kept and why, then tick.', 'nid' => 'An NID number has :lengths digits.', 'yes' => 'Tick first if you want to delete it.'],
    'done' => ['removed' => 'The identity papers are deleted.', 'settings' => 'The rules are saved.'],
    'audit' => ['saved' => 'Papers of who sold a phone kept', 'seen' => 'Papers of who sold a phone looked at', 'removed' => 'Papers of who sold a phone deleted'],
];
