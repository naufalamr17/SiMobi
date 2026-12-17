<x-app-layout>
    <div class="kicker">{{ $company->legal_name }}</div>
    <h1>Staff access</h1>
    <p class="mb-5">Use a verified work email and employee NIK. New accounts set their password through password recovery.</p>
    @if($employees->isEmpty()) @include('employee-batch') @endif
    <datalist id="employees">@foreach($employees as $employee)<option value="{{ $employee->nik }}">{{ $employee->name }} · {{ $employee->branch }}</option>@endforeach</datalist>
    @foreach($members->prepend(null) as $member)
        <details class="card" @if($errors->any() && old('email')===$member?->email) open @endif>
            <summary>{{ $member?"$member->name · $member->email":'+ Provision staff' }}
                @if($member)<span class="tag">{{ $member->active?'Active':'Disabled' }}</span>@endif
            </summary>
            @if($member && $member->user_id===auth()->id())
                <p class="mt-4">Your permissions · {{ implode(', ',json_decode($member->permissions,true)) }}</p>
            @else
                <form method="post">@csrf
                    <div class="fields">
                        <label>Verified work email<input type="email" name="email" value="{{ $member->email??'' }}" @readonly($member) required></label>
                        <label>NIK<input list="employees" name="nik" value="{{ $member->nik??'' }}" required></label>
                        <label>Branches · comma separated<input name="branches" value="{{ $member?implode(', ',json_decode($member->branches,true)):'' }}" required></label>
                        <label>Access<select name="active"><option value="1">Active</option><option value="0" @selected($member && !$member->active)>Disabled</option></select></label>
                    </div>
                    <fieldset><legend>Permissions</legend>
                        <div class="fields">
                            @foreach(App\Policies\CompanyPolicy::PERMISSIONS as $permission)
                                <label><input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked($member && in_array($permission,json_decode($member->permissions,true)))> {{ Str::headline($permission) }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label>Reason<input name="reason" required></label>
                    <button class="btn mt-4">Save access</button>
                </form>
            @endif
        </details>
    @endforeach
</x-app-layout>
