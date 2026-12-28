<x-app-layout>
    <a href="{{ route(request('records')?'records.index':'tasks.index',request()->except('records')) }}">‹ Back to results</a>
    @php($number=json_decode($document->numbers,true)[$document->type]??null)
    <div class="kicker mt-6">{{ $company->legal_name }} · {{ $document->reason }} @if($number) · {{ $number }} @endif</div>
    <h1>{{ $document->type }} · {{ $document->traveler }}</h1>
    <div class="card">
        <div class="row justify-between"><span class="tag">{{ Str::headline($document->status) }}</span><strong>IDR {{ number_format($document->amount) }}</strong></div>
        @if($document->status==='pending')
            <div class="mt-4 text-sm">
                <strong>Stage {{ $document->stage+1 }} · {{ $canAct?'Assigned to you':'Reviewer · '.($document->reviewer_name??'Unassigned') }}</strong>
                @if($document->user_id===auth()->id())
                    <p>You submitted this request. A separate reviewer must decide it.</p>
                @elseif(!$canAct && !$canFinalize)
                    <p>Only the assigned reviewer can approve or reject this stage.</p>
                @endif
            </div>
        @endif
        @if($path)
            <section class="my-5">
                <h2>Approval path</h2>
                <p>Submitted by {{ $document->creator_name }}</p>
                <ol class="mt-3 flex flex-wrap gap-3">
                    @foreach($path as $step)
                        <li class="grow border-l-2 pl-3 {{ $step['current']?'border-green-500':'border-gray-200' }}" @if($step['current']) aria-current="step" @endif>
                            <small>Stage {{ $loop->iteration }} · {{ $step['state'] }}</small>
                            <strong class="block">{{ $step['name'] }}</strong>
                            <small>{{ $step['position'] }}</small>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
        <h2 class="mt-4">{{ $document->destination }} · {{ $document->departure }}</h2>
        <p>{{ json_decode($document->payload)->purpose }}</p>
        @isset($snapshot['legacy'])
            <p class="mt-2">Imported · {{ $snapshot['legacy']['reference'] }} · {{ $snapshot['legacy']['number'] }}</p>
        @endisset
        @if(isset($snapshot['approval']))
            <p class="mt-2">{{ $snapshot['approval']['path'] }} · {{ count($snapshot['approval']['route']) }} approval stages</p>
        @endif
        <dl class="fields">
            @foreach(array_merge($snapshot['person'],$snapshot['leg']??[]) as $key=>$value)
                @continue(!is_scalar($value) || str_ends_with($key,'_id') || in_array($key,['id','proof','proof_owner','active','created_at','updated_at','revision','legacy_id']))
                <div><dt class="kicker">{{ Str::headline($key) }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="row">
            @if(isset($snapshot['leg']['proof']) || $document->type==='Roster')<a class="secondary" href="{{ route('tasks.file',[$document->id,'proof']) }}">Download proof</a>@endif
            @if($document->ticket)<a class="secondary" href="{{ route('tasks.file',[$document->id,'ticket']) }}">Download e-ticket</a>@endif
            @if($document->actual_price!==null)<strong>Actual IDR {{ number_format($document->actual_price) }}</strong>@endif
            @includeIf('document-print')
        </div>
    </div>
    @if($canFinalize)
        <form method="post" action="{{ route('tasks.store',[$document->id]+request()->query()) }}" class="card">
            @csrf<input type="hidden" name="revision" value="{{ $document->revision }}">
            <h2>Administrator approval</h2>
            <p>This decision skips all remaining stages. {{ in_array($document->type,['Flight','Rail']) ? 'The ticket goes directly to booking.' : 'The document will be approved.' }}</p>
            <label class="my-3">Reason for final approval
                <textarea name="remarks" maxlength="1000" required>{{ old('remarks') }}</textarea>
            </label>
            <button class="btn" name="decision" value="approve_final">Approve and finish</button>
        </form>
    @endif
    @include('actual-condition')
    @if($canAct && $document->status!=='approved')
        <form method="post" enctype="multipart/form-data" action="{{ route('tasks.store',[$document->id]+request()->query()) }}" class="card">
            @csrf<input type="hidden" name="revision" value="{{ $document->revision }}">
            @if($document->status==='pending')
                <h2>Approval · Stage {{ $document->stage+1 }}</h2>
                <label>Remarks<textarea name="remarks">{{ old('remarks') }}</textarea></label>
                <label class="my-3">Rejection detail<input name="detail" value="{{ old('detail') }}"></label>
                <div class="row"><button class="btn" name="decision" value="approve">Approve</button><button class="danger" name="decision" value="reject">Reject</button></div>
            @elseif($document->status==='awaiting_ticket')
                <label>E-ticket · PDF, JPG or PNG up to 2 MiB<input type="file" name="ticket" required></label>
                <button class="btn mt-4" name="decision" value="issue">Issue ticket</button>
            @else
                <h2>Actual itinerary</h2>
                <div class="fields">
                    @foreach(['origin','destination','depart','arrive','carrier','condition','price'] as $field)
                        <label>{{ Str::headline($field) }}<input type="{{ in_array($field,['depart','arrive'])?'datetime-local':($field==='price'?'number':'text') }}" name="{{ $field }}" value="{{ old($field,$snapshot['leg'][$field]??'') }}" required></label>
                    @endforeach
                </div>
                <button class="btn" name="decision" value="actual">Record actual</button>
            @endif
        </form>
    @endif
    @includeIf('linked-ticket')
    <section class="card">
        <h2>Decision history</h2>
        @forelse($history as $event)
            <div class="mb-3"><strong>{{ $event->name }} · {{ $event->decision==='approve_final' ? 'Administrator final approval' : ucfirst($event->decision) }}</strong><small>{{ $event->created_at }} · Stage {{ $event->stage+1 }}</small><p>{{ $event->remarks }} {{ preg_replace('/#?[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}/i','Reviewer',$event->detail??'') }}</p></div>
        @empty
            <p>No decisions yet.</p>
        @endforelse
    </section>
</x-app-layout>
