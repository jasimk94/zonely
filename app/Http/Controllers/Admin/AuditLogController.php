<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.audit.index', [
            'logs' => AuditLog::with('actor')
                ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_').'%'))
                ->when($request->query('actor'), fn ($q, $a) => $q->whereHas('actor', fn ($u) => $u->where('email', 'ilike', '%'.addcslashes($a, '%_').'%')))
                ->when($request->query('target'), fn ($q, $t) => $q->where('target_type', $t))
                ->latest('created_at')->paginate(50)->withQueryString(),
        ]);
    }

    /** Tail of the application log for operators (secrets are never logged). */
    public function systemLog(): View
    {
        $file = storage_path('logs/laravel.log');
        $lines = [];
        if (is_readable($file)) {
            $fh = fopen($file, 'r');
            fseek($fh, max(0, filesize($file) - 64 * 1024));
            $lines = array_slice(explode("\n", (string) stream_get_contents($fh)), -300);
            fclose($fh);
        }

        return view('admin.audit.logs', ['lines' => $lines]);
    }
}
