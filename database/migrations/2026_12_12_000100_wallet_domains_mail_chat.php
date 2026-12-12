<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v2 requirements: wallet balance + ledger, domain terms/renewal/nameservers,
 * built-in mail store (webmail), live chat.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Wallet --------------------------------------------------------------------------
        Schema::table('users', function (Blueprint $t) {
            $t->decimal('balance', 12, 2)->default(0);
        });

        Schema::create('wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->char('public_id', 26)->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20);                 // credit | debit | refund | adjustment
            $t->decimal('amount', 12, 2);           // signed: + adds to balance, - deducts
            $t->decimal('balance_after', 12, 2);
            $t->string('status', 20)->default('completed');
            $t->string('description', 255);
            $t->string('service', 40)->nullable();  // topup | plan | domain_register | domain_renew | mail_create | mail_renew | admin
            $t->nullableMorphs('reference');
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('idempotency_key', 100)->nullable()->unique();
            $t->jsonb('meta')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('plan_id')->nullable()->change();
            $t->string('interval', 20)->nullable()->change();
        });

        // ---- Domains (customer-facing names on platform domains) -----------------------------
        Schema::table('subdomains', function (Blueprint $t) {
            $t->timestamp('purchased_at')->nullable();
            $t->boolean('auto_renew')->default(true);
            $t->decimal('price_paid', 10, 2)->default(0);
            $t->string('nameserver_mode', 20)->default('platform'); // platform | custom
            $t->jsonb('nameservers')->nullable();
            $t->jsonb('ns_record_ids')->nullable();
            $t->timestamp('renewed_at')->nullable();
            $t->string('note', 255)->nullable();
        });

        Schema::table('domain_capabilities', function (Blueprint $t) {
            $t->decimal('domain_price_yearly', 10, 2)->default(0);
            $t->decimal('mailbox_price_yearly', 10, 2)->default(0);
        });

        // ---- Built-in mail store -------------------------------------------------------------
        Schema::table('mailboxes', function (Blueprint $t) {
            $t->string('password')->nullable();
            $t->string('display_name', 120)->nullable();
            $t->text('signature')->nullable();
            $t->jsonb('settings')->nullable();
            $t->timestamp('purchased_at')->nullable();
            $t->boolean('auto_renew')->default(true);
            $t->decimal('price_paid', 10, 2)->default(0);
            $t->timestamp('last_login_at')->nullable();
        });

        Schema::create('mail_messages', function (Blueprint $t) {
            $t->id();
            $t->char('public_id', 26)->unique();
            $t->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $t->string('folder', 20)->default('inbox'); // inbox | sent | drafts | spam | trash | archive
            $t->string('previous_folder', 20)->nullable();
            $t->string('message_id', 255)->nullable();
            $t->string('in_reply_to', 255)->nullable();
            $t->string('thread_key', 64)->nullable();
            $t->string('from_address', 255);
            $t->string('from_name', 255)->nullable();
            $t->jsonb('to')->nullable();
            $t->jsonb('cc')->nullable();
            $t->jsonb('bcc')->nullable();
            $t->string('reply_to', 255)->nullable();
            $t->string('subject', 255)->nullable();
            $t->text('body_text')->nullable();
            $t->text('body_html')->nullable();
            $t->string('snippet', 200)->nullable();
            $t->boolean('is_read')->default(false);
            $t->boolean('is_starred')->default(false);
            $t->boolean('is_important')->default(false);
            $t->boolean('has_attachments')->default(false);
            $t->unsignedInteger('size_bytes')->default(0);
            $t->string('delivery_status', 20)->nullable(); // sent | queued | failed (outgoing)
            $t->string('delivery_error', 255)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
            $t->index(['mailbox_id', 'folder', 'created_at']);
            $t->index(['mailbox_id', 'thread_key']);
            $t->index(['mailbox_id', 'message_id']);
        });

        Schema::create('mail_attachments', function (Blueprint $t) {
            $t->id();
            $t->char('public_id', 26)->unique();
            $t->foreignId('mail_message_id')->constrained()->cascadeOnDelete();
            $t->string('filename', 255);
            $t->string('mime_type', 120);
            $t->unsignedInteger('size_bytes');
            $t->string('disk', 20)->default('local');
            $t->string('path', 500);
            $t->timestamps();
        });

        Schema::create('mail_labels', function (Blueprint $t) {
            $t->id();
            $t->char('public_id', 26)->unique();
            $t->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('color', 20)->default('slate');
            $t->timestamps();
            $t->unique(['mailbox_id', 'name']);
        });

        Schema::create('mail_label_message', function (Blueprint $t) {
            $t->foreignId('mail_label_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mail_message_id')->constrained()->cascadeOnDelete();
            $t->primary(['mail_label_id', 'mail_message_id']);
        });

        // ---- Live chat -----------------------------------------------------------------------
        Schema::create('chat_conversations', function (Blueprint $t) {
            $t->id();
            $t->char('public_id', 26)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('guest_token', 64)->nullable()->unique();
            $t->string('name', 120)->nullable();
            $t->string('email', 255)->nullable();
            $t->string('status', 20)->default('open'); // open | closed
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('agent_read_at')->nullable();
            $t->timestamp('visitor_read_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'last_message_at']);
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chat_conversation_id')->constrained()->cascadeOnDelete();
            $t->string('sender', 10); // visitor | agent | system
            $t->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body');
            $t->timestamps();
            $t->index(['chat_conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
        Schema::dropIfExists('mail_label_message');
        Schema::dropIfExists('mail_labels');
        Schema::dropIfExists('mail_attachments');
        Schema::dropIfExists('mail_messages');
        Schema::table('mailboxes', fn (Blueprint $t) => $t->dropColumn(['password', 'display_name', 'signature', 'settings', 'purchased_at', 'auto_renew', 'price_paid', 'last_login_at']));
        Schema::table('domain_capabilities', fn (Blueprint $t) => $t->dropColumn(['domain_price_yearly', 'mailbox_price_yearly']));
        Schema::table('subdomains', fn (Blueprint $t) => $t->dropColumn(['purchased_at', 'auto_renew', 'price_paid', 'nameserver_mode', 'nameservers', 'ns_record_ids', 'renewed_at', 'note']));
        Schema::dropIfExists('wallet_transactions');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('balance'));
    }
};
