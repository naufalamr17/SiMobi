<div class="grid gap-4 mt-4 md:grid-cols-2">
    @foreach($actual->travel as $direction=>$cost)
        <div class="rounded-lg border border-slate-200 dark:border-slate-700 p-4">
            <div class="row justify-between"><strong>{{ $direction }} travel</strong><span class="tag">{{ $cost['source'] }}</span></div>
            <p class="mt-2">{{ $cost['date'] ?: 'Date pending' }} · {{ is_null($cost['amount']) ? 'Price pending' : 'IDR '.number_format($cost['amount']) }}</p>
            @if($cost['references'])<small>Tickets #{{ $cost['references'] }}</small>@endif
            @if($direction==='Onsite' && $actual->options->isNotEmpty())
                <details class="mt-3"><summary>Link an Onsite ticket</summary>
                    <form method="post" action="{{ route('roster.cost',$company->id) }}" class="space-y-3 mt-3">
                        @csrf
                        <input type="hidden" name="actual" value="{{ $actual->id }}"><input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="direction" value="Onsite">
                        <label>Onsite ticket<select name="ticket" required><option value="">Choose a flight</option>
                            @foreach($actual->options as $option)<option value="{{ $option->id }}">#{{ $option->id }} · {{ $option->departure }} · {{ is_null($option->actual_price)?'Pending':'IDR '.number_format($option->actual_price) }}</option>@endforeach
                        </select></label>
                        <label>Reason<input name="reason" maxlength="500" required></label><button class="secondary">Link ticket</button>
                    </form>
                </details>
            @endif
            @if($canOverride && $cost['manualAllowed'])
                <details class="mt-3"><summary>Record manual cost</summary>
                    <form method="post" action="{{ route('roster.cost',$company->id) }}" class="space-y-3 mt-3">
                        @csrf
                        <input type="hidden" name="actual" value="{{ $actual->id }}"><input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="direction" value="{{ $direction }}">
                        <label>Travel date<input type="date" name="departure" required></label>
                        <label>Amount in IDR<input type="number" min="0" name="amount" required></label>
                        <label>Why is the ticket price unavailable?<input name="reason" maxlength="500" required></label>
                        <button class="secondary">Save manual cost</button>
                    </form>
                </details>
            @endif
        </div>
    @endforeach
</div>
