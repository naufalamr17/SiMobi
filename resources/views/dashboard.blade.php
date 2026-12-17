<x-app-layout>
    <div class="sky p-6 sm:p-8 rounded-2xl mb-5 text-white row justify-between">
        <div>
            <div class="uppercase text-xs tracking-widest text-emerald-200 mb-2">Travel desk</div>
            <h1 class="mb-0">Welcome, {{ Str::before(auth()->user()->name,' ') }}</h1>
        </div>
        @if($canSubmit)<a class="secondary" href="{{ route('trips.index') }}">+ New submission</a>@endif
    </div>
    <div class="grid grid-cols-3 gap-2 sm:gap-4">
        @foreach(['tasks.index'=>['My Tasks',$tasks->total()+$changes->count()],'trips.index'=>['My Requests',$trips->total()],'changes.review'=>['Data changes',$changes->count()]] as $route=>[$label,$count])
            <a class="card p-3 sm:p-5 group hover:no-underline hover:border-emerald-500" href="{{ route($route) }}">
                <span class="block text-2xl sm:text-4xl tracking-tight font-semibold mb-1">{{ $count }}</span>
                <small class="group-hover:underline">{{ $label }}</small>
            </a>
        @endforeach
    </div>
    <div class="grid md:grid-cols-2 gap-x-5">
        <section class="card">
            <div class="row justify-between mb-3"><h2 class="mb-0">Needs your attention</h2><a href="{{ route('tasks.index') }}">View tasks</a></div>
            @if($changes->count())<a class="block py-3" href="{{ route('changes.review') }}">{{ $changes->count() }} data changes to review</a>@endif
            @foreach($tasks->getCollection()->take(4) as $item)
                <a class="block py-3 border-t border-slate-400/30" href="{{ route('tasks.show',$item->id) }}">
                    <span class="tag mr-2">{{ $companies[$item->company_id]->code }}</span>{{ $item->traveler }}
                    <small class="mt-2">{{ $item->type }} · {{ Str::headline($item->status) }} · {{ $item->departure }}</small>
                </a>
            @endforeach
            @if(!$tasks->total() && !$changes->count())<p class="py-5">You have no open assignments.</p>@endif
        </section>
        <section class="card">
            <div class="row justify-between mb-3"><h2 class="mb-0">Recent requests</h2><a href="{{ route('trips.index') }}">View requests</a></div>
            @forelse($trips->getCollection()->take(4) as $item)
                @php($values=json_decode($item->payload,true))
                <a class="block py-3 border-t border-slate-400/30" href="{{ route('trips.show',$item->id) }}">
                    <span class="tag mr-2">{{ $companies[$item->company_id]->code }}</span>{{ is_string($values['destination']??null)?$values['destination']:'Trip #'.$item->id }}
                    <small class="mt-2">{{ ucfirst($item->status) }} · {{ Carbon\Carbon::parse($item->updated_at)->diffForHumans() }}</small>
                </a>
            @empty
                <p class="py-5">No saved drafts or submissions yet.</p>
            @endforelse
        </section>
    </div>
    <h2 class="mt-3">Your companies</h2>
    <div class="grid lg:grid-cols-2 gap-x-5">
        @forelse($companies as $company)
            <section class="card">
                <div class="row justify-between mb-3"><strong>{{ $company->code }}</strong><span class="tag">{{ ucfirst($company->status) }}</span></div>
                <h3>{{ $company->legal_name }}</h3>
                <p>{{ $company->home ?? 'Employee link pending' }} · {{ $company->timezone }}</p>
            </section>
        @empty
            <p>Contact your administrator to link an employee record and company.</p>
        @endforelse
    </div>
</x-app-layout>
