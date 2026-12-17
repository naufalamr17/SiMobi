<x-app-layout>
    <div class="kicker">{{ $company->legal_name }}</div>
    <h1>Reports &amp; RAB</h1>
    <form class="card row">
        <label>Reporting month<input type="month" name="period" value="{{ $period }}"></label>
        <button class="secondary">Apply</button>
        <a href="{{ route('records.index',['company'=>$company->id,'from'=>$year.'-01-01','to'=>$year.'-12-31']) }}">View source records</a>
    </form>
    @php
        $monthRows=collect($totals)->filter(fn($row,$key)=>str_starts_with($key,$period));
        $yearRows=collect($totals)->filter(fn($row,$key)=>substr($key,0,7)<=$period);
        $quarter=ceil((int)substr($period,5)/3);
        $quarterRows=collect($totals)->filter(fn($row,$key)=>ceil((int)substr($key,5,2)/3)===$quarter);
    @endphp
    <div class="grid sm:grid-cols-3 gap-4">
        @foreach(['Month'=>$monthRows,'Quarter '.$quarter=>$quarterRows,'Year to month'=>$yearRows] as $label=>$rows)
            <div class="card">
                <div class="kicker">{{ $label }} · IDR</div>
                <h2>{{ number_format($rows->sum('actual')) }}</h2>
                <small>Budget {{ number_format($rows->sum('budget')) }}</small>
                <small>{{ $rows->sum('missing') }} missing prices</small>
            </div>
        @endforeach
    </div>
    <div class="card">
        <h2>Employees by branch</h2>
        <div class="row">@forelse($staff as $row)<span class="tag">{{ $row->branch }} · {{ $row->total }}</span>@empty<p>No employees in scope.</p>@endforelse</div>
    </div>
    <section class="card overflow-x-auto">
        <h2>{{ $year }} · Scheduled travel</h2>
        <table><thead><tr><th>Month &amp; category</th>@foreach(['Flight','Rail','Issued','Canceled','Missing','Hotel plan','Hotel actual','Plan count','Budget','Actual'] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse($totals as $key=>$values)
                <tr><td>{{ $key }}</td>@foreach(['flight','rail','issued','canceled','missing','hotel','hotel_actual','count','budget','actual'] as $key)<td>{{ isset($values[$key])?number_format($values[$key]):'—' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="11">No travel or budget records this year.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    @if(in_array('maintain',$company->permissions) && in_array('*',$company->branches))
        <details class="card">
            <summary>Record or revise budget</summary>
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
            @foreach($budgets as $budget)<p>{{ $budget->period }} · {{ $budget->category }} · {{ $budget->void?'Void':number_format($budget->amount) }} · {{ $budget->reason }}</p>@endforeach
        </details>
    @endif
</x-app-layout>
