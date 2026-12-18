<section class="analytics" aria-label="Travel dashboard">
    <form class="analytics-bar" method="get">
        <select name="company" aria-label="Company">
            @foreach($scopes as $item)<option value="{{ $item->id }}" @selected($item->id===$scope->id)>{{ $item->code }}</option>@endforeach
        </select>
        <input type="month" name="period" aria-label="Reporting month" value="{{ $period }}" required>
        @if($canLegacy)
            <select name="source" aria-label="Source"><option value="simobi">SiMobi</option><option value="legacy" @selected($legacy)>Legacy TMS</option></select>
        @endif
        <button class="secondary">Apply</button>
        <span>{{ $legacy?'Legacy TMS · Scheduled dates':'SiMobi · Actual travel dates' }}</span>
        @if(!$legacy)<a class="ml-auto" href="{{ route('reports.index',[$scope->id,'period'=>$period]) }}">View report ↗</a>@endif
    </form>
    @if(isset($unavailable))
        <p role="alert" class="py-5">Legacy data unavailable for {{ $scope->code }}. Select SiMobi or retry.</p>
    @else
        @php
            $colors=['actual'=>'#0bb74b','quote'=>'#242b27','budget'=>'#e45177'];
            $idr=fn($n)=>number_format($n,0,'.',',');
            $shares=collect($categories);
            $yearTotal=$shares->sum('year');
            $monthTotal=$shares->sum('month');
        @endphp
        <div class="analytics-grid">
            <section>
                <h2>Travel overview <small>{{ $scope->code }} · {{ $year }}</small></h2>
                <div class="analytics-metrics">
                    <div><span>Employees</span><b>{{ $idr($staff->sum('total')) }}</b><small>{{ $staff->count() }} branches</small></div>
                    <div><span>Flights</span><b>{{ $idr($totals->sum('flight')) }}</b>
                        <div class="mini-bars">@foreach($months as $key=>$m)<i title="{{ $key }} · {{ $m['flight'] }} flights" style="height:{{ max(4,100*$m['flight']/max(1,$totals->max('flight'))) }}%"></i>@endforeach</div>
                    </div>
                    <div><span>Rail</span><b>{{ $idr($totals->sum('rail')) }}</b><small>{{ $plans->count() }} roster plans in {{ $period }}</small></div>
                </div>
            </section>
            <section>
                <h2>Flight costs <small>{{ $year }} · IDR</small></h2>
                <div class="analytics-metrics">
                    @foreach(['quote'=>'Quoted','budget'=>'RAB','actual'=>'Actual'] as $key=>$label)
                        <div><span>{{ $label }}</span><b>{{ $idr($totals->sum($key)) }}</b>
                            <small>{{ $key==='actual'?$totals->sum('missing').' missing prices':($key==='budget'?$totals->sum('planned').' planned':'Scheduled flights') }}</small>
                            <div class="meter"><i style="width:{{ 100*$totals->sum($key)/max(1,$totals->sum('actual'),$totals->sum('quote'),$totals->sum('budget')) }}%;background:{{ $colors[$key] }}"></i></div>
                        </div>
                    @endforeach
                </div>
            </section>
            <section x-data="{quote:true,actual:true,budget:true}">
                <h2>Flight costs by month <small>IDR · {{ $year }}</small></h2>
                <small>{{ $idr($peak) }}</small>
                <svg viewBox="-5 0 560 201" class="cost-chart" role="img" aria-label="Flight costs by month. Detailed amounts in monthly table.">
                    @foreach(range(0,4) as $i)<path d="M0 {{ 10+$i*40 }}h550" stroke="#e6e8e6" stroke-dasharray="3 4"/>@endforeach
                    @foreach($points as $key=>$line)
                        <g x-show="{{ $key }}">
                            <polyline points="{{ $line }}" fill="none" stroke="{{ $colors[$key] }}" stroke-width="2"/>
                            @foreach($months as $date=>$m)
                                <circle cx="{{ $loop->index*50 }}" cy="{{ 170-160*$m[$key]/$peak }}" r="3.1" fill="{{ $colors[$key] }}"><title>{{ $date }} · {{ $key }} · {{ $idr($m[$key]) }}</title></circle>
                            @endforeach
                        </g>
                    @endforeach
                    @foreach($months as $date=>$m)<text x="{{ $loop->index*50 }}" y="193" text-anchor="middle">{{ date('M',strtotime($date.'-01')) }}</text>@endforeach
                </svg>
                <div class="row">
                    @foreach(['actual'=>'Actual','budget'=>'RAB','quote'=>'Quote'] as $key=>$label)
                        <label><input type="checkbox" x-model="{{ $key }}" style="color:{{ $colors[$key] }}"> {{ $label }}</label>
                    @endforeach
                </div>
            </section>
            <section x-data="{tab:'Monthly',query:''}">
                <div class="analytics-tabs">
                    @foreach(['Monthly','Category','Quarter','Roster'] as $tab)
                        <button type="button" @click="tab='{{ $tab }}'; query=''" :aria-pressed="tab==='{{ $tab }}'">{{ $tab }}</button>
                    @endforeach
                    <input type="search" placeholder="Search" x-model="query" aria-label="Search table">
                </div>
                <div class="analytics-table">
                    <table x-show="tab==='Monthly'">
                        <thead><tr><th>Month</th><th>Flights</th><th>Rail</th><th>Quote</th><th>Actual</th><th>RAB</th><th>Hotel plan</th></tr></thead>
                        <tbody>@foreach($months as $date=>$m)
                            <tr x-show="$el.textContent.toLowerCase().includes(query.toLowerCase())"><td>{{ $date }}</td>
                                @foreach(['flight','rail','quote','actual','budget','hotel'] as $key)<td>{{ $idr($m[$key]) }}</td>@endforeach
                            </tr>
                        @endforeach</tbody>
                    </table>
                    <table x-cloak x-show="tab==='Category'">
                        <thead><tr><th>Category</th><th>Flights</th><th>Actual</th><th>RAB</th></tr></thead>
                        <tbody>@forelse($categories as $name=>$row)
                            <tr x-show="$el.textContent.toLowerCase().includes(query.toLowerCase())"><td>{{ $name }}</td><td>{{ $row['flight'] }}</td><td>{{ $idr($row['actual']) }}</td><td>{{ $idr($row['budget']) }}</td></tr>
                        @empty<tr><td colspan="4">No category data for {{ $year }}.</td></tr>@endforelse</tbody>
                    </table>
                    <table x-cloak x-show="tab==='Quarter'">
                        <thead><tr><th>Quarter</th><th>Category</th><th>Actual</th><th>RAB</th></tr></thead>
                        <tbody>@forelse($categories as $name=>$row)
                            @foreach($row['quarters'] as $q=>$values)
                                <tr x-show="$el.textContent.toLowerCase().includes(query.toLowerCase())"><td>{{ $q }}</td><td>{{ $name }}</td><td>{{ $idr($values['actual']) }}</td><td>{{ $idr($values['budget']) }}</td></tr>
                            @endforeach
                        @empty<tr><td colspan="4">No quarterly figures for {{ $year }}.</td></tr>@endforelse</tbody>
                    </table>
                    <table x-cloak x-show="tab==='Roster'">
                        <thead><tr><th>Employee</th><th>Start</th><th>End</th><th>Plan</th></tr></thead>
                        <tbody>@forelse($plans as $plan)
                            <tr x-show="$el.textContent.toLowerCase().includes(query.toLowerCase())"><td>{{ $plan->name }}</td><td>{{ $plan->start_date }}</td><td>{{ $plan->end_date }}</td><td>{{ $idr($plan->total) }}</td></tr>
                        @empty<tr><td colspan="4">No roster plans for {{ $period }}.</td></tr>@endforelse</tbody>
                    </table>
                </div>
            </section>
            <section class="analytics-split">
                <div><h2>Employees by branch</h2>
                    @foreach($staff as $branch)
                        <div class="row justify-between"><span>{{ $branch->branch ?: 'Unspecified' }}</span><strong>{{ $branch->total }}</strong></div>
                        <div class="meter mb-3"><i style="width:{{ 100*$branch->total/max(1,$staff->sum('total')) }}%"></i></div>
                    @endforeach
                </div>
                <div><h2>Hotel costs <small>{{ $year }}</small></h2>
                    <span>Planned</span><h3>IDR {{ $idr($totals->sum('hotel')) }}</h3>
                    <span>Actual</span><h3>{{ $legacy?'Unavailable in TMS':'IDR '.$idr($totals->sum('hotel_actual')) }}</h3>
                </div>
            </section>
            <section>
                <h2>Flight cost shares <small>Through {{ $period }}</small></h2>
                <div class="overflow-x-auto"><table>
                    <thead><tr><th>Category</th><th>Month</th><th>Share</th><th>Year to date</th><th>Share</th></tr></thead>
                    <tbody>@forelse($categories as $name=>$row)
                        <tr><td>{{ $name }}</td><td>{{ $idr($row['month']) }}</td><td>{{ $monthTotal?round(100*$row['month']/$monthTotal,1):0 }}%</td><td>{{ $idr($row['year']) }}</td><td>{{ $yearTotal?round(100*$row['year']/$yearTotal,1):0 }}%</td></tr>
                    @empty<tr><td colspan="5">No flight costs recorded.</td></tr>@endforelse</tbody>
                </table></div>
            </section>
        </div>
    @endif
</section>
