<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'AIT ERP v.12.19.1500') }}</title>

        <!-- Favicon -->
        <link rel="icon" type="image/x-icon" href="/uploads/core/favicon_1791887901.ico">

        <!-- Google Fonts Multi-Family Load (10 Curated Modern Fonts) -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..800;1,9..40,400..800&family=Fira+Code:wght@400;500;600;700&family=Inter:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&family=Outfit:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

        <!-- Scripts & Styles -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="antialiased min-h-full bg-slate-50 text-slate-800 selection:bg-teal-500 selection:text-white"
          data-theme="{{ session('user_theme', auth()->user()?->theme_preference ?? \App\Models\SysCompanySetting::get('default_theme', 'teal')) }}"
          data-font="{{ session('user_font', auth()->user()?->font_preference ?? \App\Models\SysCompanySetting::get('default_font', 'plus-jakarta')) }}">
        @inertia
    </body>
</html>
