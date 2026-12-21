<div>
@if (! $valid)
    <div class="card" style="max-width:560px"><h2 style="margin-top:0">This Link Is Not Valid</h2><p class="muted">It may have expired, been replaced by a newer one, or the form is already finished. Please ask HR to send you a new link.</p></div>
@elseif ($locked)
    <div class="card" style="max-width:560px"><h2 style="margin-top:0">Thank You, {{ explode(' ', $e->name)[0] }}</h2>
        <p>Your form was signed and handed in{{ $s->signed_at ? ' on '.$s->signed_at->format('j M y, H:i') : '' }}. HR will check it. If anything needs changing, you will get another e-mail.</p></div>
@else
    <div class="top"><div><h1>Employee Information Form</h1><p class="sub">{{ $e->name }} · {{ $e->code }}. Fill in what you can, press Save Draft to come back later, and sign at the end.</p></div></div>
    @if ($s->status === 'Returned' && $s->return_note)<div class="note" style="margin-bottom:14px"><x-ic name="alert" :size="15" /> <span><b>HR asked you to correct:</b> {{ $s->return_note }}</span></div>@endif
    @if ($notice)<div class="note blue" style="margin-bottom:14px">{{ $notice }}</div>@endif
    <form wire:submit="submit" class="ef" novalidate>
        <div class="card efc" style="margin-bottom:16px">
            <h3>Profile Picture (Optional)</h3>
            <div class="muted small" style="margin:-4px 0 12px">A clear photo of your face. JPG, PNG or WebP, up to 3 MB. It is used as your picture in the system.</div>
            <div style="display:flex;align-items:center;gap:12px">
                @if ($photo && ! $errors->has('photo'))<img src="{{ $photo->temporaryUrl() }}" class="av lg" style="object-fit:cover" alt="">@endif
                <div class="fld" style="max-width:420px;margin:0"><input type="file" wire:model="photo" accept=".jpg,.jpeg,.png,.webp" style="height:auto;padding:6px">
                    <div wire:loading wire:target="photo" class="muted small">Uploading…</div>
                    @if ($photo_pending && ! $photo)<div class="muted small">A picture is already uploaded. Choose another file to replace it.</div>@endif
                    @error('photo')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>
        @include('livewire.people._form-sections')

        <div class="card efc" style="margin-top:16px">
            <h3>IX. Sign</h3>
            <div class="muted small" style="margin:-4px 0 12px">Typing your full name here is your signature. HR keeps the time you signed.</div>
            <div class="fld" style="max-width:420px"><label>Type Your Full Name: {{ $e->name }}<span class="req">*</span></label><input wire:model="signed_name" autocomplete="off" class="{{ $errors->has('signed_name') ? 'bad' : '' }}">@error('signed_name')<div class="ferr">{{ $message }}</div>@enderror</div>
            <label class="chk"><input type="checkbox" wire:model="agree"> <span class="small">I confirm that the information above is true and complete, and I will tell HR of any change.</span></label>@error('agree')<div class="ferr">{{ $message }}</div>@enderror
        </div>
        <div class="efbar">
            <span class="muted small">Required: address, date of birth, emergency contact, EPF and tax entries, bank and account, and your signature.</span>
            <span style="display:flex;gap:8px"><button type="button" class="btn" wire:click="saveDraft">Save Draft</button><button class="btn pri"><x-ic name="check" :size="15" />Sign And Submit</button></span>
        </div>
    </form>
@endif
</div>
