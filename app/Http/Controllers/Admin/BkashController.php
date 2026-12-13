<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ProviderException;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\BkashGateway;
use App\Services\Payments\BkashSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → System → bKash payment API: credentials for bKash Tokenized Checkout. */
class BkashController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.bkash.index', [
            'bkash' => BkashSettings::get(),
            'source' => BkashSettings::activeSource(),
            'baseUrls' => BkashSettings::BASE_URLS,
            'productBaseUrls' => BkashSettings::PRODUCT_BASE_URLS,
            'products' => BkashSettings::PRODUCTS,
            'callbackUrl' => route('payments.callback', 'bkash'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $current = BkashSettings::get();
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'mode' => 'required|in:sandbox,live',
            'product' => 'nullable|in:tokenized,checkout',
            'app_key' => 'required_if:enabled,1|nullable|string|max:255',
            'app_secret' => ($request->boolean('enabled') && ! $current['has_app_secret'] ? 'required' : 'nullable').'|string|max:255',
            'username' => 'required_if:enabled,1|nullable|string|max:255',
            'password' => ($request->boolean('enabled') && ! $current['has_password'] ? 'required' : 'nullable').'|string|max:255',
            'base_url' => 'nullable|url:https|max:255',
        ], ['base_url.url' => 'The base URL must start with https://.']);

        BkashSettings::save($data, $data['app_secret'] ?? null, $data['password'] ?? null);
        $this->audit->log('settings.bkash_updated', null, [
            'enabled' => (bool) ($data['enabled'] ?? false), 'mode' => $data['mode'], 'product' => BkashSettings::product($data['product'] ?? null),
            'secret_changed' => ! empty($data['app_secret']), 'password_changed' => ! empty($data['password']),
        ]);

        return back()->with('success', 'bKash settings saved.'.(BkashSettings::isComplete() ? ' Click "Test connection" to confirm bKash accepts them.' : ''));
    }

    public function test(): RedirectResponse
    {
        if (! BkashSettings::isComplete()) {
            return back()->withErrors(['test' => 'Save the app key, app secret, username and password first.']);
        }
        try {
            (new BkashGateway(BkashSettings::gatewayConfig()))->testConnection();
            BkashSettings::markTested(null);
            $this->audit->log('settings.bkash_tested', null, ['ok' => true]);

            return back()->with('success', 'Connected: bKash accepted the credentials and issued a token.');
        } catch (ProviderException $e) {
            BkashSettings::markTested($e->safeMessage);
            $this->audit->log('settings.bkash_tested', null, ['ok' => false]);

            return back()->withErrors(['test' => 'bKash did not accept the credentials: '.$e->safeMessage.' Check the mode (sandbox/live) and each value.']);
        }
    }
}
