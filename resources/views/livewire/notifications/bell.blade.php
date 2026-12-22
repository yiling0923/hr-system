<div style="position:relative" wire:poll.10s="check">
    <button type="button" class="ibtn" wire:click="toggle" data-tip="Notifications" style="position:relative"><x-ic name="bell" />@if ($badge)<span class="nbadge">{{ $badge > 9 ? '9+' : $badge }}</span>@endif</button>
    @if ($open)
        @php
            $icons = ['Claim' => ['receipt', 'i2'], 'Leave' => ['calendar', 'i1'], 'Interview' => ['briefcase', 'i4'], 'Probation' => ['hourglass', 'i4'], 'Exit' => ['userplus', 'i2']];
            $rows = collect();
            foreach ($waiting as $i) {
                $t = $i['at'] ?? null;
                $rows->push(['type' => 'w', 'i' => $i, 'time' => $t, 'new' => $t && $since && $t->gt($since)]);
            }
            foreach ($about as $a) {
                $rows->push(['type' => 'a', 'a' => $a, 'time' => $a->created_at, 'new' => $since === null || $a->created_at->gt($since)]);
            }
            $new = $rows->where('new', true)->sortByDesc(fn ($r) => $r['time']?->timestamp ?? 0)->values();
            $earlier = $rows->where('new', false)->sortByDesc(fn ($r) => $r['time']?->timestamp ?? 0)->values();
            $shown = $earlier->take(max(0, 7 - $new->count()));
            $hidden = $earlier->count() - $shown->count();
        @endphp
        <div class="pop npop ntf" wire:click.outside="close">
            <div class="ntf-h"><h4>Notifications</h4>
                <span class="ntf-r">
                    <button type="button" class="ibtn" data-snd="toggle" data-tip="Sound For New Alerts" wire:ignore><span class="snd-on"><x-ic name="bellring" :size="16" /></span><span class="snd-off"><x-ic name="belloff" :size="16" /></span></button>
                    <a class="btn sm" href="{{ route('approvals') }}">Open All</a>
                </span>
            </div>
            @foreach ([['New', $new], ['Earlier', $shown]] as [$label, $list])
                @if ($list->isNotEmpty())
                    <div class="ntf-s">{{ $label }} <span>{{ $label === 'Earlier' ? $earlier->count() : $list->count() }}</span></div>
                    @foreach ($list as $r)
                        @if ($r['type'] === 'w')
                            @php $i = $r['i']; [$ic, $cl] = $icons[$i['kind']] ?? ['inbox', 'i1']; @endphp
                            <div class="ntf-r1" wire:key="nw{{ $i['key'] }}">
                                <span class="ntf-i {{ $cl }}"><x-ic :name="$ic" :size="16" /></span>
                                <div class="ntf-t"><b>{{ $i['who'] ? $i['who']->name.' · ' : '' }}{{ \Illuminate\Support\Str::limit($i['title'], 40) }}</b><small>{{ \Illuminate\Support\Str::limit($i['detail'], 56) }}</small>
                                    @if ($r['new'])<div class="ntf-a"><a class="btn sm ok" href="{{ $i['url'] }}">Review</a>@if ($i['who'])<button type="button" class="btn sm" wire:click="$dispatch('peek', { code: '{{ $i['who']->code }}' })">Profile</button>@endif</div>@endif</div>
                                @if ($r['new'])<i class="ndot"></i>@endif<span class="ntf-w">{{ $r['time'] ? $r['time']->diffForHumans(null, true, true) : '' }}</span>
                            </div>
                        @else
                            @php $a = $r['a']; $bad = preg_match('/reject|not acceptable/i', $a->action); @endphp
                            <div class="ntf-r1" wire:key="na{{ $a->id }}" title="{{ \App\Livewire\Notifications\Bell::tidy($a->detail ?: (string) $a->target, $me->name) }}">
                                <span class="ntf-i {{ $bad ? 'i5' : 'i3' }}"><x-ic :name="$bad ? 'x' : 'check'" :size="16" /></span>
                                <div class="ntf-t"><b>{{ $a->action }}</b><small style="white-space:normal">{{ \Illuminate\Support\Str::limit(\App\Livewire\Notifications\Bell::tidy($a->detail ?: (string) $a->target, $me->name), 80) }}</small></div>
                                @if ($r['new'])<i class="ndot"></i>@endif<span class="ntf-w">{{ $a->created_at->diffForHumans(null, true, true) }}</span>
                            </div>
                        @endif
                    @endforeach
                @endif
            @endforeach
            @if ($rows->isEmpty())<div class="empty">All caught up.</div>@endif
            <div class="ntf-f"><a href="{{ route('approvals') }}">{{ $hidden > 0 ? '+ '.$hidden.' more' : 'Open the approvals list' }}</a><button type="button" wire:click="markSeen">Mark all as seen</button></div>
        </div>
    @endif
</div>
