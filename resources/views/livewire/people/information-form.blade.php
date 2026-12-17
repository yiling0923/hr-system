@php
    $err = fn ($k) => $errors->has($k) ? 'bad' : '';
@endphp
<div>
    <div style="margin-bottom:14px"><a class="btn sm" href="{{ route('people.show', $e) }}"><x-ic name="back" :size="15" />Back</a></div>
    <div class="top"><div><h1>Employee Information Form</h1><p class="sub">{{ $e->name }} · {{ $e->code }}. Enter the details from the signed paper form, attach the scan, then save.</p></div></div>

    <form wire:submit="save" class="ef" novalidate>

        <div class="card efc">
            <h3>I. Personal Information</h3>
            <div class="muted small" style="margin:-4px 0 12px">Date of birth is used for birthday leave and the birthday gift. For a passport holder, type it from the passport.</div>
            <div class="fld"><label>Current Address</label><textarea wire:model.blur="address" rows="2" class="{{ $err('address') }}"></textarea>@error('address')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fgrid fg3">
                <div class="fld"><label>Nationality</label><input wire:model.blur="nationality" class="{{ $err('nationality') }}">@error('nationality')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Date Of Birth</label><input type="date" wire:model.blur="date_of_birth" max="{{ today()->format('Y-m-d') }}" class="{{ $err('date_of_birth') }}">@error('date_of_birth')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Marital Status</label><select wire:model="marital_status"><option>Single</option><option>Married</option></select></div>
                <div class="fld"><label>Spouse Working?</label><select wire:model="spouse_works"><option value="yes">Yes</option><option value="no">No</option></select></div>
                <div class="fld"><label>Children</label><input wire:model.blur="children" inputmode="numeric" class="{{ $err('children') }}">@error('children')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Date Available</label><input type="date" wire:model.blur="available_on"></div>
                <div class="fld"><label>Employment Desired</label><select wire:model="employment_desired"><option>Full-time</option><option>Part-time</option><option>Contract</option></select></div>
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>II. Employment Eligibility</h3>
            <div class="fgrid fg3" style="margin-top:8px">
                <div class="fld"><label>Work Status In Malaysia</label><select wire:model.live="work_status"><option>Citizen</option><option>Permanent resident</option><option>Work permit</option></select></div>
                @if ($work_status === 'Work permit')
                    <div class="fld"><label>Work Permit No.</label><input wire:model.blur="permit_no" class="{{ $err('permit_no') }}">@error('permit_no')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Work Permit Expiry</label><input type="date" wire:model.blur="permit_expires_on" class="{{ $err('permit_expires_on') }}">@error('permit_expires_on')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
                <div class="fld"><label>Worked For This Company Before?</label><select wire:model.live="worked_before"><option value="no">No</option><option value="yes">Yes</option></select></div>
                @if ($worked_before === 'yes')
                    <div class="fld"><label>From</label><input type="date" wire:model.blur="worked_before_from"></div>
                    <div class="fld"><label>To</label><input type="date" wire:model.blur="worked_before_to" class="{{ $err('worked_before_to') }}">@error('worked_before_to')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
                <div class="fld"><label>Ever Convicted Of A Criminal Offence?</label><select wire:model.live="convicted"><option value="no">No</option><option value="yes">Yes</option></select></div>
                @if ($convicted === 'yes')
                    <div class="fld"><label>Please Explain</label><input wire:model.blur="conviction_explanation" class="{{ $err('conviction_explanation') }}">@error('conviction_explanation')<div class="ferr">{{ $message }}</div>@enderror</div>
                @endif
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>III. Education</h3>
            <div class="fld" style="max-width:320px"><label>Highest Qualification</label><select wire:model="highest_qualification">@foreach (['SPM', 'Diploma', "Bachelor's degree", "Master's degree", 'Other'] as $q)<option>{{ $q }}</option>@endforeach</select></div>
            <div class="fgrid fg3">
                @foreach ($kinds as $k => $label)
                    <div class="fcol">
                        <div class="fsub">{{ $label }}</div>
                        <div class="fld"><label>Name</label><input wire:model.blur="edu.{{ $k }}.school"></div>
                        <div class="fld"><label>City / State</label><input wire:model.blur="edu.{{ $k }}.location"></div>
                        <div class="row2"><div class="fld"><label>From</label><input type="month" wire:model.blur="edu.{{ $k }}.from"></div><div class="fld"><label>To</label><input type="month" wire:model.blur="edu.{{ $k }}.to"></div></div>
                        <div class="fld"><label>Graduated?</label><select wire:model="edu.{{ $k }}.graduated"><option value="yes">Yes</option><option value="no">No</option></select></div>
                        <div class="fld"><label>{{ $k === 'secondary' ? 'Certificate (SPM / STPM / Other)' : ($k === 'college' ? 'Degree / Diploma' : 'Certification / Description') }}</label><input wire:model.blur="edu.{{ $k }}.certificate"></div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>IV. Previous Employment</h3>
            <div class="muted small" style="margin:-4px 0 12px">Most recent first. Leave an employer empty if there is none.</div>
            <div class="fgrid fg3">
                @foreach ($jobs as $i => $j)
                    <div class="fcol">
                        <div class="fsub">Employer #{{ $loop->iteration }}</div>
                        <div class="fld"><label>Name Of Employer</label><input wire:model.blur="jobs.{{ $i }}.employer"></div>
                        <div class="fld"><label>Job Title</label><input wire:model.blur="jobs.{{ $i }}.title"></div>
                        <div class="fld"><label>E-mail</label><input wire:model.blur="jobs.{{ $i }}.email" class="{{ $err("jobs.$i.email") }}">@error("jobs.$i.email")<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Phone</label><input wire:model.blur="jobs.{{ $i }}.phone" class="{{ $err("jobs.$i.phone") }}">@error("jobs.$i.phone")<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Address</label><input wire:model.blur="jobs.{{ $i }}.address"></div>
                        <div class="row2">
                            <div class="fld"><label>Starting Pay (RM)</label><input wire:model.blur="jobs.{{ $i }}.start_pay" inputmode="decimal" class="{{ $err("jobs.$i.start_pay") }}">@error("jobs.$i.start_pay")<div class="ferr">{{ $message }}</div>@enderror</div>
                            <div class="fld"><label>Ending Pay (RM)</label><input wire:model.blur="jobs.{{ $i }}.end_pay" inputmode="decimal" class="{{ $err("jobs.$i.end_pay") }}">@error("jobs.$i.end_pay")<div class="ferr">{{ $message }}</div>@enderror</div>
                        </div>
                        <div class="row2"><div class="fld"><label>From</label><input type="month" wire:model.blur="jobs.{{ $i }}.from"></div><div class="fld"><label>To</label><input type="month" wire:model.blur="jobs.{{ $i }}.to"></div></div>
                        <div class="fld"><label>Responsibilities</label><textarea wire:model.blur="jobs.{{ $i }}.duties" rows="3"></textarea></div>
                        <div class="fld"><label>Reason For Leaving</label><input wire:model.blur="jobs.{{ $i }}.reason_left"></div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>V. References</h3>
            <div class="muted small" style="margin:-4px 0 12px">Professional references only, no family members.</div>
            <div class="fgrid fg3">
                @foreach ($references as $i => $r)
                    <div class="fcol">
                        <div class="fsub">Reference #{{ $loop->iteration }}</div>
                        <div class="fld"><label>Name</label><input wire:model.blur="references.{{ $i }}.name" class="{{ $err("references.$i.name") }}">@error("references.$i.name")<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Relationship</label><input wire:model.blur="references.{{ $i }}.relationship"></div>
                        <div class="fld"><label>Company</label><input wire:model.blur="references.{{ $i }}.company"></div>
                        <div class="fld"><label>Title</label><input wire:model.blur="references.{{ $i }}.title"></div>
                        <div class="fld"><label>E-mail</label><input wire:model.blur="references.{{ $i }}.email" class="{{ $err("references.$i.email") }}">@error("references.$i.email")<div class="ferr">{{ $message }}</div>@enderror</div>
                        <div class="fld"><label>Phone</label><input wire:model.blur="references.{{ $i }}.phone" class="{{ $err("references.$i.phone") }}">@error("references.$i.phone")<div class="ferr">{{ $message }}</div>@enderror</div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>VI. Armed Forces Or Police Service (Optional)</h3>
            <div class="fgrid fg3" style="margin-top:8px">
                <div class="fld"><label>Have You Served?</label><select wire:model.live="served"><option value="no">No</option><option value="yes">Yes</option></select></div>
                @if ($served === 'yes')
                    <div class="fld"><label>Branch / Unit</label><input wire:model.blur="service_branch"></div>
                    <div class="fld"><label>Rank At Discharge</label><input wire:model.blur="service_rank"></div>
                    <div class="fld"><label>From</label><input type="month" wire:model.blur="service_from"></div>
                    <div class="fld"><label>To</label><input type="month" wire:model.blur="service_to"></div>
                    <div class="fld"><label>Type Of Discharge</label><input wire:model.blur="service_discharge"></div>
                    <div class="fld" style="grid-column:1/-1"><label>If Not Honourable, Please Explain</label><input wire:model.blur="service_explanation"></div>
                @endif
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>VII. Emergency Contact</h3>
            <div class="fgrid fg3" style="margin-top:8px">
                <div class="fld"><label>Name</label><input wire:model.blur="emergency_name" class="{{ $err('emergency_name') }}">@error('emergency_name')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Relationship</label><select wire:model="emergency_relation">@foreach (['Spouse', 'Parent', 'Sibling', 'Child', 'Friend', 'Other'] as $r)<option>{{ $r }}</option>@endforeach</select></div>
                <div class="fld"><label>Phone</label><input wire:model.blur="emergency_phone" placeholder="012-3456789" class="{{ $err('emergency_phone') }}">@error('emergency_phone')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>VIII. Statutory Numbers And Bank</h3>
            <div class="muted small" style="margin:-4px 0 12px">The SOCSO number is the IC number. EPF and tax numbers can be marked "not yet registered" and added later.</div>
            <div class="fgrid fg2">
                <div class="fld"><label>EPF No.</label><input wire:model.blur="epf_no" @disabled($epf_pending) class="{{ $err('epf_no') }}">@error('epf_no')<div class="ferr">{{ $message }}</div>@enderror
                    <label class="chk" style="margin-top:6px"><input type="checkbox" wire:model.live="epf_pending"> <span class="small">Not yet registered — HR to apply</span></label></div>
                <div class="fld"><label>Income Tax No.</label><input wire:model.blur="tax_no" @disabled($tax_pending) class="{{ $err('tax_no') }}">@error('tax_no')<div class="ferr">{{ $message }}</div>@enderror
                    <label class="chk" style="margin-top:6px"><input type="checkbox" wire:model.live="tax_pending"> <span class="small">Not yet registered — HR to apply</span></label></div>
                <div class="fld"><label>Bank</label><select wire:model="bank">@foreach ($banks as $b)<option>{{ $b }}</option>@endforeach</select>@error('bank')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Account No.</label><input wire:model.blur="bank_account" inputmode="numeric" class="{{ $err('bank_account') }}">@error('bank_account')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
        </div>

        <div class="card efc" style="margin-top:16px">
            <h3>IX. Signed Form</h3>
            <div class="muted small" style="margin:-4px 0 12px">Upload the scan of the signed paper form. PDF or photo, up to 10 MB.</div>
            <div class="fld"><label>{{ $hasForm ? 'Replace Signed Form (Optional)' : 'Scan Of The Signed Form' }}</label>
                <input type="file" wire:model="form" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                <div wire:loading wire:target="form" class="muted small">Uploading…</div>
                @error('form')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="efbar">
            <span class="muted small">Required: address, date of birth, emergency contact, EPF and tax entries, bank and account, and the signed scan.</span>
            <span style="display:flex;gap:8px"><a class="btn" href="{{ route('people.show', $e) }}">Cancel</a><button class="btn pri"><x-ic name="check" :size="15" />Save Form</button></span>
        </div>
    </form>
</div>
