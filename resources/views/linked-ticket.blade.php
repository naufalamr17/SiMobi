@if(in_array($document->type,['Flight','Rail']))
    @if($document->parent_id)
        <div class="card">{{ ucfirst($document->link_type) }} of #{{ $document->parent_id }} · {{ $document->link_reason }}</div>
    @endif
    @foreach($actions as $action)
        <details class="card">
            <summary>{{ ['replacement'=>'Record refund and request replacement','revision'=>'Revise rejected ticket','return'=>'Request return'][$action] }}</summary>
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
        </details>
    @endforeach
@endif
