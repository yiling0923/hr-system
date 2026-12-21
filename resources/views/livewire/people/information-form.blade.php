@php
    $err = fn ($k) => $errors->has($k) ? 'bad' : '';
@endphp
<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ route('people.show', $e) }}"><x-ic name="back" :size="15" />Back</a></div>
    <div class="top"><div><h1>Employee Information Form</h1><p class="sub">{{ $e->name }} · {{ $e->code }}. @if ($submissionId)They filled this in and signed it online. Check it, correct anything, then accept it.@else Enter the details from the signed paper form, attach the scan, then save. Every change is saved in the audit history.@endif</p></div>
        <div style="display:flex;gap:8px">@if (\App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists())<a class="btn sm" href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="14" />Blank Form</a>@endif</div></div>

    <form wire:submit="save" class="ef" novalidate>

        <div style="margin-bottom:16px">
        <div class="card efc">
            <h3>Employment And Contact</h3>
            <div class="muted small" style="margin:-4px 0 12px">Work e-mail (the company address, set up with the laptop and accounts), personal e-mail, phone, team, ID number and monthly salary.</div>
            <div class="fgrid fg3">
                <div class="fld"><label>Full Name<span class="req">*</span></label><input wire:model.blur="name" class="{{ $err('name') }}">@error('name')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Work E-mail</label><input wire:model.blur="work_email" type="email" placeholder="name@company" class="{{ $err('work_email') }}">@error('work_email')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Personal E-mail</label><input wire:model.blur="personal_email" type="email" class="{{ $err('personal_email') }}">@error('personal_email')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Phone</label><input wire:model.blur="phone" placeholder="012-3456789" class="{{ $err('phone') }}">@error('phone')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Team</label><input wire:model.blur="team" class="{{ $err('team') }}">@error('team')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>ID Type<span class="req">*</span></label><select wire:model.live="id_type"><option value="ic">Malaysian IC</option><option value="passport">Passport</option></select></div>
                <div class="fld"><label>{{ $id_type === 'passport' ? 'Passport Number' : 'IC Number' }}</label><input wire:model.blur="id_number" placeholder="{{ $id_type === 'passport' ? 'e.g. A12345678' : 'e.g. 900101-14-5566' }}" class="{{ $err('id_number') }}">@error('id_number')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Monthly Salary (RM)<span class="req">*</span></label><input wire:model.blur="salary" inputmode="decimal" class="{{ $err('salary') }}">@error('salary')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Profile Picture</label>
                    <div style="display:flex;align-items:center;gap:10px">
                        @if ($photo)<img src="{{ $photo->temporaryUrl() }}" class="av lg" style="object-fit:cover" alt="">@else<x-avatar :employee="$e" class="lg" />@endif
                        <div style="flex:1;min-width:0"><input type="file" wire:model="photo" accept=".jpg,.jpeg,.png,.webp" style="height:auto;padding:6px">
                            @if ($e->photo_path && ! $photo)<label class="chk" style="margin-top:4px"><input type="checkbox" wire:model="removePhoto"> <span class="small">Remove current picture</span></label>@endif</div>
                    </div>
                    @if ($photo_pending && ! $photo)<div class="muted small">The employee uploaded a picture. It is used when you save.</div>@endif
                    <div wire:loading wire:target="photo" class="muted small">Uploading…</div>@error('photo')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>
        </div>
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
