<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ ($title ?? null) ? $title.' · ' : '' }}{{ \App\Support\Company::product() }}</title>
    <script>try{if(localStorage.getItem('ln-hr-rail')==='1')document.documentElement.dataset.rail='1'}catch(e){}</script>
    <link rel="stylesheet" href="{{ asset('css/hr.css').'?v='.filemtime(public_path('css/hr.css')) }}">
    @livewireStyles
</head>
<body>
@php $me = auth()->user()->employee; $badges = \App\Support\Nav::badges($me); @endphp
<div class="navbk" id="navbk"></div>
<div class="layout" id="layout">
    <aside class="side" id="side">
        <div class="logo"><i>{{ \App\Support\Company::initials() }}</i><div>{{ \App\Support\Company::product() }}<small>{{ \App\Support\Company::tagline() }}</small></div></div>
        <nav class="nav">
            @foreach (\App\Support\Nav::for($me) as $group)
                <div class="ng">{{ $group['group'] }}</div>
                @foreach ($group['items'] as $i)
                    <a href="{{ route($i['route'], $i['params'] ?? []) }}" class="{{ \App\Support\Nav::active($i) ? 'on' : '' }}" title="{{ $i['label'] }}"><x-ic :name="$i['icon']" /><span>{{ $i['label'] }}</span>@if (($badges[$i['route']] ?? 0) > 0)<em class="nb" style="font-style:normal">{{ $badges[$i['route']] }}</em>@endif</a>
                @endforeach
            @endforeach
        </nav>
    </aside>
    <div class="mainwrap">
        <header class="bar">
            <button type="button" class="ibtn" id="railBtn" data-tip="Collapse Sidebar"><x-ic name="menu" /></button>
            <div class="srch" id="palBtn" role="button" tabindex="0"><x-ic name="search" /><span>Search people, candidates, documents…</span><kbd>Ctrl K</kbd></div>
            <div style="flex:1"></div>
            @unless ($me->isSystem())<livewire:attendance.check-in />@endunless
            <livewire:notifications.bell />
            <div class="me" id="meBtn">
                <x-avatar :employee="$me" />
                <div><b>{{ $me->name }}</b><small>{{ $me->roleLabel() }}</small></div>
            </div>
            <div class="pop" id="mePop" style="display:none;width:300px">
                <div style="display:flex;gap:10px;align-items:center;margin-bottom:14px">
                    <x-avatar :employee="$me" />
                    <div><b>{{ $me->name }}</b><div class="small muted">{{ $me->roleLabel() }} · {{ $me->department->name }}</div></div>
                </div>
                @unless ($me->isSystem())<a class="pm" href="{{ route('people.show', $me) }}" style="display:flex"><x-ic name="users" /> My Profile</a>@endunless
                <a class="pm" href="{{ route('account.password') }}" style="display:flex"><x-ic name="shield" /> Change Password</a>
                <form method="post" action="{{ route('logout') }}">@csrf
                    <button class="pm" style="width:100%;text-align:left"><x-ic name="logout" /> Sign Out</button>
                </form>
            </div>
        </header>
        <main class="main">
            {{ $slot }}
        </main>
    </div>
</div>
<livewire:people.drawer />
<livewire:search />
<div id="toasts">@if (session('status'))<div class="toast" role="status"><x-ic name="check" :size="16" />{{ session('status') }}</div>@endif</div>
<script src="{{ asset('js/hr.js').'?v='.filemtime(public_path('js/hr.js')) }}"></script>
@livewireScripts
</body>
</html>
