<?php

return [

    /*
    | Recipients on a single message, counting To and Bcc together.
    */
    'max_recipients' => 50,

    'max_attachments' => 10,

    /*
    | Providers reject messages around 25 MB. Base64 adds about a third,
    | so the raw total stays at 18 MB and each file at 10 MB.
    */
    'max_attachment_kilobytes' => 10240,

    'max_total_kilobytes' => 18432,

    'allowed_extensions' => [
        'pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'txt', 'csv', 'xml', 'doc', 'docx', 'xls', 'xlsx',
    ],

];
