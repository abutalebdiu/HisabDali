<?php

// M36.04 Questions about the books. Added by hand (batch 16). Same keys in lang/bn.

return [
    'title' => 'Ask about your books',
    'menu' => 'Ask about your books',
    'intro' => 'Ask in Bangla or English. Every figure in an answer comes from your own books. Nothing is written or changed from here.',
    'fields' => ['text' => 'Your question', 'rating' => 'Was the answer right?', 'note' => 'What was not right (if you like)'],
    'ask' => 'Ask',
    'ask_again' => 'Another question',
    'text_help' => 'At most :max characters. Write the name of the person or product you mean. With no time in the question, this month is shown.',
    'examples_title' => 'For example',
    'use' => 'Use this question',
    'remaining' => ':n more AI questions or drafts are free this month.',
    'privacy' => 'Only the words of your question go to an AI service, to find out what you are asking about. Before that, mobile, ID and bank numbers and the names of people in your books are hidden. The AI is never shown any of your accounts.',
    'module_off' => 'The AI assistant is not switched on for this business. The owner can switch it on under modules.',
    'consent' => 'To ask questions, your consent to AI is needed first.',
    'give_consent' => 'Give consent',
    'again' => 'The question could not be taken. Please try again.',
    'from_to' => ':from to :to',

    'history' => [
        'title' => 'My earlier questions',
        'none' => 'You have not asked anything yet.',
        'help' => 'Only you see these. They are deleted after :days days. Opening one works the figures out again, without the AI.',
        'no_tool' => 'Not understood',
    ],

    'answer' => [
        'title' => 'Answer',
        'at' => 'Figures as of :time',
        'check' => 'Check it here',
        'from_books' => 'HisabDali worked these figures out from your books. The AI did not write them.',
        'more' => 'Only the first few are shown; the rest is on the page below.',
    ],

    'states' => [
        'none' => 'The question was not understood, or questions like this cannot be answered yet. Try writing it like the examples below. Nothing can be written, changed or deleted from here.',
        'module' => 'This part of the books (:what) is not switched on for this business.',
        'forbidden' => 'You do not have permission to see this (:what). Ask the owner if you need it.',
    ],
    'which' => [
        'party' => 'Whose account do you mean? Ask again with the name.',
        'item' => 'Which product do you mean? Ask again with its name.',
        'heading' => 'Which heading do you mean? Ask again with its name.',
    ],
    'no_match' => [
        'party' => 'Nobody called ":words" was found in your books. Write the name as it is in your books.',
        'item' => 'No product called ":words" was found. Write the name as it is in your product list.',
        'heading' => 'No expense heading called ":words" was found. Write the name as it is in your books.',
    ],
    'choose' => [
        'party' => 'There are several people called ":words". Who do you mean?',
        'item' => 'There are several products called ":words". Which one?',
        'heading' => 'There are several headings called ":words". Which one?',
        'gone' => 'This one can no longer be picked. Please ask again.',
    ],

    'errors' => [
        'paused' => 'Asking the AI is switched off right now. All figures are on the reports page.',
        'module_disabled' => 'The AI assistant is not switched on for this business. The owner can switch it on under modules.',
        'home_off' => 'AI may not read this book. Its owner can allow it on the page "Privacy and AI".',
        'forbidden' => 'You do not have permission to ask the AI in this business.',
        'consent_required' => 'To ask questions, your consent to AI is needed first.',
        'input_empty' => 'Please write your question first.',
        'user_day_limit' => 'You have reached your AI limit for today. You can ask again tomorrow. For now, look at the reports page.',
        'platform_budget' => 'Asking the AI is paused for this month. All figures are on the reports page.',
        'business_limit' => 'This business has used its free AI for this month and there is not enough AI credit. You can buy credit, or look at the reports page.',
        'provider_down' => 'The AI service is not responding. Ask again in a while, or look at the reports page.',
        'provider_error' => 'The AI service is not responding. Ask again in a while, or look at the reports page.',
        'invalid_output' => 'The question was not understood. Please write it more simply. This try was not counted against your limit.',
        'masking_failed' => 'This text could not be prepared safely for the AI. Try again without numbers.',
    ],

    'tools' => [
        'party_balance' => 'One person\'s balance', 'receivables' => 'Who owes you', 'payables' => 'Whom you owe', 'sales' => 'Sales', 'purchases' => 'Purchases',
        'expenses' => 'Expenses', 'profit' => 'Profit and loss', 'cash_bank' => 'Cash and bank', 'item_stock' => 'Stock of one product', 'low_stock' => 'Products running low', 'best_sellers' => 'Best sellers',
        'due_soon' => 'Bills and cheques coming up', 'online_orders' => 'Online orders to do', 'online_money' => 'Money paid online', 'none' => 'Not understood',
    ],

    'examples' => [
        'party_balance' => 'How much does Karim owe me?', 'receivables' => 'Who owes me the most?', 'payables' => 'How much do I owe?', 'sales' => 'What are the sales today?',
        'purchases' => 'How much did I buy last month?', 'expenses' => 'How much did I spend this month?', 'profit' => 'What is my profit this month?', 'cash_bank' => 'How much cash and bank money do I have?',
        'item_stock' => 'How much :item is left?', 'low_stock' => 'Which items are low in stock?', 'best_sellers' => 'What sold the most last month?', 'due_soon' => 'Which bills or cheques are coming up?',
        'online_orders' => 'Which online orders are waiting?', 'online_money' => 'How much money paid online is still held?',
    ],
    'goods' => [
        'shop' => 'sugar', 'farm' => 'urea', 'service' => 'oil', 'pharmacy' => 'paracetamol', 'feed' => 'poultry feed', 'clothing' => 'cotton cloth', 'electronics' => 'charger', 'hardware' => 'cement',
        'books' => 'notebook', 'ricemill' => 'miniket rice', 'bakery' => 'flour', 'restaurant' => 'rice', 'poultry' => 'chicken feed', 'dairy' => 'bran', 'cattle' => 'bran', 'fish' => 'fish feed',
        'furniture' => 'teak wood', 'brick' => 'coal', 'printing' => 'paper', 'garage' => 'engine oil', 'salon' => 'shampoo', 'laundry' => 'detergent',
    ],

    'answers' => [
        'party_balance' => [
            'receive' => ':name owes you :receive.', 'pay' => 'You owe :name :pay.', 'both' => ':name owes you :receive, and you owe them :pay.',
            'none' => 'There is nothing owed between you and :name now.',
        ],
        'receivables' => ['some' => 'You are owed :amount in all, by :count. The most is from :name: :most.', 'none' => 'Nobody owes you anything now.'],
        'payables' => ['some' => 'You owe :amount in all, to :count. The most is to :name: :most.', 'none' => 'You owe nobody anything now.'],
        'dues_old' => ':amount of this is more than 90 days old.',
        'sales' => [
            'all' => ':days: sales of :amount in :count entries.', 'party' => ':days: sales to :name of :amount in :count entries.',
            'item' => ':days: :item sold for :amount.', 'party_item' => ':days: :item sold to :name for :amount.',
            'rows' => ['net' => 'Total sales', 'received' => 'Received at once', 'due_at_sale' => 'Sold on credit'],
        ],
        'returns_off' => 'Goods returned and sales taken back are left out.',
        'purchases' => [
            'all' => ':days: purchases of :amount in :count bills.', 'party' => ':days: purchases from :name of :amount in :count bills.',
            'rows' => ['total' => 'Total purchases', 'paid' => 'Paid at once', 'due' => 'Bought on credit'],
        ],
        'expenses' => ['all' => ':days: expenses of :amount.', 'heading' => ':days: expenses of :amount for :heading.', 'running' => 'These are the costs of running the business; what the goods sold had cost is in profit and loss.'],
        'profit' => ['1' => ':days: a profit of :amount.', '-1' => ':days: a loss of :amount.', '0' => ':days: neither profit nor loss.', 'rows' => ['income' => 'Income', 'expense' => 'Expenses', 'profit' => 'Profit (minus = loss)']],
        'cash_bank' => 'You have :amount in all now.',
        'item_stock' => ['has' => ':item: :qty in stock now.', 'out' => ':item is out of stock; the books say :qty.', 'none' => 'The stock of :item is not kept in the books.', 'low' => 'Running low: the warning level is :qty.'],
        'low_stock' => ['some' => ':low products are running low, :out are out of stock.', 'none' => 'No product is running low or out of stock.'],
        'best_sellers' => ['some' => ':days: :item sold for the most money, :amount.', 'none' => ':days: no sales were found.'],
        'due_soon' => [
            'some' => ':count in the next :days days or already over their day: you pay :pay, you receive :receive.', 'none' => 'No bill or cheque is due in the next :days days.',
            'unknown' => 'The amount of :count bills is not written yet, so it is not in the sum.', 'only_bills' => 'Only bills are shown; you do not have permission to see cheques.', 'only_cheques' => 'Only cheques are shown; you do not have permission to see bills.',
            'kinds' => ['bill' => 'Bill', 'issued' => 'Cheque you gave', 'received' => 'Cheque you got'],
        ],
        'online_orders' => ['some' => 'Online orders now: :list.', 'none' => 'Nothing is waiting in online orders now.'],
        'online_money' => ['some' => 'The payment company holds :held, and :due should come to you now.', 'none' => 'The payment company holds none of your money now.'],
    ],
    'columns' => [
        'name' => 'Name', 'group' => 'As', 'side' => 'To receive or pay', 'amount' => 'Amount', 'oldest' => 'Oldest', 'what' => 'What', 'item' => 'Product', 'qty' => 'Quantity', 'heading' => 'Heading', 'account' => 'Where',
        'store' => 'Store', 'level' => 'Warning level', 'kind' => 'Kind', 'on' => 'Date', 'count' => 'How many',
    ],
    'links' => [
        'dues' => 'What this person owes or is owed', 'party' => 'This person\'s page', 'dues_list' => 'List of dues', 'sales' => 'Sales report', 'purchases' => 'List of purchases', 'expenses' => 'Expense report', 'profit' => 'Profit and loss',
        'money' => 'Cash, bank and wallets', 'stock_card' => 'Stock book of this product', 'low_stock' => 'Products running low', 'out_of_stock' => 'Products out of stock', 'stock' => 'Stock', 'bills' => 'Regular bills', 'cheques' => 'List of cheques',
        'online_orders' => 'Online sales', 'online_money' => 'Money paid online',
    ],

    'rating' => [
        'question' => 'Did you get what you asked for?', 'good' => 'Yes, it is right', 'bad' => 'No, it is not right', 'send' => 'Tell us',
        'thanks' => 'Thank you for telling us.', 'was_good' => 'You said: it is right.', 'was_bad' => 'You said: it is not right.',
        'help' => 'HisabDali only counts how many answers were right and how many were not. It does not see your question or this note.',
    ],

    'quality' => [
        'title' => 'Questions about the books', 'help' => 'The same time, all businesses together; numbers only. What was asked is not shown here.', 'none' => 'Nobody asked anything in this time.',
        'tool' => 'About', 'asked' => 'Asked', 'good' => 'Right', 'bad' => 'Not right', 'total' => 'Total',
    ],
];
