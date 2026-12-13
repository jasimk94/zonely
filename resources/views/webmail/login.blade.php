<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @section('title', 'Sign in to Mail')
    @include('partials.head')
    <meta name="robots" content="noindex">
</head>
<body class="min-h-full bg-slate-50 text-slate-800 antialiased">
<div class="grid min-h-screen lg:grid-cols-2">
    {{-- Brand panel (large screens) --}}
    <aside class="relative hidden overflow-hidden lg:flex lg:flex-col lg:justify-between lg:p-12 text-white" style="background: var(--brand)">
        <div class="absolute inset-0 opacity-10" aria-hidden="true" style="background-image: radial-gradient(circle at 20% 20%, #fff 0, transparent 40%), radial-gradient(circle at 80% 70%, #fff 0, transparent 35%)"></div>
        <a href="{{ route('home') }}" class="relative flex items-center gap-2 text-lg font-semibold text-white no-underline">
            <span class="grid size-9 place-items-center rounded-xl bg-white/15">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
            </span>
            {{ $brand['name'] }} Mail
        </a>
        <div class="relative max-w-md">
            <h2 class="text-3xl font-semibold leading-tight">Your email, on your own domain.</h2>
            <ul class="mt-6 space-y-3 text-sm text-white/85">
                <li class="flex gap-3"><svg class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>Inbox, folders, labels, search and attachments</li>
                <li class="flex gap-3"><svg class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>Works in any browser, on phone and desktop</li>
                <li class="flex gap-3"><svg class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>Separate password for each email account</li>
            </ul>
        </div>
        <p class="relative text-xs text-white/70">&copy; {{ date('Y') }} {{ $brand['name'] }}</p>
    </aside>

    {{-- Sign-in form --}}
    <main class="flex flex-col items-center justify-center px-4 py-10 sm:px-8">
        <div class="w-full max-w-sm">
            <div class="mb-8 text-center lg:text-left">
                <span class="mx-auto mb-4 grid size-12 place-items-center rounded-2xl text-white shadow-sm lg:hidden" style="background: var(--brand)">
                    <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                </span>
                <h1 class="text-2xl font-semibold text-slate-900">Sign in to Mail</h1>
                <p class="mt-1.5 text-sm text-slate-500">Use your full email address and its password.</p>
            </div>

            <x-flash />

            <form method="POST" action="{{ route('webmail.login.attempt') }}" class="space-y-5" x-data="{ show: false, busy: false }" @submit="busy = true">
                @csrf
                <div>
                    <label for="email" class="label">Email address</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                        </span>
                        <input id="email" name="email" type="email" required autocomplete="username" inputmode="email" maxlength="254"
                               value="{{ old('email', $email) }}" placeholder="you@yourdomain.com" @if (! old('email', $email)) autofocus @endif
                               class="input pl-10 @error('email') border-rose-400 @enderror" aria-invalid="@error('email') true @else false @enderror">
                    </div>
                </div>
                <div>
                    <label for="password" class="label">Password</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>
                        </span>
                        <input id="password" name="password" :type="show ? 'text' : 'password'" type="password" required autocomplete="current-password" maxlength="200"
                               @if (old('email', $email)) autofocus @endif class="input pl-10 pr-16">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-2 my-auto h-8 rounded-md px-2 text-xs font-medium text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                                :aria-label="show ? 'Hide password' : 'Show password'" x-text="show ? 'Hide' : 'Show'">Show</button>
                    </div>
                </div>
                <button class="btn-primary w-full" :disabled="busy">
                    <span x-show="!busy">Sign in</span>
                    <span x-show="busy" x-cloak>Signing in…</span>
                </button>
            </form>

            <div class="mt-8 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">
                <p class="font-medium text-slate-800">Forgot the password?</p>
                <p class="mt-1">The account owner can open any email account without a password, or set a new one, from
                    <a href="{{ route('dashboard.mail') }}" class="font-medium text-brand hover:underline">My Mail</a> in the dashboard.</p>
            </div>
        </div>
    </main>
</div>
</body>
</html>
