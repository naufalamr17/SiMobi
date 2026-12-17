<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SiMobi · Staff access</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="grid lg:grid-cols-2 min-h-screen">
<section class="sky text-white p-7 sm:p-14 flex flex-col justify-between">
    <div class="brand"><b>✈︎</b> SiMobi</div>
    <div class="hidden lg:block">
        <div class="text-emerald-200 font-semibold text-sm tracking-widest uppercase">Corporate travel</div>
        <div class="text-6xl font-semibold tracking-tight leading-tight mt-5">System for<br>Integrated<br>Mobility<span class="text-emerald-300">.</span></div>
    </div>
    <div class="hidden lg:flex items-center gap-4 text-sm tracking-widest">MLP <div class="border-t border-dashed border-white/50 w-24"></div> EMAS</div>
</section>
<main class="w-full max-w-md mx-auto px-6 py-10 self-center">{{ $slot }}</main>
</body></html>
