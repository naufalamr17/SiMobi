<x-app-layout>
    <h1>My Profile</h1>
    <div class="card"><h2>{{ $user->name }}</h2><p>{{ $user->email }}</p></div>
    @foreach($profiles as $code=>$employee)
        @include('change-form',['companyCode'=>$code,'source'=>$employee,'type'=>'employee','values'=>(array)$employee])
    @endforeach
    <div class="card max-w-xl">@include('profile.partials.update-password-form')</div>
</x-app-layout>
