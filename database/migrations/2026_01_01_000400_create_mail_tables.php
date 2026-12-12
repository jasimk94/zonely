<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('mail_domain_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->default('mailbox'); // mailbox, forwarding
            $table->string('local_part');
            $table->string('address')->unique();
            $table->string('forward_to')->nullable();
            $table->string('provider_mailbox_id')->nullable();
            $table->unsignedInteger('quota_mb')->default(1024);
            $table->unsignedInteger('used_mb')->default(0);
            $table->string('status', 20)->default('pending')->index(); // pending, active, failed, suspended, read_only, deleted
            $table->string('last_error')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('usage_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('temp_inboxes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('mail_domain_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id')->nullable()->index();
            $table->string('address')->unique();
            $table->string('access_token', 64)->unique(); // for guest access
            $table->string('created_ip', 45)->nullable();
            $table->string('status', 20)->default('active')->index(); // active, expired, blocked, suspended
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('temp_inbox_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('message_id')->nullable();
            $table->string('from_address');
            $table->string('from_name')->nullable();
            $table->string('to_address')->index();
            $table->string('subject')->nullable();
            $table->text('body_text')->nullable();
            $table->text('body_html')->nullable(); // sanitized on display
            $table->unsignedInteger('size_bytes')->default(0);
            $table->string('storage_path')->nullable();
            $table->jsonb('headers')->nullable();
            $table->boolean('has_attachments')->default(false);
            $table->boolean('is_read')->default(false);
            $table->string('spam_verdict', 20)->nullable();
            $table->timestamp('received_at');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['temp_inbox_id', 'message_id']);
        });

        Schema::create('abuse_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_email')->nullable();
            $table->string('target_type', 30); // subdomain, temp_inbox, mailbox, user, domain
            $table->string('target_value');
            $table->string('category', 30); // spam, phishing, malware, illegal, other
            $table->text('description');
            $table->string('status', 20)->default('open'); // open, investigating, actioned, dismissed
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->string('reporter_ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('blocked_terms', function (Blueprint $table) {
            $table->id();
            $table->string('term')->unique();
            $table->string('scope', 20)->default('all'); // all, subdomain, mail
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_terms');
        Schema::dropIfExists('abuse_reports');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('temp_inboxes');
        Schema::dropIfExists('mailboxes');
    }
};
