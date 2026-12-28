<x-app-layout>
    @php
        $staff = isset($employees);
        $fields = $staff ? ['nik','name','branch','position','organization','grade','phone','poh','accommodation'] : ['code','name','legal_name','timezone','starts','ends'];
        $rows = $staff ? $employees : $records;
        $index = $staff ? 'employees.index' : 'companies.index';
        $editing ??= $staff ? null : $records->firstWhere('id', request('edit'));
        $adding = request('new') && ($staff ? $company : auth()->user()->can_create_company);
    @endphp
    <h1>{{ $staff ? 'Employees' : 'Manage Companies' }}</h1>
    <form class="card row items-end" action="{{ route($index) }}">
        @if($staff)
            @include('company-filter')
        @else
            <label>Status<select name="status"><option value="">All</option>@foreach(['draft','active','retired','deleted'] as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach</select></label>
        @endif
        <label class="grow">Search<input name="q" value="{{ request('q') }}" placeholder="{{ $staff ? 'Name, NIK or branch' : 'Company name or code' }}"></label>
        <div class="row">
            <button class="secondary">Filter</button>
            <a href="{{ route($index) }}">Reset</a>
            @if($staff || (auth()->user()->can_create_company && request('status')!=='deleted'))
                <button name="new" value="1" class="btn">{{ $staff ? '+ Add employee' : '+ Create company' }}</button>
            @endif
        </div>
    </form>
    @if($staff && !$company && request('new'))
        <p class="mb-4">Select a company to add an employee.</p>
    @endif
    @if($staff && $company)
        <div class="row justify-between mb-4">
            @include('employee-batch')
            @if(in_array('export',$company->permissions))
                <a class="secondary" href="{{ route('employees.export',[$company->id]+request()->only('q')) }}">Export filtered employees</a>
            @endif
        </div>
    @endif
    @if($adding || ($editing && !$editing->deleted_at))
        <form class="card" method="post" enctype="multipart/form-data" action="{{ $staff ? route('employees.save',[$company->id,$editing?->id]) : route('companies.save',$editing?->id) }}">
            @csrf
            <h2>{{ $editing ? 'Edit' : 'Add' }} {{ $staff ? 'employee · '.$company->code : 'company' }}</h2>
            <div class="fields">
                @foreach($fields as $field)
                    @continue($editing && $field==='code')
                    <label>{{ Str::headline($field) }}
                        <input type="{{ in_array($field,['starts','ends'])?'date':'text' }}" name="{{ $field }}" value="{{ old($field,$editing->$field??($field==='timezone'?'Asia/Jakarta':'')) }}">
                    </label>
                @endforeach
                @if($staff)
                    <label>Status<select name="active"><option value="1">Active</option><option value="0" @selected(!old('active',$editing->active??1))>Inactive</option></select></label>
                @else
                    <label>Logo<input type="file" name="logo" accept="image/png,image/jpeg"></label>
                @endif
            </div>
            <div class="row">
                <button class="btn">Save</button>
                <a href="{{ route($index,request()->only('company','q','status','page')) }}">Cancel</a>
            </div>
        </form>
    @endif
    <section class="card overflow-x-auto">
        <table>
            <thead><tr>
                @if($staff)
                    <th>Company</th><th>Name / NIK</th><th>Department / Position</th><th>Branch</th><th>Grade</th><th>Phone</th>
                @else
                    <th>Code</th><th>Company</th><th>Timezone</th><th>Valid from</th><th>Valid until</th>
                @endif
                <th>Status</th><th>Action</th>
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    @php($scope = $staff ? $scopes[$row->company_id] : $row)
                    <tr>
                        <td>{{ $scope->code }}</td>
                        @if($staff)
                            <td>{{ $row->name }}<small>{{ $row->nik }}</small></td>
                            <td>{{ $row->organization }}<small>{{ $row->position }}</small></td>
                            <td>{{ $row->branch }}</td><td>{{ $row->grade }}</td><td>{{ $row->phone }}</td>
                        @else
                            <td>{{ $row->legal_name }}<small>{{ $row->name }}</small></td>
                            <td>{{ $row->timezone }}</td><td>{{ $row->starts }}</td><td>{{ $row->ends }}</td>
                        @endif
                        <td><span class="tag">{{ $row->deleted_at ? 'Deleted' : ($staff ? ($row->active ? 'Active' : 'Inactive') : $row->status) }}</span></td>
                        <td>
                            @if($row->deleted_at)
                                <a href="{{ route('history.index',['company'=>$row->id,'deleted'=>1]) }}">Restore company</a>
                            @else
                                <div class="row">
                                    <a href="{{ route($index,['edit'=>$row->id]+request()->only('q','status','page')+($staff ? ['company'=>$scope->id] : [])) }}">Edit</a>
                                    @include('delete-record',['company'=>$scope,'subject'=>$staff?'employees':'companies','record'=>$row])
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $staff ? 8 : 7 }}">No matching records.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($staff){{ $employees->links() }}@endif
    </section>
</x-app-layout>
