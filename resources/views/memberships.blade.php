<x-app-layout>
    @php
        $roles = App\Policies\CompanyPolicy::ROLES;
        $editing = $members->firstWhere('id', request('edit'));
        $permissions = $editing ? json_decode($editing->permissions, true) : [];
        $selected = old('role', $editing ? App\Policies\CompanyPolicy::role($permissions) : 'User');
    @endphp
    <div class="kicker">{{ $company->legal_name }}</div>
    <div class="row justify-between mb-4">
        <h1>User management</h1>
        <div class="row">
            @if(in_array('export', $company->permissions))
                <a href="{{ route('staff.export', $company->id) }}">Export Excel</a>
            @endif
            <a class="btn" href="{{ route('staff.index', [$company->id, 'new'=>1]) }}">+ Add user</a>
        </div>
    </div>
    @if($employees->isEmpty()) @include('employee-batch') @endif
    @if(($editing && $editing->user_id !== auth()->id()) || request('new') || $errors->any())
        <form class="card" method="post" action="{{ route('staff.grant',$company->id) }}" x-data="{role:@js($selected)}">@csrf
            <h2>{{ $editing ? 'Edit access' : 'Add user' }}</h2>
            <div class="fields">
                <label>Work email<input type="email" name="email" value="{{ old('email',$editing?->email) }}" @readonly($editing) required></label>
                <label>Employee
                    <select name="nik" required>
                        <option value="">Select employee</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->nik }}" @selected(old('nik',$editing?->nik)===$employee->nik)>{{ $employee->name }} · {{ $employee->nik }} · {{ $employee->branch }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Role
                    <select name="role" x-model="role">
                        @foreach([...array_keys($roles),'Custom'] as $role)
                            <option @selected($selected===$role)>{{ $role }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Branches (comma separated or * for all)<input name="branches" value="{{ old('branches',$editing?implode(', ',json_decode($editing->branches,true)):'*') }}" required></label>
                <label>Access<select name="active"><option value="1">Active</option><option value="0" @selected(!old('active',$editing->active??1))>Disabled</option></select></label>
                <label>Reason for change<input name="reason" value="{{ old('reason') }}" required></label>
            </div>
            @foreach($roles as $role=>$grants)
                <p x-cloak x-show="role==='{{ $role }}'">{{ $role==='Administrator'?'All company actions across all branches. Approval assignments and conflict checks still apply.':'Permissions · '.implode(', ', $grants) }}</p>
            @endforeach
            <fieldset x-cloak x-show="role==='Custom'" :disabled="role!=='Custom'"><legend>Permissions</legend>
                <div class="fields">
                    @foreach(App\Policies\CompanyPolicy::PERMISSIONS as $permission)
                        <label><input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission,old('permissions',$permissions)))> {{ Str::headline($permission) }}</label>
                    @endforeach
                </div>
            </fieldset>
            @unless($editing)
                <details class="my-4">
                    <summary>Set initial password (new accounts only)</summary>
                    <p>Leave blank to use password recovery. Existing accounts keep their password.</p>
                    <div class="fields">
                        <label>Password (12 characters minimum)<input type="password" name="password" autocomplete="new-password" minlength="12"></label>
                        <label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password"></label>
                    </div>
                </details>
            @endunless
            <div class="row mt-4"><button class="btn">Save user</button><a href="{{ route('staff.index',$company->id) }}">Cancel</a></div>
        </form>
    @endif
    <section class="card overflow-x-auto" x-data="{search:''}">
        <label class="mb-3">Find user<input type="search" x-model="search" placeholder="Name, email, NIK or role"></label>
        <table>
            <thead><tr><th>Name / NIK</th><th>Department / Position</th><th>Email</th><th>Branch</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse($members as $member)
                    <tr x-show="$el.textContent.toLowerCase().includes(search.trim().toLowerCase())">
                        <td>{{ $member->name }}<br><small>{{ $member->nik }}</small></td>
                        <td>{{ $member->organization }}<br><small>{{ $member->position }}</small></td>
                        <td>{{ $member->email }}</td><td>{{ $member->branch }}</td>
                        <td>{{ App\Policies\CompanyPolicy::role(json_decode($member->permissions,true)) }}</td>
                        <td><span class="tag">{{ $member->active?'Active':'Disabled' }}</span></td>
                        <td>@if($member->user_id===auth()->id()) You @else <a href="{{ route('staff.index',[$company->id,'edit'=>$member->id]) }}">Edit</a> @include('delete-record',['subject'=>'memberships','record'=>$member]) @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7">No users yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
