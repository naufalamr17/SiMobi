<x-app-layout>
    <div class="kicker">{{ $company->legal_name }} · Administration</div>
    <h1>Activity log</h1>
    @if($company->deleted_at)
        <a href="{{ route('companies.index',['status'=>'deleted']) }}">Back to deleted companies</a>
    @endif
    <form class="card row">
        <label class="grow">Find activity<input name="q" placeholder="Name or event" value="{{ request('q') }}"></label>
        <label>Show<select name="deleted"><option value="0">All activity</option><option value="1" @selected(request('deleted'))>Deleted records</option></select></label>
        <button class="btn">Filter</button>
        <a href="{{ route('history.index',$company->id) }}">Reset</a>
    </form>
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Record</th><th>Changes / reason</th><th>Recovery</th></tr></thead>
            <tbody>
            @forelse($entries as $entry)
                <tr><td>{{ $entry->created_at }}</td><td>{{ $entry->name }}</td><td>{{ Str::headline(str_replace('.',' ',$entry->event)) }}</td>
                    <td>{{ $entry->record_id }}</td><td>{{ implode(', ',$entry->fields) }}<small>{{ $entry->reason }}</small></td>
                    <td>
                        @if($entry->undone) Reverted
                        @elseif($entry->subject && !$entry->reverses && (!$company->deleted_at || $entry->event==='companies.deleted'))
                            <details>
                                <summary>{{ str_ends_with($entry->event,'.deleted')?'Restore':'Revert change' }}</summary>
                                <form method="post" action="{{ route('history.undo',[$company->id,$entry->id]) }}">@csrf
                                    <label>Reason<input name="reason" maxlength="500" required></label>
                                    <button class="btn mt-2">Confirm</button>
                                </form>
                            </details>
                        @endif
                    </td>
                </tr>
            @empty <tr><td colspan="6">No matching activity.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $entries->links() }}
    </section>
</x-app-layout>
