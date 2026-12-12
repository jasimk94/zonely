<?php

/*
| Plan feature catalogue. Every create/update/renew/API request checks these server-side
| through App\Services\Plans\EntitlementService. `null` limit = unlimited.
*/
return [
    'features' => [
        'subdomain.enabled' => ['label' => 'Subdomain creation', 'type' => 'bool', 'default' => false],
        'subdomain.max' => ['label' => 'Number of subdomains', 'type' => 'limit', 'default' => 0],
        'subdomain.custom_target' => ['label' => 'Custom target IP/CNAME', 'type' => 'bool', 'default' => false],
        'dns.manage' => ['label' => 'DNS record management', 'type' => 'bool', 'default' => false],
        'temp_mail.max' => ['label' => 'Active temporary inboxes', 'type' => 'limit', 'default' => 0],
        'temp_mail.lifetime_hours' => ['label' => 'Temporary inbox lifetime (hours)', 'type' => 'int', 'default' => 1],
        'mailbox.max' => ['label' => 'Custom mailboxes', 'type' => 'limit', 'default' => 0],
        'mailbox.storage_mb' => ['label' => 'Mailbox storage quota (MB)', 'type' => 'int', 'default' => 0],
        'mail.forwarding' => ['label' => 'Aliases / forwarding', 'type' => 'bool', 'default' => false],
        'mail_domain.custom_max' => ['label' => 'Custom mail / customer domains', 'type' => 'limit', 'default' => 0],
        'api.access' => ['label' => 'API access', 'type' => 'bool', 'default' => false],
        'whitelabel' => ['label' => 'White-label access', 'type' => 'bool', 'default' => false],
        'support.level' => ['label' => 'Support level', 'type' => 'string', 'default' => 'community'],
    ],
];
