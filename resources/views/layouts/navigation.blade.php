@php
    $groups = $user->role === 'super_admin' ? [
        'Workspace' => [['Overview','dashboard','panels-top-left'], ['Agents','agents','users-round'], ['KYC approvals','agents','badge-check']],
        'Operations' => [['Parcels','parcels','package'], ['Pincode calculator','calculator','calculator'], ['Inward parcels','inward','log-in'], ['Outward handovers','outward','log-out'], ['Shipping labels','labels','scan-barcode'], ['Pickup locations','pickup-locations','map-pin'], ['Pickup requests','pickup-requests','calendar-clock']],
        'Customer care' => [['Support Tickets','support','messages-square'], ['NDR Management','ndr','triangle-alert'], ['RTO Management','rto','rotate-ccw']],
        'Finance' => [['Wallets','wallets','wallet'], ['Transactions','transactions','arrow-left-right'], ['Commission settings','commissions','percent'], ['Reports','reports','chart-no-axes-combined']],
        'Administration' => [['Courier APIs','providers','cable'], ['Business settings','settings','settings-2'], ['Manage staff','staff','users-round']],
        'Account' => [['Manage profile','profile','circle-user-round']],
    ] : ($user->isStaff() ? array_filter([
        'Workspace' => $user->hasPermission('calculator.view') ? [['Pincode calculator','calculator','calculator']] : [],
        'Operations' => $user->hasPermission('ndr.manage') ? [['NDR management','ndr','triangle-alert'], ['RTO management','rto','rotate-ccw']] : [],
        'Support' => $user->hasPermission('support.manage') ? [['Support Tickets','support','messages-square']] : [],
    ], fn ($links) => count($links)) : ($user->isActiveAgent() ? [
        'Workspace' => [['Overview','dashboard','panels-top-left'], ['Book a parcel','book-parcel','package-plus']],
        'Operations' => [['Shipments','shipments','truck'], ['Inward entry','inward','log-in'], ['Outward entry','outward','log-out'], ['Pickup request','pickup-request','calendar-clock'], ['Shipping labels','labels','scan-barcode'], ['NDR Management','ndr','triangle-alert'], ['RTO Management','rto','rotate-ccw']],
        'Finance' => [['Wallet','wallet','wallet'], ['Transactions','transactions','arrow-left-right'], ['Reports','reports','chart-no-axes-combined']],
        'Support' => [['Support Tickets','support','messages-square']],
        'Account' => [['My profile','profile','circle-user-round']],
    ] : ['Account' => [['Application status','status','badge-check']]]));
    $prefix = $user->isAdmin() ? 'admin.' : 'agent.';
@endphp
<aside class="sidebar" id="workspace-menu" :class="{'mobile-open':menu}" @keydown.escape.window="if (menu) closeMenu()">
    <div class="sidebar-brand"><x-brand :name="$appName"/><button type="button" class="mobile-close" @click="closeMenu()" aria-label="Close navigation"><x-icon name="x"/></button></div>
    <nav aria-label="Workspace navigation">
        @foreach($groups as $section => $links)
            <div class="nav-section"><div class="nav-caption">{{ $section }}</div>
                @foreach($links as [$label, $route, $icon])
                    @php
                        $pending = $label === 'KYC approvals';
                        $active = request()->routeIs($prefix.$route);
                        if ($route === 'agents') {
                            $active = ($active && (request('status') === 'pending') === $pending)
                                || (! $pending && request()->routeIs('admin.agent.show'));
                        } elseif ($route === 'commissions') {
                            $active = $active || request()->routeIs('admin.commissions.quote');
                        }
                    @endphp
                    <a class="nav-link {{ $active ? 'nav-active' : '' }}" href="{{ route($prefix.$route, $pending ? ['status'=>'pending'] : []) }}" title="{{ $label }}" @if($active) aria-current="page" @endif>
                        <x-icon :name="$icon"/><span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>
    <div class="sidebar-foot"><x-icon name="shield-check"/><span>{{ $workspace }}</span></div>
</aside>
