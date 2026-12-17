<x-app-layout>
    <h1>{{ $review?'Data changes':'My Changes' }}</h1>
    @if($review)<a href="{{ route('tasks.index') }}">‹ My Tasks</a>@endif
    @forelse($items as $item)
        <section class="card mt-4">
            <div class="row justify-between"><div class="kicker">{{ $scopes[$item->company_id]->code }} · Change #{{ $item->id }}</div>
                <span class="tag">{{ ['pending'=>'Pending admin review','fulfillment'=>'Approved, awaiting fulfillment'][$item->status]??Str::headline($item->status) }}</span>
            </div>
            <h2>{{ $item->name }} · {{ $item->employee_id?'Employee #'.$item->employee_id:'Trip #'.$item->trip_id }}</h2>
            <p>{{ $item->created_at }} · {{ $item->reason }}</p>
            @if($item->unassigned && $item->status==='pending')<p>Waiting for an eligible administrator.</p>@endif
            <div class="overflow-x-auto my-4"><table>
                <thead><tr><th>Field</th><th>Current at submission</th><th>Proposed</th></tr></thead>
                @foreach(Arr::dot($item->proposed) as $field=>$value)
                    @continue(data_get($item->original,$field)===$value)
                    <tr><td>{{ Str::headline(str_replace('.',' ',$field)) }}</td><td>{{ data_get($item->original,$field) }}</td>
                        <td>@if(str_ends_with($field,'.proof') && $value)<a href="{{ route('changes.evidence',[$item->id,$value]) }}">Download evidence #{{ $value }}</a>@else{{ is_bool($value)?($value?'Yes':'No'):$value }}@endif</td></tr>
                @endforeach
            </table></div>
            @foreach($item->corrections??[] as $correction)
                <div class="row justify-between mb-2">
                    <span>{{ $correction->type }} #{{ $correction->id }} · Correction for #{{ $correction->parent_id }}</span>
                    <span class="tag">{{ Str::headline($correction->status) }}</span>
                    @if(!$review || $correction->status==='awaiting_ticket')
                        <a href="{{ route('tasks.show',$correction->id) }}">View details</a>
                    @endif
                </div>
            @endforeach
            @if($item->explanation)<p>{{ $item->updated_at }} · {{ $item->explanation }}</p>@endif
            @if($review || $item->status==='pending')
                <form method="post" action="{{ route('changes.decide',$item->id) }}">@csrf
                    @if($review)
                        <label>{{ $item->status==='fulfillment'?'Replacement or adjustment reference':'Decision reason' }}<textarea name="reason" @required($item->status==='fulfillment')></textarea></label>
                        @if($item->status==='fulfillment')
                            <button class="btn mt-3" name="decision" value="fulfill">{{ ($item->corrections??collect())->contains('status','rejected')?'Return for revision':'Record fulfillment' }}</button>
                        @else
                            <div class="row mt-3"><button class="btn" name="decision" value="approve">Approve</button><button class="danger" name="decision" value="reject">Reject</button></div>
                        @endif
                    @else
                        <button class="secondary" name="decision" value="withdraw">Withdraw</button>
                    @endif
                </form>
            @elseif(in_array($item->status,['rejected','needs_revision']) && isset($item->source))
                @include('change-form',['source'=>$item->source,'type'=>$item->employee_id?'employee':'trip','values'=>$item->source->payload??(array)$item->source,'previous'=>$item,'companyCode'=>$scopes[$item->company_id]->code])
            @endif
        </section>
    @empty
        <p class="card mt-5">No data changes in this view.</p>
    @endforelse
</x-app-layout>
