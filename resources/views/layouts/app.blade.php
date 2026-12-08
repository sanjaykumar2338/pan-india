<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title', 'Dashboard') · {{ \App\Models\SystemSetting::where('key','app_name')->value('value') ?? 'Courier Portal' }}</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900" x-data="{menu:false}">
@if(auth()->check())
<div class="min-h-screen lg:flex">
 <div x-show="menu" x-cloak @click="menu=false" class="fixed inset-0 z-30 bg-slate-950/60 lg:hidden"></div>
 <aside :class="menu ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-40 w-64 transform bg-slate-900 px-4 py-6 transition lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
  <div class="mb-8 px-3 text-xl font-bold tracking-tight text-white">{{ \App\Models\SystemSetting::where('key','app_name')->value('value') ?? 'Courier Portal' }}<div class="mt-1 text-xs font-medium uppercase tracking-widest text-blue-300">{{ auth()->user()->isAdmin() ? 'Operations Console' : 'Agent Workspace' }}</div></div>
  <nav class="space-y-1">
  @php
   $links=auth()->user()->isAdmin() ? [
    ['Dashboard','admin.dashboard'],['Agents','admin.agents'],['KYC Approvals','admin.agents','pending'],['Parcels','admin.parcels'],['Inward','admin.inward'],['Outward','admin.outward'],['Labels','admin.labels'],['Pickup Locations','admin.pickup-locations'],['Pickup Requests','admin.pickup-requests'],['Wallets','admin.wallets'],['Transactions','admin.transactions'],['Courier APIs','admin.providers'],['Commission Settings','admin.commissions'],['Reports','admin.reports'],['Settings','admin.settings']
   ] : [
    ['Dashboard','agent.dashboard'],['Book Parcel','agent.book-parcel'],['Inward Entry','agent.inward'],['Outward Entry','agent.outward'],['Shipments','agent.shipments'],['Pickup Request','agent.pickup-request'],['Print Labels','agent.labels'],['Wallet','agent.wallet'],['Transactions','agent.transactions'],['Reports','agent.reports'],['Profile','agent.profile']
   ];
  @endphp
  @foreach($links as $link)
   @php $url=($link[1]==='admin.agents' && isset($link[2])) ? route($link[1],['status'=>$link[2]]) : (isset($link[2]) ? route($link[1],['feature'=>$link[2]]) : route($link[1])); @endphp
   <a href="{{ $url }}" class="nav-link {{ request()->fullUrl()===$url || (request()->url()===$url && !isset($link[2])) ? 'nav-active' : '' }}">{{ $link[0] }}</a>
  @endforeach
  </nav>
 </aside>
 <div class="min-w-0 flex-1"><header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 lg:px-8"><div class="flex items-center gap-3"><button @click="menu=true" class="rounded-lg border px-2 py-1 lg:hidden" aria-label="Open menu">☰</button><span class="font-semibold">@yield('title','Dashboard')</span></div><div class="flex items-center gap-4 text-sm"><span class="hidden text-slate-500 sm:inline">{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}">@csrf<button class="font-semibold text-blue-700">Log out</button></form></div></header>
  <main class="mx-auto max-w-7xl p-4 lg:p-8">@if(session('status'))<div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>@endif @if($errors->any())<div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif @yield('content')</main>
 </div>
</div>
@else
<main class="flex min-h-screen items-center justify-center bg-slate-100 p-4"><div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl sm:p-8"><div class="mb-7 text-center"><div class="text-2xl font-bold text-slate-900">{{ \App\Models\SystemSetting::where('key','app_name')->value('value') ?? 'Courier Portal' }}</div><div class="mt-1 text-sm text-slate-500">B2B logistics management</div></div>@if(session('status'))<div class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</div>@endif @if($errors->any())<div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif @yield('content')</div></main>
@endif</body></html>
