<x-app-layout>
    <h1>My Requests</h1>
    @php($available=$companies->where('status','active'))
    @if($available->count())
        <form method="post" class="card row">@csrf
            <label class="grow">Company<select name="company" required>
                @if($available->count()>1)<option value="">Choose company</option>@endif
                @foreach($available as $company)<option value="{{ $company->id }}">{{ $company->legal_name }}</option>@endforeach
            </select></label>
            <label class="grow">Travel reason<select name="reason" required>
                @foreach(App\Services\Itinerary::REASONS as $reason)<option value="{{ $reason }}">{{ $reason==='PerDin'?'Perjalanan Dinas':$reason }}</option>@endforeach
            </select></label>
            <button class="btn mt-5">+ New submission</button>
        </form>
    @else
        <div class="card">An active company and linked staff membership are required for new travel.</div>
    @endif
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Company</th><th>Reason</th><th>Destination</th><th>Departure</th><th>Status</th><th>Last update</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($trips as $trip)
                @php($values=json_decode($trip->payload,true))
                <tr>
                    <td>{{ $companies[$trip->company_id]->code }}</td>
                    @foreach(['reason','destination','start'] as $field)<td>{{ is_string($values[$field]??null)?$values[$field]:'—' }}</td>@endforeach
                    <td><span class="tag">{{ ucfirst($trip->status) }}</span></td><td>{{ $trip->updated_at }}</td>
                    <td><a href="{{ route('trips.show',$trip->id) }}">{{ $trip->status==='draft'?'Continue draft':'View' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="7">Your saved drafts and submitted trips appear here.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $trips->links() }}
    </section>
</x-app-layout>
