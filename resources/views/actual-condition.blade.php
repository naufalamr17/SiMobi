@if($document->type==='FPD' && in_array($document->status,['approved','complete']))
    @php($actual=json_decode($document->actual??'{}',true))
    @if($actual)
        <div class="card">
            <h2>Actual condition</h2>
            <p>{{ $actual['destination'] }} · {{ $actual['start'] }} – {{ $actual['end'] }} · {{ $actual['days'] }} days</p>
            <p>{{ $actual['remarks'] }}</p>
        </div>
    @endif
    @if(in_array('actual',$company->permissions))
        <details class="card" @if($errors->any()) open @endif>
            <summary>{{ $actual?'Correct actuals':'Record actual condition' }}</summary>
            <form method="post" action="{{ route('tasks.actual',$document->id) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $document->revision }}">
                <div class="fields">
                    @foreach(['destination','start','end','transport','pocket','meals','reimbursement','entertainment','hotel','hotel_name','checkin','checkout'] as $field)
                        @php($cost=in_array($field,['transport','pocket','meals','reimbursement','entertainment','hotel']))
                        <label>{{ Str::headline($field) }} {{ $cost?'· IDR':'' }}
                            <input type="{{ $cost?'number':(in_array($field,['destination','hotel_name'])?'text':'date') }}" name="{{ $field }}" value="{{ old($field,$actual[$field]??($cost?0:($snapshot['trip'][$field]??''))) }}">
                        </label>
                    @endforeach
                </div>
                <label><input type="checkbox" name="ticket_included" value="1" @checked(isset($actual['ticket_included']))> Transport already recorded as ticket cost</label>
                <label><input type="checkbox" name="meal_included" value="1" @checked(isset($actual['meal_included']))> Meals already included in reimbursement</label>
                <label class="my-4">Remarks or correction reason<textarea required name="remarks">{{ old('remarks') }}</textarea></label>
                <button class="btn">Save actuals</button>
            </form>
        </details>
    @endif
@endif
