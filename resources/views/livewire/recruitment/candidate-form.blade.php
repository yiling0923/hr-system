<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ $candidate ? route('candidates.show', $candidate) : route('recruitment') }}"><x-ic name="back" :size="15" />Back</a></div>
    <div class="top"><div><h1>{{ $isNew ? 'Add Candidate' : 'Edit Candidate' }}</h1><p class="sub">{{ $isNew ? 'Saved to the recruitment pipeline as Applied.' : $candidate->name.' · '.$candidate->code }}</p></div></div>

    <form wire:submit="save" class="ef" novalidate>
        <div class="card efc">
            <h3>Candidate</h3>
            <div class="muted small" style="margin:-4px 0 12px">Screening details only. The full employee information form is collected after the candidate is hired.</div>
            @if ($similar->isNotEmpty())<div class="note" style="margin-bottom:12px"><x-ic name="alert" :size="14" /> <span>A similar name already exists: {{ $similar->implode('; ') }}. Check this is not a duplicate.</span></div>@endif
            <div class="fgrid fg3">
                <div class="fld"><label>Full Name<span class="req">*</span></label><input wire:model.live.debounce.400ms="name" class="{{ $errors->has('name') ? 'bad' : '' }}">@error('name')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>ID Type<span class="req">*</span></label><select wire:model.live="id_type"><option value="ic">Malaysian IC</option><option value="passport">Passport</option></select></div>
                <div class="fld"><label>Phone</label><input wire:model.blur="phone" placeholder="012-3456789" class="{{ $errors->has('phone') ? 'bad' : '' }}">@error('phone')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>IC / Passport Number<span class="req">*</span></label><input wire:model.blur="id_number" placeholder="{{ $id_type === 'passport' ? 'e.g. A12345678' : 'e.g. 900101-14-5566' }}" class="{{ $errors->has('id_number') ? 'bad' : '' }}">@error('id_number')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Nationality<span class="req">*</span></label><input wire:model.blur="nationality" class="{{ $errors->has('nationality') ? 'bad' : '' }}">@error('nationality')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>E-mail (Personal)<span class="req">*</span></label><input wire:model.blur="email" type="email" class="{{ $errors->has('email') ? 'bad' : '' }}">@error('email')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>Role And Expectations</h3>
            <div class="fgrid fg3" style="margin-top:8px">
                @if ($isNew)
                    <div class="fld"><label>Opening</label><select wire:model="job_opening_id">@foreach ($openings as $o)<option value="{{ $o->id }}">{{ $o->label() }}</option>@endforeach</select>@error('job_opening_id')<div class="ferr">{{ $message }}</div>@enderror</div>
                @else
                    <div class="fld"><label>Opening</label><input value="{{ $candidate->opening->label() }}" disabled></div>
                @endif
                <div class="fld"><label>Source<span class="req">*</span></label><select wire:model.live="source">@foreach ($sources as $s)<option>{{ $s }}</option>@endforeach</select></div>
                @if ($source === 'Referral')
                    <div class="fld"><label>Referred By<span class="req">*</span></label><select wire:model="referred_by"><option value="">Choose An Employee…</option>@foreach ($referrers as $r)<option value="{{ $r->id }}">{{ $r->name }} · {{ $r->code }}</option>@endforeach</select>@error('referred_by')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
                <div class="fld"><label>Notice Period<span class="req">*</span></label><select wire:model="notice_period">@foreach ($notices as $s)<option>{{ $s }}</option>@endforeach</select></div>
                <div class="fld"><label>Expected Salary (Monthly, RM)</label><input wire:model.blur="expected" inputmode="decimal" class="{{ $errors->has('expected') ? 'bad' : '' }}">@error('expected')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>Resume / CV</h3>
            <div class="muted small" style="margin:-4px 0 12px">{{ $isNew ? 'Required. PDF or Word, up to 10 MB.' : 'Current file: '.($candidate->resume_name ?: 'none').'. Upload only to replace it.' }}</div>
            <div class="fld"><label>{{ $isNew ? 'Resume / CV' : 'New Resume (Optional)' }}</label>
                <input type="file" wire:model="resume" accept=".pdf,.doc,.docx" style="height:auto;padding:8px">
                <div wire:loading wire:target="resume" class="muted small">Uploading…</div>
                @error('resume')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="efbar">
            <span class="muted small">{{ $isNew ? 'Name, e-mail, IC or passport number and the resume are required.' : 'Name, e-mail and IC or passport number are required.' }}</span>
            <span style="display:flex;gap:8px"><a class="btn" href="{{ $candidate ? route('candidates.show', $candidate) : route('recruitment') }}">Cancel</a><button class="btn pri"><x-ic name="check" :size="15" />{{ $isNew ? 'Add Candidate' : 'Save Changes' }}</button></span>
        </div>
    </form>
</div>
