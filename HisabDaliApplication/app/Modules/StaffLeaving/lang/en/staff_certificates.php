<?php

// M79.11 Certificates for employees: words in English. Added by hand (batch 26).

return [
    'title' => 'Certificates of employees',
    'intro' => 'Certificate of experience, "still working" and "no dues" papers under the name of your business.',
    'no_public' => 'There is no public web page to check these papers, because it would tell others who worked where. When somebody asks, look the number up here and tell them.',
    'none' => 'No papers yet.',
    'new' => 'New paper',
    'edit' => 'Correct the paper',
    'choose' => 'For this person',
    'kinds' => ['experience' => 'Certificate of experience', 'working' => 'Still working', 'no_dues' => 'No dues'],
    'states' => ['draft' => 'Draft', 'given' => 'Given out', 'cancelled' => 'Cancelled'],
    'languages' => ['bn' => 'বাংলা', 'en' => 'English'],
    'conduct_names' => ['duties' => 'Did the duties', 'on_time' => 'Worked on time', 'together' => 'Worked with others', 'learned' => 'Learned new work'],
    'conduct_texts' => ['duties' => 'During this time :name carried out the duties of the job.', 'on_time' => 'During this time :name kept to the working hours.', 'together' => 'During this time :name worked well together with colleagues.', 'learned' => 'During this time :name learned and took on new work.'],
    'fields' => ['employee_id' => 'Employee', 'kind' => 'Which paper', 'language' => 'Language', 'name' => 'Name as printed', 'post' => 'Post', 'from_day' => 'From', 'to_day' => 'To', 'work' => 'Kind of work done', 'conduct' => 'A sentence about the work (optional)', 'signer_name' => 'Who signs', 'signer_post' => 'Their post', 'given_on' => 'Date', 'reason' => 'Why', 'number' => 'Number', 'state' => 'State'],
    'help' => ['name' => 'For a paper in English write the name in English.', 'work' => 'For example: selling in the shop and arranging goods.', 'conduct' => 'Leave it empty if you do not want one. Only neutral sentences are here.', 'signer' => 'Left empty, there is only a line to sign on.'],
    'show' => ['give' => 'Mark as given out', 'give_help' => 'Print and read it first. After this the words stay as they are.', 'cancel' => 'Cancel', 'cancel_help' => 'If it was wrong, cancel it and make a new one. Take the paper back.', 'print' => 'Print', 'by' => 'Made by :name', 'given_by' => 'Given by :name, :day', 'cancelled_by' => 'Cancelled by :name, :day: :reason', 'text' => 'What the paper says', 'employee' => 'Page of the employee'],
    'open' => ['owes' => 'The person still owes :amount.', 'things' => ':count things of the business are still with the person.', 'owed' => 'The business still owes the person :amount. This paper does not say so.', 'fine' => 'By the books the person owes nothing and has nothing of the business.'],
    'paper' => [
        'title_experience' => 'Certificate of experience', 'title_working' => 'Certificate of employment', 'title_no_dues' => 'No dues certificate',
        'experience' => 'This is to certify that :name (employee number :number) worked at :business from :from to :to.', 'experience_as' => 'This is to certify that :name (employee number :number) worked at :business as ":post" from :from to :to.',
        'working' => 'This is to certify that :name (employee number :number) has worked at :business since :from and is still employed on :day.', 'working_as' => 'This is to certify that :name (employee number :number) has worked at :business as ":post" since :from and is still employed on :day.',
        'no_dues' => 'This is to certify that :name (employee number :number) worked at :business from :from to :to.', 'no_dues_as' => 'This is to certify that :name (employee number :number) worked at :business as ":post" from :from to :to.',
        'work' => 'Kind of work: :work.', 'end_experience' => 'This certificate is given at the request of :name.', 'end_working' => 'This certificate is given at the request of :name.', 'end_no_dues' => 'By our records :name owes no money to :business and holds nothing of it on :day.',
        'sign' => 'Signature and seal', 'draft' => 'DRAFT', 'cancelled' => 'CANCELLED', 'back' => 'Back',
    ],
    'done' => ['made' => 'Draft made. Read it through.', 'changed' => 'Changed.', 'given' => 'Marked as given out.', 'cancelled' => 'Cancelled.'],
    'audit' => ['made' => 'Draft of a certificate made :number: :name', 'changed' => 'Draft of a certificate changed :number: :name', 'given' => 'Certificate given :number: :name', 'cancelled' => 'Certificate cancelled :number: :name'],
];
