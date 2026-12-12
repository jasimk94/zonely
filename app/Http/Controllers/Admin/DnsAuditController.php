<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DnsRecord;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DnsAuditController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.dns.index', [
            'records' => DnsRecord::with('domain', 'subdomain')
                ->when($request->query('q'), fn ($q, $s) => $q->where('name', 'ilike', '%'.addcslashes($s, '%_').'%'))
                ->when($request->query('purpose'), fn ($q, $p) => $q->where('purpose', $p))
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->latest()->paginate(50)->withQueryString(),
            'history' => AuditLog::with('actor')->where(fn ($q) => $q->where('action', 'like', 'dns.%')->orWhere('action', 'like', 'subdomain.dns%')->orWhere('action', 'like', 'mail_domain.dns%'))
                ->latest('created_at')->limit(30)->get(),
        ]);
    }
}
