@extends('layouts.admin')
@section('title', 'System log')
@section('content')
<x-page-header title="System log" eyebrow="System" subtitle="Last 300 lines of the application log." />
<div class="card"><pre class="max-h-[70vh] overflow-auto whitespace-pre-wrap p-4 font-mono text-[11px] leading-relaxed text-slate-700">@forelse ($lines as $line){{ $line }}
@empty Log is empty. @endforelse</pre></div>
@endsection
