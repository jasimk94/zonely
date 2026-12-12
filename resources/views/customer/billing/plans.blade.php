@extends('layouts.app')
@section('title', 'Plans & pricing')
@section('content')
<x-page-header title="Plans & pricing" eyebrow="Billing" :subtitle="'You are on '.($current?->name ?? 'no plan').'. Payment via bKash; services activate after the payment is verified.'" />
@include('partials.plan-cards', ['plans' => $plans])
<p class="mt-6 text-center text-xs text-slate-500">Upgrades start a new billing period from the payment date. Downgrades take effect at the end of the current period; resources above the new limits are kept but no new ones can be created.</p>
@endsection
