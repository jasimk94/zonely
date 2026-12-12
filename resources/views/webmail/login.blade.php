<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @section('title', 'Sign in to Mail')
    @include('partials.head')
    <meta name="robots" content="noindex">
</head>
<body class="grid min-h-full place-items-center bg-slate-100 p-4 text-slate-800 antialiased">
<div class="w-full max-w-sm">
    <div class="mb-6 flex flex-col items-center text-center">
        <span class="grid size-12 place-items-center rounded-2xl text-white shadow-sm" style="background: var(--brand)">
            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg>
        </span>
        <h1 class="mt-4 text-xl font-semibold text-slate-900">{{ $brand['name'] }} Mail</h1>
        <p class="mt-1 text-sm text-slate-500">Sign in with your email address and mailbox password.</p>
    </div>
    <form method="POST" action="{{ route('webmail.login.attempt') }}" class="space-y-4 rounded-2xl bg-white p-6 shadow-sm">
        @csrf
        <x-flash />
        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email address</label>
            <input id="email" name="email" type="email" required autofocus autocomplete="username" value="{{ old('email', $email) }}"
                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-[var(--brand)] focus:ring-[var(--brand)]">
        </div>
        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-[var(--brand)] focus:ring-[var(--brand)]">
        </div>
        <button class="w-full rounded-lg py-2.5 text-sm font-semibold text-white hover:opacity-95" style="background: var(--brand)">Sign in</button>
    </form>
    <p class="mt-5 text-center text-xs text-slate-500">
        Account owner? Open any mailbox without a password from
        <a href="{{ route('dashboard.mail') }}" class="font-medium text-slate-700 underline">My Mail</a> in your dashboard.
    </p>
</div>
</body>
</html>
