@if(in_array('admin',$company->permissions,true) && in_array('*',$company->branches,true))
    <details class="my-2">
        <summary class="text-rose-600">Delete</summary>
        <form method="post" action="{{ route('history.destroy',[$company->id,$subject,$record->id]) }}">
            @csrf @method('DELETE')
            <label>Reason for deletion<input name="reason" maxlength="500" required></label>
            <button class="danger mt-2">Confirm deletion</button>
        </form>
    </details>
@endif
