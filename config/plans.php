<?php

/*
| Plan feature catalogue. Every create/update/renew/API request checks these server-side
| through App\Services\Plans\EntitlementService. `null` limit = unlimited.
*/
return [
    'features' => [
        'temp_mail.max' => ['label' => 'Active temporary inboxes', 'type' => 'limit', 'default' => 0],
        'temp_mail.lifetime_hours' => ['label' => 'Temporary inbox lifetime (hours)', 'type' => 'int', 'default' => 1],
        'mail_domain.custom_max' => ['label' => 'Custom mail / customer domains', 'type' => 'limit', 'default' => 0],
        'api.access' => ['label' => 'API access', 'type' => 'bool', 'default' => false],
        'support.level' => ['label' => 'Support level', 'type' => 'string', 'default' => 'community'],
    ],
];
