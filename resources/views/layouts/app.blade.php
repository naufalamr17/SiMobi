<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<title>SiMobi · Travel desk</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="app-shell" x-data="{open:false}" @keydown.escape.window="open=false">
<div class="app-workspace">
<header class="topbar">
    <div class="topbar-inner">
        <div class="topbar-main">
            <a class="brand" href="{{ route('dashboard') }}">
                <b aria-hidden="true"><svg viewBox="0 0 24 24" width="21" height="21" fill="currentColor"><path d="M22 12c0-1-.8-1.8-1.8-1.8H15L8.2 2H5.5l4 8.2H5.1L2.7 7.5H1l1.5 4.5L1 16.5h1.7l2.4-2.7h4.4l-4 8.2h2.7l6.8-8.2h5.2c1 0 1.8-.8 1.8-1.8Z"/></svg></b>
                <span>SiMobi</span>
            </a>
            <nav id="app-navigation" class="app-nav" aria-label="Main navigation" x-cloak :class="open ? 'is-open' : ''">
                @php
                    $policy = app(App\Policies\CompanyPolicy::class);
                    $canSubmit = $companies->contains(fn($scope) => $policy->allows($scope,'submit'));
                    $canWork = $companies->contains(fn($scope) => collect(['approve','issue','actual','admin'])->contains(fn($ability) => $policy->allows($scope,$ability)));
                    $canViewRecords = $canSubmit || $canWork || $companies->contains(fn($scope) => $policy->allows($scope,'reports'));
                @endphp
                @foreach(['dashboard'=>'Dashboard','trips.index'=>'Requests','tasks.index'=>'Tasks','changes.index'=>'Changes','records.index'=>'Travel records'] as $route=>$label)
                    @continue(in_array($route,['trips.index','changes.index']) && !$canSubmit)
                    @continue($route==='tasks.index' && !$canWork)
                    @continue($route==='records.index' && !$canViewRecords)
                    @if(Route::has($route))
                        <a href="{{ route($route) }}" @if(request()->routeIs($route) && !($route==='tasks.index' && request('status')==='pending')) aria-current="page" @endif>{{ $label }}</a>
                    @endif
                    @if($route==='tasks.index' && $companies->contains(fn($scope)=>in_array('approve',$scope->permissions) && $scope->linked))
                        <a href="{{ route('tasks.index',['status'=>'pending']) }}" @if(request()->routeIs('tasks.index') && request('status')==='pending') aria-current="page" @endif>Approvals</a>
                    @endif
                @endforeach

                <details class="nav-dropdown-menu" name="main-navigation-dropdown" @click.outside="$el.open=false" @keydown.escape="$el.open=false">
                    <summary>Modules</summary>
                    <div class="nav-dropdown">
                        @if($canViewRecords)
                        @foreach(['STPD'=>'Surat Tugas','FPD'=>'FPD','Hotel'=>'Hotel','Flight'=>'Ticket Request','Rail'=>'Train Request'] as $type=>$label)
                            <a href="{{ route('records.index',['type'=>$type]) }}">{{ $label }}</a>
                        @endforeach
                        @endif
                        @if($companies->contains(fn($company)=>in_array('docs',$company->permissions)))
                            <a href="{{ route('api.documentation') }}">API documentation</a>
                        @endif
                        @if(auth()->user()->can_create_company || $hasDeletedCompanies || $companies->contains(fn($company)=>in_array('admin',$company->permissions)))
                            <a href="{{ route('companies.index') }}">Manage Companies</a>
                        @endif
                    </div>
                </details>
                @if($companies->isNotEmpty() || $hasDeletedCompanies)
                    <details class="nav-dropdown-menu" name="main-navigation-dropdown" @click.outside="$el.open=false" @keydown.escape="$el.open=false">
                        <summary>Workspace</summary>
                        <div class="nav-dropdown">

                            @if($companies->contains(fn($scope) => $policy->allows($scope,'admin') && in_array('*',$scope->branches)))
                                <a href="{{ route('workspace.users.index') }}">User management</a>
                            @endif
                            @if($companies->contains(fn($scope) => $policy->allows($scope,'maintain')))
                                <a href="{{ route('employees.index') }}">Employees</a>
                            @endif
                            @if($hasDeletedCompanies || $companies->contains(fn($scope) => $policy->allows($scope,'admin') && in_array('*',$scope->branches)))
                                <a href="{{ route('history.index') }}">Activity log &amp; restore</a>
                            @endif
                            @foreach($companies as $scope)
                                @continue(!$policy->allows($scope,'admin') && !$policy->allows($scope,'maintain') && !$policy->allows($scope,'reports'))
                                <section class="nav-company">
                                    <div class="nav-dropdown-heading">{{ $scope->code }}</div>
                                    @foreach(['rules.index'=>['admin','Travel rules'],'roster.index'=>['maintain','Actual Roster'],'reports.index'=>['reports','Reports & RAB']] as $route=>[$grant,$label])
                                        @if(Route::has($route) && app(App\Policies\CompanyPolicy::class)->allows($scope,$grant))
                                            <a href="{{ route($route,$scope->id) }}">{{ $label }}</a>
                                        @endif
                                    @endforeach
                                </section>
                            @endforeach
                        </div>
                    </details>
                @endif
            </nav>
            <button class="menu-toggle" type="button" @click="open=!open" :aria-expanded="open" aria-controls="app-navigation">
                <span class="sr-only">Menu</span>
                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2 5h16M2 10h16M2 15h16"/></svg>
            </button>
            <div class="account-tools">
                {{ $action ?? '' }}
                <a href="{{ route('notices.index') }}" aria-label="Notifications, {{ $unreadNotices }} unread" title="Notifications" class="relative p-1 text-gray-700">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 10a7 7 0 0 1 14 0c0 5 2 6 2 7H3c0-1 2-2 2-7M10 21h4"/>
                    </svg>
                    @if($unreadNotices)<span class="absolute -top-1 -right-1 rounded-full bg-green-700 px-1 text-[10px] text-white">{{ min(99,$unreadNotices) }}{{ $unreadNotices>99?'+':'' }}</span>@endif
                </a>
                <details class="account-menu" name="main-navigation-dropdown" @click.outside="$el.open=false" @keydown.escape="$el.open=false">
                    <summary class="account-avatar" aria-label="Account for {{ auth()->user()->name }}">
                        {{ Str::upper(Str::substr(auth()->user()->name, 0, 1)) }}
                    </summary>
                    <div class="nav-dropdown">
                        <strong>{{ auth()->user()->name }}</strong>
                        <a href="{{ route('profile.edit') }}">Profile</a>
                        <form method="post" action="{{ route('logout') }}">
                            @csrf
                            <button class="signout-button" type="submit">Sign out</button>
                        </form>
                    </div>
                </details>
            </div>
        </div>
    </div>
</header>
<main @class(['page-container', 'dashboard-page' => request()->routeIs('dashboard')])>
    @if(session('notice'))<div role="status" class="flash-notice">{{ session('notice') }}</div>@endif
    @if($errors->any())<div class="card text-rose-600 dark:text-rose-300" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    {{ $slot }}
</main>
@include('layouts.footer')
</div>
</body></html>
