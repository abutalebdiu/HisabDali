<?php

// M45.04 Materials of the sites of a contractor, in English. Added by hand (batch 28).

return [
    'title' => 'Materials on sites',
    'intro' => 'What is on each site, how much went there, came back and was used.',
    'nav' => ['sites' => 'Sites', 'items' => 'By item', 'papers' => 'Slips and entries'],
    'number' => ['slip' => 'Delivery slip :n', 'use' => 'Use :n', 'count' => 'Count :n'],
    'kinds' => ['send' => 'Sent to a site', 'back' => 'Brought back from a site', 'move' => 'From one site to another', 'use' => 'Used on a site', 'count' => 'Counted on a site'],
    'fields' => [
        'project_id' => 'Site', 'to_project_id' => 'To which site', 'store_id' => 'Store', 'day' => 'Date', 'item' => 'Material', 'qty' => 'Quantity', 'unit' => 'Unit', 'carried_by' => 'Carried by', 'vehicle' => 'Vehicle', 'note' => 'Note', 'reason' => 'Reason', 'loss_reason' => 'Why it cannot be found',
    ],
    'columns' => ['item' => 'Material', 'site' => 'Site', 'came' => 'Came', 'back' => 'Went back', 'used' => 'Used', 'missing' => 'Not found or corrected', 'now' => 'There now', 'value' => 'Value', 'all' => 'Total'],
    'figures' => ['sent' => 'Went to the site', 'used' => 'Used', 'on_site' => 'On the site', 'lost' => 'Not found'],
    'send' => 'Send materials', 'back' => 'Bring back', 'move' => 'To another site', 'use' => 'Record use', 'count' => 'Count',
    'sites' => [
        'none' => 'There is no project yet. Write down a project first, then you can send materials.', 'new_project' => 'Write down a project', 'empty' => 'There are no materials on this site now', 'open' => 'Open', 'project' => 'Page of the project',
        'used_today' => 'How much was used?', 'used_help' => 'Write a quantity only for what was used. Leave the other boxes empty.', 'there' => 'There: :qty', 'save_use' => 'Save the use', 'all_time' => 'From the start', 'latest' => 'Latest entries', 'all_papers' => 'All entries',
        'over' => 'The project is :state. No new use can be recorded, but materials still there can be brought back.', 'bought' => 'When materials come straight from the shop to the site, record the purchase from here; they then stand on this site.', 'buy' => 'Record materials bought for the site', 'direct' => 'Bought and used right away? Write it as a cost of the site',
        'items_none' => 'There are no materials on any site',
    ],
    'form' => [
        'send_title' => 'Send materials to a site', 'back_title' => 'Bring materials back from a site', 'move_title' => 'Move materials from one site to another', 'pick_site' => 'From which site?', 'go' => 'Go on', 'from' => 'From which store', 'into' => 'Into which store', 'what' => 'What and how much', 'what_help' => 'Write a quantity only for what goes.',
        'more_rows' => 'More materials', 'used' => 'Count as used right away', 'used_help' => 'Then nothing stands on the site; all of it becomes a cost of the project.', 'details' => 'Who carried it, which vehicle (may stay empty)', 'save_send' => 'Record as sent', 'save_back' => 'Record as brought back', 'save_move' => 'Save',
        'no_stock' => 'There is nothing in the store to send. Buy materials or enter the opening stock first.', 'no_site' => 'No site has materials', 'site_empty' => 'There is nothing on this site to bring back', 'no_other' => 'There is no other running site',
    ],
    'counting' => [
        'title' => 'Count the materials of a site', 'intro' => 'Write what you counted. Write 0 when nothing is there. Leave the box empty for what you did not count.', 'book' => 'In the books: :qty', 'found' => 'Counted', 'less' => 'If it is less', 'part' => ['use' => 'It was used', 'loss' => 'It cannot be found'],
        'loss_help' => 'What cannot be found becomes "Spoilage and loss", a cost of the project. A reason is needed.', 'loss_who' => 'Only a manager may write that materials cannot be found. You can record use.', 'save' => 'Save the count',
    ],
    'papers' => [
        'title' => 'Slips and entries', 'none' => 'Nothing is recorded yet', 'all_kinds' => 'All kinds', 'all_sites' => 'All sites', 'show' => 'Show', 'undone' => 'Taken back', 'from_to' => 'From :from to :to', 'more' => ':n more',
        'by' => 'Recorded by :name, :time', 'undone_by' => 'Taken back by :name, :time. Reason: :reason', 'voucher' => 'Voucher in the books: :number', 'of_send' => 'Counted as used when it was sent with :paper', 'used_too' => 'Counted as used right away: :paper', 'print' => 'Print the slip',
        'undo' => 'Take this entry back', 'undo_help' => 'The materials go back to where they were. The entry stays, crossed out.', 'undo_button' => 'Take back', 'counted' => 'In the books :book, counted :counted', 'same' => 'It agrees', 'part' => ['moved' => '', 'use' => 'Used', 'loss' => 'Cannot be found', 'same' => 'It agrees'], 'worth' => 'Value',
    ],
    'register' => ['title' => ':item: register of the site', 'none' => 'Nothing of this material is recorded on this site', 'left' => 'Left: :qty', 'back_of' => 'Opposite entry of one taken back', 'types' => [
        'opening' => 'Opening stock', 'transfer_in' => 'Came', 'transfer_out' => 'Went', 'purchase_in' => 'Bought', 'purchase_return_out' => 'Returned to the supplier', 'consume_out' => 'Used', 'adjust_in' => 'Found more', 'adjust_out' => 'Found less', 'damage_out' => 'Damaged', 'other' => 'Other',
    ]],
    'print' => ['title' => 'Delivery slip', 'from' => 'From', 'to' => 'To', 'carried_by' => 'Carried by', 'vehicle' => 'Vehicle', 'note' => 'Note', 'no' => 'No.', 'item' => 'Material', 'qty' => 'Quantity', 'undone' => 'Taken back', 'page' => 'Page of the entry'],
    'partial' => ['title' => 'Materials', 'open' => 'Materials of the site'],
    'settings' => ['used_at_once' => 'Materials sent to a site count as used', 'used_at_once_help' => 'On small jobs nobody has to record the use. It can be changed each time on the page for sending.'],
    'of_voucher' => 'See the entry of materials',
    'done' => [
        'send' => ':paper is saved; the materials are on the site', 'back' => ':paper is saved; the materials are back in the store', 'move' => ':paper is saved', 'use' => 'The use is saved (:n materials)', 'count' => 'The count is saved', 'undone' => ':paper is taken back; the materials are where they were',
    ],
    'audit' => [
        'send' => ':paper: :n materials sent to the site ":project"', 'back' => ':paper: :n materials brought back from the site ":project"', 'move' => ':paper: :n materials moved from the site ":project" to another', 'use' => ':paper: use of :n materials recorded on the site ":project"', 'count' => ':paper: :n materials counted on the site ":project"', 'undone' => ':paper taken back. Reason: :reason',
    ],
    'errors' => [
        'no_rows' => 'Write the quantity of at least one material', 'item' => 'Choose a material', 'unit' => ':item is not measured in this unit. Possible: :units', 'too_little' => 'The quantity of :item is too small', 'same_item' => ':item is there twice', 'store' => 'Choose a store', 'same_site' => 'The same site was chosen', 'day_ahead' => 'The date cannot be after today',
        'over' => 'The project ":project" is :state, so this entry is not possible. Open the project again first.', 'project_needed' => 'The project of the materials is needed', 'bad_line' => 'The site and the quantity of the materials are needed', 'undone' => ':paper was taken back already',
        'more_than_books' => 'The books have :book of :item, and you counted more. See whether an earlier use was written too high, take it back, then count again.', 'loss_reason' => 'Write why the materials cannot be found',
        'gone_on' => 'This cannot be taken back: :need of :item is needed, ":store" has :have. These materials were used or moved later; take that entry back first.', 'counted_since' => 'The materials were counted after this (:paper), so it cannot be taken back. Take that count back first.',
        'moved_since' => '":item" came or went after :day, so a count of that day does not fit the books of now. Count again and write it with today\'s date.', 'before_count' => 'The materials were counted on :day (:paper). What was used before that day is in it already; writing it again would count it twice.',
    ],
];
