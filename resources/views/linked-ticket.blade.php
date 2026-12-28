@if(in_array($document->type,['Flight','Rail']))
    @if($document->parent_id)
        <div class="card">{{ str_starts_with($document->link_type,'correction-') ? 'Correction' : ucfirst($document->link_type) }} · {{ $document->link_reason && !str_starts_with($document->link_reason,'Change #') ? $document->link_reason : $document->traveler }}</div>
    @endif
    @foreach($actions as $action)
        <section class="card" x-data>
            <button class="secondary" type="button" @click="$refs.ticket.showModal()">{{ ['replacement'=>'Record refund and request replacement','revision'=>'Revise rejected ticket','return'=>'Request return'][$action] }}</button>
            <dialog x-ref="ticket" class="card m-auto w-full max-w-3xl backdrop:bg-black/30">
                <div class="row justify-between">
                    <h2>{{ $document->traveler }} · {{ $document->type }}</h2>
                    <button class="secondary" type="button" @click="$refs.ticket.close()">Cancel</button>
                </div>
            <form method="post" action="{{ route('tickets.link',$document->id) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="revision" value="{{ $document->revision }}">
                <input type="hidden" name="kind" value="{{ $action }}">
                <div class="fields">
                    @foreach(['origin','destination','carrier','depart','zone','arrive','arrival_zone','quote','reason'] as $field)
                        @php($key=$action==='return'?(['origin'=>'destination','destination'=>'origin','zone'=>'arrival_zone','arrival_zone'=>'zone'][$field]??$field):$field)
                        <label>{{ Str::headline($field) }}<input required name="{{ $field }}" type="{{ in_array($field,['depart','arrive'])?'datetime-local':($field==='quote'?'number':'text') }}" value="{{ old($field,$snapshot['leg'][$key]??'') }}"></label>
                    @endforeach
                    <label>New proof<input type="file" name="proof" required></label>
                </div>
                <button class="btn">Submit for fresh approval</button>
            </form>
            </dialog>
        </section>
    @endforeach
@endif
