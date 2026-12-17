<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ ($title ?? null) ? $title.' · ' : '' }}LN HR</title>
    <script>try{var t=localStorage.getItem('ln-hr-theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
    @livewireStyles
</head>
<body>
<main class="main" style="max-width:1000px;margin:0 auto;padding:24px 16px">
    <div class="logo" style="padding:0 0 18px"><i>LN</i><div>LN HR<small>Worldwide Resources</small></div></div>
    {{ $slot }}
</main>
<div id="toasts"></div>
<script src="{{ asset('js/hr.js') }}"></script>
@livewireScripts
</body>
</html>
