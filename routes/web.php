<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Customer;
use App\Http\Controllers\FakeGatewayController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\PublicTempMailController;
use App\Http\Controllers\Webmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public website (spec §3.1)
|--------------------------------------------------------------------------
*/
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/domains', [PublicController::class, 'subdomains'])->name('public.subdomains');
Route::redirect('/subdomains', '/domains', 301);
Route::get('/email', [PublicController::class, 'mail'])->name('public.mail');
Route::get('/custom-domain-email', [PublicController::class, 'customEmail'])->name('public.custom-email');
Route::get('/pricing', [PublicController::class, 'pricing'])->name('public.pricing');
Route::get('/how-it-works', [PublicController::class, 'docs'])->name('public.docs');
Route::view('/docs/api', 'public.api-docs')->name('public.api-docs');
Route::get('/faq', [PublicController::class, 'faq'])->name('public.faq');
Route::get('/contact', [PublicController::class, 'contact'])->name('public.contact');
Route::post('/contact', [PublicController::class, 'sendContact'])->middleware('throttle:public-forms')->name('public.contact.send');
Route::get('/report-abuse', [PublicController::class, 'abuse'])->name('public.abuse');
Route::post('/report-abuse', [PublicController::class, 'sendAbuse'])->middleware('throttle:public-forms')->name('public.abuse.send');
Route::get('/legal/{page}', [PublicController::class, 'legal'])->whereIn('page', ['terms', 'privacy', 'acceptable-use'])->name('public.legal');

Route::get('/temp-mail', [PublicTempMailController::class, 'show'])->name('temp-mail');
Route::post('/temp-mail', [PublicTempMailController::class, 'create'])->middleware('throttle:public-forms')->name('temp-mail.create');
Route::get('/temp-mail/inbox/{token}', [PublicTempMailController::class, 'inbox'])->name('temp-mail.inbox');
Route::get('/temp-mail/inbox/{token}/messages', [PublicTempMailController::class, 'messages'])->middleware('throttle:60,1')->name('temp-mail.messages');
Route::get('/temp-mail/inbox/{token}/messages/{message}', [PublicTempMailController::class, 'message'])->name('temp-mail.message');
Route::get('/temp-mail/inbox/{token}/messages/{message}/body', [PublicTempMailController::class, 'body'])->name('temp-mail.message.body');
Route::delete('/temp-mail/inbox/{token}', [PublicTempMailController::class, 'destroy'])->name('temp-mail.destroy');

// Payment gateway callback (server-side verification happens inside).
Route::match(['get', 'post'], '/payments/callback/{gateway}', PaymentCallbackController::class)
    ->middleware('throttle:payment-callbacks')->name('payments.callback');

// bKash Checkout (popup) product: our page that opens the bKash checkout.js window.
Route::get('/payments/bkash/checkout/{paymentId}', [\App\Http\Controllers\BkashCheckoutController::class, 'show'])
    ->middleware(['auth', 'throttle:payment-callbacks'])->name('payments.bkash.checkout');

// Local payment simulator (only when the fake driver is configured).
Route::get('/fake-gateway/{id}', [FakeGatewayController::class, 'show'])->name('fake-gateway.show');
Route::post('/fake-gateway/{id}', [FakeGatewayController::class, 'decide'])->name('fake-gateway.decide');

/*
|--------------------------------------------------------------------------
| Customer dashboard (spec §3.2) — Subdomain and Mail are separate sections
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->prefix('dashboard')->name('dashboard')->group(function () {
    Route::get('/', [Customer\DashboardController::class, 'index']);

    // Domain section (names registered under platform domains). Only admins add platform domains.
    Route::prefix('domains')->name('.domains')->controller(Customer\DomainController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/search', 'search')->name('.search');
        Route::get('/create', 'create')->name('.create');
        Route::post('/', 'store')->middleware('throttle:dns-changes')->name('.store');
        Route::get('/{subdomain}', 'show')->name('.show');
        Route::put('/{subdomain}', 'update')->middleware('throttle:dns-changes')->name('.update');
        Route::post('/{subdomain}/renew', 'renew')->middleware('throttle:sensitive')->name('.renew');
        Route::post('/{subdomain}/auto-renew', 'autoRenew')->name('.auto-renew');
        Route::post('/{subdomain}/nameservers', 'nameservers')->middleware('throttle:dns-changes')->name('.nameservers');
        Route::post('/{subdomain}/retry', 'retry')->name('.retry');
        Route::post('/{subdomain}/verify', 'verify')->name('.verify');
        Route::post('/{subdomain}/suspend', 'suspend')->name('.suspend');
        Route::post('/{subdomain}/resume', 'resume')->name('.resume');
        Route::delete('/{subdomain}', 'destroy')->name('.destroy');
        Route::post('/{subdomain}/records', 'storeRecord')->middleware('throttle:dns-changes')->name('.records.store');
        Route::put('/{subdomain}/records/{record}', 'updateRecord')->middleware('throttle:dns-changes')->name('.records.update');
        Route::delete('/{subdomain}/records/{record}', 'destroyRecord')->middleware('throttle:dns-changes')->name('.records.destroy');
    });

    Route::prefix('wallet')->name('.wallet')->controller(Customer\WalletController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/topup', 'topup')->middleware('throttle:sensitive')->name('.topup');
        Route::get('/transactions/{transaction}', 'show')->name('.show');
    });

    // Mail section (email accounts). "Manage Mail" / "Login to Mail" open the separate webmail.
    Route::prefix('mail')->name('.mail')->group(function () {
        Route::controller(Customer\MailAccountController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/create', 'create')->name('.create');
            Route::post('/', 'store')->middleware('throttle:sensitive')->name('.store');
            Route::get('/accounts/{mailbox}', 'show')->name('.show');
            Route::get('/accounts/{mailbox}/open', 'open')->name('.open');
            Route::post('/accounts/{mailbox}/password', 'password')->middleware('throttle:sensitive')->name('.password');
            Route::post('/accounts/{mailbox}/renew', 'renew')->middleware('throttle:sensitive')->name('.renew');
            Route::post('/accounts/{mailbox}/auto-renew', 'autoRenew')->name('.auto-renew');
            Route::delete('/accounts/{mailbox}', 'destroy')->name('.destroy');
        });
        Route::prefix('temp')->name('.temp')->controller(Customer\TempInboxController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/create', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::get('/{inbox}', 'show')->name('.show');
            Route::get('/{inbox}/messages', 'messages')->name('.messages');
            Route::get('/{inbox}/messages/{message}', 'message')->name('.message');
            Route::get('/{inbox}/messages/{message}/body', 'body')->name('.message.body');
            Route::post('/{inbox}/extend', 'extend')->name('.extend');
            Route::delete('/{inbox}', 'destroy')->name('.destroy');
        });
    });

    Route::prefix('billing')->name('.billing')->controller(Customer\BillingController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/plans', 'plans')->name('.plans');
        Route::get('/checkout/{plan}', 'checkout')->name('.checkout');
        Route::post('/checkout/{plan}', 'placeOrder')->middleware('throttle:sensitive')->name('.order');
        Route::post('/orders/{order}/pay', 'pay')->middleware('throttle:sensitive')->name('.pay');
        Route::post('/orders/{order}/pay-wallet', 'payWithWallet')->middleware('throttle:sensitive')->name('.pay-wallet');
        Route::get('/payment-result/unknown', 'paymentUnknown')->name('.payment-result.unknown');
        Route::get('/payment-result/{order}', 'paymentResult')->name('.payment-result');
        Route::get('/orders/{order}', 'order')->name('.order.show');
        Route::post('/subscription/cancel', 'cancel')->name('.cancel');
        Route::post('/subscription/resume', 'resume')->name('.resume');
        Route::get('/payments', 'payments')->name('.payments');
        Route::get('/invoices', 'invoices')->name('.invoices');
        Route::get('/invoices/{invoice}', 'invoice')->name('.invoice');
        Route::get('/invoices/{invoice}/pdf', 'invoicePdf')->name('.invoice.pdf');
    });

    Route::prefix('account')->name('.account')->controller(Customer\AccountController::class)->group(function () {
        Route::get('/', 'profile');
        Route::get('/security', 'security')->name('.security');
        Route::get('/sessions', 'sessions')->name('.sessions');
        Route::delete('/sessions/{id}', 'destroySession')->name('.sessions.destroy');
        Route::post('/sessions/logout-others', 'logoutOthers')->name('.sessions.others');
        Route::get('/tokens', 'tokens')->name('.tokens');
        Route::post('/tokens', 'createToken')->middleware('throttle:sensitive')->name('.tokens.store');
        Route::delete('/tokens/{id}', 'revokeToken')->name('.tokens.destroy');
        Route::get('/notifications', 'notifications')->name('.notifications');
        Route::post('/notifications/read', 'markRead')->name('.notifications.read');
        Route::post('/delete', 'requestDeletion')->middleware(['password.confirm', 'throttle:sensitive'])->name('.delete');
    });

    Route::prefix('support')->name('.support')->controller(Customer\TicketController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/create', 'create')->name('.create');
        Route::post('/', 'store')->middleware('throttle:public-forms')->name('.store');
        Route::get('/{ticket}', 'show')->name('.show');
        Route::post('/{ticket}/reply', 'reply')->middleware('throttle:public-forms')->name('.reply');
        Route::post('/{ticket}/close', 'close')->name('.close');
    });
});

// Live chat widget (visitor side). Guests are identified by an encrypted HTTP-only cookie.
Route::get('/chat', [ChatController::class, 'show'])->middleware('throttle:120,1')->name('chat.show');
Route::post('/chat', [ChatController::class, 'store'])->middleware('throttle:20,1')->name('chat.store');

/*
|--------------------------------------------------------------------------
| Webmail — separate, dedicated mail app with its own sign-in (guard: webmail)
|--------------------------------------------------------------------------
*/
Route::prefix('webmail')->name('webmail')->group(function () {
    Route::get('/login', [Webmail\WebmailAuthController::class, 'show'])->name('.login');
    Route::post('/login', [Webmail\WebmailAuthController::class, 'login'])->middleware('throttle:login')->name('.login.attempt');
    Route::post('/logout', [Webmail\WebmailAuthController::class, 'logout'])->name('.logout');
    Route::get('/sso/{mailbox}', [Webmail\WebmailAuthController::class, 'sso'])->middleware(['auth', 'signed'])->name('.sso');

    Route::middleware('auth:webmail')->controller(Webmail\WebmailController::class)->group(function () {
        Route::get('/', 'home');
        Route::get('/folder/{folder}', 'folder')->name('.folder');
        Route::get('/label/{label}', 'label')->name('.label');
        Route::get('/message/{message}', 'show')->name('.show');
        Route::get('/message/{message}/body', 'body')->name('.body');
        Route::post('/message/{message}/star', 'star')->name('.star');
        Route::get('/compose', 'compose')->name('.compose');
        Route::post('/send', 'send')->middleware('throttle:30,1')->name('.send');
        Route::post('/actions', 'actions')->name('.actions');
        Route::post('/empty/{folder}', 'empty')->whereIn('folder', ['trash', 'spam'])->name('.empty');
        Route::get('/attachments/{attachment}', 'attachment')->name('.attachment');
        Route::post('/labels', 'storeLabel')->name('.labels.store');
        Route::delete('/labels/{label}', 'destroyLabel')->name('.labels.destroy');
        Route::get('/settings', 'settings')->name('.settings');
        Route::put('/settings', 'updateSettings')->name('.settings.update');
        Route::put('/settings/password', 'updatePassword')->middleware('throttle:sensitive')->name('.settings.password');
        Route::get('/poll', 'poll')->middleware('throttle:60,1')->name('.poll');
    });
});

/*
|--------------------------------------------------------------------------
| Admin panel (spec §3.3)
|--------------------------------------------------------------------------
*/
// Convenience address for the admin sign-in: the normal login page, then the admin panel.
Route::get('/admin/login', function (Request $request) {
    if ($request->user()) {
        return redirect()->route($request->user()->hasPermission('admin.access') ? 'admin' : 'dashboard');
    }
    $request->session()->put('url.intended', route('admin'));

    return redirect()->route('login');
})->name('admin.login');

Route::middleware(['auth', 'verified', 'permission:admin.access'])->prefix('admin')->name('admin')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index']);

    Route::middleware('permission:customers.view')->group(function () {
        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('.customers');
        Route::get('/customers/{user}', [Admin\CustomerController::class, 'show'])->name('.customers.show');
        Route::get('/customer-domains', [Admin\BulkServiceController::class, 'subdomains'])->name('.subdomains');
        Route::get('/email-accounts', [Admin\BulkServiceController::class, 'mailboxes'])->name('.mailboxes');
    });
    Route::middleware('permission:customers.manage')->group(function () {
        Route::post('/customers', [Admin\CustomerController::class, 'store'])->name('.customers.store');
        Route::put('/customers/{user}', [Admin\CustomerController::class, 'update'])->name('.customers.update');
        Route::post('/customers/{user}/suspend', [Admin\CustomerController::class, 'suspend'])->name('.customers.suspend');
        Route::post('/customers/{user}/reactivate', [Admin\CustomerController::class, 'reactivate'])->name('.customers.reactivate');
        Route::post('/customers/{user}/plan', [Admin\CustomerController::class, 'assignPlan'])->name('.customers.plan');
        Route::post('/customers/{user}/wallet', [Admin\CustomerController::class, 'adjustWallet'])->middleware(['permission:billing.manage', 'throttle:sensitive'])->name('.customers.wallet');
        Route::post('/subdomains/{subdomain}/{action}', [Admin\CustomerController::class, 'subdomainAction'])->whereIn('action', ['suspend', 'resume', 'delete'])->name('.subdomains.action');
        Route::post('/customers-bulk', [Admin\BulkServiceController::class, 'bulkCustomers'])->middleware('throttle:sensitive')->name('.customers.bulk');
        Route::post('/subdomains-bulk', [Admin\BulkServiceController::class, 'bulkSubdomains'])->middleware('throttle:sensitive')->name('.subdomains.bulk');
        Route::post('/mailboxes-bulk', [Admin\BulkServiceController::class, 'bulkMailboxes'])->middleware('throttle:sensitive')->name('.mailboxes.bulk');
        Route::post('/mailboxes/{mailbox}/{action}', [Admin\CustomerController::class, 'mailboxAction'])->whereIn('action', ['suspend', 'resume', 'delete'])->name('.mailboxes.action');
    });

    Route::middleware('permission:domains.manage')->controller(Admin\DomainController::class)->prefix('domains')->name('.domains')->group(function () {
        Route::get('/', 'index');
        Route::get('/create', 'create')->name('.create');
        Route::post('/', 'store')->name('.store');
        Route::post('/bulk/preview', 'bulkPreview')->name('.bulk.preview');
        Route::post('/bulk', 'bulk')->name('.bulk');
        // Opening these addresses directly (refresh, back button, validation redirect) returns to the list.
        Route::get('/bulk', 'bulkRedirect')->name('.bulk.open');
        Route::get('/bulk/preview', 'bulkRedirect')->name('.bulk.preview.open');
        Route::get('/{domain}', 'show')->name('.show');
        Route::put('/{domain}', 'update')->name('.update');
        Route::put('/{domain}/capabilities', 'capabilities')->name('.capabilities');
        Route::put('/{domain}/pricing', 'pricing')->name('.pricing');
        Route::post('/{domain}/mail', 'setupMail')->name('.mail');
        Route::post('/{domain}/mail/publish', 'publishMailDns')->name('.mail.publish');
        Route::post('/{domain}/mail/check', 'checkMailDns')->name('.mail.check');
        Route::post('/{domain}/verify', 'verify')->name('.verify');
        Route::post('/{domain}/archive', 'archive')->name('.archive');
        Route::delete('/{domain}', 'destroy')->middleware('throttle:sensitive')->name('.destroy');
        Route::post('/{domain}/test', 'test')->middleware('throttle:30,1')->name('.test');
    });

    Route::middleware('permission:cloudflare.manage')->controller(Admin\CloudflareController::class)->prefix('cloudflare')->name('.cloudflare')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::put('/mode', 'mode')->middleware('throttle:sensitive')->name('.mode');
        Route::post('/retry-failed', 'retryFailed')->middleware('throttle:sensitive')->name('.retry-failed');
        Route::post('/{connection}/verify', 'verify')->name('.verify');
        Route::post('/{connection}/permissions', 'permissions')->middleware('throttle:20,1')->name('.permissions');
        Route::put('/{connection}/token', 'updateToken')->middleware('throttle:sensitive')->name('.token');
        Route::post('/{connection}/sync', 'sync')->name('.sync');
        Route::post('/{connection}/zones', 'addZone')->name('.zones.store');
        Route::post('/{connection}/domains', 'addDomain')->middleware('throttle:sensitive')->name('.domains.store');
        Route::delete('/{connection}', 'destroy')->name('.destroy');
    });

    Route::middleware('permission:audit.view')->group(function () {
        Route::get('/dns', [Admin\DnsAuditController::class, 'index'])->name('.dns');
        Route::get('/audit', [Admin\AuditLogController::class, 'index'])->name('.audit');
        Route::get('/logs', [Admin\AuditLogController::class, 'systemLog'])->name('.logs');
    });

    Route::middleware('permission:mail.manage')->group(function () {
        Route::get('/mail-server', [Admin\MailServerController::class, 'index'])->name('.mail-server');
        Route::put('/mail-server', [Admin\MailServerController::class, 'update'])->name('.mail-server.update');
        Route::post('/mail-server/secret', [Admin\MailServerController::class, 'regenerateSecret'])->middleware('throttle:sensitive')->name('.mail-server.secret');
        Route::post('/mail-server/setup', [Admin\MailServerController::class, 'setup'])->middleware('throttle:20,1')->name('.mail-server.setup');
        Route::get('/temp-mail', [Admin\TempMailPolicyController::class, 'index'])->name('.temp-mail');
        Route::put('/temp-mail', [Admin\TempMailPolicyController::class, 'update'])->name('.temp-mail.update');
        Route::post('/temp-mail/blocked-terms', [Admin\TempMailPolicyController::class, 'addTerm'])->name('.temp-mail.terms');
        Route::delete('/temp-mail/blocked-terms/{term}', [Admin\TempMailPolicyController::class, 'removeTerm'])->name('.temp-mail.terms.destroy');
        Route::post('/temp-inboxes/{inbox}/block', [Admin\TempMailPolicyController::class, 'block'])->name('.temp-inboxes.block');
    });

    Route::middleware('permission:plans.manage')->group(function () {
        Route::resource('plans', Admin\PlanController::class)->except(['show', 'destroy'])->names(['index' => '.plans', 'create' => '.plans.create', 'store' => '.plans.store', 'edit' => '.plans.edit', 'update' => '.plans.update']);
        Route::get('/coupons', [Admin\PlanController::class, 'coupons'])->name('.coupons');
        Route::post('/coupons', [Admin\PlanController::class, 'storeCoupon'])->name('.coupons.store');
        Route::post('/coupons/{coupon}/toggle', [Admin\PlanController::class, 'toggleCoupon'])->name('.coupons.toggle');
    });

    Route::middleware('permission:billing.manage')->group(function () {
        Route::get('/subscriptions', [Admin\BillingController::class, 'subscriptions'])->name('.subscriptions');
        Route::post('/subscriptions/{subscription}/status', [Admin\BillingController::class, 'setSubscriptionStatus'])->name('.subscriptions.status');
        Route::get('/orders', [Admin\BillingController::class, 'orders'])->name('.orders');
        Route::get('/payments', [Admin\BillingController::class, 'payments'])->name('.payments');
        Route::get('/payments/{payment}', [Admin\BillingController::class, 'payment'])->name('.payments.show');
        Route::post('/payments/{payment}/reconcile', [Admin\BillingController::class, 'reconcile'])->name('.payments.reconcile');
        Route::post('/payments/{payment}/refund', [Admin\BillingController::class, 'refund'])->middleware('permission:payments.refund')->name('.payments.refund');
        Route::get('/payment-events', [Admin\BillingController::class, 'events'])->name('.payment-events');
        Route::get('/invoices', [Admin\BillingController::class, 'invoices'])->name('.invoices');
        Route::get('/invoices/export', [Admin\BillingController::class, 'exportInvoices'])->name('.invoices.export');
        Route::get('/invoices/{invoice}', [Admin\BillingController::class, 'invoice'])->name('.invoices.show');
        Route::get('/invoices/{invoice}/pdf', [Admin\BillingController::class, 'invoicePdf'])->name('.invoices.pdf');
        Route::post('/invoices/{invoice}/void', [Admin\BillingController::class, 'voidInvoice'])->name('.invoices.void');
        Route::post('/invoices/{invoice}/mark-paid', [Admin\BillingController::class, 'markPaid'])->name('.invoices.paid');
    });

    Route::middleware('permission:abuse.manage')->group(function () {
        Route::get('/abuse', [Admin\AbuseController::class, 'index'])->name('.abuse');
        Route::put('/abuse/{report}', [Admin\AbuseController::class, 'update'])->name('.abuse.update');
    });

    Route::middleware('permission:support.manage')->group(function () {
        Route::get('/support', [Admin\TicketController::class, 'index'])->name('.support');
        Route::get('/support/{ticket}', [Admin\TicketController::class, 'show'])->name('.support.show');
        Route::post('/support/{ticket}/reply', [Admin\TicketController::class, 'reply'])->name('.support.reply');
        Route::put('/support/{ticket}', [Admin\TicketController::class, 'update'])->name('.support.update');
        Route::get('/live-chat', [Admin\LiveChatController::class, 'index'])->name('.live-chat');
        Route::get('/live-chat/unread', [Admin\LiveChatController::class, 'unread'])->name('.live-chat.unread');
        Route::get('/live-chat/settings', [Admin\LiveChatController::class, 'settings'])->name('.live-chat.settings');
        Route::put('/live-chat/settings', [Admin\LiveChatController::class, 'updateSettings'])->name('.live-chat.settings.update');
        Route::get('/live-chat/{conversation}/messages', [Admin\LiveChatController::class, 'messages'])->name('.live-chat.messages');
        Route::post('/live-chat/{conversation}/reply', [Admin\LiveChatController::class, 'reply'])->name('.live-chat.reply');
        Route::post('/live-chat/{conversation}/close', [Admin\LiveChatController::class, 'close'])->name('.live-chat.close');
    });

    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('.settings');
        Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('.settings.update');
        Route::get('/notification-templates', [Admin\SettingsController::class, 'templates'])->name('.templates');
        Route::put('/notification-templates/{key}', [Admin\SettingsController::class, 'updateTemplate'])->name('.templates.update');
        Route::get('/api', [Admin\SettingsController::class, 'api'])->name('.api');
        Route::get('/smtp', [Admin\SmtpController::class, 'index'])->name('.smtp');
        Route::put('/smtp', [Admin\SmtpController::class, 'update'])->name('.smtp.update');
        Route::post('/smtp/test', [Admin\SmtpController::class, 'test'])->middleware('throttle:6,1')->name('.smtp.test');
        Route::get('/branding', [Admin\BrandingController::class, 'index'])->name('.branding');
        Route::post('/branding', [Admin\BrandingController::class, 'update'])->name('.branding.update');
        Route::get('/bkash', [Admin\BkashController::class, 'index'])->name('.bkash');
        Route::put('/bkash', [Admin\BkashController::class, 'update'])->middleware('throttle:sensitive')->name('.bkash.update');
        Route::post('/bkash/test', [Admin\BkashController::class, 'test'])->middleware('throttle:6,1')->name('.bkash.test');
        Route::get('/staff', [Admin\SettingsController::class, 'staff'])->name('.staff');
        Route::put('/roles/{role}', [Admin\SettingsController::class, 'updateRole'])->name('.roles.update');
    });
});
