<?php

use App\Http\Controllers\Api\V1;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Versioned REST API (spec §15). Same services and authorization as the web UI.
| Documented in public/docs/openapi.yaml.
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/token', [V1\AuthController::class, 'token'])->middleware('throttle:login')->name('auth.token');
    Route::post('/auth/register', [V1\AuthController::class, 'register'])->middleware('throttle:public-forms')->name('auth.register');
    Route::get('/plans', [V1\BillingController::class, 'plans'])->name('plans');

    // Inbound mail webhook for temporary inboxes (HMAC-signed by the inbound processor).
    Route::post('/inbound/mail/{profile}', V1\InboundMailController::class)->middleware('throttle:inbound-mail')->name('inbound.mail');
    Route::post('/inbound/raw/{profile}', V1\InboundRawMailController::class)->middleware('throttle:inbound-mail')->name('inbound.raw');

    // Revoking a token must keep working even when the plan no longer includes API access.
    Route::delete('/auth/token', [V1\AuthController::class, 'revoke'])->middleware(['auth:sanctum', 'throttle:api'])->name('auth.revoke');

    Route::middleware(['auth:sanctum', 'throttle:api', 'api.entitled'])->group(function () {
        Route::get('/me', [V1\AccountController::class, 'me'])->name('me');
        Route::get('/overview', [V1\AccountController::class, 'overview'])->name('overview');
        Route::get('/notifications', [V1\AccountController::class, 'notifications'])->name('notifications');

        // Subdomain product
        Route::get('/subdomain/domains', [V1\SubdomainController::class, 'domains'])->name('subdomain.domains');
        Route::get('/subdomains', [V1\SubdomainController::class, 'index'])->name('subdomains.index');
        Route::post('/subdomains', [V1\SubdomainController::class, 'store'])->middleware('throttle:dns-changes')->name('subdomains.store');
        Route::get('/subdomains/{subdomain}', [V1\SubdomainController::class, 'show'])->name('subdomains.show');
        Route::patch('/subdomains/{subdomain}', [V1\SubdomainController::class, 'update'])->middleware('throttle:dns-changes')->name('subdomains.update');
        Route::post('/subdomains/{subdomain}/retry', [V1\SubdomainController::class, 'retry'])->name('subdomains.retry');
        Route::delete('/subdomains/{subdomain}', [V1\SubdomainController::class, 'destroy'])->name('subdomains.destroy');

        // Mail product
        Route::get('/mail/domains', [V1\MailController::class, 'domains'])->name('mail.domains');
        Route::get('/mail/temp-inboxes', [V1\MailController::class, 'tempInboxes'])->name('mail.temp.index');
        Route::post('/mail/temp-inboxes', [V1\MailController::class, 'createTempInbox'])->name('mail.temp.store');
        Route::get('/mail/temp-inboxes/{inbox}', [V1\MailController::class, 'tempInbox'])->name('mail.temp.show');
        Route::get('/mail/temp-inboxes/{inbox}/messages', [V1\MailController::class, 'tempMessages'])->name('mail.temp.messages');
        Route::get('/mail/temp-inboxes/{inbox}/messages/{message}', [V1\MailController::class, 'tempMessage'])->name('mail.temp.message');
        Route::delete('/mail/temp-inboxes/{inbox}', [V1\MailController::class, 'deleteTempInbox'])->name('mail.temp.destroy');
        Route::get('/mail/mailboxes', [V1\MailController::class, 'mailboxes'])->name('mail.mailboxes.index');
        Route::post('/mail/mailboxes', [V1\MailController::class, 'createMailbox'])->middleware('throttle:sensitive')->name('mail.mailboxes.store');
        Route::get('/mail/mailboxes/{mailbox}', [V1\MailController::class, 'mailbox'])->name('mail.mailboxes.show');
        Route::post('/mail/mailboxes/{mailbox}/password', [V1\MailController::class, 'resetPassword'])->middleware('throttle:sensitive')->name('mail.mailboxes.password');
        Route::delete('/mail/mailboxes/{mailbox}', [V1\MailController::class, 'deleteMailbox'])->name('mail.mailboxes.destroy');

        // Billing
        Route::get('/subscription', [V1\BillingController::class, 'subscription'])->name('subscription');
        Route::post('/checkout/quote', [V1\BillingController::class, 'quote'])->name('checkout.quote');
        Route::post('/checkout/orders', [V1\BillingController::class, 'order'])->middleware('throttle:sensitive')->name('checkout.order');
        Route::post('/checkout/orders/{order}/pay', [V1\BillingController::class, 'pay'])->middleware('throttle:sensitive')->name('checkout.pay');
        Route::get('/orders/{order}', [V1\BillingController::class, 'showOrder'])->name('orders.show');
        Route::get('/invoices', [V1\BillingController::class, 'invoices'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [V1\BillingController::class, 'invoice'])->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [V1\BillingController::class, 'invoicePdf'])->name('invoices.pdf');

        // Support
        Route::get('/tickets', [V1\TicketController::class, 'index'])->name('tickets.index');
        Route::post('/tickets', [V1\TicketController::class, 'store'])->middleware('throttle:public-forms')->name('tickets.store');
        Route::get('/tickets/{ticket}', [V1\TicketController::class, 'show'])->name('tickets.show');
        Route::post('/tickets/{ticket}/reply', [V1\TicketController::class, 'reply'])->middleware('throttle:public-forms')->name('tickets.reply');
    });
});
