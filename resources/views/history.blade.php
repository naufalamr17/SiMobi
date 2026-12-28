<x-app-layout>
    <h1>Activity log &amp; restore</h1>
    @if($company?->deleted_at)
        <a href="{{ route('companies.index',['status'=>'deleted']) }}">Back to deleted companies</a>
    @endif
    <form class="card row items-end" action="{{ route('history.index') }}">
        @include('company-filter')
        <label class="grow">Find activity<input name="q" placeholder="Name or event" value="{{ request('q') }}"></label>
        <label>Show<select name="deleted"><option value="0">All activity</option><option value="1" @selected(request('deleted'))>Deleted records</option></select></label>
        <button class="btn">Filter</button>
        <a href="{{ route('history.index') }}">Reset</a>
    </form>
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Time</th><th>Company</th><th>User</th><th>Action</th><th>Record</th><th>Changes / reason</th><th>Recovery</th></tr></thead>
            <tbody>
            @forelse($entries as $entry)
                @php($scope = $scopes[$entry->company_id])
                <tr>
                    <td>{{ $entry->created_at }}</td><td>{{ $scope->code }}</td><td>{{ $entry->name }}</td>
                    <td>{{ Str::headline(str_replace('.',' ',$entry->event)) }}</td>
                    <td>{{ $entry->label ?? '—' }}</td>
                    <td>{{ implode(', ',array_map([Str::class,'headline'],$entry->fields)) }}<small>{{ $entry->reason }}</small></td>
                    <td>
                        @if($entry->undone) Reverted
                        @elseif($entry->subject && !$entry->reverses && (!$scope->deleted_at || $entry->event==='companies.deleted'))
                            <div x-data>
                                <button class="secondary" type="button" @click="$refs.restore.showModal()">{{ str_ends_with($entry->event,'.deleted')?'Restore':'Revert change' }}</button>
                                <dialog x-ref="restore" class="card m-auto w-full max-w-md backdrop:bg-black/30">
                                    <form method="post" action="{{ route('history.undo',[$scope->id,$entry->id]) }}">@csrf
                                        <h2>{{ $scope->code }} · {{ $entry->label }}</h2>
                                        <label class="my-4">Reason<input name="reason" maxlength="500" required></label>
                                        <div class="row">
                                            <button class="btn">Confirm</button>
                                            <button class="secondary" type="button" @click="$refs.restore.close()">Cancel</button>
                                        </div>
                                    </form>
                                </dialog>
                            </div>
                        @endif
                    </td>
                </tr>
            @empty <tr><td colspan="7">No matching activity.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $entries->links() }}
    </section>
</x-app-layout>
