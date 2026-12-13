<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Built-in mail: Cloudflare Email Routing status per mail domain and the deployed Worker per connection. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_domains', function (Blueprint $table) {
            $table->string('routing_status', 20)->default('none'); // none | pending | active | failed
            $table->text('routing_error')->nullable();
            $table->timestamp('routing_checked_at')->nullable();
        });
        Schema::table('cloudflare_connections', function (Blueprint $table) {
            $table->json('settings')->nullable(); // mail worker name, fingerprint, deployed_at
        });
    }

    public function down(): void
    {
        Schema::table('mail_domains', function (Blueprint $table) {
            $table->dropColumn(['routing_status', 'routing_error', 'routing_checked_at']);
        });
        Schema::table('cloudflare_connections', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
