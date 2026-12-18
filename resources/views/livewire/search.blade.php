<div>
@if ($open)
    <div class="ov top" wire:click.self="close" wire:keydown.escape.window="close">
        <div class="pal">
            <input type="text" placeholder="Search people, candidates, documents, pages…" autocomplete="off" wire:model.live.debounce.200ms="q" x-init="$el.focus()"
                   wire:keydown.arrow-down.prevent="move(1)" wire:keydown.arrow-up.prevent="move(-1)" wire:keydown.enter.prevent="runSelected">
            <div class="res">
                @php $last = null; @endphp
                @forelse ($results as $i => $r)
                    @if ($r['group'] !== $last)<div class="gl">{{ $r['group'] }}</div>@php $last = $r['group']; @endphp @endif
                    <div class="it {{ $i === $sel ? 'on' : '' }}" wire:click="run({{ $i }})" wire:key="pr-{{ $i }}-{{ $r['arg'] }}">
                        @if (isset($r['person']))<x-avatar :employee="$r['person']" class="sm" />@else<x-ic :name="$r['icon']" :size="16" />@endif
                        <b>{{ $r['label'] }}</b><small>{{ $r['sub'] }}</small>
                    </div>
                @empty
                    <div class="empty">No results</div>
                @endforelse
            </div>
            <div class="palf"><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>Enter</kbd> open</span><span><kbd>Esc</kbd> close</span></div>
        </div>
    </div>
@endif
</div>
