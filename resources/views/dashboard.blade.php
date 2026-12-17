<x-app-layout>
    <div class="sky p-7 sm:p-10 rounded-2xl mb-7 text-white">
        <div class="uppercase text-xs tracking-widest text-emerald-200 mb-3">Travel desk</div>
        <h1>Welcome, {{ Str::before(auth()->user()->name,' ') }}</h1>
        @if(Route::has('trips.index'))<a class="secondary" href="{{ route('trips.index') }}">Plan a trip</a>@endif
    </div>
    <h2>Your companies</h2>
    <div class="grid lg:grid-cols-2 gap-4">
        @forelse($companies as $company)
            <section class="card">
                <div class="row justify-between mb-4"><strong>{{ $company->code }}</strong><span class="tag">{{ ucfirst($company->status) }}</span></div>
                <h3>{{ $company->legal_name }}</h3>
                <p>{{ $company->home ?? 'Employee link pending' }} · {{ $company->timezone }}</p>
            </section>
        @empty
            <p>Contact your administrator to link an employee record and company.</p>
        @endforelse
    </div>
</x-app-layout>
