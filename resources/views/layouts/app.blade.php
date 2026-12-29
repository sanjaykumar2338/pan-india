<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>window.addEventListener('pageshow', function (event) { if (event.persisted) window.location.reload(); });</script>
    @php
        $appName = \App\Models\SystemSetting::where('key','app_name')->value('value') ?? 'Courier Portal';
        $indexable = request()->routeIs('register') && request()->isMethod('GET');
        $metaTitle = $indexable ? 'Become a ZUPOMNI Courier Agent | ZUPOMNI' : trim($__env->yieldContent('title', 'Overview')).' · '.$appName;
        $metaDescription = $indexable
            ? 'Register your local shop to apply for the ZUPOMNI courier partner portal. Submit business details and KYC documents for review.'
            : 'Sign in to the ZUPOMNI courier portal to manage parcel bookings, pickups and your agent account.';
    @endphp
    @include('shared.site-meta')
    <title>{{ $metaTitle }}</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
@auth
    @php
        $user = auth()->user();
        $workspace = $user->isAdmin() ? 'Admin workspace' : 'Agent workspace';
    @endphp
    <div class="app-shell" x-data="workspaceShell" :class="{'compact':compact}">
        <button type="button" x-cloak x-show="menu" class="mobile-shade" @click="closeMenu()" aria-label="Close navigation"></button>
        @include('layouts.navigation')
        <div class="work-area" :inert="menu && !wide">
            <header class="work-header">
                <div class="header-path"><button x-ref="toggle" type="button" class="icon-button" @click="toggleNav()" :aria-expanded="wide ? !compact : menu" aria-controls="workspace-menu" aria-label="Toggle navigation"><x-icon name="panel-left"/></button>
                    <span class="path-parent">Workspace</span><x-icon class="path-parent" name="chevron-right"/><strong>@yield('title','Overview')</strong>
                </div>
                <div class="account" x-data="{open:false}" @click.outside="open=false" @keydown.escape="open=false; $refs.account.focus()">
                    <button type="button" x-ref="account" @click="open=!open" class="account-trigger" aria-label="Account options" :aria-expanded="open">
                        <span class="avatar">{{ mb_strtoupper(mb_substr($user->name,0,1)) }}</span><span class="account-name">{{ $user->name }}<small>{{ $workspace }}</small></span><x-icon name="chevron-down"/>
                    </button>
                    <div class="account-menu" x-show="open" x-cloak>
                        <strong>{{ $user->name }}</strong><small>{{ $user->email }}</small>
                        @if($user->role === 'super_admin')<a href="{{ route('admin.profile') }}"><x-icon name="circle-user-round"/>Manage profile</a>@elseif($user->isActiveAgent())<a href="{{ route('agent.profile') }}"><x-icon name="circle-user-round"/>My profile</a>@endif
                        <form method="post" action="{{ route($user->isAdmin() ? 'admin.logout' : 'logout') }}">@csrf<button><x-icon name="log-out"/>Sign out</button></form>
                    </div>
                </div>
            </header>
            <main class="workspace-content"><x-alerts/>@yield('content')</main>
        </div>
    </div>
    <dialog id="action-confirm" aria-labelledby="confirm-title">
        <form method="dialog"><span class="icon-tile amber"><x-icon name="circle-alert"/></span>
            <h2 id="confirm-title">Confirm action</h2><p data-message></p>
            <div class="dialog-actions"><button class="btn-muted" value="cancel" autofocus>Cancel</button><button class="btn" value="confirm">Confirm</button></div>
        </form>
    </dialog>
@else
    <main class="auth-shell">
        <aside class="auth-cover"><x-brand :name="$appName"/>
            <div class="cover-title"><span class="cover-line"></span><h2>Your logistics<br>workspace.</h2><p>Manage shipments, pickups and wallet activity across your courier network.</p></div>
            <div class="cover-foot">{{ config('branding.name') }} courier operations</div>
        </aside>
        <section class="auth-panel"><div class="auth-mobile-brand"><x-brand :name="$appName"/></div><div class="auth-form"><x-alerts/>@yield('content')</div></section>
    </main>
@endauth
</body>
</html>
