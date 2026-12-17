<x-app-layout>
    <div class="row justify-between mb-5">
        <h1 class="mb-0">{{ $tasks?'My Tasks':'Travel records' }} <span class="tag">{{ $rows->total()+$reviewCount }}</span></h1>
        <a href="{{ route($tasks?'records.index':'tasks.index') }}">{{ $tasks?'All records':'My Tasks' }}</a>
    </div>
    @if($tasks)
        <div class="row mb-5">
            <a class="secondary" href="{{ route('changes.review',request()->only('company')) }}">Data changes @if($reviewCount)<span class="tag">{{ $reviewCount }}</span>@endif</a>
        </div>
    @endif
    <form class="card" method="get">
        <div class="fields">
            <label>Company<select name="company"><option value="">All authorized companies</option>
                @foreach($companies as $scope)<option value="{{ $scope->id }}" @selected(request('company')==$scope->id)>{{ $scope->code }}</option>@endforeach
            </select></label>
            <label>Search<input name="q" placeholder="Traveler, NIK or document" value="{{ request('q') }}"></label>
            @foreach(['type'=>['STPD','FPD','Hotel','Flight','Rail','Roster'],'status'=>['pending','approved','rejected','awaiting_ticket','issued','complete','replaced']] as $name=>$values)
                <label>{{ ucfirst($name) }}<select name="{{ $name }}"><option value="">All</option>
                    @foreach($values as $value)<option value="{{ $value }}" @selected(request($name)===$value)>{{ ['issued'=>'Need actual','awaiting_ticket'=>'Waiting for upload'][$value]??ucfirst($value) }}</option>@endforeach
                </select></label>
            @endforeach
            <label>Stage<input type="number" min="1" name="stage" value="{{ request('stage') }}"></label>
            @foreach(['from','to'] as $date)<label>{{ ucfirst($date) }}<input type="date" name="{{ $date }}" value="{{ request($date) }}"></label>@endforeach
        </div>
        <div class="row"><button class="btn">Apply filters</button><a href="{{ url()->current() }}">Reset</a>
            @if($companies->contains(fn($scope)=>in_array('export',$scope->permissions)))
                @include('task-export')
            @endif
        </div>
    </form>
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Company</th><th>Traveler</th><th>Record</th><th>Departure</th><th>Status</th><th>Age</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr><td><span class="tag">{{ $companies[$row->company_id]->code }}</span></td>
                    <td>{{ $row->traveler }}<small>{{ $row->nik }}</small></td>
                    <td>{{ $row->type }} #{{ $row->id }}<small>{{ $row->reason }}</small></td>
                    <td>{{ $row->departure }}</td>
                    <td>{{ ['pending'=>'Approval · '.($row->stage+1),'issued'=>'Need actual','awaiting_ticket'=>'Upload ticket'][$row->status]??ucfirst($row->status) }}</td>
                    <td>{{ Carbon\Carbon::parse($row->updated_at)->diffForHumans() }}</td>
                    <td><a href="{{ route('tasks.show',[$row->id]+request()->query()+['records'=>(int)!$tasks]) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center py-8">{{ $tasks?'No travel assignments match these filters.':'No matching records.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $rows->links() }}
    </section>
</x-app-layout>
