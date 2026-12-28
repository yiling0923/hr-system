<div style="display:flex;align-items:center">
    @if ($state === 'in')
        <button type="button" class="btn pri sm" wire:click="openPopup" data-tip="Check in now"><x-ic name="clock" :size="15" />Check In</button>
    @elseif ($state === 'out')
        <button type="button" class="btn sm" wire:click="checkOut" data-tip="Checked in at {{ $rec->check_in }}. Click to check out"><x-ic name="clock" :size="15" />Check Out</button>
    @elseif ($state === 'done')
        <span class="badge b-green" data-tip="In {{ $rec->check_in }}, out {{ $rec->check_out }}">Done For Today</span>
    @endif

    @if (($prompt || $popup) && $state === 'in')
        <div class="ov" wire:key="ci-prompt"><div class="mdl ci" x-data="window.ciLoc({{ $nowMs }}, {{ $tzMin }}, {{ $needLoc ? 'true' : 'false' }})" x-init="start()">
            <div class="mh"><div class="mt"><h3>Check In</h3></div><button type="button" class="ibtn" wire:click="closePrompt"><x-ic name="x" /></button></div>
            <div class="mb"><div class="ci-body">
                <div class="ci-time" x-text="clock">{{ $now }}</div>
                <div class="ci-date" x-text="date">{{ now()->format('l, j M Y') }}</div>
                <div class="ci-note {{ $late ? 'late' : '' }}">{{ $late ? 'Arrival is after '.config('hr.attendance.latest').', so this will be marked Late.' : 'Flexible hours: arrive '.config('hr.attendance.earliest').'–'.config('hr.attendance.latest').' and work 8 hours.' }}</div>

                <div class="ci-loc" :class="st">
                    <span class="ci-ic"><x-ic name="pin" :size="18" /></span>
                    <div class="ci-lt">
                        <b x-text="title">Finding your location…</b>
                        <small x-text="sub">Allow location when your browser asks.</small>
                    </div>
                    <button type="button" class="btn sm" x-show="st === 'denied' || st === 'error'" x-on:click="start()">Try Again</button>
                </div>

                <button type="button" class="btn pri ci-go" x-bind:disabled="busy || (need && st !== 'ok')" x-on:click="go($wire)"><x-ic name="clock" :size="16" /><span x-text="busy ? 'Checking in…' : (st === 'ok' || !need ? 'Check In Now' : 'Waiting For Location')">Check In Now</span></button>
                <button type="button" class="btn ci-skip" x-show="!need && st !== 'ok' && st !== 'finding'" x-on:click="go($wire)">Check In Without Location</button>
                <button type="button" class="btn ci-later" wire:click="closePrompt">Later</button>
                <div class="ci-priv"><x-ic name="shield" :size="12" /> Your location is saved only with this check-in. HR, the GM and the CEO can see it.</div>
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
