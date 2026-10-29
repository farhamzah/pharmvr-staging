<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in · PharmVR Studio</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="studio min-h-screen bg-background font-sans text-text-primary">
    <main class="mx-auto grid min-h-screen max-w-6xl items-center gap-10 px-6 py-12 lg:grid-cols-2">
        <div class="max-w-lg">
            <p class="text-sm font-bold uppercase tracking-wider text-primary">PharmVR Studio</p>
            <h1 class="mt-5 text-4xl font-bold leading-tight tracking-tight">Learning operations for pharmacy education.</h1>
            <p class="mt-5 text-lg leading-relaxed text-text-secondary">Manage modules, review learner progress and inspect VR activity in one academic workspace.</p>
            <div class="mt-10 flex flex-wrap gap-2">
                <span class="studio-badge">Curriculum</span><span class="studio-badge">Assessment</span><span class="studio-badge">Simulation</span>
            </div>
        </div>
        <section class="studio-card w-full max-w-md p-8 lg:justify-self-end" aria-labelledby="sign-in-heading">
            <h2 id="sign-in-heading" class="text-2xl font-bold">Sign in</h2>
            <p class="mt-2 text-sm text-text-secondary">Use your authorized PharmVR account.</p>
            @if($errors->any())
                <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form action="{{ url('admin/login') }}" method="POST" class="mt-7 space-y-5">
                @csrf
                <label class="block text-sm font-semibold" for="email">Email address
                    <input id="email" class="studio-field mt-2 block w-full" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                </label>
                <label class="block text-sm font-semibold" for="password">Password
                    <input id="password" class="studio-field mt-2 block w-full" type="password" name="password" autocomplete="current-password" required>
                </label>
                <label class="flex items-center gap-2 text-sm text-text-secondary">
                    <input type="checkbox" name="remember" value="1" class="accent-primary"> Keep me signed in
                </label>
                <button type="submit" class="w-full rounded-xl bg-primary px-5 py-3 font-semibold text-white hover:bg-primary-dark">Sign in to Studio</button>
            </form>
        </section>
    </main>
</body>
</html>
