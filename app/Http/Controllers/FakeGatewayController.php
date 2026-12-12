<?php

namespace App\Http\Controllers;

use App\Services\Payments\FakeGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** Local hosted-checkout simulator. Disabled unless the fake payment driver is configured. */
class FakeGatewayController extends Controller
{
    public function show(string $id): View
    {
        abort_unless(config('payments.gateways.bkash.driver') === 'fake', 404);
        $payment = Cache::get('fake-pay:'.$id) ?? abort(404);

        return view('fake-gateway', ['id' => $id, 'payment' => $payment]);
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        abort_unless(config('payments.gateways.bkash.driver') === 'fake', 404);
        $url = FakeGateway::authorize($id, $request->input('outcome', 'fail')) ?? abort(404);

        return redirect()->to($url);
    }
}
