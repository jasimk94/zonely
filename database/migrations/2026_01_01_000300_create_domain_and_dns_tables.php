<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloudflare_connections', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // customer-authorized connection
            $table->string('name');
            $table->string('type', 20)->default('platform'); // platform, customer
            $table->string('auth_type', 20)->default('api_token'); // api_token, oauth
            $table->string('account_id')->nullable();
            $table->text('api_token'); // encrypted cast
            $table->string('status', 20)->default('pending'); // pending, active, invalid
            $table->timestamp('last_verified_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('cloudflare_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cloudflare_connection_id')->constrained()->cascadeOnDelete();
            $table->string('zone_id')->unique();
            $table->string('name')->index();
            $table->string('status', 30)->default('pending'); // active, pending, moved, deleted
            $table->jsonb('name_servers')->nullable();
            $table->jsonb('original_name_servers')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_provider_profiles', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->string('driver', 40); // local, http_api, null
            $table->text('credentials')->nullable(); // encrypted json
            $table->jsonb('settings')->nullable(); // non-secret config: base url, imap/smtp hosts, ports
            $table->jsonb('dns_records')->nullable(); // exact provider-supplied DNS records
            $table->jsonb('capabilities')->nullable(); // temp_mail, mailbox, forwarding
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name')->unique(); // normalized ASCII (punycode)
            $table->string('unicode_name')->nullable();
            $table->string('ownership', 20)->default('platform'); // platform, customer
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cloudflare_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('verification_status', 20)->default('pending'); // pending, verified, failed
            $table->timestamp('verified_at')->nullable();
            $table->string('dns_mode', 20)->default('cloudflare'); // cloudflare, manual
            $table->string('dns_status', 20)->default('pending'); // pending, active, failed
            $table->string('status', 20)->default('pending')->index(); // active, paused, pending, failed, archived
            $table->boolean('customer_creation_enabled')->default(true);
            $table->unsignedInteger('max_subdomains')->nullable();
            $table->unsignedInteger('max_mailboxes')->nullable();
            $table->unsignedInteger('per_user_subdomain_limit')->nullable();
            $table->unsignedInteger('per_user_mailbox_limit')->nullable();
            $table->unsignedInteger('per_tenant_subdomain_limit')->nullable();
            $table->unsignedInteger('per_tenant_mailbox_limit')->nullable();
            $table->jsonb('reserved_labels')->nullable();
            // subdomain routing profile
            $table->string('subdomain_record_type', 10)->default('CNAME');
            $table->string('subdomain_default_target')->nullable();
            $table->boolean('subdomain_proxied')->default(false);
            $table->unsignedInteger('subdomain_ttl')->default(1); // 1 = auto on Cloudflare
            $table->boolean('allow_custom_target')->default(false);
            $table->foreignId('mail_provider_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('domain_capabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('subdomain_enabled')->default(false);
            $table->boolean('mail_enabled')->default(false);
            $table->boolean('temp_mail_enabled')->default(false);
            $table->boolean('mailbox_enabled')->default(false);
            $table->boolean('forwarding_enabled')->default(false);
            $table->string('subdomain_off_policy', 20)->default('keep_active'); // keep_active, read_only, suspend, migrate
            $table->string('mail_off_policy', 20)->default('keep_active');
            $table->timestamps();
            $table->index(['subdomain_enabled']);
            $table->index(['mail_enabled']);
        });

        Schema::create('parent_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('tagline')->nullable();
            $table->boolean('featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('domain_plan_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('max_subdomains_per_user')->nullable();
            $table->unsignedInteger('max_mailboxes_per_user')->nullable();
            $table->timestamps();
            $table->unique(['domain_id', 'plan_id']);
        });

        Schema::create('domain_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20)->default('dns_txt'); // dns_txt, cloudflare
            $table->string('record_name');
            $table->string('token');
            $table->string('status', 20)->default('pending'); // pending, verified, failed, expired
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('last_result')->nullable();
            $table->timestamps();
        });

        Schema::create('subdomains', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('domain_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->string('fqdn')->unique();
            $table->string('record_type', 10);
            $table->string('target');
            $table->boolean('proxied')->default(false);
            $table->unsignedInteger('ttl')->default(1);
            $table->string('status', 20)->default('pending')->index(); // pending, active, failed, suspended, read_only, deleting, deleted
            $table->string('cloudflare_record_id')->nullable();
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamp('last_verified_at')->nullable();
            $table->string('last_verification_result')->nullable();
            $table->string('last_error')->nullable();
            $table->unsignedSmallInteger('provision_attempts')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('mail_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('mail_provider_profile_id')->constrained()->restrictOnDelete();
            $table->string('provider_domain_id')->nullable();
            $table->string('status', 20)->default('pending'); // pending, active, failed, suspended
            $table->string('mx_status', 20)->default('unknown');
            $table->string('spf_status', 20)->default('unknown');
            $table->string('dkim_status', 20)->default('unknown');
            $table->string('dmarc_status', 20)->default('unknown');
            $table->timestamp('dns_checked_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('dns_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cloudflare_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('domain_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('subdomain_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mail_domain_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider_record_id')->nullable()->index();
            $table->string('type', 10);
            $table->string('name');
            $table->text('content');
            $table->unsignedInteger('ttl')->default(1);
            $table->boolean('proxied')->default(false);
            $table->unsignedSmallInteger('priority')->nullable();
            $table->string('purpose', 30)->default('custom'); // subdomain, mail_mx, mail_spf, mail_dkim, mail_dmarc, mail_verification, mail_other, domain_verification, custom
            $table->boolean('is_critical')->default(false);
            $table->string('status', 20)->default('pending'); // pending, active, failed, deleted
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->index(['domain_id', 'purpose']);
        });
    }

    public function down(): void
    {
        foreach (['dns_records', 'mail_domains', 'subdomains', 'domain_verifications', 'domain_plan_rules', 'parent_domains',
            'domain_capabilities', 'domains', 'mail_provider_profiles', 'cloudflare_zones', 'cloudflare_connections'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
