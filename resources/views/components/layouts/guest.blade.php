<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ ($title ?? null) ? $title.' · ' : '' }}{{ \App\Support\Company::product() }}</title>
        <link rel="stylesheet" href="{{ asset('css/hr.css').'?v='.filemtime(public_path('css/hr.css')) }}">
    @livewireStyles
</head>
<body>
<main class="main" style="max-width:1000px;margin:0 auto;padding:24px 16px">
    <div class="logo" style="padding:0 0 18px"><i>{{ \App\Support\Company::initials() }}</i><div>{{ \App\Support\Company::product() }}<small>{{ \App\Support\Company::tagline() }}</small></div></div>
    {{ $slot }}
</main>
<div id="toasts"></div>
<script src="{{ asset('js/hr.js').'?v='.filemtime(public_path('js/hr.js')) }}"></script>
@livewireScripts
</body>
</html>
