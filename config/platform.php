<?php

return [
    'name' => env('APP_NAME', 'Zonely'),

    /*
    | Labels customers can never register as subdomains or mail local parts.
    | Admins can add more per domain (domains.reserved_labels) and globally (blocked_terms table).
    */
    'reserved_labels' => [
        'admin', 'administrator', 'api', 'app', 'mail', 'smtp', 'imap', 'pop', 'pop3', 'webmail', 'mx', 'ns', 'ns1', 'ns2',
        'dns', 'www', 'ftp', 'support', 'help', 'billing', 'status', 'system', 'root', 'cpanel', 'whm', 'autodiscover',
        'autoconfig', 'dashboard', 'portal', 'login', 'signup', 'register', 'account', 'security', 'abuse', 'postmaster',
        'hostmaster', 'webmaster', 'noc', 'static', 'cdn', 'assets', 'localhost', '_dmarc', '_domainkey',
    ],

    'reserved_local_parts' => [
        'postmaster', 'abuse', 'hostmaster', 'webmaster', 'admin', 'administrator', 'root', 'noreply', 'no-reply',
        'mailer-daemon', 'security', 'support', 'billing', 'info', 'ssl-admin', 'dmarc',
    ],

    'subdomain' => [
        'allowed_record_types' => ['A', 'AAAA', 'CNAME'],
        'customer_dns_record_types' => ['A', 'AAAA', 'CNAME', 'TXT', 'MX'],
        'max_provision_attempts' => 5,
        // Where a new customer name points when its domain has no default target of its own
        // (CNAME host or IP). Empty: the site's public host, otherwise the parent domain itself.
        'default_target' => env('SUBDOMAIN_DEFAULT_TARGET', ''),
    ],

    'temp_mail' => [
        'guest_enabled' => env('TEMP_MAIL_GUEST_ENABLED', true),
        'guest_lifetime_hours' => 1,
        'guest_max_per_ip' => 5,              // active guest inboxes per IP
        'create_per_ip_per_hour' => 20,
        'create_per_account_per_hour' => 30,
        'create_per_domain_per_minute' => 120,
        'max_message_bytes' => 512 * 1024,
        'attachments_enabled' => false,
        'message_retention_hours' => 24,      // hard cap even if inbox lives longer
        'purge_expired_after_days' => 7,      // delete expired inbox rows
        'inbound_rate_per_inbox_per_minute' => 30,
    ],

    'domain_verification' => [
        'record_prefix' => '_zonely-verify',
        'token_ttl_days' => 7,
    ],

    'billing' => [
        'currency' => 'BDT',
        'order_ttl_minutes' => 30,
        'past_due_days' => 3,       // retry window before grace period
        'grace_days' => 7,          // grace period before suspension
        'suspended_retention_days' => 30, // suspended -> expired (no data deletion; admin decides)
        'renewal_reminder_days' => 7,
        'invoice_prefix' => 'INV',
        'credit_note_prefix' => 'CN',
    ],

    'seller' => [
        'name' => env('SELLER_NAME', 'Zonely Technologies Ltd.'),
        'address' => env('SELLER_ADDRESS', 'Dhaka, Bangladesh'),
        'email' => env('SELLER_EMAIL', 'billing@example.com'),
        'tax_id' => env('SELLER_TAX_ID'),
    ],

    // Signing secret for local/test inbound webhooks when a provider profile has no secret.
    'inbound_default_secret' => env('INBOUND_MAIL_SECRET'),
];
