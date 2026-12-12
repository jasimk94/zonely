<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\WalletTransaction;
use App\Services\Payments\CheckoutService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WalletController extends Controller
{
    public function __construct(private WalletService $wallet) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tx = $user->walletTransactions()
            ->when($request->query('type') === 'in', fn ($q) => $q->where('amount', '>', 0))
            ->when($request->query('type') === 'out', fn ($q) => $q->where('amount', '<', 0))
            ->latest('id')->paginate(20)->withQueryString();

        return view('customer.wallet.index', [
            'balance' => $this->wallet->balance($user),
            'transactions' => $tx,
            'pendingTopups' => Order::where('user_id', $user->id)->where('kind', 'wallet_topup')->latest('id')->limit(10)->with('payments')->get(),
            'totals' => [
                'in' => (string) $user->walletTransactions()->where('amount', '>', 0)->sum('amount'),
                'out' => (string) abs((float) $user->walletTransactions()->where('amount', '<', 0)->sum('amount')),
            ],
            'min' => WalletService::MIN_TOPUP, 'max' => WalletService::MAX_TOPUP,
        ]);
    }

    public function topup(Request $request, CheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate(['amount' => 'required|numeric|min:'.WalletService::MIN_TOPUP.'|max:'.WalletService::MAX_TOPUP]);
        $order = $this->wallet->createTopupOrder($request->user(), (string) $data['amount']);

        return redirect()->away($checkout->startPayment($order));
    }

    public function show(Request $request, WalletTransaction $transaction): View
    {
        abort_unless($transaction->user_id === $request->user()->id, 404);
        $transaction->load('order.invoice', 'payment');

        return view('customer.wallet.show', ['tx' => $transaction]);
    }
}
