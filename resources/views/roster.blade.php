<x-app-layout>
    <div class="kicker">{{ $company->code }}</div>
    <h1>Actual Roster</h1>
    <form class="row card" action="{{ route('roster.index',$company->id) }}">
        <label>Month<input type="month" required name="period" value="{{ $period }}"></label><button class="secondary">Apply</button>
        @if($canExport)<a class="secondary" href="{{ route('roster.export',[$company->id,'period'=>$period]) }}">Export {{ $period }}</a>@endif
    </form>
    <form class="card row" action="{{ route('roster.preview',$company->id) }}" method="post" enctype="multipart/form-data">
        @csrf<input type="hidden" name="period" value="{{ $period }}">
        <label>Roster plan · {{ $period }} · XLS or XLSX up to 2 MiB<input type="file" required name="file" accept=".xls,.xlsx"></label>
        <button class="btn">Preview import</button>
    </form>
    @isset($batch)
        <div class="card">
            <h2>{{ count($valid) }} new rows</h2>
            @foreach($messages as $message)<p>{{ $message }}</p>@endforeach
            @foreach($valid as $row)<p>{{ $row['nik'] }} · {{ $row['name'] }} · {{ $row['start_date'] }} – {{ $row['end_date'] }} · IDR {{ number_format($row['total']) }}</p>@endforeach
            @if($valid)
                <form method="post" action="{{ route('roster.import',$company->id) }}">@csrf
                    <input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="batch" value="{{ $batch }}">
                    <button class="btn mt-4">Import valid rows</button>
                </form>
            @endif
        </div>
    @endisset
    @forelse($plans as $plan)
        <section class="card">
            <span class="tag">{{ $plan->document_id?'Matched':($plan->candidates->count()>1?'Ambiguous':($plan->candidates->count()?'Review match':'Plan only')) }}</span>
            <h2>{{ $plan->nik }} · {{ $plan->name }}</h2>
            <p>{{ $plan->start_date }} – {{ $plan->end_date }} · Plan IDR {{ number_format($plan->total) }}</p>
            @unless($plan->document_id) @include('delete-record',['subject'=>'roster_plans','record'=>$plan]) @endunless
            @foreach($plan->candidates as $actual)
                <form class="row" method="post" action="{{ route('roster.match',$company->id) }}">
                    @csrf<input type="hidden" name="period" value="{{ $period }}">
                    <input type="hidden" name="plan" value="{{ $plan->id }}"><input type="hidden" name="actual" value="{{ $actual->id }}">
                    <p>Leave {{ $actual->departure }} · Recorded {{ $actual->submitted_at }} · IDR {{ number_format($actual->amount) }}</p>
                    @unless($plan->document_id)<button class="secondary">Match #{{ $actual->id }}</button>@endunless
                </form>
                @if($plan->document_id) @include('roster-travel') @endif
            @endforeach
        </section>
    @empty
        <p>No roster plans for {{ $period }}.</p>
    @endforelse
    @foreach($unmatched as $actual)
        <div class="card"><span class="tag">Actual only</span> {{ $actual->nik }} · {{ $actual->traveler }} · {{ $actual->departure }} · IDR {{ number_format($actual->amount) }} · Recorded {{ $actual->submitted_at }} @include('roster-travel')</div>
    @endforeach
</x-app-layout>
