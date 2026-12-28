<div class="grid gap-4 mt-4 md:grid-cols-2">
    @foreach($actual->travel as $direction=>$cost)
        <div class="card">
            <div class="row justify-between"><strong>{{ $direction }} travel</strong><span class="tag">{{ $cost['source'] }}</span></div>
            <p class="mt-2">{{ $cost['date'] ?: 'Date pending' }} · {{ is_null($cost['amount']) ? 'Price pending' : 'IDR '.number_format($cost['amount']) }}</p>

            @if($direction==='Onsite' && $actual->options->isNotEmpty())
                <div x-data class="mt-3">
                    <button type="button" class="secondary" @click="$refs.cost.showModal()">Link an Onsite ticket</button>
                    <dialog x-ref="cost" class="card m-auto w-full max-w-md backdrop:bg-black/30">
                    <h2>Link an Onsite ticket</h2>
                    <form method="post" action="{{ route('roster.cost',$company->id) }}" class="space-y-3 mt-3">
                        @csrf
                        <input type="hidden" name="actual" value="{{ $actual->id }}"><input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="direction" value="Onsite">
                        <label>Onsite ticket<select name="ticket" required><option value="">Choose a flight</option>
                            @foreach($actual->options as $option)<option value="{{ $option->id }}">{{ $option->departure }} · {{ $option->type }} · {{ is_null($option->actual_price)?'Pending':'IDR '.number_format($option->actual_price) }}</option>@endforeach
                        </select></label>
                        <label>Reason<input name="reason" maxlength="500" required></label><button class="secondary">Link ticket</button>
                    </form>
                    <button class="secondary mt-3" type="button" @click="$refs.cost.close()">Cancel</button>
                    </dialog>
                </div>
            @endif
            @if($canOverride && $cost['manualAllowed'])
                <div x-data class="mt-3">
                    <button type="button" class="secondary" @click="$refs.cost.showModal()">Record manual cost</button>
                    <dialog x-ref="cost" class="card m-auto w-full max-w-md backdrop:bg-black/30">
                    <h2>Record manual cost</h2>
                    <form method="post" action="{{ route('roster.cost',$company->id) }}" class="space-y-3 mt-3">
                        @csrf
                        <input type="hidden" name="actual" value="{{ $actual->id }}"><input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="direction" value="{{ $direction }}">
                        <label>Travel date<input type="date" name="departure" required></label>
                        <label>Amount in IDR<input type="number" min="0" name="amount" required></label>
                        <label>Why is the ticket price unavailable?<input name="reason" maxlength="500" required></label>
                        <button class="secondary">Save manual cost</button>
                    </form>
                    <button class="secondary mt-3" type="button" @click="$refs.cost.close()">Cancel</button>
                    </dialog>
                </div>
            @endif
        </div>
    @endforeach
</div>
