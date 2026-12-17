<details class="card" @if($errors->any() || isset($previous)) open @endif>
    <summary>{{ isset($previous)?'Revise and resubmit':'Request change' }} · {{ $companyCode }}</summary>
    <form method="post" action="{{ route('changes.store') }}" class="mt-4">
        @csrf
        <input type="hidden" name="record_type" value="{{ $type }}">
        <input type="hidden" name="record_id" value="{{ $source->id }}">
        <input type="hidden" name="revision" value="{{ $source->revision }}">
        @isset($previous)<input type="hidden" name="previous" value="{{ $previous->id }}">@endisset
        <div class="fields">
            @foreach($type==='employee'?['name','phone','poh','accommodation']:['purpose','destination','start','end'] as $field)
                <label>{{ Str::headline($field) }}<input type="{{ in_array($field,['start','end'])?'date':'text' }}" name="proposed[{{ $field }}]" value="{{ old('proposed.'.$field,$previous->proposed[$field]??$values[$field]??'') }}"></label>
            @endforeach
        </div>
        @if($type==='trip')
            @foreach($previous->proposed['people']??$values['people'] as $i=>$person)
                <details class="mb-4"><summary>Traveler {{ $i+1 }} · {{ $person['name']??$person['nik']??'' }}</summary>
                    <div class="fields">
                        @foreach($person as $field=>$value)
                            @continue(!is_scalar($value))
                            @if(in_array($field,['id','type','proof','filename','nik','sponsor','none','pocket','grade']) || ($person['type']==='Employee' && in_array($field,['name','organization'])))
                                <input type="hidden" name="proposed[people][{{ $i }}][{{ $field }}]" value="{{ is_bool($value)?(int)$value:$value }}">
                            @else
                                <label>{{ Str::headline($field) }}<input name="proposed[people][{{ $i }}][{{ $field }}]" value="{{ old('proposed.people.'.$i.'.'.$field,$value) }}"></label>
                            @endif
                        @endforeach
                        @foreach($person['legs'] as $j=>$leg)
                            @foreach($leg as $field=>$value)
                                @if(in_array($field,['id','type','proof','filename']))
                                    <input type="hidden" name="proposed[people][{{ $i }}][legs][{{ $j }}][{{ $field }}]" value="{{ $value }}">
                                @else
                                    <label>{{ $leg['type'] }} · {{ Str::headline($field) }}<input name="proposed[people][{{ $i }}][legs][{{ $j }}][{{ $field }}]" value="{{ old('proposed.people.'.$i.'.legs.'.$j.'.'.$field,$value) }}"></label>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </details>
            @endforeach
        @endif
        <label>Reason<textarea required name="reason">{{ old('reason',$previous->reason??'') }}</textarea></label>
        <button class="btn mt-4">Submit for review</button>
    </form>
</details>
