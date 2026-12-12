@php $fmt = fn ($v) => number_format((float) $v, 0); @endphp
<div x-data="{ yearly: false }">
    <div class="mb-8 flex justify-center">
        <div class="inline-flex rounded-full border border-slate-200 bg-white p-1 text-sm">
            <button type="button" @click="yearly=false" :class="!yearly ? 'bg-slate-900 text-white' : 'text-slate-600'" class="rounded-full px-4 py-1.5 font-medium">Monthly</button>
            <button type="button" @click="yearly=true" :class="yearly ? 'bg-slate-900 text-white' : 'text-slate-600'" class="rounded-full px-4 py-1.5 font-medium">Yearly <span class="text-emerald-500">save ~17%</span></button>
        </div>
    </div>
    <div class="grid gap-6 md:grid-cols-{{ max(1, min(3, $plans->count())) }}">
        @foreach ($plans as $plan)
            @php $f = $plan->features->pluck('value', 'key'); $highlight = $loop->index === 1; @endphp
            <div class="card relative flex flex-col p-6 {{ $highlight ? 'ring-2 ring-brand' : '' }}">
                @if ($highlight)<span class="absolute -top-3 left-6 rounded-full bg-brand px-3 py-0.5 text-xs font-semibold text-white">Most popular</span>@endif
                <h3 class="text-lg font-semibold text-slate-900">{{ $plan->name }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ $plan->description }}</p>
                <p class="mt-5">
                    @if ($plan->is_free)
                        <span class="text-4xl font-semibold tracking-tight text-slate-900">Free</span>
                    @else
                        <span class="text-4xl font-semibold tracking-tight text-slate-900" x-text="yearly ? '{{ $plan->currency }} {{ $fmt($plan->price_yearly) }}' : '{{ $plan->currency }} {{ $fmt($plan->price_monthly) }}'">{{ $plan->currency }} {{ $fmt($plan->price_monthly) }}</span>
                        <span class="text-sm text-slate-500" x-text="yearly ? '/year' : '/month'">/month</span>
                    @endif
                </p>
                <div class="mt-6 space-y-4 text-sm">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Subdomain</p>
                        <ul class="mt-2 space-y-1.5 text-slate-600">
                            <li>{{ ($f['subdomain.enabled'] ?? false) ? (($f['subdomain.max'] ?? null) === null ? 'Unlimited' : $f['subdomain.max']).' subdomain(s)' : 'Not included' }}</li>
                            @if ($f['subdomain.custom_target'] ?? false)<li>Custom A/AAAA/CNAME targets</li>@endif
                            @if ($f['dns.manage'] ?? false)<li>DNS record management</li>@endif
                        </ul>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Mail</p>
                        <ul class="mt-2 space-y-1.5 text-slate-600">
                            <li>{{ ($f['temp_mail.max'] ?? null) === null ? 'Unlimited' : $f['temp_mail.max'] }} temporary inbox(es), {{ $f['temp_mail.lifetime_hours'] ?? 1 }}h lifetime</li>
                            <li>{{ ($f['mailbox.max'] ?? 0) ? $f['mailbox.max'].' mailbox(es), '.round(($f['mailbox.storage_mb'] ?? 0) / 1024, 1).' GB each' : 'No custom mailboxes' }}</li>
                            @if ($f['mail.forwarding'] ?? false)<li>Aliases & forwarding</li>@endif
                        </ul>
                    </div>
                    <ul class="space-y-1.5 border-t border-slate-100 pt-4 text-slate-600">
                        <li>{{ ($f['api.access'] ?? false) ? 'REST API access' : 'Dashboard access' }}</li>
                        <li>{{ ucfirst($f['support.level'] ?? 'community') }} support</li>
                    </ul>
                </div>
                <div class="mt-auto pt-6">
                    @auth
                        <a :href="'{{ route('dashboard.billing.checkout', $plan) }}' + (yearly ? '?interval=yearly' : '')" href="{{ route('dashboard.billing.checkout', $plan) }}" class="{{ $highlight ? 'btn-primary' : 'btn-secondary' }} w-full">Choose {{ $plan->name }}</a>
                    @else
                        <a href="{{ route('register') }}" class="{{ $highlight ? 'btn-primary' : 'btn-secondary' }} w-full">Get started</a>
                    @endauth
                </div>
            </div>
        @endforeach
    </div>
</div>
