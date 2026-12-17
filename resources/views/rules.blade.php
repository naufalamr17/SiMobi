<x-app-layout>
    <div class="row justify-between mb-5">
        <div><div class="kicker">{{ $company->code }} · {{ $company->status }}</div><h1 class="mb-0">Travel rules</h1></div>
        @if(in_array('activate',$company->permissions))
            <form method="post" action="{{ route('rules.status',$company->id) }}">@csrf
                <button class="secondary">{{ $company->status==='active'?'Retire':'Activate' }} company</button>
            </form>
        @endif
    </div>
    @php
        $settings=old() ?: ($versions->sortByDesc('id')->first()->settings??[]);
        $rates=$settings['rates']??[['grade'=>'','branch'=>'*','poh'=>'*']];
        $paths=$settings['routes']??array_fill_keys(['STPD','FPD','Flight','Rail','High'],['']);
    @endphp
    <form method="post" class="card" x-data="{rates:@js($rates), paths:@js($paths), prefix:@js($settings['prefix']??$company->code), region:@js($settings['region']??'J')}">
        @csrf
        <h2>New version</h2>
        <div class="fields">
            <label>Effective date<input name="effective" type="date" value="{{ old('effective',now()->toDateString()) }}" required></label>
            <label>Prefix<input name="prefix" x-model="prefix" required></label>
            <label>Region<input name="region" x-model="region" required></label>
            @foreach(['sequence'=>'First number','threshold'=>'High ticket threshold · IDR','backup'=>'Backup email','digest'=>'Digest time'] as $key=>$label)
                <label>{{ $label }}<input name="{{ $key }}" type="{{ ['backup'=>'email','digest'=>'time'][$key]??'number' }}" value="{{ $settings[$key]??['sequence'=>1,'digest'=>'08:00'][$key]??'' }}" required></label>
            @endforeach
            <label>Guests and vendors<select name="external">@foreach(['blocked'=>'Blocked','fpd'=>'FPD only','both'=>'STPD and FPD'] as $value=>$title)<option value="{{ $value }}" @selected(($settings['external']??'')===$value)>{{ $title }}</option>@endforeach</select></label>
        </div>
        <h2>Daily rates · IDR</h2><p>Use * for all branches or points of hire.</p>
        <template x-for="(rate,i) in rates">
            <div class="fields">
                @foreach(['grade','branch','poh','pocket','meal','roster'] as $field)
                    <label>{{ ucfirst($field) }}<input :name="'rates['+i+'][{{ $field }}]'" x-model="rate.{{ $field }}" type="{{ in_array($field,['pocket','meal','roster'])?'number':'text' }}" required></label>
                @endforeach
                <button type="button" class="secondary" @click="rates.splice(i,1)" x-show="rates.length>1">Remove rate</button>
            </div>
        </template>
        <button type="button" class="secondary mb-6" @click="rates.push({branch:'*',poh:'*'})">+ Add rate</button>
        <h2>Approval order</h2>
        @if($approvers->isEmpty())<p>Provision an employee with approval rights before publishing.</p>@endif
        <template x-for="(steps,type) in paths">
            <div class="my-4"><h3 x-text="type==='High'?'Tickets at or above threshold':type"></h3>
                <div class="row">
                    <template x-for="(step,i) in steps">
                        <label><span x-text="'Stage '+(i+1)"></span>
                            <select :name="'routes['+type+'][]'" x-model="steps[i]" required>
                                <option value="">Choose approver</option>
                                @foreach($approvers as $id=>$name)<option value="{{ $id }}">{{ $name }} · #{{ $id }}</option>@endforeach
                            </select>
                        </label>
                    </template>
                    <button type="button" class="secondary" @click="steps.push('')">+ Stage</button>
                    <button type="button" x-show="steps.length>1" @click="steps.pop()">Remove last</button>
                </div>
            </div>
        </template>
        <div class="card my-5">
            <h3>Preview · 3 days, 2 meals</h3>
            <p x-text="'001/'+prefix+'.FPD-'+region+' · IDR '+Number((rates[0]?.pocket||0)*3+(rates[0]?.meal||0)*2).toLocaleString('id-ID')"></p>
        </div>
        <label>Change reason<input name="reason" required value="{{ old('reason') }}"></label>
        <div class="row mt-5"><button class="secondary" name="action" value="preview">Save draft</button><button class="btn" name="action" value="publish">Publish version</button></div>
    </form>
    @foreach($versions as $version)
        <details class="card"><summary>#{{ $version->id }} · {{ $version->effective }} · {{ $version->published?'Published':'Draft' }}</summary>
            <p>{{ $version->settings['reason'] }}</p>
            @foreach($version->settings['routes'] as $type=>$steps)<p>{{ $type }} · {{ implode(' / ',$steps) }}</p>@endforeach
        </details>
    @endforeach
</x-app-layout>
