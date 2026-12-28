<section class="card" x-data="changeDraft(@js(route('changes.draft')),@js($errors->any()))">
    <button type="button" class="secondary" @click="$refs.dialog.showModal()">{{ isset($previous)?'Revise and resubmit':'Request change' }} · {{ $companyCode }}</button>
    <dialog class="card m-auto w-full max-w-4xl backdrop:bg-black/30" x-ref="dialog" @toggle.self="$el.open?openDraft():saveDraft()" x-init="$nextTick(()=>{ if (@js($errors->any() && old('record_id')===$source->id && old('previous')===($previous->id??null))) $el.showModal() })">
        <div class="row justify-between">
            <h2>{{ isset($previous)?'Revise and resubmit':'Request change' }} · {{ $companyCode }}</h2>
            <button type="button" class="secondary" @click="$refs.dialog.close()">Close</button>
        </div>
    <form method="post" action="{{ route('changes.store') }}" class="mt-4" x-ref="edit" @input="if($event.target.type!=='file') changed()" @submit="submitted">
        <div class="row"><small role="status" x-text="status"></small><button type="button" class="secondary" x-show="!opened && !loading && !conflict" @click="openDraft">Retry</button></div>
        <fieldset :disabled="loading">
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
                <section class="pt-4 border-t">
                    <h3>Traveler {{ $i+1 }} · {{ $person['name']??$person['nik']??'' }}</h3>
                    <div class="fields">
                        @foreach($person as $field=>$value)
                            @continue(!is_scalar($value) || $field==='proof')
                            @if(in_array($field,['id','type','proof','filename','nik','sponsor','none','pocket','grade']) || ($person['type']==='Employee' && in_array($field,['name','organization'])))
                                <input type="hidden" name="proposed[people][{{ $i }}][{{ $field }}]" value="{{ is_bool($value)?(int)$value:$value }}">
                            @else
                                <label>{{ Str::headline($field) }}<input name="proposed[people][{{ $i }}][{{ $field }}]" value="{{ old('proposed.people.'.$i.'.'.$field,$value) }}"></label>
                            @endif
                        @endforeach
                        @if(isset($person['proof']))
                            @include('change-upload',['item'=>$person,'inputName'=>"proposed[people][$i][proof]",'fieldName'=>"proposed.people.$i.proof",'label'=>'Leave proof'])
                        @endif
                        @foreach($person['legs'] as $j=>$leg)
                            @include('change-upload',['item'=>$leg,'inputName'=>"proposed[people][$i][legs][$j][proof]",'fieldName'=>"proposed.people.$i.legs.$j.proof",'label'=>$leg['type'].' '.($j+1).' proof'])
                            @foreach($leg as $field=>$value)
                                @continue(in_array($field,['proof','reuse_leave']))
                                @if(in_array($field,['id','type','filename','proof_owner']))
                                    <input type="hidden" name="proposed[people][{{ $i }}][legs][{{ $j }}][{{ $field }}]" value="{{ $value }}">
                                @else
                                    <label>{{ $leg['type'] }} · {{ Str::headline($field) }}<input name="proposed[people][{{ $i }}][legs][{{ $j }}][{{ $field }}]" value="{{ old('proposed.people.'.$i.'.legs.'.$j.'.'.$field,$value) }}"></label>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif
        <label>Reason<textarea required name="reason">{{ old('reason',$previous->reason??'') }}</textarea></label>
        </fieldset>
        <button class="btn mt-4" :disabled="loading || uploads>0 || conflict">Submit for review</button>
    </form>
    </dialog>
</section>
