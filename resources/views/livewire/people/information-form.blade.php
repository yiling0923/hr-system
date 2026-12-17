@php
    $err = fn ($k) => $errors->has($k) ? 'bad' : '';
@endphp
<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ route('people.show', $e) }}"><x-ic name="back" :size="15" />Back</a></div>
    <div class="top"><div><h1>Employee Information Form</h1><p class="sub">{{ $e->name }} · {{ $e->code }}. @if ($submissionId)They filled this in and signed it online. Check it, correct anything, then accept it.@else Enter the details from the signed paper form, attach the scan, then save.@endif</p></div></div>

    <form wire:submit="save" class="ef" novalidate>

        @include('livewire.people._form-sections')

        @if ($submissionId)
            <div class="note blue" style="margin-top:16px"><x-ic name="check" :size="15" /> <span>Signed online. No paper scan is needed; the time and name they typed are kept.</span></div>
        @else
        <div class="card efc" style="margin-top:16px">
            <h3>IX. Signed Form</h3>
            <div class="muted small" style="margin:-4px 0 12px">Upload the scan of the signed paper form. PDF or photo, up to 10 MB.</div>
            <div class="fld"><label>{{ $hasForm ? 'Replace Signed Form (Optional)' : 'Scan Of The Signed Form' }}</label>
                <input type="file" wire:model="form" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                <div wire:loading wire:target="form" class="muted small">Uploading…</div>
                @error('form')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        @endif

        <div class="efbar">
            <span class="muted small">Required: address, date of birth, emergency contact, EPF and tax entries, bank and account, and the signed scan.</span>
            <span style="display:flex;gap:8px"><a class="btn" href="{{ route('people.show', $e) }}">Cancel</a>@if ($submissionId)<button type="button" class="btn" wire:click="openReturn">Return To Employee</button>@endif<button class="btn pri"><x-ic name="check" :size="15" />{{ $submissionId ? 'Accept Form' : 'Save Form' }}</button></span>
        </div>
    </form>

    @if ($returnOpen)
        <div class="ov" wire:key="ret"><form class="mdl" wire:submit="sendBack">
            <div class="mh"><div class="mt"><h3>Return To Employee</h3><div class="ms">A new private link is e-mailed with your note</div></div><button type="button" class="ibtn" wire:click="$set('returnOpen', false)"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>What Should They Correct</label><textarea wire:model="returnNote" rows="3"></textarea>@error('returnNote')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="$set('returnOpen', false)">Cancel</button><button class="btn pri">Return Form</button></div>
        </form></div>
    @endif
</div>
