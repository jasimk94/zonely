<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@hasSection('title')@yield('title') · @endif{{ $brand['name'] }}</title>
@if ($brand['favicon'])<link rel="icon" href="{{ $brand['favicon'] }}">@endif
<style>:root{--brand: {{ $brand['primary'] }}; --brand-accent: {{ $brand['accent'] }};}</style>
@vite(['resources/css/app.css', 'resources/js/app.js'])
