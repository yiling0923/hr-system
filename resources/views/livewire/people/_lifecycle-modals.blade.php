@if ($lcModal)
    @php $t = $e; $isPromo = $t->status === \App\Enums\EmploymentStatus::PromotionProbation; @endphp
    <div class="ov" wire:key="lc-{{ $lcModal }}">
        <form class="mdl" wire:submit="{{ ['confirm' => 'confirmIt', 'extend' => 'extendIt', 'notpassed' => 'notPassedIt', 'convert' => 'convertIt', 'endintern' => 'endInternIt'][$lcModal] }}">
            <div class="mh"><div class="mt"><h3>{{ ['confirm' => 'Confirm', 'extend' => 'Extend Probation', 'notpassed' => 'Not Passed', 'convert' => 'Convert To Probation', 'endintern' => 'End Internship'][$lcModal] }} — {{ $t->name }}</h3></div><button type="button" class="ibtn" wire:click="closeLc"><x-ic name="x" /></button></div>
            <div class="mb">
                @if ($lcModal === 'confirm')
                    <div class="note ok"><x-ic name="check" :size="15" /><span><b>{{ $isPromo ? 'Confirm the promotion to '.$t->level->value.'?' : 'Confirm '.$t->name.' as a permanent employee?' }}</b> This ends the probation.</span></div>
                    @include('livewire.people._salary-field', ['model' => 'lcSalary', 'target' => $t])
                @elseif ($lcModal === 'extend')
                    <div class="note blue"><x-ic name="clock" :size="15" /><span><b>The probation end date moves later</b> by the months you choose. A reason is kept in the audit history.</span></div>
                    <div class="fld"><label>Extend By<span class="req">*</span></label><select wire:model="lcMonths"><option value="1">1 month</option><option value="2">2 months</option><option value="3">3 months</option></select>@error('lcMonths')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Reason (Saved In The Audit History)<span class="req">*</span></label><textarea wire:model="lcReason" rows="2"></textarea>@error('lcReason')<div class="ferr">{{ $message }}</div>@enderror</div>
                @elseif ($lcModal === 'notpassed')
                    @if ($isPromo)
                        <div class="note"><x-ic name="alert" :size="15" /><span><b>Promotion not passed:</b> {{ $t->name }} stays in the company and returns to <b>{{ $t->prev_level }}</b>.</span></div>
                    @else
                        <div class="note bad"><x-ic name="alert" :size="15" /><span><b>Not passed starts the exit.</b> A checklist is created and the person leaves after the last working day.</span></div>
                        <div class="fld"><label>Last Working Day<span class="req">*</span></label><input type="date" wire:model="lcLastDay" min="{{ today()->format('Y-m-d') }}">@error('lcLastDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @endif
                    @error('lcReason')<div class="ferr">{{ $message }}</div>@enderror
                @elseif ($lcModal === 'convert')
                    <div class="note pur"><x-ic name="users" :size="15" /><span><b>{{ $t->name }} stays in the company</b> and starts a {{ config('hr.probation_months') }}-month probation.</span></div>
                    <div class="fld"><label>Level<span class="req">*</span></label><select wire:model="lcLevel"><option>Junior 1</option><option>Junior 2</option></select>@error('lcLevel')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @include('livewire.people._salary-field', ['model' => 'lcSalary', 'target' => $t])
                @elseif ($lcModal === 'endintern')
                    <div class="note bad"><x-ic name="alert" :size="15" /><span><b>Ending the internship</b> starts the exit. A checklist is created and the person leaves after the last working day.</span></div>
                    <div class="fld"><label>Last Working Day<span class="req">*</span></label><input type="date" wire:model="lcLastDay" min="{{ today()->format('Y-m-d') }}">@error('lcLastDay')<div class="ferr">{{ $message }}</div>@enderror</div>
                    @error('lcReason')<div class="ferr">{{ $message }}</div>@enderror
                @endif
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeLc">Cancel</button><button class="btn pri">{{ ['confirm' => 'Confirm', 'extend' => 'Extend', 'notpassed' => 'Record Decision', 'convert' => 'Convert', 'endintern' => 'End Internship'][$lcModal] }}</button></div>
        </form>
    </div>
@endif
