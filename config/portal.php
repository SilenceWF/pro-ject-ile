<?php

return [
    // Email + password login. Meant for first setup and testing; production normally uses Microsoft SSO.
    'local_auth' => (bool) env('ENABLE_LOCAL_AUTH', false),

    // Attachments: maximum size in kilobytes and allowed extensions.
    'attachments' => [
        'max_kb' => (int) env('ATTACHMENT_MAX_KB', 20480),
        'extensions' => array_filter(array_map('trim', explode(',', (string) env(
            'ATTACHMENT_EXTENSIONS',
            'pdf,doc,docx,xls,xlsx,ppt,pptx,csv,txt,png,jpg,jpeg,gif,webp,svg,zip,msg,eml'
        )))),
    ],
];
