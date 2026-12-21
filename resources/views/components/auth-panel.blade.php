@props(['title', 'items'])
<div class="lgp">
    <div class="logo" style="color:#fff;padding:0"><i>LN</i><div>LN HR<small style="color:#fff;opacity:.75">Worldwide Resources</small></div></div>
    <div class="lg6-mid">
        <h1>{!! $title !!}</h1>
        <ul class="lg6-l">
            @foreach ($items as $t)
                <li><span><x-ic name="check" :size="16" /></span>{{ $t }}</li>
            @endforeach
        </ul>
    </div>
    <div class="lgx">LN Worldwide Resources · Internal Use Only</div>
</div>
