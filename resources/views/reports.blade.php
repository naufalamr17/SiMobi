<x-app-layout>
    <div class="kicker">{{ $combined?'Combined companies':$company->legal_name }}</div>
    <h1>Reports &amp; RAB</h1>
    <form class="card row report-filters">
        <label>Reporting month<input type="month" required name="period" value="{{ $period }}"></label>
        @if($canCombine)
            <label>Scope<select name="combined">
                <option value="0">{{ $company->code }}</option>
                <option value="1" @selected($combined)>All authorized companies</option>
            </select></label>
        @endif
        <button class="btn">Apply</button>
        @if($canExport)<a class="secondary" href="{{ route('reports.export',[$company->id,'period'=>$period,'combined'=>(int)$combined]) }}">Download financial summary</a>@endif
    </form>
    @if($combined)
        <section class="card overflow-x-auto">
            <h2>{{ $period }} · Company subtotals</h2>
            <table><thead><tr><th>Company</th><th>Flights</th><th>Rail</th><th>Missing prices</th><th>Budget IDR</th><th>Actual IDR</th></tr></thead>
                <tbody>
                @foreach($sections as $section)
                    <tr><td>{{ $section['company']->code }}</td>
                        @foreach(['flight','rail','missing','budget','actual'] as $metric)<td>{{ number_format(collect($section['windows']['Month'])->sum($metric)) }}</td>@endforeach
                    </tr>
                @endforeach
                <tr class="font-semibold"><td>Total</td>
                @foreach(['flight','rail','missing','budget','actual'] as $metric)<td>{{ number_format($sections->flatMap(fn($section)=>$section['windows']['Month'])->sum($metric)) }}</td>@endforeach
                </tr></tbody>
            </table>
        </section>
    @endif
    @foreach($sections as $section)
        @php
            $scope=$section['company'];
            $plans=$section['plans'];
            $shares=collect($section['shares']);
            $documents=$section['records']->keyBy('id');
        @endphp
        <div class="row justify-between mt-8 report-company-heading">
            <h2>{{ $scope->legal_name }}</h2>
            <span class="tag">{{ in_array('*',$scope->branches)?'All branches':implode(', ',$scope->branches) }} · {{ $section['today'] }}</span>
        </div>
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 report-metric-grid">
            @foreach($section['windows'] as $label=>$values)
                @php($rows=collect($values))
                <div class="card report-metric-card">
                    <div class="kicker">{{ $label }} · Actual IDR</div>
                    <h2>{{ number_format($rows->sum('actual')) }}</h2>
                    <p>Budget {{ in_array('*',$scope->branches)?number_format($rows->sum('budget')):'Company scope only' }}</p>
                    <small>{{ $rows->sum('flight')+$rows->sum('rail') }} active tickets @if(in_array('*',$scope->branches)) · {{ $rows->sum('count') }} planned @endif</small>
                    <p>{{ $rows->sum('missing') }} missing prices</p>
                </div>
            @endforeach
        </div>
        <div class="grid xl:grid-cols-2 gap-4 report-detail-grid">
            <section class="card">
                <h2>Staff and roster · {{ $period }}</h2>
                <div class="row my-3">@forelse($section['staff'] as $row)<span class="tag">{{ $row->branch }} · {{ $row->total }}</span>@empty<p>No employees in scope.</p>@endforelse</div>
                <p>{{ $plans->count() }} roster plans · {{ $plans->whereNotNull('document_id')->count() }} matched</p>
                <p>Planned IDR {{ number_format($plans->sum('total')) }}</p>
                @if(in_array('maintain',$scope->permissions))<a href="{{ route('roster.index',[$scope->id,'period'=>$period]) }}">Review roster plans</a>@endif
            </section>
            <section class="card overflow-x-auto">
                <h2>Spend to date · IDR</h2>
                <table><thead><tr><th>Category</th><th>Month</th><th>Share</th><th>Year</th><th>Share</th></tr></thead>
                    <tbody>
                    @forelse($shares as $category=>$spend)
                        <tr><td>{{ $category }}</td>
                        @foreach(['month','year'] as $window)
                            <td>{{ number_format($spend[$window]) }}</td>
                            <td>{{ $shares->sum($window)?number_format(100*$spend[$window]/$shares->sum($window),1).'%':'—' }}</td>
                        @endforeach</tr>
                    @empty<tr><td colspan="5">No spend recorded through this month.</td></tr>@endforelse
                    </tbody>
                </table>
            </section>
        </div>
        <section class="card">
            <div class="row justify-between"><h2>{{ $section['year'] }} · Travel and budget</h2>
                <a href="{{ route('records.index',['company'=>$scope->id,'from'=>$section['year'].'-01-01','to'=>$section['year'].'-12-31']) }}">Scheduled records</a>
            </div>
            <p>Volume follows scheduled departures. Spending follows actual travel dates where recorded. All amounts in IDR.</p>
            <div class="overflow-x-auto mt-4">
                <table>
                    <thead><tr><th>Month</th><th>Category</th>@foreach(App\Services\ReportService::HEADINGS as $heading)<th>{{ $heading }}</th>@endforeach<th>Records</th></tr></thead>
                    <tbody>
                        @foreach($section['months'] as $month=>$categories)
                            @forelse($categories as $category=>$values)
                                <tr @class(['bg-green-50'=>$month===$period])>
                                    <td>{{ $month }}</td><td>{{ $category }}</td>
                                    @foreach(App\Services\ReportService::metrics($values) as $metric=>$value)
                                        <td>{{ in_array($metric,['count','budget']) && !in_array('*',$scope->branches)?'—':number_format($value) }}</td>
                                    @endforeach
                                    <td>
                                        @foreach(array_keys($values['ids']??[]) as $record)
                                            @php($document = $documents[$record])
                                            <a class="block whitespace-nowrap" href="{{ route('tasks.show',$record) }}">{{ $document->type }} · {{ $document->traveler }} · {{ $document->departure }}</a>
                                        @endforeach
                                    </td>
                                </tr>
                            @empty
                                <tr><td>{{ $month }}</td><td colspan="14">No records in scope.</td></tr>
                            @endforelse
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
    @php($budgets=$sections->first()['budgets'])
    @if(!$combined && in_array('maintain',$company->permissions) && in_array('*',$company->branches))
        <section class="card">
            <h2>Record or revise budget</h2>
            <form method="post">@csrf
                <div class="fields">
                    <label>Month<input type="month" name="period" value="{{ $period }}" required></label>
                    <label>Category<select name="category">@foreach(App\Services\ReportService::CATEGORIES as $category)<option>{{ $category }}</option>@endforeach</select></label>
                    <label>Planned count<input type="number" min="0" name="count" required></label>
                    <label>Planned IDR<input type="number" min="0" name="amount" required></label>
                    <label>Reason<input name="reason" required></label>
                    <label><input type="checkbox" name="void" value="1"> Void this category for the month</label>
                </div>
                <button class="btn">Save version</button>
            </form>
            <div class="overflow-x-auto mt-4">
                <table>
                    <thead><tr><th>Month</th><th>Category</th><th>Count</th><th>Amount · IDR</th><th>Reason</th></tr></thead>
                    <tbody>
                        @foreach($budgets as $budget)
                            <tr><td>{{ $budget->period }}</td><td>{{ $budget->category }}</td><td>{{ $budget->count }}</td>
                                <td>{{ $budget->void?'Void':number_format($budget->amount) }}</td><td>{{ $budget->reason }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-app-layout>
