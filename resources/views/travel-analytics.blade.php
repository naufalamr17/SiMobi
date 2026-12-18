@php
    $series = ['actual' => 'Actual', 'budget' => 'RAB', 'quote' => 'Quoted'];
    $seriesClasses = ['actual' => 'series-actual', 'budget' => 'series-budget', 'quote' => 'series-quote'];
    $palette = ['#10b94f', '#74cf24', '#c5e83b', '#f0e981', '#f6c473', '#b8c7d1'];
    $amount = static fn (int|float $number): string => number_format($number, 0, '.', ',');
    $shortAmount = static fn (int|float $number): string => $number >= 1000000 ? Number::abbreviate($number, maxPrecision: 2) : $amount($number);
    $shares = collect($categories)->sortByDesc('year');
    $hotelPeak = max(1, $totals->max('hotel'), $totals->max('hotel_actual'));
    $annual = ['actual' => $totals->sum('actual'), 'budget' => $totals->sum('budget'), 'quote' => $totals->sum('quote')];
    $notes = [
        'actual' => $totals->sum('missing').' missing prices',
        'budget' => $totals->sum('planned').' planned',
        'quote' => $totals->sum('flight').' scheduled',
    ];
    $monthName = static fn (string $date): string => date('M', strtotime($date.'-01'));
@endphp

<div class="analytics-bar">
    <form method="get" action="{{ route('dashboard') }}">
        <select name="company" aria-label="Company">
            @foreach($scopes as $item)
                <option value="{{ $item->id }}" @selected($item->id === $scope->id)>{{ $item->code }}</option>
            @endforeach
        </select>
        <input type="month" name="period" aria-label="Reporting month" value="{{ $period }}" required>
        <button class="secondary">Apply</button>
    </form>
    <span class="period-note">Actual travel dates · {{ $scope->code }} · {{ $year }}</span>
    <a href="#my-work" class="work-shortcut">My work <b>{{ $tasks->total() + $changes->count() }}</b></a>
    <details class="layout-menu" @click.outside="$el.open=false" @keydown.escape="$el.open=false">
        <summary>
            <svg viewBox="0 0 24 24" width="15" height="15" stroke="currentColor" stroke-width="1.6" fill="none" aria-hidden="true">
                <path d="M10 2h4l.7 2.7 2 .9L19 4.2 21.8 7l-1.4 2.3.9 2 2.2.7v3l-2.6.6-.9 2 1.2 2-2.8 2.6-2.1-1.4-2 .7L14 24h-4l-.7-2.8-2-.8L5 21.8 2.2 19l1.4-2.3-.9-2L.5 14v-3l2.6-.6.9-2-1.2-2L5.6 3.8l2.1 1.4 2-.7Z" transform="translate(1 0) scale(.92)"/>
                <circle cx="12" cy="12" r="3.5"/>
            </svg>
            Manage layout
        </summary>
        <div class="nav-dropdown">
            <label><input type="checkbox" x-model="workFirst"> Show my work first</label>
        </div>
    </details>
</div>
<section class="analytics" aria-label="Travel dashboard" x-data="{tab: 'Monthly'}">
    <div class="analytics-left">
        <section class="analytics-panel">
            <div class="analytics-heading">
                <h2>Travel overview</h2>
                <a href="#report-table" @click="tab='Branches'">By branch <span aria-hidden="true">↗</span></a>
            </div>
            <div class="analytics-metrics">
                <div>
                    <span>Flights</span>
                    <b>{{ $amount($totals->sum('flight')) }}</b>
                    <div class="mini-bars" role="img" aria-label="Monthly flights, January to December">
                        @foreach($months as $date => $month)
                            <i title="{{ $monthName($date) }} · {{ $month['flight'] }} flights"
                                style="height:{{ 100 * $month['flight'] / max(1, $totals->max('flight')) }}%"
                                @class(['is-empty' => !$month['flight'], 'is-current' => $period === $date])></i>
                        @endforeach
                    </div>
                </div>
                <div>
                    <span>Employees</span>
                    <b>{{ $amount($staff->sum('total')) }}</b>
                    <div class="metric-chart">
                        <small>{{ $staff->count() }} {{ Str::plural('branch', $staff->count()) }}</small>
                        <div class="share-track">
                            @foreach($staff as $branch)
                                <i title="{{ $branch->branch ?: 'Unspecified' }} · {{ $branch->total }}"
                                    style="flex:{{ $branch->total }};background:{{ $palette[$loop->index % count($palette)] }}"></i>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div>
                    <span>Rail</span>
                    <b>{{ $amount($totals->sum('rail')) }}</b>
                    <svg viewBox="0 0 110 30" preserveAspectRatio="none" class="rail-trend" role="img" aria-label="Monthly rail tickets, January to December">
                        <defs><linearGradient id="rail-fill" x2="0" y2="1"><stop stop-color="#11bb54" stop-opacity=".2"/><stop offset="1" stop-color="#11bb54" stop-opacity="0"/></linearGradient></defs>
                        <path d="M0 29H110 M0 2H110" stroke="#dce1dd" stroke-dasharray="2 3" vector-effect="non-scaling-stroke"/>
                        <path d="M0 29 @foreach($months as $month) L{{ $loop->index * 10 }} {{ 29 - 26 * $month['rail'] / max(1, $totals->max('rail')) }} @endforeach V29" fill="url(#rail-fill)" stroke="#0db74b" stroke-width="1.5" vector-effect="non-scaling-stroke"/>
                    </svg>
                </div>
            </div>
        </section>

        <section class="analytics-panel" x-data="{mode:'line', actual:true, budget:true, quote:true, active:null}" @keydown.escape="active=null">
            <div class="analytics-heading">
                <h2>Flight costs by month</h2>
                <div class="chart-controls">
                    <button class="quiet-control" type="button" aria-label="Line chart" :aria-pressed="mode==='line'" @click="mode='line'">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m1 14 5-6 5 5 8-9"/></svg>
                    </button>
                    <button class="quiet-control" type="button" aria-label="Bar chart" :aria-pressed="mode==='bar'" @click="mode='bar'">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 17V9m5 8V3m5 14V7m5 10V5"/></svg>
                    </button>
                </div>
            </div>
            <div class="chart-units"><span>IDR</span><span>{{ $year }}</span></div>
            <div class="cost-chart">
                <div class="chart-scale" aria-hidden="true">
                    @foreach(range(4, 0) as $step)
                        <span>{{ max($annual) || !$step ? Number::abbreviate($peak * $step / 4, maxPrecision: 2) : '' }}</span>
                    @endforeach
                </div>
                <div class="chart-plot" @mouseleave="active=null">
                    <svg viewBox="0 0 550 170" preserveAspectRatio="none" aria-hidden="true">
                        <defs><linearGradient id="actual-fill" x2="0" y2="1"><stop stop-color="#12b949" stop-opacity=".14"/><stop offset="1" stop-color="#12b949" stop-opacity="0"/></linearGradient></defs>
                        @foreach(range(0, 4) as $i)
                            <path d="M0 {{ 10+$i*40 }}h550" stroke="#dce1dd" stroke-dasharray="3 4" vector-effect="non-scaling-stroke"/>
                        @endforeach
                        @foreach($months as $month)
                            <path d="M{{ $loop->index*50 }} 0v170" stroke="#f1f3f1" vector-effect="non-scaling-stroke"/>
                        @endforeach
                        @foreach($series as $key => $label)
                            @if($annual[$key])
                                <g x-show="{{ $key }}" class="{{ $seriesClasses[$key] }}">
                                    <g x-show="mode==='line'">
                                        @if($key === 'actual')
                                            <polygon points="0,170 {{ $points[$key] }} 550,170" fill="url(#actual-fill)"/>
                                        @endif
                                        <polyline points="{{ $points[$key] }}" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/>
                                    </g>
                                    @php($offset = ($loop->index - 1) * 9)
                                    @foreach($months as $month)
                                        @php($height = 160 * $month[$key] / $peak)
                                        @if($height)
                                            <rect x-cloak x-show="mode==='bar'" x="{{ $loop->index*50 + $offset - 3.5 }}" y="{{ 170 - $height }}" width="7" height="{{ $height }}" rx="1" fill="currentColor"/>
                                        @endif
                                        <circle x-cloak x-show="mode==='line' && active==={{ $loop->index }}" cx="{{ $loop->index*50 }}" cy="{{ 170 - $height }}" r="3.4" fill="currentColor" stroke="white" stroke-width="1.5"/>
                                    @endforeach
                                </g>
                            @endif
                        @endforeach
                    </svg>
                    @if(!max($annual))
                        <p class="plot-empty">No flight costs for {{ $scope->code }} in {{ $year }}.</p>
                    @endif
                    @foreach($months as $date => $month)
                        <div class="chart-month" style="left:{{ 100 * $loop->index / 11 }}%" :class="{'is-active':active==={{ $loop->index }}}">
                            <button type="button" class="chart-target quiet-control"
                                aria-label="{{ $monthName($date) }} {{ $year }}, IDR @foreach($series as $key => $label) {{ $label }} {{ $amount($month[$key]) }} @endforeach"
                                @mouseenter="active={{ $loop->index }}" @focus="active={{ $loop->index }}" @click="active={{ $loop->index }}" @blur="active=null">
                                <span>{{ $monthName($date) }}</span>
                            </button>
                            <div class="chart-tip {{ $loop->index > 5 ? 'tip-left' : '' }}" x-cloak x-show="active==={{ $loop->index }}" aria-hidden="true">
                                <strong>{{ $monthName($date) }} {{ $year }} · IDR</strong>
                                @foreach($series as $key => $label)
                                    <div x-show="{{ $key }}"><i class="{{ $seriesClasses[$key] }}"></i>{{ $label }}<b>{{ $amount($month[$key]) }}</b></div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="chart-legend">
                @foreach($series as $key => $label)
                    <label><input type="checkbox" class="{{ $seriesClasses[$key] }}" x-model="{{ $key }}" :disabled="{{ $key }} && actual + budget + quote === 1"> {{ $label }}</label>
                @endforeach
            </div>
        </section>

        <div class="analytics-split">
            <section class="analytics-panel">
                <div class="analytics-heading">
                    <h2>Hotel costs</h2><small>IDR</small>
                </div>
                <div class="hotel-totals">
                    <div><span>Actual</span><b title="{{ $amount($totals->sum('hotel_actual')) }}">{{ $shortAmount($totals->sum('hotel_actual')) }}</b></div>
                    <div><span>Planned</span><b title="{{ $amount($totals->sum('hotel')) }}">{{ $shortAmount($totals->sum('hotel')) }}</b></div>
                </div>
                <div class="hotel-bars" role="img" aria-label="Monthly hotel costs, January to December. Dashes indicate planned costs.">
                    @foreach($months as $date => $month)
                        <div title="{{ $monthName($date) }} · Actual {{ $amount($month['hotel_actual']) }} · Planned {{ $amount($month['hotel']) }}">
                            <i style="height:{{ 100 * $month['hotel_actual'] / $hotelPeak }}%" @class(['over-plan' => $month['hotel_actual'] > $month['hotel']])></i>
                            <em style="bottom:{{ 100 * $month['hotel'] / $hotelPeak }}%"></em>
                        </div>
                    @endforeach
                </div>
                <div class="flex justify-between mt-2"><small>Jan</small><small>{{ $year }}</small><small>Dec</small></div>
            </section>
            <section class="analytics-panel" x-data="{windowKey: 'year'}">
                <div class="analytics-heading">
                    <h2>Flight cost shares</h2>
                    <select aria-label="Flight cost period" x-model="windowKey">
                        <option value="year">YTD</option>
                        <option value="month">{{ $monthName($period) }}</option>
                    </select>
                </div>
                @foreach(['year' => 'Through '.$period, 'month' => $period] as $key => $caption)
                    @php($total = $shares->sum($key))
                    <div x-show="windowKey==='{{ $key }}'" @if($key==='month') x-cloak @endif>
                        <small>{{ $caption }} · IDR</small>
                        <div class="share-track">
                            @foreach($shares as $row)
                                @if($row[$key])
                                    <i style="flex:{{ $row[$key] }};background:{{ $palette[$loop->index % count($palette)] }}"></i>
                                @endif
                            @endforeach
                        </div>
                        @if($total)
                            @foreach($shares as $name => $row)
                                <div class="share-item">
                                    <i style="color:{{ $palette[$loop->index % count($palette)] }}"></i>
                                    <span>{{ $name }}</span><b title="{{ $amount($row[$key]) }}">{{ $shortAmount($row[$key]) }}</b>
                                    <strong>{{ round(100 * $row[$key] / $total, 1) }}%</strong>
                                </div>
                            @endforeach
                        @else
                            <p class="empty-state">No posted flight costs.</p>
                        @endif
                    </div>
                @endforeach
            </section>
        </div>
    </div>
    <section class="analytics-panel analytics-right">
        <div class="analytics-heading">
            <h2>Flight costs</h2>
            <small>{{ $year }} · IDR</small>
        </div>
        <div class="analytics-metrics cost-metrics">
            @foreach($series as $key => $label)
                <div>
                    <span>{{ $label }}</span>
                    <b title="{{ $amount($annual[$key]) }}">{{ $shortAmount($annual[$key]) }}</b>
                    <small>{{ $notes[$key] }}</small>
                    <div class="share-track"><i style="width:{{ 100 * $annual[$key] / max(1, max($annual)) }}%"></i></div>
                </div>
            @endforeach
        </div>

        <div id="report-table" x-data="reportTable">
            <div class="analytics-tabs">
                <div class="table-choices">
                    @foreach(['Monthly','Category','Quarter','Roster','Branches'] as $choice)
                        <button class="quiet-control" type="button" @click="tab='{{ $choice }}'" :aria-pressed="tab==='{{ $choice }}'">{{ $choice }}</button>
                    @endforeach
                </div>
                <label class="table-search">
                    <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6.5"/><path d="m13 13 5 5"/></svg>
                    <input type="search" placeholder="Search" aria-label="Search table" x-model="query">
                </label>
            </div>
            <div class="analytics-table" tabindex="0" role="region" aria-label="Travel data">
                <table data-tab="Monthly" x-show="tab==='Monthly'">
                    <thead><tr><th>Month</th><th>Flights</th><th>Rail</th><th>Quoted</th><th>Actual</th><th>RAB</th><th>Hotel plan</th></tr></thead>
                    <tbody>
                        @foreach($months as $date => $month)
                            <tr @class(['selected-period' => $date === $period]) data-search="{{ $date }} {{ date('F', strtotime($date.'-01')) }}">
                                <td>
                                    <a href="{{ route('reports.index', [$scope->id, 'period' => $date]) }}" title="View report for {{ $date }}">
                                        <span class="month-icon" aria-hidden="true">
                                            <svg width="15" height="15" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.5" fill="none">
                                                <rect x="2" y="4" width="16" height="14" rx="3"/><path d="M2 8h16M6 1v5m8-5v5"/>
                                            </svg>
                                        </span>
                                        {{ $monthName($date) }}
                                    </a>
                                </td>
                                @foreach(['flight','rail','quote','actual','budget','hotel'] as $key)
                                    <td @class(['zero' => !$month[$key]])>{{ $amount($month[$key]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <table data-tab="Category" x-cloak x-show="tab==='Category'">
                    <thead><tr><th>Category</th><th>Flights</th><th>Actual</th><th>RAB</th></tr></thead>
                    <tbody>
                        @foreach($categories as $name => $row)
                            <tr><td>{{ $name }}</td><td>{{ $row['flight'] }}</td><td>{{ $amount($row['actual']) }}</td><td>{{ $amount($row['budget']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <table data-tab="Quarter" x-cloak x-show="tab==='Quarter'">
                    <thead><tr><th>Quarter</th><th>Category</th><th>Actual</th><th>RAB</th></tr></thead>
                    <tbody>
                        @foreach($categories as $name => $row)
                            @foreach($row['quarters'] as $quarter => $values)
                                <tr><td>{{ $quarter }}</td><td>{{ $name }}</td><td>{{ $amount($values['actual']) }}</td><td>{{ $amount($values['budget']) }}</td></tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
                <table data-tab="Roster" x-cloak x-show="tab==='Roster'">
                    <thead><tr><th>Employee</th><th>Start</th><th>End</th><th>Plan · {{ $period }}</th></tr></thead>
                    <tbody>
                        @foreach($plans as $plan)
                            <tr><td>{{ $plan->name }}</td><td>{{ $plan->start_date }}</td><td>{{ $plan->end_date }}</td><td>{{ $amount($plan->total) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <table data-tab="Branches" x-cloak x-show="tab==='Branches'">
                    <thead><tr><th>Branch</th><th>Employees</th><th>Share</th></tr></thead>
                    <tbody>
                        @foreach($staff as $branch)
                            <tr><td>{{ $branch->branch ?: 'Unspecified' }}</td><td>{{ $amount($branch->total) }}</td><td>{{ round(100 * $branch->total / max(1, $staff->sum('total')), 1) }}%</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p role="status" class="empty-state" x-show="!count" x-cloak x-text="query.trim() ? 'No matching rows.' : 'No data for this period.'"></p>
            <div class="report-pager" x-show="count" x-cloak>
                <label>Show by
                    <select x-model.number="size">
                        <option>5</option><option>10</option><option selected>12</option><option>25</option>
                    </select>
                </label>
                <div>
                    <button type="button" class="quiet-control" aria-label="Previous page" @click="refresh(page-1)" :disabled="page===1">‹</button>
                    <span aria-live="polite"><b x-text="page"></b> / <span x-text="Math.ceil(count/size)"></span></span>
                    <button type="button" class="quiet-control" aria-label="Next page" @click="refresh(page+1)" :disabled="page*size>=count">›</button>
                </div>
            </div>
        </div>
    </section>
</section>
