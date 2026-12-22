@php
    $emptyText = $emptyText ?? 'No leave requests';
    $selectable = collect($rows)->filter(fn ($r) => ($r->status === 'Pending' && $me->canDecideLeave($r)) || ($me->isHr() && $r->mc_status === 'Pending check' && ! in_array($r->status, ['Rejected', 'Cancelled'], true)) || ($r->status === 'Pending' && $r->employee_id === $me->id))->pluck('id')->map(fn ($i) => (string) $i)->values()->all();
@endphp
<div class="tw">
    <table class="cmp lv">
        <thead><tr>
            <th style="width:34px">@if ($selectable)<input type="checkbox" wire:click="toggleAll(@js($selectable))" @checked(count($selectable) && ! array_diff($selectable, $selected)) aria-label="Select all">@endif</th>
            <th>ID</th>@if ($withEmp)<th>Employee</th>@endif<th>Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Status</th><th>Approvals</th><th></th>
        </tr></thead>
        <tbody>
        @forelse ($rows as $r)
            @php
                $canDecide = $r->status === 'Pending' && $me->canDecideLeave($r);
                $canMc = $me->isHr() && $r->mc_status === 'Pending check' && ! in_array($r->status, ['Rejected', 'Cancelled'], true);
                $canCancel = $r->status === 'Pending' && $r->employee_id === $me->id;
                $canEdit = \App\Support\Leave::canEdit($r, $me);
                $any = $canDecide || $canMc || $canCancel || $canEdit;
            @endphp
            <tr wire:key="lv{{ $r->id }}" class="{{ in_array((string) $r->id, $selected, true) ? 'sel' : '' }}">
                <td>@if ($any)<input type="checkbox" value="{{ $r->id }}" wire:model.live="selected" aria-label="Select {{ $r->code }}">@endif</td>
                <td class="idc">{{ $r->code }}</td>
                @if ($withEmp)<td><span class="who"><x-avatar :employee="$r->employee" /><b>{{ $r->employee->name }}</b></span></td>@endif
                <td>
                    <span class="badge b-blue">{{ $r->type }}</span>@if ($r->half) <span class="badge b-grey">½ {{ $r->half }}</span>@endif
                    @if ($r->mc_status)<span class="badge {{ ['Pending check' => 'b-amber', 'Verified' => 'b-green', 'Not acceptable' => 'b-red'][$r->mc_status] }}" data-tip="Medical certificate">{{ ['Pending check' => 'MC To Verify', 'Verified' => 'MC Verified', 'Not acceptable' => 'MC Not Acceptable'][$r->mc_status] }}</span>@elseif ($r->type === 'Sick')<span class="badge b-grey">No MC</span>@endif
                    @if ($r->emergency)<span class="badge b-red" data-tip="Emergency leave with a supporting document">Emergency</span>@endif
                    @if ($r->converted_from)<div class="muted small">Was {{ $r->converted_from }} leave</div>@endif
                </td>
                <td style="white-space:nowrap" data-sort="{{ $r->from_on->format('Y-m-d') }}">{{ $r->from_on->format('j M y') }}</td>
                <td style="white-space:nowrap" data-sort="{{ $r->to_on->format('Y-m-d') }}">{{ $r->to_on->format('j M y') }}</td>
                <td>{{ rtrim(rtrim(number_format($r->days, 1), '0'), '.') }}</td>
                <td>{{ $r->reasonTitle() ?: '—' }}@if ($canDecide && ($ov = \App\Support\Leave::overlaps($r))->isNotEmpty())<div class="small" style="color:#b45309" data-tip="Earliest request first">Also away or waiting: {{ $ov->map(fn ($o) => trim(explode('(', $o->employee->name)[0]).($o->status === 'Pending' ? '*' : ''))->take(4)->join(', ') }}{{ $ov->count() > 4 ? ' +'.($ov->count() - 4) : '' }}</div>@endif @if ($r->decision_note)<div class="muted small">{{ \Illuminate\Support\Str::title($r->decision_note) }}</div>@endif</td>
                <td><span class="badge {{ $r->badge() }}">{{ $r->label() }}</span></td>
                <td>
                    @if ($r->auto_recorded)<span class="muted">Auto (No Approver)</span>
                    @else
                        @foreach ($r->approvalSteps() as [$who, $state])
                            <div class="apv"><span>{{ $who }}</span><i class="apv-{{ $state }}">{{ ['done' => 'Approved', 'wait' => 'Waiting', 'next' => 'Next', 'no' => 'Rejected', 'skip' => ''][$state] }}</i></div>
                        @endforeach
                    @endif
                </td>
                <td><div class="acts">
                    @if ($canDecide)
                        <button type="button" class="ibtn ok" wire:click="approve({{ $r->id }})" data-tip="Approve"><x-ic name="check" :size="15" /></button>
                        <button type="button" class="ibtn no" wire:click="askReject('one:{{ $r->id }}')" data-tip="Reject"><x-ic name="x" :size="15" /></button>
                    @endif
                    @if ($canMc)
                        <button type="button" class="ibtn ok" wire:click="verifyMc({{ $r->id }})" data-tip="Verify MC (Panel Clinic, Bears The Name)"><x-ic name="shield" :size="15" /></button>
                        <button type="button" class="ibtn no" wire:click="askMcNo('one:{{ $r->id }}')" data-tip="MC Not Acceptable: Turns Into Unpaid Leave"><x-ic name="alert" :size="15" /></button>
                    @endif
                    @if ($me->isHr() && $r->type === 'Annual' && in_array($r->status, ['Pending', 'Approved'], true))<button type="button" class="ibtn no" wire:click="askWithdraw({{ $r->id }})" data-tip="Withdraw Annual Leave (Absent Without Approval)"><x-ic name="alert" :size="15" /></button>@endif
                    @if ($canEdit)<button type="button" class="ibtn" wire:click="openEdit({{ $r->id }})" data-tip="Edit Request"><x-ic name="edit" :size="15" /></button>@endif
                    @if ($canCancel)<button type="button" class="ibtn no" wire:click="cancel({{ $r->id }})" data-tip="Cancel Request"><x-ic name="trash" :size="15" /></button>@endif
                    @if ($r->mc_path && ($r->employee_id === $me->id || $me->seesAll() || $me->canDecideLeave($r)))
                        <a class="ibtn" href="{{ route('leave.mc', $r) }}" data-tip="{{ $r->type === 'Sick' ? 'Download MC' : 'Download Document' }}"><x-ic name="download" :size="15" /></a>
                    @endif
                </div></td>
            </tr>
        @empty
            <tr><td colspan="11" class="empty">{{ $emptyText }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
