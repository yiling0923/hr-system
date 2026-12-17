@php
    $stageWord = ['Pending Manager' => 'With Manager', 'Pending HR Check' => 'With HR', 'Awaiting Payment' => 'Awaiting Payment'];
    $list = $tab === 'review' ? $review : ($tab === 'all' ? $rows : $mine);
    $showWho = $tab !== 'my';
@endphp
<div>
    <div class="top">
        <div><h1>Claims</h1><p class="sub">Send a claim with its receipt. Your manager approves, HR checks the amount and receipt, then HR pays by bank transfer. Paid separately, not on the payslip.</p></div>
        <button type="button" class="btn pri" wire:click="openNew"><x-ic name="plus" :size="15" />New Claim</button>
    </div>

    <div class="tabs">
        <a class="{{ $tab === 'my' ? 'on' : '' }}" wire:click="setTab('my')">My Claims <span class="cnt">{{ $mine->count() }}</span></a>
        <a class="{{ $tab === 'review' ? 'on' : '' }}" wire:click="setTab('review')">To Review @if ($review->count())<span class="badge b-amber">{{ $review->count() }}</span>@endif</a>
        @if ($canAll)<a class="{{ $tab === 'all' ? 'on' : '' }}" wire:click="setTab('all')">All Claims</a>@endif
    </div>

    <div class="card">
        @if ($tab === 'all')
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by claim, name or description…" autocomplete="off"></div>
                <div class="tbf">
                    <select wire:model.live="type" class="{{ $type ? 'act' : '' }}"><option value="">All Types</option>@foreach ($types as $t)<option>{{ $t }}</option>@endforeach</select>
                    <select wire:model.live="status" class="{{ $status ? 'act' : '' }}"><option value="">All Statuses</option>@foreach ($statuses as $s)<option>{{ $s }}</option>@endforeach</select>
                    <span class="cnt">{{ $rows->count() }} Claims</span>
                </div>
            </div>
        @endif
        <div class="tw">
            <table>
                <thead><tr><th>Claim</th>@if ($showWho)<th>Employee</th>@endif<th>Type</th><th>Receipt Date</th><th>Claimed (RM)</th><th>Approved (RM)</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($list as $c)
                    @php $step = \App\Support\Claims::waitingFor($me, $c); @endphp
                    <tr wire:key="c{{ $c->id }}">
                        <td class="idc">{{ $c->code }}<div class="muted small" style="font-family:inherit">{{ $c->description }}</div></td>
                        @if ($showWho)<td><span class="who"><x-avatar :employee="$c->employee" /><b>{{ $c->employee->name }}</b></span></td>@endif
                        <td>{{ $c->type }}</td>
                        <td style="white-space:nowrap" data-sort="{{ $c->receipt_on->format('Y-m-d') }}">{{ $c->receipt_on->format('j M y') }}</td>
                        <td data-sort="{{ $c->amount_sen }}">{{ $c->rm() }}</td>
                        <td data-sort="{{ $c->approved_sen ?? 0 }}">{{ $c->approved_sen !== null ? $c->rm($c->approved_sen) : '—' }}</td>
                        <td><span class="badge {{ $c->badge() }}">{{ $stageWord[$c->status] ?? $c->status }}</span>
                            @if ($c->status === 'Rejected')<div class="muted small">{{ $c->reject_reason }}</div>@endif
                            @if ($c->status === 'Paid')<div class="muted small">Ref {{ $c->payment_ref }} · {{ $c->paid_at->format('j M y') }}</div>@endif
                            @if ($c->check_note)<div class="muted small">{{ $c->check_note }}</div>@endif</td>
                        <td><div class="acts">
                            @if ($c->receipt_path)<a class="ibtn" href="{{ route('claims.receipt', $c) }}" data-tip="Open Receipt"><x-ic name="file" :size="15" /></a>@endif
                            @if (\App\Support\Claims::canApprove($me, $c))<button type="button" class="ibtn ok" wire:click="approve({{ $c->id }})" data-tip="Approve"><x-ic name="check" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canCheck($me, $c))<button type="button" class="ibtn ok" wire:click="openCheck({{ $c->id }})" data-tip="Check Amount And Receipt"><x-ic name="check" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canPay($me, $c))<button type="button" class="ibtn ok" wire:click="openPay({{ $c->id }})" data-tip="Mark As Paid"><x-ic name="wallet" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canReject($me, $c))<button type="button" class="ibtn no" wire:click="openReject({{ $c->id }})" data-tip="Reject"><x-ic name="x" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canWithdraw($me, $c))<button type="button" class="ibtn" wire:click="withdraw({{ $c->id }})" wire:confirm="Withdraw this claim?" data-tip="Withdraw"><x-ic name="redo" :size="15" /></button>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ $tab === 'review' ? 'Nothing is waiting for you' : 'No claims yet' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($newOpen)
        <div class="ov" wire:key="new"><form class="mdl" wire:submit="sendNew">
            <div class="mh"><div class="mt"><h3>New Claim</h3><div class="ms">The receipt is required</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="fld"><label>Type</label><select wire:model.live="nType">@foreach ($types as $t)<option>{{ $t }}</option>@endforeach</select>@error('nType')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($dentalNote)<div class="note blue" style="margin-bottom:12px"><x-ic name="heart" :size="15" /> <span>{{ $dentalNote }}</span></div>@endif
                <div class="row2">
                    <div class="fld"><label>Amount (RM)</label><input wire:model="nAmount" inputmode="decimal" placeholder="45.50">@error('nAmount')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Receipt Date</label><input type="date" wire:model.live="nDate" max="{{ today()->format('Y-m-d') }}">@error('nDate')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>What Is It For</label><input wire:model="nDescription" maxlength="200" placeholder="Taxi to client meeting">@error('nDescription')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Receipt (PDF, JPG Or PNG, Up To 5 MB)</label><input type="file" wire:model="nReceipt" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                    <div wire:loading wire:target="nReceipt" class="muted small">Uploading…</div>@error('nReceipt')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Send Claim</button></div>
        </form></div>
    @endif

    @if ($checking)
        <div class="ov" wire:key="check"><form class="mdl" wire:submit="saveCheck">
            <div class="mh"><div class="mt"><h3>Check Claim — {{ $checking->code }}</h3><div class="ms">{{ $checking->employee->name }} · {{ $checking->type }} · claimed RM{{ $checking->rm() }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <p class="small muted" style="margin-top:0">Look at the receipt: <a class="lnk" href="{{ route('claims.receipt', $checking) }}" target="_blank">open it</a>. Check that the amount and date match.</p>
                <div class="fld"><label>Approved Amount (RM)</label><input wire:model="cApproved" inputmode="decimal">@error('cApproved')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($checking->isDental())
                    <label class="chk"><input type="checkbox" wire:model="cOriginal"> The original receipt reached HR</label>@error('cOriginal')<div class="ferr">{{ $message }}</div>@enderror
                @endif
                <div class="fld" style="margin-top:10px"><label>Note (Required If Less Than Claimed)</label><input wire:model="cNote" maxlength="200">@error('cNote')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Confirm Check</button></div>
        </form></div>
    @endif

    @if ($rejecting)
        <div class="ov" wire:key="reject"><form class="mdl" wire:submit="saveReject">
            <div class="mh"><div class="mt"><h3>Reject Claim — {{ $rejecting->code }}</h3><div class="ms">{{ $rejecting->employee->name }} · RM{{ $rejecting->rm() }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason (The Employee Will See It)</label><textarea wire:model="rejectReason" rows="2"></textarea>@error('rejectReason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri danger">Reject Claim</button></div>
        </form></div>
    @endif

    @if ($paying)
        <div class="ov" wire:key="pay"><form class="mdl" wire:submit="savePay">
            <div class="mh"><div class="mt"><h3>Mark As Paid — {{ $paying->code }}</h3><div class="ms">{{ $paying->employee->name }} · RM{{ $paying->rm($paying->approved_sen) }} by bank transfer</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Bank Transfer Reference</label><input wire:model="payRef" maxlength="60" placeholder="TRX-20260318-001">@error('payRef')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Mark As Paid</button></div>
        </form></div>
    @endif
</div>
