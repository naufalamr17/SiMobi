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
        $settings=old('rates') ? old() : ($versions->sortByDesc('id')->first()->settings??[]);
        $rates=$settings['rates']??[['grade'=>'','branch'=>'*','poh'=>'*']];
        $paths=$settings['routes']??array_fill_keys(['STPD','FPD','Flight','Rail','High'],['']);
    @endphp
    @if($examples)
        <section class="card overflow-x-auto">
            <h2>Saved draft · Synthetic approval preview</h2>
            <table><thead><tr><th>Process</th><th>IDR</th><th>Matched path</th><th>Ordered reviewers</th></tr></thead>
            <tbody>@foreach($examples as $example)
                <tr><td>{{ $example['context']['process'] }}</td><td>{{ number_format($example['amount']) }}</td><td>{{ $example['path'] }}</td>
                <td>@foreach($example['route'] as $reviewer) {{ $approvers[$reviewer]??'Unavailable' }}{{ $loop->last?' (final)':' → ' }} @endforeach</td></tr>
            @endforeach</tbody></table>
        </section>
    @endif
    @if($pending->isNotEmpty())
        <details class="card">
            <summary>Reassign a pending stage · {{ $pending->count() }}</summary>
            @foreach($pending as $document)
                <form class="my-4" method="post" action="{{ route('rules.delegate',[$company->id,$document->id]) }}">
                    @csrf<input name="revision" type="hidden" value="{{ $document->revision }}">
                    <h3>{{ $document->type }} #{{ $document->id }} · Stage {{ $document->stage+1 }} · {{ $document->branch }}</h3>
                    <p>{{ $approvers[$document->assignee]??'Unavailable' }} → {{ $approvers[$document->substitute]??'Unavailable' }}</p>
                    <label>Reason<input required name="reason" maxlength="500"></label>
                    <button class="secondary mt-3" @disabled(!$approvers->has($document->substitute))>Assign saved substitute</button>
                </form>
            @endforeach
        </details>
    @endif
    <form method="post" class="card" x-data="{matrix:@js($settings['matrix']??[]), rates:@js($rates), paths:@js($paths), prefix:@js($settings['prefix']??$company->code), region:@js($settings['region']??'J')}">
        @csrf
        <h2>New version</h2>
        <div class="fields">
            <label>Effective date<input name="effective" type="date" value="{{ old('effective',$settings['effective']??now()->toDateString()) }}" required></label>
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
        <details class="my-4">
            <summary>Use legacy approval order</summary>
            <p>Select the assigned employees, then save a draft and preview the route before publishing.</p>
            <div class="row my-3">
                <button type="button" class="secondary" @click="paths.Flight=['','','']; paths.Rail=['','','']; paths.High=['','','']; paths.FPD=['','','']">Prepare three stages for FPD, hotel and tickets</button>
            </div>
            <p>Staff GA (or Staff HRGA for tickets) · Section Head HRGA · Manager HRGA-IT</p>
            <p>For STPD, add position-specific stages under Conditional approvals. HR staff follow Section Head HRGA, Manager HRGA-IT and Deputy GM Support. Finance staff follow their supervisor, Assistant Manager Finance Accounting &amp; Tax and Deputy GM Support.</p>
        </details>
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
        <h2>Conditional approvals</h2>
        <p>Leave a condition blank to include all values. Matching rules replace the default order above. The last reviewer signs.</p>
        <template x-for="(rule,i) in matrix">
            <section class="card my-4">
                <div class="row justify-between">
                    <h3 x-text="'Rule '+(i+1)"></h3>
                    <button class="secondary" type="button" @click="matrix.splice(i,1)">Remove rule</button>
                </div>
                <div class="fields">
                    @foreach(['process'=>['STPD','FPD','Flight','Rail'],'reason'=>App\Services\Itinerary::REASONS,'traveler'=>['Employee','Guest','Vendor','Onboarding'],'hotel'=>['Yes','No']] as $key=>$options)
                        <label @if($key==='hotel') x-show="rule.process==='FPD'" @endif>{{ ucfirst($key) }}
                            <select :name="'matrix['+i+'][{{ $key }}]'" x-model="rule.{{ $key }}" @if($key==='hotel') :disabled="rule.process!=='FPD'" @endif>
                                @unless($key==='process')<option value="">All</option>@endunless
                                @foreach($options as $option)<option>{{ $option }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                    @foreach(['branch'=>'Branch','position'=>'Position','grade'=>'Grade','sponsor'=>'Sponsor NIK','min'=>'Minimum IDR','max'=>'Maximum IDR'] as $field=>$label)
                        <label>{{ $label }}<input :name="'matrix['+i+'][{{ $field }}]'" x-model="rule.{{ $field }}" type="{{ in_array($field,['min','max'])?'number':'text' }}" min="0"></label>
                    @endforeach
                </div>
                <template x-for="(stage,j) in rule.stages">
                    <div class="fields">
                        @foreach(['reviewer'=>'Reviewer','substitute'=>'Substitute'] as $key=>$label)
                            <label><span x-text="'Stage '+(j+1)+' · {{ $label }}'"></span>
                                <select :name="'matrix['+i+'][stages]['+j+'][{{ $key }}]'" x-model="stage.{{ $key }}" @required($key==='reviewer')>
                                    <option value="">{{ $key==='reviewer'?'Choose reviewer':'No substitute' }}</option>
                                    @foreach($approvers as $id=>$name)<option value="{{ $id }}">{{ $name }} · #{{ $id }}</option>@endforeach
                                </select>
                            </label>
                        @endforeach
                        <button type="button" class="secondary" x-show="rule.stages.length>1" @click="rule.stages.splice(j,1)">Remove stage</button>
                    </div>
                </template>
                <button type="button" class="secondary" x-show="rule.stages.length<12" @click="rule.stages.push({reviewer:'',substitute:''})">+ Stage</button>
            </section>
        </template>
        <button type="button" class="secondary mt-4" @click="matrix.push({process:'FPD',stages:[{reviewer:'',substitute:''}]})">+ Conditional rule</button>
        <div class="card my-5">
            <h3>Preview · 3 days, 2 meals</h3>
            <p x-text="'001/'+prefix+'.FPD-'+region+' · IDR '+Number((rates[0]?.pocket||0)*3+(rates[0]?.meal||0)*2).toLocaleString('id-ID')"></p>
        </div>
        <label>Change reason<input name="reason" required value="{{ old('reason',$settings['reason']??'') }}"></label>
        <div class="row mt-5"><button class="secondary" name="action" value="preview">Save draft</button><button class="btn" name="action" value="publish">Publish version</button></div>
    </form>
    @foreach($versions as $version)
        <details class="card"><summary>#{{ $version->id }} · {{ $version->effective }} · {{ $version->published?'Published':'Draft' }}</summary>
            <p>{{ $version->settings['reason'] }}</p>
            @if(isset($templates[$version->id]))
                <p class="tag">Templates locked · {{ $templates[$version->id]->reference }}</p>
            @elseif($version->published && in_array('override',$company->permissions) && in_array('*',$company->branches))
                <form method="post" class="my-4" action="{{ route('rules.templates',[$company->id,$version->id]) }}" enctype="multipart/form-data">
                    @csrf
                    <h3>Release approved templates · {{ $company->code }} #{{ $version->id }}</h3>
                    <p>These files will be locked to this version. Final copies require the last approval.</p>
                    <div class="fields">
                        <label>STPD Word<input type="file" name="stpd" accept=".docx" required></label>
                        <label>FPD Excel<input type="file" name="fpd" accept=".xlsx" required></label>
                        <label>Approval reference<input name="reference" required maxlength="200"></label>
                    </div>
                    <label><input type="checkbox" name="approved" value="1" required> HR and Finance approved both layouts for this company</label>
                    <button class="secondary mt-3">Lock templates</button>
                </form>
            @endif
            @foreach($version->settings['matrix']??[] as $rule)
                <p>Rule {{ $loop->iteration }} · {{ $rule['process'] }} · {{ implode(' → ',array_column($rule['stages'],'reviewer')) }}</p>
            @endforeach
            @foreach($version->settings['routes'] as $type=>$steps)<p>{{ $type }} · {{ implode(' / ',$steps) }}</p>@endforeach
        </details>
    @endforeach
</x-app-layout>
