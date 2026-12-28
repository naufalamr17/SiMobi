@if(in_array('admin',$company->permissions,true) && in_array('*',$company->branches,true))
    <span x-data>
        <button type="button" class="danger" @click="$refs.confirm.showModal()">Delete</button>
        <dialog x-ref="confirm" class="card m-auto w-full max-w-md backdrop:bg-black/30">
            <form method="post" action="{{ route('history.destroy',[$company->id,$subject,$record->id]) }}">
                @csrf @method('DELETE')
                <h2>Delete {{ $record->name ?? $record->payload['destination'] ?? 'draft' }} · {{ $company->code }}</h2>
                <label class="my-4">Reason for deletion<input name="reason" maxlength="500" required></label>
                <div class="row">
                    <button class="danger">Confirm deletion</button>
                    <button class="secondary" type="button" @click="$refs.confirm.close()">Cancel</button>
                </div>
            </form>
        </dialog>
    </span>
@endif
