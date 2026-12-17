<div style="position:relative" wire:poll.60s>
    <button type="button" class="ibtn" wire:click="toggle" data-tip="Notifications" style="position:relative"><x-ic name="bell" />@if ($badge)<span class="nbadge">{{ $badge > 9 ? '9+' : $badge }}</span>@endif</button>
    @if ($open)
        <div class="pop" style="width:340px;top:46px;right:-10px" wire:click.outside="close">
            <h4>Waiting For You</h4>
            @if ($waiting->isEmpty())<p class="muted small" style="margin:0 0 10px">Nothing is waiting for you.</p>
            @else
                @foreach ($waiting->groupBy('kind') as $k => $items)<div class="nrow"><span>{{ $k }}</span><b>{{ $items->count() }}</b></div>@endforeach
                <a class="btn sm pri" href="{{ route('approvals') }}" style="margin:8px 0 12px;display:inline-flex">Open Approvals</a>
            @endif
            <h4>About You</h4>
            @forelse ($about as $a)
                <div class="nrow" style="align-items:flex-start;flex-direction:column;gap:1px">
                    <span><b>{{ $a->action }}</b> @if ($since === null || $a->created_at->gt($since))<i class="ndot"></i>@endif</span>
                    <span class="muted small">{{ \Illuminate\Support\Str::limit($a->detail ?: $a->target, 70) }} · {{ $a->created_at->diffForHumans() }}</span>
                </div>
            @empty
                <p class="muted small" style="margin:0">Nothing new in the last 30 days.</p>
            @endforelse
        </div>
    @endif
</div>
