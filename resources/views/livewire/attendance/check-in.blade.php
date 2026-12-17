<div style="display:flex;align-items:center">
    @if ($state === 'in')
        <button type="button" class="btn pri sm" wire:click="checkIn" data-tip="Check in now"><x-ic name="clock" :size="15" />Check In</button>
    @elseif ($state === 'out')
        <button type="button" class="btn sm" wire:click="checkOut" data-tip="Checked in at {{ $rec->check_in }}. Click to check out"><x-ic name="clock" :size="15" />Check Out</button>
    @elseif ($state === 'done')
        <span class="badge b-green" data-tip="In {{ $rec->check_in }}, out {{ $rec->check_out }}">Done For Today</span>
    @endif

    @if ($prompt && $state === 'in')
        <div class="ov" wire:key="ci-prompt"><div class="mdl">
            <div class="mh"><div class="mt"><h3>Check In</h3></div><button type="button" class="ibtn" wire:click="closePrompt"><x-ic name="x" /></button></div>
            <div class="mb"><div style="text-align:center;padding:4px 0 8px">
                <div style="font-size:40px;font-weight:700;letter-spacing:-1px">{{ $now }}</div>
                <div class="muted small" style="margin:4px 0 18px">{{ $late ? 'Arrival is after '.config('hr.attendance.latest').', so this will be marked Late.' : 'Flexible hours: arrive '.config('hr.attendance.earliest').'–'.config('hr.attendance.latest').' and work 8 hours.' }}</div>
                <button type="button" class="btn pri" style="width:100%;padding:12px" wire:click="checkIn"><x-ic name="clock" :size="16" />Check In Now</button>
                <button type="button" class="btn" style="width:100%;margin-top:8px" wire:click="closePrompt">Later</button>
            </div></div>
        </div></div>
    @endif

    @if ($earlyFrom)
        <div class="ov" wire:key="ci-early"><div class="mdl cf">
            <div class="mb"><h3>Check Out Early?</h3><div class="cft">You checked in at <b>{{ $rec?->check_in }}</b>, so you can leave from <b>{{ $earlyFrom }}</b>. If you leave now the day will be flagged <b>short</b> and HR decides what happens.</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="cancelEarly">Keep Working</button><button type="button" class="btn pri danger" wire:click="checkOut(true)">Check Out Now</button></div>
        </div></div>
    @endif
</div>
