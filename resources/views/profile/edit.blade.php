<x-app-layout>
    <h1>My Profile</h1>
    <div class="card"><h2>{{ $user->name }}</h2><p>{{ $user->email }}</p></div>
    @includeIf('changes.profile')
    <div class="card max-w-xl">@include('profile.partials.update-password-form')</div>
</x-app-layout>
