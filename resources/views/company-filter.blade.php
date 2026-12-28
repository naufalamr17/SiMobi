<label>Company
    <select name="company">
        <option value="">All companies</option>
        @foreach($scopes as $scope)
            <option value="{{ $scope->id }}" @selected($company?->id === $scope->id)>{{ $scope->code }} · {{ $scope->name }}{{ $scope->deleted_at ? ' (deleted)' : '' }}</option>
        @endforeach
    </select>
</label>
