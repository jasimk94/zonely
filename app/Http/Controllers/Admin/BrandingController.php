<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Branding\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Admin → System → Branding. */
class BrandingController extends Controller
{
    public function index(): View
    {
        return view('admin.branding.index', ['branding' => Branding::get()]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[^<>{}]*$/'],
            'primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'support_email' => 'nullable|email|max:254',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
            'favicon' => 'nullable|mimes:png,ico|max:256',
            'remove_logo' => 'nullable|boolean',
            'remove_favicon' => 'nullable|boolean',
        ]);
        $current = Branding::get();
        $values = ['name' => $data['name'], 'primary' => $data['primary'], 'accent' => $data['accent'], 'support_email' => $data['support_email'] ?? null];
        foreach (['logo', 'favicon'] as $f) {
            if ($request->hasFile($f) || $request->boolean('remove_'.$f)) {
                if ($current[$f.'_path']) {
                    Storage::disk('public')->delete($current[$f.'_path']);
                }
                $values[$f.'_path'] = $request->hasFile($f) ? $request->file($f)->store('branding', 'public') : null;
            }
        }
        Branding::save($values);
        $audit->log('settings.branding_updated', null, ['name' => $data['name']]);

        return back()->with('success', 'Branding saved.');
    }
}
