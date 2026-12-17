<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>SiMobi · Travel desk</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body x-data="{open:false}" @keydown.escape.window="open=false">
<aside class="rail">
    <div class="row justify-between"><div class="brand"><b>✈︎</b>SiMobi</div>
        <button class="lg:hidden" @click="open=!open" :aria-expanded="open">Menu ☰</button>
    </div>
    <nav class="mt-6 lg:block" x-cloak :class="open?'block':'hidden'">
        @foreach(['dashboard'=>'Dashboard','trips.index'=>'My Requests','tasks.index'=>'My Tasks','changes.index'=>'My Changes','records.index'=>'Travel records','profile.edit'=>'My Profile'] as $route=>$label)
            @if(Route::has($route))<a href="{{ route($route) }}" @if(request()->routeIs($route) && !($route==='tasks.index' && request('status')==='pending')) aria-current="page" @endif>{{ $label }}</a>@endif
            @if($route==='tasks.index' && $companies->contains(fn($scope)=>in_array('approve',$scope->permissions) && $scope->linked))
            <a href="{{ route('tasks.index',['status'=>'pending']) }}" @if(request()->routeIs('tasks.index') && request('status')==='pending') aria-current="page" @endif>My Approvals</a>
            @endif
        @endforeach
        <details class="px-3 py-2 text-sm text-slate-200">
            <summary>Travel modules</summary>
            @foreach(['STPD'=>'Surat Tugas','FPD'=>'FPD','Hotel'=>'Hotel','Flight'=>'Ticket Request','Rail'=>'Train Request'] as $type=>$label)
                <a href="{{ route('records.index',['type'=>$type]) }}">{{ $label }}</a>
            @endforeach
        </details>
        @if($companies->contains(fn($c)=>in_array('docs',$c->permissions)))
            <a href="{{ route('api.documentation') }}">API documentation</a>
        @endif
        @if(auth()->user()->can_create_company || $companies->contains(fn($c)=>in_array('admin',$c->permissions)))
            <a href="{{ route('companies.index') }}">Manage Companies</a>
        @endif
        @foreach($companies as $scope)
            <div class="text-xs mt-6 mb-1 text-emerald-300 tracking-widest uppercase">{{ $scope->code }}</div>
            @if(in_array('admin',$scope->permissions) && in_array('*',$scope->branches))
                <a href="{{ route('staff.index',$scope->id) }}">Staff access</a>
            @endif
            @foreach(['employees.index'=>['maintain','Employees'],'rules.index'=>['admin','Travel rules'],'roster.index'=>['maintain','Actual Roster'],'reports.index'=>['reports','Reports & RAB']] as $route=>[$grant,$label])
                @if(Route::has($route) && app(App\Policies\CompanyPolicy::class)->allows($scope,$grant))
                    <a href="{{ route($route,$scope->id) }}">{{ $label }}</a>
                @endif
            @endforeach
        @endforeach
        <form method="post" action="{{ route('logout') }}" class="mt-8 px-3">@csrf<button>Sign out</button></form>
    </nav>
</aside>
<div class="lg:ml-60">
    <header class="row justify-between px-5 sm:px-10 py-5" style="border-bottom:1px solid var(--line)">
        <small>{{ now('Asia/Jakarta')->format('D, d M Y') }}</small>
        <a href="{{ route('profile.edit') }}">{{ auth()->user()->name }}</a>
    </header>
    <main class="max-w-7xl mx-auto p-4 sm:p-10">
        @if(session('notice'))<div role="status" class="card">{{ session('notice') }}</div>@endif
        @if($errors->any())<div class="card text-rose-600 dark:text-rose-300" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        {{ $slot }}
    </main>
</div>
</body></html>
