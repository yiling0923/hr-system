<div>
    <div class="top">
        <div><h1>Settings</h1><p class="sub">Company details, time zone, working week and working hours. They apply to the whole system.</p></div>
        <div><button type="button" class="btn pri" wire:click="save">Save Settings</button></div>
    </div>

    <div class="set-g">
        <div class="card set-c">
            <h3>Company</h3>
            <div class="fld"><label>Company Name</label><input wire:model="companyName" maxlength="80">@error('companyName')<div class="ferr">{{ $message }}</div>@enderror<div class="muted small">Shown on payslips, documents and the sign-in page.</div></div>
            <div class="row2">
                <div class="fld"><label>System Name</label><input wire:model="productName" maxlength="30">@error('productName')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Logo Letters (Up To 3)</label><input wire:model="initials" maxlength="3">@error('initials')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="fld"><label>Line Under The Name</label><input wire:model="tagline" maxlength="40">@error('tagline')<div class="ferr">{{ $message }}</div>@enderror</div>
        </div>

        <div class="card set-c">
            <h3>Region</h3>
            <div class="fld"><label>Time Zone</label>
                <select wire:model="timezone">
                    @foreach ($zones as $group => $list)
                        <optgroup label="{{ $group }}">@foreach ($list as $z)<option value="{{ $z }}">{{ str_replace('_', ' ', $z) }}</option>@endforeach</optgroup>
                    @endforeach
                </select>@error('timezone')<div class="ferr">{{ $message }}</div>@enderror
                <div class="muted small">Used for dates, check-in times and payroll months.</div>
            </div>
            <h3 style="margin-top:14px">Working Week</h3>
            <div class="set-days">
                @foreach ($days as $n => $d)
                    <label class="set-day"><input type="checkbox" value="{{ $n }}" wire:model="workDays"><span>{{ substr($d, 0, 3) }}</span></label>
                @endforeach
            </div>
            @error('workDays')<div class="ferr">{{ $message }}</div>@enderror
            <div class="muted small" style="margin-top:6px">Days that are not ticked are not counted as leave, and are not working days in attendance.</div>
        </div>

        <div class="card set-c">
            <h3>Working Hours</h3>
            <div class="row2">
                <div class="fld"><label>Earliest Arrival</label><input type="time" wire:model="earliest">@error('earliest')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>On-Time Limit</label><input type="time" wire:model="latest">@error('latest')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="fld"><label>Hours To Work Each Day</label><input wire:model="hours" inputmode="decimal" maxlength="5">@error('hours')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="note blue">Staff can arrive from the earliest time. Arriving after the on-time limit is marked Late. A day shorter than the hours above is a short day.</div>
        </div>
    </div>
</div>
