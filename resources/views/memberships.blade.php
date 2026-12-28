<x-app-layout>
    @php
        $roles = App\Policies\CompanyPolicy::ROLES;
        $matrix = $company ? App\Policies\CompanyPolicy::matrix($company) : [];
        $selected = old('role', $editing ? App\Policies\CompanyPolicy::role($editing) : 'User');
    @endphp
    <h1>User management</h1>
    <form class="card row items-end" action="{{ route('workspace.users.index') }}">
        @include('company-filter')
        <label class="grow">Find user<input name="q" value="{{ request('q') }}" placeholder="Name, email, NIK or branch"></label>
        <div class="row">
            <button class="secondary">Filter</button>
            <a href="{{ route('workspace.users.index') }}">Reset</a>
            <button class="btn" name="new" value="1">+ Add user</button>
            <button class="secondary" name="matrix" value="1">Role matrix</button>
        </div>
    </form>
    @if(!$company && (request('new') || request('matrix')))
        <p class="mb-4">Select a company first.</p>
    @endif
    @if($company && in_array('export',$company->permissions))
        <a class="secondary mb-4" href="{{ route('staff.export',$company->id) }}">Export {{ $company->code }} · Excel</a>
    @endif
    @if($company && $employees->isEmpty()) @include('employee-batch') @endif
    @if($company && ($editing || request('new') || $errors->any()))
        <form class="card" method="post" action="{{ route('staff.grant',$company->id) }}">@csrf
            <h2>{{ $editing ? 'Edit access' : 'Add user' }} · {{ $company->code }}</h2>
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
                    <select name="role" required>
                        @if(!$selected)<option value="">Choose a role</option>@endif
                        @foreach(array_keys($roles) as $role)
                            <option @selected($selected===$role)>{{ $role }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Branches (comma separated or * for all)<input name="branches" value="{{ old('branches',$editing?implode(', ',json_decode($editing->branches,true)):'*') }}" required></label>
                <label>Access<select name="active"><option value="1">Active</option><option value="0" @selected(!old('active',$editing->active??1))>Disabled</option></select></label>
                <label>Reason for change<input name="reason" value="{{ old('reason') }}" required></label>
            </div>
            @unless($editing)
                <p>Set an initial password for new accounts. Leave both fields blank for existing accounts.</p>
                <div class="fields">
                    <label>Password (12 characters minimum)<input type="password" name="password" autocomplete="new-password" minlength="12"></label>
                    <label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password"></label>
                </div>
            @endunless
            <div class="row mt-4"><button class="btn">Save user</button><a href="{{ route('workspace.users.index',['company'=>$company->id]) }}">Cancel</a></div>
        </form>
    @endif
    @if($company && (request('matrix') || ($scopes->count()===1 && !request('new') && !$editing)))
        @include('role-matrix')
    @endif
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Company</th><th>Name / NIK</th><th>Department / Position</th><th>Email</th><th>Branch</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse($members as $member)
                    @php($scope = $scopes[$member->company_id])
                    <tr>
                        <td>{{ $scope->code }}</td>
                        <td>{{ $member->name }}<br><small>{{ $member->nik }}</small></td>
                        <td>{{ $member->organization }}<br><small>{{ $member->position }}</small></td>
                        <td>{{ $member->email }}</td><td>{{ $member->branch }}</td>
                        <td>{{ App\Policies\CompanyPolicy::role($member) ?? 'Legacy access' }}</td>
                        <td><span class="tag">{{ $member->active?'Active':'Disabled' }}</span></td>
                        <td>@if($member->user_id===auth()->id()) You @else <div class="row"><a href="{{ route('workspace.users.index',['company'=>$scope->id,'edit'=>$member->id]) }}">Edit</a> @include('delete-record',['company'=>$scope,'subject'=>'memberships','record'=>$member])</div> @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8">No users yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $members->links() }}
    </section>
</x-app-layout>
