<x-app-layout>
    <h1>My Requests</h1>
    @php($available=$companies->where('status','active'))
    @if($available->count())
        <form method="post" class="card row justify-between">@csrf
            <label class="grow">Paying company<select name="company" required>
                @if($available->count()>1)<option value="">Choose company</option>@endif
                @foreach($available as $company)<option value="{{ $company->id }}">{{ $company->legal_name }}</option>@endforeach
            </select></label>
            <button class="btn mt-5">+ New submission</button>
        </form>
    @else
        <div class="card">An active company and linked staff membership are required for new travel.</div>
    @endif
    @forelse($trips as $trip)
        <a class="card block" href="{{ route('trips.show',$trip->id) }}">
            <div class="row justify-between"><span>{{ $companies[$trip->company_id]->code }} · #{{ $trip->id }} · {{ $trip->destination ?? 'Continue draft' }} · {{ ucfirst($trip->status) }}</span><span class="tag">{{ $trip->status==='draft'?'Edit':'View' }}</span></div>
            <small>{{ $trip->reason }} {{ $trip->departure }} · Last updated {{ $trip->updated_at }}</small>
        </a>
    @empty
        <p>Your saved drafts and submitted trips appear here.</p>
    @endforelse
    {{ $trips->links() }}
</x-app-layout>
