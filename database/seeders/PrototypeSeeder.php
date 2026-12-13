<?php

namespace Database\Seeders;

use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Subdomain;
use App\Models\User;
use App\Services\Mail\MailboxService;
use App\Services\Subdomains\SubdomainService;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Support\ChatService;
use App\Services\Support\SupportWidgets;
use App\Services\Wallet\WalletService;
use App\Services\Webmail\MailStoreService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample data for reviewing the prototype locally (never run in production):
 *   php artisan db:seed --class=PrototypeSeeder
 * Demo customer: customer@example.com / password — webmail: hello@beta.example.com / Webmail12345
 */
class PrototypeSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipped: PrototypeSeeder is for local review only.');

            return;
        }
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        auth()->setUser($admin);

        // Business plan (manual zero-value order, like Admin → Assign plan).
        if ($customer->activeSubscription?->plan?->slug !== 'business') {
            $plan = Plan::where('slug', 'business')->firstOrFail();
            $order = Order::create([
                'reference' => 'PROTO'.Str::upper(Str::random(8)), 'user_id' => $customer->id, 'plan_id' => $plan->id, 'kind' => 'new', 'interval' => 'monthly',
                'subtotal' => 0, 'total' => 0, 'currency' => $plan->currency, 'price_snapshot' => ['manual' => true], 'status' => 'paid', 'paid_at' => now(),
            ]);
            app(SubscriptionService::class)->applyPaidOrder($order->setRelation('user', $customer));
        }

        $wallet = app(WalletService::class);
        $wallet->credit($customer->refresh(), '2500.00', 'Welcome credit (prototype)', 'adjustment', null, 'prototype:welcome');

        foreach (['alpha.example.com' => ['150.00', '0.00'], 'beta.example.com' => ['0.00', '99.00'], 'gamma.example.com' => ['200.00', '120.00']] as $name => [$dp, $mp]) {
            Domain::where('name', $name)->first()?->capabilities?->update(['domain_price_yearly' => $dp, 'mailbox_price_yearly' => $mp]);
        }

        $subs = app(SubdomainService::class);
        foreach ([['alpha.example.com', 'shop', 1], ['gamma.example.com', 'studio', 2], ['alpha.example.com', 'blog', 1]] as [$d, $label, $years]) {
            if (! Subdomain::where('label', $label)->whereHas('domain', fn ($q) => $q->where('name', $d))->exists()) {
                $subs->create($customer->refresh(), Domain::where('name', $d)->firstOrFail(), $label, null, null, null, $years);
            }
        }

        $mail = app(MailboxService::class);
        foreach ([['hello', 'Webmail12345', 'Hello Team'], ['sales', 'Webmail12345', 'Sales']] as [$local, $pw, $name]) {
            if (! Mailbox::where('address', $local.'@beta.example.com')->exists()) {
                $mail->create($customer->refresh(), Domain::where('name', 'beta.example.com')->firstOrFail(), $local, 'mailbox', null, $pw, 1, $name);
            }
        }
        $hello = Mailbox::where('address', 'hello@beta.example.com')->firstOrFail();
        $sales = Mailbox::where('address', 'sales@beta.example.com')->firstOrFail();

        $store = app(MailStoreService::class);
        if ($hello->mailMessages()->count() === 0) {
            $samples = [
                ['Nadia Rahman', 'nadia@clientmail.example', 'Website launch checklist', "Hi team,\n\nAttached is the final checklist for next week's launch. Can you confirm the DNS changes are scheduled?\n\nThanks,\nNadia", true, false],
                ['Billing', 'billing@vendor.example', 'Your invoice for December', "Hello,\n\nYour December invoice is ready. The amount will be charged on the 15th.\n\nRegards", false, true],
                ['Imran Hossain', 'imran@partner.example', 'Meeting notes from Tuesday', "Hi,\n\nHere are the notes from our call. Main points: migrate the blog, set up the sales mailbox, review pricing.\n\nBest,\nImran", false, false],
                ['Newsletter', 'news@updates.example', 'This week in web hosting', "Top stories this week: faster DNS propagation, new TLS defaults, and tips for email deliverability.", false, false],
            ];
            foreach ($samples as $i => [$name, $from, $subject, $text, $star, $important]) {
                $m = $store->deliver($hello, ['from_address' => $from, 'from_name' => $name, 'to' => [['address' => $hello->address, 'name' => null]], 'subject' => $subject, 'text' => $text, 'message_id' => '<proto-'.$i.'@'.explode('@', $from)[1].'>'], false);
                $m?->forceFill(['is_starred' => $star, 'is_important' => $important, 'received_at' => now()->subHours(3 + $i * 9), 'is_read' => $i > 1])->save();
            }
            $store->deliver($hello, ['from_address' => 'winner@prize-claims.example', 'from_name' => 'Prize Center', 'to' => [['address' => $hello->address, 'name' => null]], 'subject' => 'You have won!!!', 'text' => 'Click here to claim.', 'message_id' => '<proto-spam@prize-claims.example>', 'spam' => true], false);
            $store->send($sales, ['to' => $hello->address, 'subject' => 'Q1 sales targets', 'html' => '<p>Hi Hello Team,</p><p>Sharing the <b>Q1 targets</b> for review. Let me know your thoughts.</p>']);
            $label = $hello->labels()->firstOrCreate(['name' => 'Clients'], ['color' => 'sky']);
            $hello->labels()->firstOrCreate(['name' => 'Finance'], ['color' => 'emerald']);
            $label->messages()->syncWithoutDetaching($hello->mailMessages()->where('from_address', 'nadia@clientmail.example')->pluck('id'));
            $store->saveDraft($hello, ['to' => 'nadia@clientmail.example', 'subject' => 'Re: Website launch checklist', 'html' => '<p>Hi Nadia, DNS is scheduled for Monday.</p>']);
        }

        SupportWidgets::save([
            'whatsapp_enabled' => true, 'whatsapp_number' => '8801700000000', 'whatsapp_message' => 'Hello, I need help with my account.', 'whatsapp_label' => 'WhatsApp us',
            'chat_enabled' => true, 'chat_guests' => true, 'chat_title' => 'Live support', 'chat_greeting' => 'Hi! How can we help you today?',
            'chat_offline_message' => 'Leave a message and we will reply here as soon as we can.', 'chat_hours' => 'Sat–Thu, 9am–9pm',
            'show_public' => true, 'show_dashboard' => true, 'position' => 'right',
        ]);
        if (! \App\Models\ChatConversation::exists()) {
            $c = \App\Models\ChatConversation::create(['name' => 'Tanvir', 'email' => 'tanvir@visitor.example', 'status' => 'open', 'last_message_at' => now(), 'guest_token' => hash('sha256', Str::random(64))]);
            $chat = app(ChatService::class);
            $chat->post($c, 'visitor', 'Hi, can I use my wallet balance to renew a domain?');
        }
        $this->command?->info('Prototype data ready.');
    }
}
