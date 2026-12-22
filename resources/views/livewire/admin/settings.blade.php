<div>
    <div class="top">
        <div><h1>Settings</h1><p class="sub">Company details, time zone, working week and working hours. They apply to the whole system.</p></div>
        <div><button type="button" class="btn pri" wire:click="save">Save Settings</button></div>
    </div>

    <div class="card sg">
        <div class="sg-sec">
            <div class="sg-h">Company</div>
            <div class="sg-r"><div class="sg-l"><b>Company Name<span class="req">*</span></b><span>Shown on payslips, documents and the sign-in page.</span></div>
                <div class="sg-f"><input wire:model="companyName" maxlength="80">@error('companyName')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="sg-r"><div class="sg-l"><b>System Name And Logo<span class="req">*</span></b><span>The name and the letters in the sidebar.</span></div>
                <div class="sg-f sg-2"><div><input wire:model="productName" maxlength="30" placeholder="System name">@error('productName')<div class="ferr">{{ $message }}</div>@enderror</div><div><input wire:model="initials" maxlength="3" placeholder="Letters">@error('initials')<div class="ferr">{{ $message }}</div>@enderror</div></div></div>
            <div class="sg-r"><div class="sg-l"><b>Line Under The Name</b><span>Small text under the system name.</span></div>
                <div class="sg-f"><input wire:model="tagline" maxlength="40">@error('tagline')<div class="ferr">{{ $message }}</div>@enderror</div></div>
        </div>

        <div class="sg-sec">
            <div class="sg-h">Region And Week</div>
            <div class="sg-r"><div class="sg-l"><b>Time Zone<span class="req">*</span></b><span>Used for dates, check-in times and payroll months.</span></div>
                <div class="sg-f"><select wire:model="timezone">
                    @foreach ($zones as $group => $list)
                        <optgroup label="{{ $group }}">@foreach ($list as $z)<option value="{{ $z }}">{{ str_replace('_', ' ', $z) }}</option>@endforeach</optgroup>
                    @endforeach
                </select>@error('timezone')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="sg-r"><div class="sg-l"><b>Working Week<span class="req">*</span></b><span>Days that are not ticked are not counted as leave.</span></div>
                <div class="sg-f"><div class="set-days">
                    @foreach ($days as $n => $d)
                        <label class="set-day"><input type="checkbox" value="{{ $n }}" wire:model="workDays"><span>{{ substr($d, 0, 3) }}</span></label>
                    @endforeach
                </div>@error('workDays')<div class="ferr">{{ $message }}</div>@enderror</div></div>
        </div>

        <div class="sg-sec">
            <div class="sg-h">Working Hours</div>
            <div class="sg-r"><div class="sg-l"><b>Arrival Times</b><span>The earliest arrival, and the limit after which a person is Late.</span></div>
                <div class="sg-f sg-2"><div><label class="sg-s">Earliest<span class="req">*</span></label><input type="time" wire:model="earliest">@error('earliest')<div class="ferr">{{ $message }}</div>@enderror</div><div><label class="sg-s">On-Time Limit<span class="req">*</span></label><input type="time" wire:model="latest">@error('latest')<div class="ferr">{{ $message }}</div>@enderror</div></div></div>
            <div class="sg-r"><div class="sg-l"><b>Hours Each Day<span class="req">*</span></b><span>A day shorter than this is a short day.</span></div>
                <div class="sg-f" style="max-width:200px"><input wire:model="hours" inputmode="decimal" maxlength="5">@error('hours')<div class="ferr">{{ $message }}</div>@enderror</div></div>
        </div>

        <div class="sg-sec">
            <div class="sg-h">Birthday Rewards</div>
            <div class="sg-r"><div class="sg-l"><b>Reward Choices<span class="req">*</span></b><span>One per line, for example "RM 100" or "Birthday cake". HR picks one when marking a reward as given. The first line is the default.</span></div>
                <div class="sg-f"><textarea wire:model="rewards" rows="4" maxlength="600" placeholder="RM 100"></textarea>@error('rewards')<div class="ferr">{{ $message }}</div>@enderror</div></div>
        </div>

        <div class="sg-sec">
            <div class="sg-h">Backups</div>
            <div class="sg-r"><div class="sg-l"><b>Daily Safety Copy</b><span>Every night at 2:00 the system saves the database and all uploaded files into one zip. The newest {{ config('hr.backup.keep') }} are kept. Copy them to another drive or cloud folder too, so a broken computer does not take the backups with it.</span></div>
                <div class="sg-f"><button type="button" class="btn" wire:click="backupNow" wire:loading.attr="disabled" wire:target="backupNow"><x-ic name="download" :size="14" /><span wire:loading.remove wire:target="backupNow">Back Up Now</span><span wire:loading wire:target="backupNow">Saving…</span></button>
                    @forelse ($backups as $b)
                        <div class="li" style="padding:6px 0"><div class="t"><b>{{ \Carbon\Carbon::createFromTimestamp($b['at'])->format('j M y H:i') }}</b><small>{{ number_format($b['size'] / 1048576, 1) }} MB</small></div><a class="btn sm" href="{{ route('backups.download', $b['name']) }}"><x-ic name="download" :size="13" />Download</a></div>
                    @empty
                        <div class="muted small" style="margin-top:8px">No backup yet.</div>
                    @endforelse
                </div></div>
        </div>
    </div>
</div>
