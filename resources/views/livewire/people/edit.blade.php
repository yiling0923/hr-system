<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ route('people.show', $e) }}"><x-ic name="back" :size="15" />Back</a></div>
    <div class="top"><div><h1>Edit Details</h1><p class="sub">{{ $e->name }} · {{ $e->code }}</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($blankForm)<a class="btn sm" href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="14" />Blank Form</a>@endif
            @if ($canForm)<a class="btn sm pri" href="{{ route('people.information', $e) }}"><x-ic name="file" :size="14" />Employee Information Form</a>@endif
        </div></div>

    <form wire:submit="save" class="ef" novalidate>
        <div class="card efc">
            <h3>Employment And Contact</h3>
            <div class="muted small" style="margin:-4px 0 12px">{{ $full ? 'Work e-mail (the company address, set up with the laptop and accounts), personal e-mail, phone, team, ID number and monthly salary.' : "You can edit work e-mail, phone and team. Salary, ID number and the rest of this person's record are restricted." }}</div>
            <div class="fgrid fg3">
                @if ($full)
                    <div class="fld"><label>Full Name<span class="req">*</span></label><input wire:model.blur="name" class="{{ $errors->has('name') ? 'bad' : '' }}">@error('name')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
                <div class="fld"><label>Work E-mail</label><input wire:model.blur="work_email" type="email" placeholder="name@company" class="{{ $errors->has('work_email') ? 'bad' : '' }}">@error('work_email')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($full)
                    <div class="fld"><label>Personal E-mail</label><input wire:model.blur="personal_email" type="email" class="{{ $errors->has('personal_email') ? 'bad' : '' }}">@error('personal_email')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
                <div class="fld"><label>Phone</label><input wire:model.blur="phone" class="{{ $errors->has('phone') ? 'bad' : '' }}" placeholder="012-3456789">@error('phone')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Team</label><input wire:model.blur="team" class="{{ $errors->has('team') ? 'bad' : '' }}">@error('team')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        @if ($full)
            <div class="card efc" style="margin-top:16px">
                <h3>Identity And Pay</h3>
                <div class="muted small" style="margin:-4px 0 12px">Passport holders: choose Passport and type the date of birth from the passport. Birthday leave and the birthday gift use it.</div>
                <div class="fgrid fg3">
                    <div class="fld"><label>ID Type</label>
                        <select wire:model.live="id_type"><option value="ic">Malaysian IC</option><option value="passport">Passport</option></select></div>
                    <div class="fld"><label>{{ $id_type === 'passport' ? 'Passport Number' : 'IC Number' }}</label>
                        <input wire:model.blur="id_number" class="{{ $errors->has('id_number') ? 'bad' : '' }}" placeholder="{{ $id_type === 'passport' ? 'e.g. A12345678' : 'e.g. 900101-14-5566' }}">@error('id_number')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Nationality<span class="req">*</span></label><input wire:model.blur="nationality" class="{{ $errors->has('nationality') ? 'bad' : '' }}">@error('nationality')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Date Of Birth<span class="req">*</span></label><input wire:model.blur="date_of_birth" type="date" max="{{ today()->format('Y-m-d') }}" class="{{ $errors->has('date_of_birth') ? 'bad' : '' }}">@error('date_of_birth')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Monthly Salary (RM)<span class="req">*</span></label><input wire:model.blur="salary" inputmode="decimal" class="{{ $errors->has('salary') ? 'bad' : '' }}">@error('salary')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
            </div>
        @endif

        <div class="efbar">
            <span class="muted small">Every change is saved in the audit history.</span>
            <span style="display:flex;gap:8px"><a class="btn" href="{{ route('people.show', $e) }}">Cancel</a><button class="btn pri"><x-ic name="check" :size="15" />Save Changes</button></span>
        </div>
    </form>
</div>
