<div style="position:relative" wire:poll.10s="check">
    <button type="button" class="ibtn sndbtn" data-snd="toggle" data-tip="Sound For New Alerts" wire:ignore><span class="snd-on"><x-ic name="volume" /></span><span class="snd-off"><x-ic name="mute" /></span></button>
    <button type="button" class="ibtn" wire:click="toggle" data-tip="Approvals" style="position:relative"><x-ic name="bell" />@if ($badge)<span class="nbadge">{{ $badge > 9 ? '9+' : $badge }}</span>@endif</button>
    @if ($open)
        <div class="pop npop" style="width:340px;top:46px;right:-10px" wire:click.outside="close">
            <div style="display:flex;justify-content:space-between;align-items:center"><h4>Approvals ({{ $waiting->count() }})</h4><a class="btn sm" href="{{ route('approvals') }}">Open All</a></div>
            @forelse ($waiting->take(5) as $i)
                @if ($i['who'])
                    <div class="pm" wire:click="$dispatch('peek', { code: '{{ $i['who']->code }}' })" style="cursor:pointer"><x-avatar :employee="$i['who']" class="sm" /><div style="min-width:0"><b style="display:block">{{ $i['who']->name }}</b><small class="muted">{{ \Illuminate\Support\Str::limit($i['title'].' · '.$i['detail'], 48) }}</small></div></div>
                @else
                    <a class="pm" href="{{ $i['url'] }}"><span class="av sm" style="background:var(--pri-l);color:var(--pri)">{{ strtoupper(mb_substr($i['title'], 0, 1)) }}</span><div style="min-width:0"><b style="display:block">{{ \Illuminate\Support\Str::limit($i['title'], 40) }}</b><small class="muted">{{ \Illuminate\Support\Str::limit($i['detail'], 48) }}</small></div></a>
                @endif
            @empty
                <div class="empty">All caught up.</div>
            @endforelse
            <h4>About You</h4>
            @forelse ($about as $a)
                <div class="nrow" style="align-items:flex-start;flex-direction:column;gap:1px">
                    <span><b>{{ $a->action }}</b> @if ($since === null || $a->created_at->gt($since))<i class="ndot"></i>@endif</span>
                    <span class="muted small">{{ \Illuminate\Support\Str::limit(\App\Livewire\Notifications\Bell::tidy($a->detail ?: (string) $a->target, $me->name), 70) }} · {{ $a->created_at->diffForHumans() }}</span>
                </div>
            @empty
                <p class="muted small" style="margin:0">Nothing new in the last 30 days.</p>
            @endforelse
        </div>
    @endif
</div>
