<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow, noarchive">
        <title inertia>{{ config('app.name', 'Enterprise HRMS') }}</title>
        @if (auth()->check())
            @routes
        @else
            @routes(['login', 'login.store', 'sso.redirect', 'sso.callback', 'mfa.challenge', 'mfa.verify', 'offer.public.show', 'offer.public.submit', 'offer.public.pdf', 'offer.intake.show', 'offer.intake.submit'])
        @endif
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-background text-foreground">
        @inertia
    </body>
</html>
