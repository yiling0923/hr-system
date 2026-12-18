@php $tone = ['Leave' => ['t-leave', 'calendar'], 'Medical Certificate' => ['t-iv', 'file'], 'Leave Notice' => ['t-iv', 'bell'], 'Claim' => ['t-iv', 'receipt'], 'Opening' => ['t-opening', 'briefcase'], 'Offer' => ['t-offer', 'userplus'], 'Probation' => ['t-prob', 'clock'], 'Interview' => ['t-iv', 'msg'], 'Pay Run' => ['t-offer', 'wallet'], 'Exit' => ['t-prob', 'clip']]; @endphp
@foreach ($rows as $i)
    @php [$tc, $ti] = $tone[$i['kind']] ?? ['t-leave', 'file']; $w = $i['who']; @endphp
    <div class="ibr">
        <span class="ibi {{ $tc }}" title="{{ $i['kind'] }}"><x-ic :name="$ti" :size="16" /></span>
        <div class="ibm" @if ($w) onclick="Livewire.dispatch('peek', { code: '{{ $w->code }}' })" @else onclick="location.href='{{ $i['url'] }}'" @endif><div class="t"><b>{{ $w?->name ?? $i['title'] }}</b> <span>· {{ $w ? $i['title'].' · ' : '' }}{{ $i['detail'] }}</span></div></div>
        <div class="ibw">@if ($i['when'])<span class="badge {{ $i['when'][1] }}">{{ $i['when'][0] }}</span>@endif</div>
        <div class="ibe">@if ($w)<button type="button" class="ibtn" onclick="Livewire.dispatch('peek', { code: '{{ $w->code }}' })" data-tip="View Details"><x-ic name="eye" :size="15" /></button>@endif</div>
        <div class="iba"><a class="ibtn ok" href="{{ $i['url'] }}" data-tip="{{ $i['bulk'] ? 'Decide' : ($i['step'] ?? 'Open') }}"><x-ic name="{{ $i['bulk'] ? 'check' : 'ext' }}" :size="15" /></a></div>
    </div>
@endforeach
