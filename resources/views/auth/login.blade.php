<x-guest-layout>
    <div class="kicker">Staff access</div>
    <h1>Sign in to SiMobi</h1>
    <x-auth-session-status :status="session('status')" />
    <form method="post" action="{{ route('login') }}" class="space-y-5">
        @csrf
        <label>Work email<input name="email" type="email" required autofocus autocomplete="username" value="{{ old('email') }}"></label>
        <x-input-error :messages="$errors->get('email')" />
        <label>Password<input name="password" type="password" required autocomplete="current-password"></label>
        <div class="row justify-between text-sm">
            <label><input type="checkbox" name="remember" class="rounded mr-1"> Remember me</label>
            <a href="{{ route('password.request') }}">Forgot password?</a>
        </div>
        <button class="btn w-full">Sign in</button>
    </form>
    @if(config('services.microsoft.tenant') && config('services.microsoft.client_id') && config('services.microsoft.secret'))
        <a class="secondary w-full mt-4" href="{{ route('microsoft') }}">Continue with Microsoft</a>
    @endif
</x-guest-layout>
