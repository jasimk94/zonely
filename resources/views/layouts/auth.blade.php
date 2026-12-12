<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('partials.head')</head>
<body class="flex min-h-full flex-col items-center justify-center bg-slate-50 px-4 py-12">
    <div class="mb-8"><x-logo /></div>
    <div class="card w-full max-w-md">
        <div class="card-body">
            <x-flash />
            @yield('content')
        </div>
    </div>
    <p class="mt-6 text-xs text-slate-500">
        <a href="{{ route('public.legal', 'terms') }}" class="text-slate-500">Terms</a> ·
        <a href="{{ route('public.legal', 'privacy') }}" class="text-slate-500">Privacy</a> ·
        <a href="{{ route('public.legal', 'acceptable-use') }}" class="text-slate-500">Acceptable use</a>
    </p>
</body>
</html>
