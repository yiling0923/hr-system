<div class="pe {{ $mode === 'text' ? 'pe-text' : '' }}">
    @if ($mode !== 'text')
        <div class="pe-h"><h3 style="margin:0">{{ $heading }}</h3>@if ($hr && ! $editing)<button type="button" class="ibtn" wire:click="edit" data-tip="Edit Wording"><x-ic name="edit" :size="15" /></button>@endif</div>
    @endif

    @if ($editing)
        <div class="pe-edit">
            @if ($vars)<div class="small muted" style="margin-bottom:8px">Type {{ collect(array_keys($vars))->map(fn ($k) => '{'.$k.'}')->join(', ') }} to show the current number. Put **two stars** around a word to make it bold.</div>@endif
            @foreach ($draft as $i => $d)
                <div class="pe-row" wire:key="pe{{ $i }}">
                    @if ($mode === 'titled')<input wire:model="draft.{{ $i }}.t" maxlength="90" placeholder="Heading">@endif
                    <textarea wire:model="draft.{{ $i }}.x" rows="{{ $mode === 'text' ? 3 : 2 }}" maxlength="700" placeholder="Wording"></textarea>
                    @if ($mode !== 'text')<button type="button" class="ibtn no" wire:click="removeItem({{ $i }})" data-tip="Remove"><x-ic name="trash" :size="14" /></button>@endif
                </div>
                @error("draft.$i.x")<div class="ferr">{{ $message }}</div>@enderror @error("draft.$i.t")<div class="ferr">{{ $message }}</div>@enderror
            @endforeach
            @error('draft')<div class="ferr">{{ $message }}</div>@enderror
            <div class="pe-act">
                @if ($mode !== 'text')<button type="button" class="btn sm" wire:click="addItem"><x-ic name="plus" :size="14" />Add Point</button>@endif
                @if ($custom)<button type="button" class="btn sm" wire:click="restore" wire:confirm="Go back to the original wording?">Restore Original Wording</button>@endif
                <span style="flex:1"></span>
                <button type="button" class="btn sm" wire:click="cancel">Cancel</button>
                <button type="button" class="btn pri sm" wire:click="save">Save</button>
            </div>
        </div>
    @elseif ($mode === 'titled')
        @foreach ($items as $i => $it)
            <div class="li" style="align-items:flex-start;gap:12px"><span class="badge b-blue" style="min-width:26px;justify-content:center">{{ $i + 1 }}</span><div class="t"><b>{!! \App\Support\PolicyText::html($it['t'] ?? '', $vars) !!}</b><span style="display:block;font-size:13px;color:var(--muted,#6b7280)">{!! \App\Support\PolicyText::html($it['x'], $vars) !!}</span></div></div>
        @endforeach
    @elseif ($mode === 'text')
        <span class="pe-note">{!! \App\Support\PolicyText::html($items[0]['x'] ?? '', $vars) !!}</span>@if ($hr)<button type="button" class="ibtn pe-pen" wire:click="edit" data-tip="Edit Note"><x-ic name="edit" :size="13" /></button>@endif
    @else
        <ol class="pol">@foreach ($items as $it)<li>{!! \App\Support\PolicyText::html($it['x'], $vars) !!}</li>@endforeach</ol>
    @endif
</div>
