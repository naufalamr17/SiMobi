<x-app-layout>
    <a href="{{ route('trips.index') }}">‹ My Requests</a>
    <div class="kicker mt-6">{{ $company->legal_name }} · #{{ $trip->id }}</div>
    @if($trip->status!=='draft')
        <h1>{{ $trip->destination }}</h1>
        <section class="card"><h2>{{ $trip->reason }} · {{ $trip->departure }} – {{ $trip->payload['end'] }}</h2>
            <p>{{ $trip->payload['purpose'] }}</p>
            <strong>Planned IDR {{ number_format($trip->planned) }}</strong>
            @foreach($trip->numbers as $number)<p>{{ $number }}</p>@endforeach
        </section>
        @foreach($documents as $document)
            <div class="card row justify-between">
                <h3>{{ $document->traveler }} · {{ $document->type }}</h3>
                <span class="tag">{{ $document->status }}</span>
                @if(Route::has('tasks.show'))<a href="{{ route('tasks.show',$document->id) }}">Details</a>@endif
            </div>
        @endforeach
        @if($trip->status==='legacy')<p class="card">Imported trip · Original references preserved</p>@else
        @include('change-form',['companyCode'=>$company->code,'source'=>$trip,'type'=>'trip','values'=>$trip->payload])
        @endif
    @else
        <h1>Travel submission</h1>
        @include('delete-record',['subject'=>'trips','record'=>$trip])
        <form x-data="trip(@js($trip->payload),{{ $trip->revision }},@js(route('trips.show',$trip->id)),@js($employees))" @submit.prevent="submit" x-ref="form" tabindex="-1">
            <fieldset :disabled="busy" x-cloak>
                <div class="card">
                    <h2>Itinerary</h2>
                    <div class="fields">
                        <label>Travel reason<input readonly :value="payload.reason"></label>
                        <label>Destination<input id="destination" type="text" x-model="payload.destination"></label>
<label>Start<input id="start" type="date" x-model="payload.start"></label>
<label>End<input id="end" type="date" x-model="payload.end"></label>
<label>Purpose<input id="purpose" type="text" x-model="payload.purpose"></label>
                    </div>
                </div>
                <datalist id="zones"><option>Asia/Jakarta</option><option>Asia/Makassar</option><option>Asia/Jayapura</option></datalist>
                <datalist id="staff"><template x-for="employee in staff"><option :value="employee.nik" x-text="employee.name"></option></template></datalist>
                <template x-for="(person,i) in payload.people" :key="person.id">
                    <section class="card" :id="'people.'+i" tabindex="-1">
                        <div class="row justify-between">
                            <h2 x-text="'Traveler '+(i+1)"></h2>
                            <div class="row">
                                <button type="button" class="secondary" @click="toggle(person)" :aria-expanded="!collapsed[person.id]" x-text="collapsed[person.id]?'Edit details':'Collapse'"></button>
                                <button type="button" class="danger" @click="payload.people.splice(i,1); errors={}">Remove traveler</button>
                            </div>
                        </div>
                        <p class="my-2" x-text="summary(person,i)"></p>
                        <div x-show="!collapsed[person.id]">
                        <div class="fields">
                            <label x-show="payload.reason==='PerDin'">Type<select x-model="person.type"><option>Employee</option><option>Guest</option><option>Vendor</option><option disabled>Onboarding</option></select></label>
                            <label x-show="person.type==='Employee'">Employee NIK<input list="staff" x-model="person.nik" :id="'people.'+i+'.nik'"></label>
                            <template x-for="match in staff.filter(e=>e.nik===person.nik && person.type==='Employee')">
                                <p x-text="[match.name,match.position,match.grade,match.branch,match.poh].join(' · ')"></p>
                            </template>
                            <label x-show="person.type!=='Employee'">Name<input  x-model="person.name" :id="'people.'+i+'.name'"></label>
<label>Booking phone <small x-show="person.type==='Employee'">Optional override</small><input  x-model="person.phone" :id="'people.'+i+'.phone'"></label>
<label x-show="person.type!=='Employee'">Organization<input  x-model="person.organization" :id="'people.'+i+'.organization'"></label>
<label x-show="person.type!=='Employee' && person.type==='Onboarding'">Grade<input  x-model="person.grade" :id="'people.'+i+'.grade'"></label>
<label x-show="person.type!=='Employee'">Sponsor NIK (default yourself)<input list="staff" x-model="person.sponsor" :id="'people.'+i+'.sponsor'"></label>
                        </div>
                        <div x-show="payload.reason==='PerDin'">
                            <div class="fields">
                                <label>Other transport<select x-model="person.transport"><option value="">Air or rail only</option><option>Public transport</option><option>Rental vehicle</option><option>Company vehicle</option><option>Other</option></select></label>
                                <label x-show="person.transport==='Rental vehicle'">Rental IDR<input type="number" x-model="person.rental"></label>
                                <label>Lodging<select x-model="person.lodging" @change="if ($event.target.value==='Hotel') {person.checkin ||= payload.start; person.checkout ||= payload.end}"><option value="">None</option><option>Hotel</option><option>Guest house</option><option>Mess</option><option>Other</option></select></label>
                                <label x-show="person.lodging==='Hotel'">Hotel name<input type="text" x-model="person.hotel" :id="'people.'+i+'.hotel'"></label>
<label x-show="person.lodging==='Hotel'">Check-in<input type="date" x-model="person.checkin" :id="'people.'+i+'.checkin'"></label>
<label x-show="person.lodging==='Hotel'">Check-out<input type="date" x-model="person.checkout" :id="'people.'+i+'.checkout'"></label>
<label x-show="person.lodging==='Hotel'">Hotel IDR<input type="number" x-model="person.hotel_price" :id="'people.'+i+'.hotel_price'"></label>
                            </div>
                            <div x-show="person.type==='Employee'" class="fields">
                                <label><input type="checkbox" x-model="person.none"> No allowance</label>
                                <label><input type="checkbox" x-model="person.pocket" :disabled="!!person.none"> Pocket money</label>
                                <label>Meal days<input type="number" x-model="person.meals" :disabled="!!person.none"></label>
                                <label>Advance IDR<input type="number" x-model="person.advance" :disabled="!!person.none"></label>
                            </div>
                        </div>
                        <div x-show="payload.reason==='Cuti Roster'" class="fields">
                            <label>Leave travel<select x-model="person.leave" @change="if ($event.target.value==='Plane' && !person.legs.length) addLeg(person,'Flight')"><option value="">Select</option><option>Plane</option><option>Reimbursement</option><option>Non Transportation</option></select></label>
                            <div><label>Leave proof<input type="file" accept=".pdf,.png,.jpg,.jpeg" :id="'people.'+i+'.proof'" @change="upload(person,$event.target)"><small x-text="person.filename"></small></label>
                                        <div role="alert" x-show="failedUploads[person.id]" x-cloak>
                                            <p x-text="failedUploads[person.id]"></p>
                                            <button type="button" class="secondary" @click="upload(person,document.getElementById('people.'+i+'.proof'))">Retry upload</button>
                                            <button type="button" class="secondary" @click="delete failedUploads[person.id];document.getElementById('people.'+i+'.proof').value=''">Dismiss</button>
                                        </div></div>
                        </div>
                        <template x-for="(leg,j) in person.legs" :key="leg.id">
                            <div class="mt-5 py-5 border-t border-slate-400/30">
                                <div class="row justify-between"><h3 x-text="leg.type+' · '+(j+1)"></h3><button type="button" @click="person.legs.splice(j,1)">Remove leg</button></div>
                                <div class="fields">
                                    <label>Origin<input type="text" x-model="leg.origin" :id="'people.'+i+'.legs.'+j+'.origin'"></label>
<label>Destination<input type="text" x-model="leg.destination" :id="'people.'+i+'.legs.'+j+'.destination'"></label>
<label>Airline or train<input type="text" x-model="leg.carrier" :id="'people.'+i+'.legs.'+j+'.carrier'"></label>
<label>Departure<input type="datetime-local" x-model="leg.depart" :id="'people.'+i+'.legs.'+j+'.depart'"></label>
<label>Origin time zone<input list="zones" type="text" x-model="leg.zone" :id="'people.'+i+'.legs.'+j+'.zone'"></label>
<label>Arrival<input type="datetime-local" x-model="leg.arrive" :id="'people.'+i+'.legs.'+j+'.arrive'"></label>
<label>Arrival time zone<input list="zones" type="text" x-model="leg.arrival_zone" :id="'people.'+i+'.legs.'+j+'.arrival_zone'"></label>
<label>Quote IDR<input type="number" x-model="leg.quote" :id="'people.'+i+'.legs.'+j+'.quote'"></label>
<label>Remarks<input type="text" x-model="leg.remarks" :id="'people.'+i+'.legs.'+j+'.remarks'"></label>
                                    <label>Gender<select x-model="leg.gender" :id="'people.'+i+'.legs.'+j+'.gender'"><option value="">Select</option><option>Male</option><option>Female</option></select></label>
                                    <label>Service<select x-model="leg.service"><option>Direct</option><option>Connecting</option></select></label>
                                    <label x-show="payload.reason==='Cuti Roster' && !!person.proof"><input type="checkbox" x-model="leg.reuse_leave"> Use this traveler's leave proof</label>
                                    <div x-show="!(payload.reason==='Cuti Roster' && person.proof && leg.reuse_leave)"><label>Proof · PDF, JPG or PNG up to 2 MiB<input type="file" accept=".pdf,.png,.jpg,.jpeg" :id="'people.'+i+'.legs.'+j+'.proof'" @change="upload(leg,$event.target)"><small x-text="leg.filename"></small></label>
                                        <div role="alert" x-show="failedUploads[leg.id]" x-cloak>
                                            <p x-text="failedUploads[leg.id]"></p>
                                            <button type="button" class="secondary" @click="upload(leg,document.getElementById('people.'+i+'.legs.'+j+'.proof'))">Retry upload</button>
                                            <button type="button" class="secondary" @click="delete failedUploads[leg.id];document.getElementById('people.'+i+'.legs.'+j+'.proof').value=''">Dismiss</button>
                                        </div></div>
                                </div>
                            </div>
                        </template>
                        <div class="row mt-4" x-show="payload.reason!=='Cuti Roster'||person.leave==='Plane'">
                            <button class="secondary" type="button" @click="addLeg(person,'Flight')">+ Flight</button>
                            <button class="secondary" type="button" x-show="payload.reason!=='Cuti Roster'" @click="addLeg(person,'Rail')">+ Rail</button>
                        </div>
                        </div>
                    </section>
                </template>
                <button type="button" class="secondary mb-5" @click="addPerson">+ Add traveler</button>
            </fieldset>
            <div x-show="Object.keys(errors).length" x-ref="errors" class="card" tabindex="-1" role="alert" x-cloak>
                <template x-for="(messages,key) in errors"><button class="block text-left underline mb-2" type="button" @click="focusField(key)" x-text="key+' · '+messages.join(' ')"></button></template>
            </div>
            <section class="card" x-show="review" x-cloak>
                <h2 x-text="'Planned IDR '+review?.total.toLocaleString('id-ID')"></h2>
                <template x-for="item in review?.items || []"><p x-text="item.traveler+' · '+item.type+' · IDR '+item.amount.toLocaleString('id-ID')"></p></template>
            </section>
            <div class="card row sticky bottom-2 justify-between">
                <small role="status" x-text="uploading?'Uploading…':status"></small>
                <a x-show="signedOut" href="{{ route('login') }}" rel="noopener" target="_blank">Sign in</a>
                <button type="button" x-show="signedOut" class="secondary" @click="reconnect" :disabled="busy">Reconnect</button>
                <button type="button" x-show="conflict && !signedOut" class="secondary" @click="copyDraft" :disabled="busy || uploading>0">Keep my edits as another draft</button>
                <a x-show="conflict" :href="window.location.href" target="_blank">Open saved copy</a>
                <button type="button" x-show="dirty && !conflict && !signedOut" @click="save()">Save now</button>
                <button class="btn" :disabled="busy || uploading>0 || conflict || signedOut" x-text="busy?'Checking…':review?'Confirm submission':'Review trip'"></button>
            </div>
        </form>
    @endif
</x-app-layout>
