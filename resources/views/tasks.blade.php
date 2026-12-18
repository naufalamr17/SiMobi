<x-app-layout>
    @php($approvals=$tasks && request('status')==='pending')
    <div class="row justify-between mb-5">
        <h1 class="mb-0">{{ $tasks?(request('status')==='pending'?'My Approvals':'My Tasks'):'Travel records' }} <span class="tag">{{ $rows->total()+$reviewCount }}</span></h1>
        <a href="{{ route($tasks?'records.index':'tasks.index') }}">{{ $tasks?'All records':'My Tasks' }}</a>
    </div>
    @if($tasks)
        <div class="row mb-5">
            <a class="secondary" href="{{ route('changes.review',request()->only('company')) }}">Data changes @if($reviewCount)<span class="tag">{{ $reviewCount }}</span>@endif</a>
        </div>
        @if(request('status')==='pending')
            <p class="mb-4">Your own requests are in <a href="{{ route('records.index',['status'=>'pending']+request()->only('company')) }}">Travel records</a>.</p>
        @endif
    @endif
    @if(in_array(request('type'),['Flight','Rail']))
        <div class="row mb-4">
            @foreach([''=>'All','pending'=>'Approval','awaiting_ticket'=>'Waiting for e-ticket','issued'=>'Need actual','complete'=>'Complete'] as $code=>$label)
                <a class="{{ request('status','')===$code?'btn':'secondary' }}" href="{{ route($tasks?'tasks.index':'records.index',request()->except('status','page')+['status'=>$code]) }}">{{ $label }}</a>
            @endforeach
        </div>
    @endif
    @if($approvals)<details class="mb-4"><summary>Filters</summary>@endif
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
        <div class="row"><button class="btn">Apply filters</button><a href="{{ $approvals?route('tasks.index',['status'=>'pending']):url()->current() }}">Reset</a>
            @if($companies->contains(fn($scope)=>in_array('export',$scope->permissions)))
                @include('task-export')
            @endif
        </div>
    </form>
    @if($approvals)</details>
        <div class="md:hidden">
            @forelse($rows as $row)
                <a class="card block" href="{{ route('tasks.show',[$row->id]+request()->query()) }}">
                    <div class="row justify-between"><span class="tag">{{ $companies[$row->company_id]->code }}</span>{{ $row->type }} #{{ $row->id }}</div>
                    <h2 class="mt-3">{{ $row->traveler }}</h2>
                    <small>{{ $row->reason }} · {{ $row->departure }}</small>
                    <span class="btn mt-3">Review</span>
                </a>
            @empty<p>No pending approvals.</p>@endforelse
            {{ $rows->links() }}
        </div>
    @endif
    <section class="card overflow-x-auto {{ $approvals?'hidden md:block':'' }}">
        <table>
            <thead><tr><th>Company</th><th>Traveler</th><th>Record</th><th>Departure / Route</th><th>Quote / Actual</th><th>Status</th><th>Age</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr><td><span class="tag">{{ $companies[$row->company_id]->code }}</span></td>
                    <td>{{ $row->traveler }}<small>{{ $row->nik }}</small></td>
                    <td>{{ $row->type }} #{{ $row->id }}<small>{{ $row->reason }}</small></td>
                    @php($leg=json_decode($row->snapshot,true)['leg']??null)
                    <td>{{ $row->departure }}@if($leg)<small>{{ $leg['origin']??'' }} – {{ $leg['destination']??'' }} · {{ $leg['carrier']??'' }}</small>@endif</td>
                    <td>{{ number_format($row->amount) }}<small>{{ $row->actual_price===null?'—':number_format($row->actual_price) }}</small></td>
                    <td>{{ ['pending'=>'Approval · '.($row->stage+1),'issued'=>'Need actual','awaiting_ticket'=>'Upload ticket'][$row->status]??ucfirst($row->status) }}
                        @if($row->status==='pending')
                            <small>{{ $row->assignee===auth()->id() && $row->user_id!==auth()->id()?'Assigned to you':'Reviewer · '.($row->reviewer_name??'Unassigned') }}</small>
                        @endif
                    </td>
                    <td>{{ Carbon\Carbon::parse($row->updated_at)->diffForHumans() }}</td>
                    <td><a href="{{ route('tasks.show',[$row->id]+request()->query()+['records'=>(int)!$tasks]) }}">{{ $tasks && $row->status==='pending'?'Review':'Open' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center py-8">{{ $tasks?'No travel assignments match these filters.':'No matching records.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $rows->links() }}
    </section>
</x-app-layout>
