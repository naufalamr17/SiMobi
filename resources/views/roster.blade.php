<x-app-layout>
    <div class="kicker">{{ $company->code }}</div>
    <h1>Actual Roster</h1>
    <form class="row card items-end" action="{{ route('roster.index',$company->id) }}">
        <label>Month<input type="month" required name="period" value="{{ $period }}"></label><button class="secondary">Apply</button>
        @if($canExport)<a class="secondary" href="{{ route('roster.export',[$company->id,'period'=>$period]) }}">Export {{ $period }}</a>@endif
    </form>
    <form class="card row items-end" action="{{ route('roster.preview',$company->id) }}" method="post" enctype="multipart/form-data">
        @csrf<input type="hidden" name="period" value="{{ $period }}">
        <label>Roster plan · {{ $period }} · XLS or XLSX up to 2 MiB<input type="file" required name="file" accept=".xls,.xlsx"></label>
        <button class="btn">Preview import</button>
    </form>
    @isset($batch)
        <div class="card">
            <h2>{{ count($valid) }} new rows</h2>
            @foreach($messages as $message)<p>{{ $message }}</p>@endforeach
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th>NIK</th><th>Name</th><th>Start</th><th>End</th><th>Plan · IDR</th></tr></thead>
                    <tbody>
                        @foreach($valid as $row)
                            <tr><td>{{ $row['nik'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['start_date'] }}</td><td>{{ $row['end_date'] }}</td><td>{{ number_format($row['total']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($valid)
                <form method="post" action="{{ route('roster.import',$company->id) }}">@csrf
                    <input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="batch" value="{{ $batch }}">
                    <button class="btn mt-4">Import valid rows</button>
                </form>
            @endif
        </div>
    @endisset
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Employee</th><th>Plan dates</th><th>Plan · IDR</th><th>Status</th><th>Actual leave</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($plans as $plan)
                <tr>
                    <td>{{ $plan->name }}<small>{{ $plan->nik }} · {{ $plan->branch }}</small></td>
                    <td>{{ $plan->start_date }} – {{ $plan->end_date }}</td>
                    <td>{{ number_format($plan->total) }}</td>
                    <td><span class="tag">{{ $plan->document_id?'Matched':($plan->candidates->count()>1?'Ambiguous':($plan->candidates->count()?'Review match':'Plan only')) }}</span></td>
                    <td>
                        @foreach($plan->candidates as $actual)
                            <form class="row" method="post" action="{{ route('roster.match',$company->id) }}">
                                @csrf<input type="hidden" name="period" value="{{ $period }}">
                                <input type="hidden" name="plan" value="{{ $plan->id }}"><input type="hidden" name="actual" value="{{ $actual->id }}">
                                <span>{{ $actual->departure }} · IDR {{ number_format($actual->amount) }}<small>Recorded {{ $actual->submitted_at }}</small></span>
                                @unless($plan->document_id)<button class="secondary">Match</button>@endunless
                            </form>
                        @endforeach
                    </td>
                    <td>
                        @if($plan->document_id && $plan->candidates->isNotEmpty())
                            <a href="#cost-{{ $loop->iteration }}">Travel costs</a>
                        @elseif(!$plan->document_id)
                            @include('delete-record',['subject'=>'roster_plans','record'=>$plan])
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No roster plans for {{ $period }}.</td></tr>
            @endforelse
            @foreach($unmatched as $actual)
                <tr>
                    <td>{{ $actual->traveler }}<small>{{ $actual->nik }} · {{ $actual->branch }}</small></td>
                    <td>—</td><td>—</td><td><span class="tag">Actual only</span></td>
                    <td>{{ $actual->departure }} · IDR {{ number_format($actual->amount) }}<small>Recorded {{ $actual->submitted_at }}</small></td>
                    <td><a href="#actual-{{ $loop->iteration }}">Travel costs</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
    @foreach($plans as $plan)
        @if($plan->document_id && $plan->candidates->isNotEmpty())
            @php($actual=$plan->candidates->first())
            <section id="cost-{{ $loop->iteration }}" class="card">
                <h2>{{ $actual->traveler }} · {{ $actual->departure }}</h2>
                @include('roster-travel')
            </section>
        @endif
    @endforeach
    @foreach($unmatched as $actual)
        <section id="actual-{{ $loop->iteration }}" class="card">
            <h2>{{ $actual->traveler }} · {{ $actual->departure }}</h2>
            @include('roster-travel')
        </section>
    @endforeach
</x-app-layout>
