<div class="overview-hero">
    <div><div class="hero-date"><x-icon name="calendar-days"/>{{ now()->format('l, j F Y') }}</div>
        <h1>{{ $heading }}</h1><p>{{ $description }}</p></div>
    <a class="hero-link" href="{{ route($prefix.'.reports') }}">View reports <x-icon name="arrow-up-right"/></a>
</div>
<div class="kpi-grid">
    @foreach($metrics as [$label, $value, $icon, $tone])
        <div class="card kpi"><span class="icon-tile {{ $tone }}"><x-icon :name="$icon"/></span><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
    @endforeach
</div>
<div class="overview-grid">
    <section class="card activity-chart" x-data="{metric:'shipments'}">
        <div class="section-line"><h2>Activity overview</h2><span class="period"><x-icon name="calendar-days"/>Last 14 days</span></div>
        <div class="chart-switch" aria-label="Chart metric">
            @foreach(['shipments'=>'Shipments','recharges'=>'Wallet recharges'] as $key=>$label)
                <button type="button" @click="metric='{{ $key }}'" :aria-pressed="metric==='{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>
        @foreach(['shipments'=>'Shipments created','recharges'=>'Completed recharges'] as $key=>$label)
            @php
                $values = array_column($series, $key);
                $max = max($values);
                $format = fn ($value) => $key === 'recharges' ? '₹'.number_format($value / 100, 2) : number_format($value);
            @endphp
            <figure x-show="metric==='{{ $key }}'" @if($key==='recharges') x-cloak @endif>
                <figcaption><strong>{{ $format(array_sum($values)) }}</strong><span>{{ $label }}</span></figcaption>
                <div class="chart-plot">
                    @foreach($series as $day)
                        <div class="chart-column" tabindex="0" aria-label="{{ $day['date'] }}: {{ $format($day[$key]) }}">
                            <span class="chart-bar" style="height: {{ $max ? round(100*$day[$key]/$max,2) : 0 }}%"></span>
                            <span class="chart-tip">{{ $day['date'] }} · {{ $format($day[$key]) }}</span>
                        </div>
                    @endforeach
                    @if(!$max)<div class="chart-empty">No {{ strtolower($label) }} in this period</div>@endif
                </div>
                <div class="chart-axis"><span>{{ $series[0]['date'] }}</span><span>{{ $series[6]['date'] }}</span><span>{{ $series[13]['date'] }}</span></div>
            </figure>
        @endforeach
    </section>
    <section class="card quick-actions"><h2>Quick actions</h2>
        @foreach($actions as [$label,$route,$icon,$params])
            <a href="{{ route($route,$params) }}"><span class="quick-icon"><x-icon :name="$icon"/></span>{{ $label }}<x-icon name="chevron-right"/></a>
        @endforeach
    </section>
</div>
