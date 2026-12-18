<x-app-layout>
    @php
        $staff=isset($employees);
        $fields=$staff ? ['nik','name','branch','position','organization','grade','phone','poh','accommodation'] : ['code','name','legal_name','timezone','starts','ends'];
        $rows=$staff ? $employees->getCollection() : $records;
        if ($staff || (auth()->user()->can_create_company && request('status')!=='deleted')) {
            $rows=$rows->values()->prepend(null);
        }
    @endphp
    <h1>{{ $staff ? $company->code.' · Employees' : 'Manage Companies' }}</h1>
    <form class="card fields">
        <label>Search<input name="q" value="{{ request('q') }}"></label>
        @unless($staff)
            <label>Status<select name="status"><option value="">All</option>@foreach(['draft','active','retired','deleted'] as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach</select></label>
        @endunless
        <div class="row"><button class="btn">Search</button><a href="{{ url()->current() }}">Reset</a></div>
    </form>
    @if($staff)
        @include('employee-batch')
        @if(in_array('export',$company->permissions))
            <a class="secondary mb-5" href="{{ route('employees.export',[$company->id]+request()->only('q')) }}">Export filtered employees</a>
        @endif
    @endif
    @forelse($rows as $row)
        @if(!$staff && $row?->deleted_at)
            <div class="card row justify-between">
                <span>{{ $row->code }} · {{ $row->legal_name }} <span class="tag">Deleted</span></span>
                <a href="{{ route('history.index',[$row->id,'deleted'=>1]) }}">Restore company</a>
            </div>
            @continue
        @endif
        <details class="card" @if($errors->any() && old('_key')==($row->id??0)) open @endif>
            <summary>{{ $row ? ($staff ? "$row->nik · $row->name · $row->branch" : "$row->code · $row->legal_name") : ($staff?'+ Add employee':'+ Create company') }}
                @if($row)<span class="tag">{{ $staff?($row->active?'Active':'Inactive'):$row->status }}</span>@endif
            </summary>
            <form method="post" enctype="multipart/form-data" action="{{ $staff?route('employees.save',[$company->id,$row?->id]):route('companies.save',$row?->id) }}">
                @csrf
                <input type="hidden" name="_key" value="{{ $row->id??0 }}">
                <div class="fields">
                    @foreach($fields as $field)
                        @continue($row && $field==='code')
                        <label>{{ Str::headline($field) }}
                            <input type="{{ in_array($field,['starts','ends'])?'date':'text' }}" name="{{ $field }}" value="{{ old('_key')==($row->id??0)?old($field,$row->$field??($field==='timezone'?'Asia/Jakarta':'')):($row->$field??'') }}">
                        </label>
                    @endforeach
                    @if($staff)
                        <label>Status<select name="active"><option value="1">Active</option><option value="0" @selected($row && !$row->active)>Inactive</option></select></label>
                    @else
                        <label>Logo<input type="file" name="logo" accept="image/png,image/jpeg"></label>
                    @endif
                </div>
                <button class="btn">Save</button>
            </form>
            @if($row)
                @include('delete-record',['company'=>$staff?$company:$row,'subject'=>$staff?'employees':'companies','record'=>$row])
            @endif
        </details>
    @empty
        <p>No matching records.</p>
    @endforelse
    @if($staff){{ $employees->links() }}@endif
</x-app-layout>
