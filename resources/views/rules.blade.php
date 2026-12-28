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
        $settings = old('rates') ? old() : ($latest->settings ?? []);
        $rates = $settings['rates'] ?? [['grade'=>'','branch'=>'*','poh'=>'*']];
        $paths = $settings['routes'] ?? array_fill_keys(['STPD','FPD','Flight','Rail','High'],['']);
        $sections = ['general'=>'General','rates'=>'Daily rates','routes'=>'Approval order','matrix'=>'Exceptions','review'=>'Review & publish'];
        $firstError = explode('.', $errors->keys()[0] ?? '')[0];
        $section = isset($sections[$firstError]) ? $firstError : ($firstError==='reason' ? 'review' : 'general');
    @endphp
    @if($pending->isNotEmpty())
        <section class="card overflow-x-auto">
            <h2 class="mb-3">Pending reassignment</h2>
            <table>
                <thead><tr><th>Traveler</th><th>Document</th><th>Current reviewer</th><th>Substitute</th><th>Reason</th><th>Action</th></tr></thead>
                <tbody>
                @foreach($pending as $document)
                    <tr>
                        <td>{{ $document->traveler }}<small>{{ $document->branch }}</small></td>
                        <td>{{ $document->type }} · Stage {{ $document->stage+1 }}<small>{{ $document->departure }}</small></td>
                        <td>{{ $names[$document->assignee]??'Unavailable' }}</td>
                        <td>{{ $names[$document->substitute]??'Unavailable' }}</td>
                        <td>
                            <form id="delegate-{{ $loop->iteration }}" method="post" action="{{ route('rules.delegate',[$company->id,$document->id]) }}">
                                @csrf<input name="revision" type="hidden" value="{{ $document->revision }}">
                                <input required name="reason" aria-label="Reassignment reason" maxlength="500">
                            </form>
                        </td>
                        <td><button form="delegate-{{ $loop->iteration }}" class="secondary" @disabled(!$approvers->has($document->substitute))>Assign saved substitute</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif
    <form method="post" class="card" x-data="{section:@js($section), matrix:@js($settings['matrix']??[]), rates:@js($rates), paths:@js($paths), prefix:@js($settings['prefix']??$company->code), region:@js($settings['region']??'J')}"
        @invalid.capture="section=$event.target.closest('[data-section]').dataset.section" x-cloak>
        @csrf
        <div class="row justify-between mb-4">
            <h2>New version</h2>
            @if($latest)<small>Based on {{ $latest->published?'published rules':'draft' }} · {{ $latest->effective }}</small>@endif
        </div>
        <div class="row border-b pb-4 mb-5" role="group" aria-label="Rule settings">
            @foreach($sections as $key=>$title)
                <button type="button" :class="section==='{{ $key }}'?'btn':'secondary'" :aria-pressed="section==='{{ $key }}'" @click="section='{{ $key }}'">{{ $title }}</button>
            @endforeach
        </div>
        <section data-section="general" x-show="section==='general'">
            <h3>Policy &amp; numbering</h3>
            <div class="fields">
                <label>Effective date<input name="effective" type="date" value="{{ $settings['effective']??now($company->timezone)->toDateString() }}" required></label>
                <label>Prefix<input name="prefix" x-model="prefix" @readonly($versions->contains('published',1)) required></label>
                <label>Region<input name="region" x-model="region" required></label>
                <label>First number<input type="number" min="1" name="sequence" value="{{ $settings['sequence']??1 }}" required></label>
                <label>Guests and vendors<select name="external">@foreach(['blocked'=>'Blocked','fpd'=>'FPD only','both'=>'STPD and FPD'] as $value=>$title)<option value="{{ $value }}" @selected(($settings['external']??'')===$value)>{{ $title }}</option>@endforeach</select></label>
            </div>
            <h3>Notifications</h3>
            <div class="fields">
                <label>Backup email<input name="backup" type="email" value="{{ $settings['backup']??'' }}" required></label>
                <label>Daily reminder time<input name="digest" type="time" value="{{ $settings['digest']??'08:00' }}" required></label>
            </div>
        </section>
        <section data-section="rates" x-show="section==='rates'">
            <p>Use * for all branches or points of hire.</p>
            <div class="overflow-x-auto my-3">
                <table class="min-w-[720px]">
                    <thead><tr><th>Grade</th><th>Branch</th><th>Point of hire</th><th>Pocket · IDR</th><th>Meal · IDR</th><th>Roster · IDR</th><th>Action</th></tr></thead>
                    <tbody>
                        <template x-for="(rate,i) in rates">
                            <tr>
                                @foreach(['grade','branch','poh','pocket','meal','roster'] as $field)
                                    <td><input aria-label="{{ ucfirst($field) }}" :name="'rates['+i+'][{{ $field }}]'" x-model="rate.{{ $field }}" type="{{ in_array($field,['pocket','meal','roster'])?'number':'text' }}" min="0" required></td>
                                @endforeach
                                <td><button type="button" class="secondary" @click="rates.splice(i,1)" x-show="rates.length>1">Remove</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <button type="button" class="secondary" @click="rates.push({branch:'*',poh:'*'})">+ Add rate</button>
        </section>
        <section data-section="routes" x-show="section==='routes'">
            @if($approvers->isEmpty())<p>Assign a role with approval access before publishing.</p>@endif
            <label class="max-w-xs mb-4">High ticket threshold · IDR<input type="number" min="0" name="threshold" value="{{ $settings['threshold']??'' }}" required></label>
            <p>The last reviewer signs. Use the high ticket route for flights and rail at or above the threshold.</p>
            <div class="overflow-x-auto my-3">
                <table class="min-w-[560px]">
                    <thead><tr><th>Document</th><th>Approval order</th><th>Actions</th></tr></thead>
                    <tbody>
                        <template x-for="(steps,type) in paths">
                            <tr>
                                <td class="font-semibold" x-text="type==='High'?'High ticket':type"></td>
                                <td><div class="row items-end">
                                    <template x-for="(step,i) in steps">
                                        <label class="min-w-44"><span x-text="'Stage '+(i+1)"></span>
                                            <select :name="'routes['+type+'][]'" x-model="steps[i]" required>
                                                <option value="">Choose approver</option>
                                                @foreach($approvers as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                            </select>
                                        </label>
                                    </template>
                                </div></td>
                                <td><div class="row">
                                    <button type="button" class="secondary" x-show="steps.length<12" @click="steps.push('')">+ Stage</button>
                                    <button type="button" class="secondary" x-show="steps.length>1" @click="steps.pop()">Remove last</button>
                                </div></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <button type="button" class="secondary" @click="paths.Flight=['','','']; paths.Rail=['','','']; paths.High=['','','']; paths.FPD=['','','']">Prepare three stages for FPD and tickets</button>
        </section>
        <section data-section="matrix" x-show="section==='matrix'">
            <p>Exceptions replace the default approval order. Blank conditions match all values.</p>
            <template x-for="(rule,i) in matrix">
                <div class="border-t mt-4 pt-4">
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
                                        @foreach($approvers as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                    </select>
                                </label>
                            @endforeach
                            <button type="button" class="secondary" x-show="rule.stages.length>1" @click="rule.stages.splice(j,1)">Remove stage</button>
                        </div>
                    </template>
                    <button type="button" class="secondary" x-show="rule.stages.length<12" @click="rule.stages.push({reviewer:'',substitute:''})">+ Stage</button>
                </div>
            </template>
            <button type="button" class="secondary mt-4" @click="matrix.push({process:'FPD',stages:[{reviewer:'',substitute:''}]})">+ Conditional rule</button>
        </section>
        <section data-section="review" x-show="section==='review'">
            <h3>Example · 3 days, 2 meals</h3>
            <p x-text="'001/'+prefix+'.FPD-'+region+' · IDR '+Number((rates[0]?.pocket||0)*3+(rates[0]?.meal||0)*2).toLocaleString('id-ID')"></p>
            <p class="my-3" x-text="rates.length+' rate rows · '+matrix.length+' exceptions'"></p>
            <label>Change reason<input name="reason" required maxlength="500" value="{{ $settings['reason']??'' }}"></label>
            <div class="row mt-5">
                <button class="secondary" name="action" value="preview">Save draft</button>
                <button class="btn" name="action" value="publish">Publish version</button>
            </div>
        </section>
    </form>
    @if($examples)
        <section class="card overflow-x-auto">
            <h2 class="mb-3">Saved draft · Approval preview</h2>
            <table><thead><tr><th>Process</th><th>IDR</th><th>Matched path</th><th>Ordered reviewers</th></tr></thead>
            <tbody>@foreach($examples as $example)
                <tr><td>{{ $example['context']['process'] }}</td><td>{{ number_format($example['amount']) }}</td><td>{{ $example['path'] }}</td>
                <td>@foreach($example['route'] as $reviewer) {{ $names[$reviewer]??'Unavailable' }}{{ $loop->last?' (final)':' → ' }} @endforeach</td></tr>
            @endforeach</tbody></table>
        </section>
    @endif
    <section class="card overflow-x-auto">
        <h2 class="mb-3">Version history</h2>
        <table>
            <thead><tr><th>Effective date</th><th>Status</th><th>Change reason</th><th>Templates</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse($versions as $version)
                    @php($release = $templates->get($version->id))
                    <tr>
                        <td>{{ $version->effective }}</td><td>{{ $version->published?'Published':'Draft' }}</td>
                        <td>{{ $version->settings['reason'] }}</td>
                        <td>{{ $release ? 'Locked · '.$release->reference : 'Pending' }}</td>
                        <td x-data>
                            <button class="secondary" @click="$refs.version.showModal()">View version</button>
                            <dialog class="card m-auto w-full max-w-3xl backdrop:bg-black/30" x-ref="version">
                                <div class="row justify-between mb-4">
                                    <h2>{{ $company->code }} · {{ $version->effective }}</h2>
                                    <button type="button" class="secondary" @click="$refs.version.close()">Close</button>
                                </div>
                                <table>
                                    <thead><tr><th>Document</th><th>Reviewer order</th></tr></thead>
                                    <tbody>
                                        @foreach($version->settings['routes'] as $type=>$steps)
                                            <tr><td>{{ $type==='High'?'High ticket':$type }}</td>
                                                <td>{{ collect($steps)->map(fn($id)=>$names[$id]??'Unavailable')->implode(' → ') }}</td></tr>
                                        @endforeach
                                        @foreach($version->settings['matrix']??[] as $rule)
                                            <tr><td>Rule {{ $loop->iteration }} · {{ $rule['process'] }}</td>
                                                <td>{{ collect($rule['stages'])->map(fn($stage)=>$names[$stage['reviewer']]??'Unavailable')->implode(' → ') }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if(!$release && $version->published && in_array('override',$company->permissions) && in_array('*',$company->branches))
                                    <form method="post" class="mt-5" action="{{ route('rules.templates',[$company->id,$version->id]) }}" enctype="multipart/form-data">
                                        @csrf
                                        <h3>Release approved templates</h3>
                                        <div class="fields">
                                            <label>STPD Word<input type="file" name="stpd" accept=".docx" required></label>
                                            <label>FPD Excel<input type="file" name="fpd" accept=".xlsx" required></label>
                                            <label>Approval reference<input name="reference" required maxlength="200"></label>
                                        </div>
                                        <label><input type="checkbox" name="approved" value="1" required> HR and Finance approved both layouts for this company</label>
                                        <button class="btn mt-3">Lock templates</button>
                                    </form>
                                @endif
                            </dialog>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No versions saved.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
