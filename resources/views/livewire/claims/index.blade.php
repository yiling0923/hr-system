@php
    $list = $tab === 'review' ? $review : ($tab === 'all' ? $rows : $mine);
    $showWho = $tab !== 'my';
    $rmf = fn ($sen) => 'RM '.number_format($sen / 100, 2);
    $tone = ['Travel & Transport' => '#6b8fe8', 'Meals & Entertainment' => '#e9a56b', 'Dental & Optical' => '#e98a8a', 'Office & Other' => '#a98ae8'];
@endphp
<div>
    <div class="top">
        <div><h1>Claims</h1><p class="sub">Expense claims. Submit with a receipt: your manager approves, HR checks, then HR pays by bank transfer.</p></div>
        <div style="display:flex;gap:8px">
            @if ($isHr && $tab === 'all')<button type="button" class="btn" wire:click="exportBank"><x-ic name="download" :size="15" />Bank List</button>@endif
            <button type="button" class="btn pri" wire:click="openNew"><x-ic name="plus" :size="15" />New Claim</button>
        </div>
    </div>

    <div class="tabs">
        @if ($canAll)<a class="{{ in_array($tab, ['all', 'review'], true) && $canAll ? 'on' : '' }}" wire:click="setTab('all')">All Claims</a>@endif
        <a class="{{ $tab === 'my' || ($tab === 'review' && ! $canAll) ? 'on' : '' }}" wire:click="setTab('my')">My Claims</a>
        @if ($seesAll)<a class="{{ $tab === 'rules' ? 'on' : '' }}" wire:click="setTab('rules')">Rules</a>@endif
    </div>

    @if ($tab === 'my')
        <div class="grid g4" style="margin-bottom:var(--gap)">
            <x-tile><x-slot name="label">Waiting For Approval</x-slot> {{ $stats['myWaiting'] }}</x-tile>
            <x-tile><x-slot name="label">Not Paid Yet</x-slot> {{ $rmf($stats['myUnpaid']) }}</x-tile>
            <x-tile><x-slot name="label">Paid This Year</x-slot> <span style="color:#16a34a">{{ $rmf($stats['myPaidYear']) }}</span></x-tile>
            <x-tile><x-slot name="label">Dental &amp; Optical Left Of {{ number_format($stats['dentalLimit'] / 100) }}</x-slot> <span style="color:{{ $stats['dentalLeft'] <= 0 && $stats['dentalLimit'] > 0 ? '#dc2626' : 'inherit' }}">{{ $rmf($stats['dentalLeft']) }}</span></x-tile>
        </div>
    @elseif ($tab === 'all' && $canAll)
        <div class="grid g4" style="margin-bottom:var(--gap)">
            <x-tile><x-slot name="label">Waiting For Approval</x-slot> {{ $stats['allWaiting'] }}</x-tile>
            <x-tile><x-slot name="label">To Pay ({{ $stats['toPayN'] }})</x-slot> <span style="color:#2354d6">{{ $rmf($stats['toPay']) }}</span></x-tile>
            <x-tile><x-slot name="label">Paid</x-slot> <span style="color:#16a34a">{{ $rmf($stats['paidAll']) }}</span></x-tile>
            <x-tile><x-slot name="label">Rejected</x-slot> <span style="color:{{ $stats['rejected'] ? '#dc2626' : 'inherit' }}">{{ $stats['rejected'] }}</span></x-tile>
        </div>
    @endif

    @if ($tab === 'rules' && $seesAll)
        <div class="card">
            <div class="calbar" style="margin:0 12px 6px"><div><h3 style="margin:0">Claim Rules</h3><div class="muted small">{{ $editNotes ? 'Editing the notes. Type {window} to show the claim days. Put **two stars** around a word to make it bold.' : 'Applies to everyone' }}</div></div>@if ($isHr)<span style="display:flex;gap:8px">@if ($editNotes)<button type="button" class="btn" wire:click="cancelNotes">Cancel</button><button type="button" class="btn pri" wire:click="saveNotes"><x-ic name="check" :size="15" />Save Notes</button>@else<button type="button" class="btn" wire:click="editAllNotes"><x-ic name="edit" :size="15" />Edit Notes</button><button type="button" class="btn pri" wire:click="openRules"><x-ic name="edit" :size="15" />Edit Limits</button>@endif</span>@endif</div>
            <div class="tw"><table class="rules-t">
                <thead><tr><th>Rule</th><th>Setting</th><th>Notes</th></tr></thead>
                <tbody>
                    <tr><td><b>Claim Types</b></td><td>{{ implode(' · ', $types) }}</td><td class="muted"></td></tr>
                    <tr><td><b>Receipt</b></td><td>Required for every claim</td><td class="muted">@include('livewire.claims._note', ['k' => 'receipt'])</td></tr>
                    <tr><td><b>Dental &amp; Optical</b></td><td>RM{{ number_format($dentalAll / 100) }} per confirmed employee per year (prorated for new joiners)</td><td class="muted">@include('livewire.claims._note', ['k' => 'dental'])</td></tr>
                    <tr><td><b>Panel Clinics</b></td><td>RM{{ number_format($panelAll / 100) }} per confirmed employee per year</td><td class="muted">@include('livewire.claims._note', ['k' => 'panel'])</td></tr>
                    <tr><td><b>Other Types</b></td><td>No limit</td><td class="muted"></td></tr>
                    <tr><td><b>Approval Route</b></td><td>Direct manager approves, then HR checks, then HR pays</td><td class="muted">@include('livewire.claims._note', ['k' => 'route'])</td></tr>
                    <tr><td><b>Payment</b></td><td>Separate bank transfer</td><td class="muted">@include('livewire.claims._note', ['k' => 'payment'])</td></tr>
                </tbody>
            </table></div>
        </div>
    @else
    <div class="card">
        @if (in_array($tab, ['all', 'review'], true) && $canAll)
            <div class="tb">
                <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by name, ID or details…" autocomplete="off"></div>
                <div class="tbf">
                    <select wire:model.live="status" class="{{ $status ? 'act' : '' }}"><option value="">All Statuses</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <select wire:model.live="type" class="{{ $type ? 'act' : '' }}"><option value="">All Types</option>@foreach ($types as $t)<option>{{ $t }}</option>@endforeach</select>
                    @if ($review->count() || $tab === 'review')<button type="button" class="btn sm appr {{ $tab === 'review' ? 'on' : '' }}" wire:click="setTab('{{ $tab === 'review' ? ($canAll ? 'all' : 'my') : 'review' }}')"><x-ic name="check" :size="14" />To Action @if ($review->count())<span class="badge {{ $tab === 'review' ? 'b-white' : 'b-red' }}" style="margin-left:2px">{{ $review->count() }}</span>@endif</button>@endif
                    <span class="cnt">{{ $tab === 'review' ? $review->count() : $rows->count() }} Claims</span>
                </div>
            </div>
        @endif
        @if (! $canAll && in_array($tab, ['my', 'review'], true) && ($review->count() || $tab === 'review'))
            <div class="tb"><div class="tbf" style="margin-left:auto">@if ($review->count() || $tab === 'review')<button type="button" class="btn sm appr {{ $tab === 'review' ? 'on' : '' }}" wire:click="setTab('{{ $tab === 'review' ? ($canAll ? 'all' : 'my') : 'review' }}')"><x-ic name="check" :size="14" />To Action @if ($review->count())<span class="badge {{ $tab === 'review' ? 'b-white' : 'b-red' }}" style="margin-left:2px">{{ $review->count() }}</span>@endif</button>@endif</div></div>
        @endif
        <div class="tw">
            <table class="cmp claims-t">
                <thead><tr><th>ID</th>@if ($showWho)<th>Employee</th>@endif<th>Type</th><th>Expense Date</th><th>Details</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($list as $c)
                    <tr wire:key="c{{ $c->id }}">
                        <td class="idc">{{ $c->code }}</td>
                        @if ($showWho)<td><span class="who"><x-avatar :employee="$c->employee" /><b>{{ $c->employee->name }}</b></span></td>@endif
                        <td>{{ $c->type }}</td>
                        <td style="white-space:nowrap" data-sort="{{ $c->receipt_on->format('Y-m-d') }}">{{ $c->receipt_on->format('j M y') }}</td>
                        <td><div style="font-weight:600">{{ \App\Support\Text::title($c->description) }}</div>@if ($c->receipt_name)<div class="small muted"><x-ic name="file" :size="12" /> {{ $c->receipt_name }}</div>@endif</td>
                        <td data-sort="{{ $c->amount_sen }}"><b>{{ $c->rm() }}</b>@if ($c->approved_sen !== null && $c->approved_sen !== $c->amount_sen)<div class="muted small">Company pays {{ $c->rm($c->approved_sen) }}</div>@endif</td>
                        <td><span class="badge {{ $c->badge() }}">{{ $c->label() }}</span>
                            @if ($c->status === 'Rejected')<div class="muted small">{{ $c->reject_reason }}</div>@endif
                            @if ($c->status === 'Paid')<div class="muted small">Ref {{ $c->payment_ref }} · {{ $c->paid_at->format('j M y') }}</div>@endif</td>
                        <td><div class="acts">
                            <button type="button" class="ibtn" wire:click="openView({{ $c->id }})" data-tip="View Claim"><x-ic name="eye" :size="15" /></button>
                            @if (\App\Support\Claims::canApprove($me, $c))<button type="button" class="ibtn ok" wire:click="approve({{ $c->id }})" data-tip="Approve Claim"><x-ic name="check" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canCheck($me, $c))<button type="button" class="ibtn ok" wire:click="openCheck({{ $c->id }})" data-tip="Pass HR Check"><x-ic name="check" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canPay($me, $c))<button type="button" class="ibtn ok" wire:click="openPay({{ $c->id }})" data-tip="Mark As Paid"><x-ic name="wallet" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canReject($me, $c))<button type="button" class="ibtn no" wire:click="openReject({{ $c->id }})" data-tip="Reject Claim"><x-ic name="x" :size="15" /></button>@endif
                            @if (\App\Support\Claims::canWithdraw($me, $c))<button type="button" class="ibtn no" wire:click="withdraw({{ $c->id }})" wire:confirm="Withdraw this claim?" data-tip="Withdraw Claim"><x-ic name="x" :size="15" /></button>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ $tab === 'review' ? 'Nothing waiting for you.' : 'No claims here' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if ($viewing)
        @php
            $v = $viewing; $s = $v->status;
            $d1 = in_array($s, ['Pending HR Check', 'Awaiting Payment', 'Paid'], true); $d2 = in_array($s, ['Awaiting Payment', 'Paid'], true); $d3 = $s === 'Paid';
            $step = fn ($n, $l, $done, $cur) => '<div class="stp '.($done ? 'dn' : ($cur ? 'cu' : '')).'"><i>'.($done ? '✓' : $n).'</i><span>'.$l.'</span></div>';
        @endphp
        <div class="ov" wire:key="view"><div class="mdl wide cview">
            <div class="mh"><div class="mt"><h3>Claim — {{ $v->code }}</h3><div class="ms">{{ $v->employee->name }} · {{ $v->type }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                @if (in_array($s, ['Rejected', 'Withdrawn'], true))
                    <div class="note"><x-ic name="alert" :size="14" /> {{ $v->label() }}{{ $v->reject_reason ? ': '.$v->reject_reason : '' }}</div>
                @else
                    <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:2px 0 12px">{!! $step(1, 'Manager Approves', $d1, $s === 'Pending Manager') !!}<span class="muted">→</span>@unless ($v->employee->isHr()){!! $step(2, 'HR Checks', $d2, $s === 'Pending HR Check') !!}<span class="muted">→</span>@endunless{!! $step($v->employee->isHr() ? 2 : 3, 'HR Pays', $d3, $s === 'Awaiting Payment') !!}</div>
                @endif
                <dl class="kv">
                    <dt>Employee</dt><dd>{{ $v->employee->name }} · {{ $v->employee->code }}</dd>
                    <dt>Type</dt><dd>{{ $v->type }}</dd>
                    <dt>Expense Date</dt><dd>{{ $v->receipt_on->format('j M y') }}</dd>
                    <dt>Amount</dt><dd><b>RM {{ $v->rm() }}</b></dd>
                    @if ($v->approved_sen !== null && $v->approved_sen !== $v->amount_sen)<dt>Company Pays</dt><dd><b>RM {{ $v->rm($v->approved_sen) }}</b> <span class="muted small">(RM {{ $v->rm($v->amount_sen - $v->approved_sen) }} is borne by the employee)</span></dd>@endif
                    @if ($v->isDental())<dt>Original Receipt</dt><dd>{{ $v->original_received ? 'Received by HR' : 'Not yet received by HR' }}</dd>@endif
                    <dt>Details</dt><dd>{{ \App\Support\Text::title($v->description) }}</dd>
                    <dt>Receipt</dt><dd>@if ($v->receipt_path)<a class="chip" href="{{ route('claims.receipt', $v) }}" target="_blank"><x-ic name="file" :size="13" />{{ $v->receipt_name }}</a>@else —@endif</dd>
                    <dt>Status</dt><dd><span class="badge {{ $v->badge() }}">{{ $v->label() }}</span>@if ($v->payment_ref) <span class="muted small">Payment ref {{ $v->payment_ref }} · {{ $v->paid_at->format('j M y') }}</span>@endif</dd>
                </dl>
                <div class="sh">History</div>
                <div class="dtl">@foreach ($v->history() as [$at, $who, $text])<div><b>{{ $text }}</b><small>{{ $who }} · {{ $at->format('j M y H:i') }}</small></div>@endforeach</div>
            </div>
            <div class="mf">
                <button type="button" class="btn" wire:click="closeModals">Close</button>
                @if (\App\Support\Claims::canReject($me, $v))<button type="button" class="btn" wire:click="openReject({{ $v->id }})"><x-ic name="x" :size="15" />Reject</button>@endif
                @if (\App\Support\Claims::canApprove($me, $v))<button type="button" class="btn pri" wire:click="approve({{ $v->id }})"><x-ic name="check" :size="15" />Approve</button>@endif
                @if (\App\Support\Claims::canCheck($me, $v))<button type="button" class="btn pri" wire:click="openCheck({{ $v->id }})"><x-ic name="check" :size="15" />Pass HR Check</button>@endif
                @if (\App\Support\Claims::canPay($me, $v))<button type="button" class="btn pri" wire:click="openPay({{ $v->id }})"><x-ic name="wallet" :size="15" />Mark As Paid</button>@endif
            </div>
        </div></div>
    @endif

    @if ($rulesOpen)
        <div class="ov" wire:key="rules"><form class="mdl" wire:submit="saveRules">
            <div class="mh"><div class="mt"><h3>Edit Benefit Limits</h3><div class="ms">Yearly limits per confirmed employee (prorated for new joiners)</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <div class="row2">
                    <div class="fld"><label>Panel Clinics (RM Per Year)<span class="req">*</span></label><input wire:model="lPanel" inputmode="decimal">@error('lPanel')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Dental &amp; Optical (RM Per Year)<span class="req">*</span></label><input wire:model="lDental" inputmode="decimal">@error('lDental')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="fld"><label>Dental &amp; Optical: Submit Within (Days Of The Receipt Date)<span class="req">*</span></label><input wire:model="lWindow" inputmode="numeric">@error('lWindow')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Save</button></div>
        </form></div>
    @endif

    @if ($newOpen)
        <div class="ov" wire:key="new"><form class="mdl wide" wire:submit="sendNew">
            <div class="mh"><div class="mt"><h3>New Claim</h3></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                @php $caps = ['Travel & Transport' => ['Travel', 'Mileage, parking, toll', '#6b8fe8'], 'Meals & Entertainment' => ['Meals', 'Client or overtime meals', '#e9a56b'], 'Dental & Optical' => ['Dental', 'RM'.number_format($dentalAll / 100).' a year, confirmed staff', '#e98a8a'], 'Office & Other' => ['Office', 'Supplies, phone, training', '#a98ae8']]; @endphp
                <div class="fld"><label>Claim Type<span class="req">*</span></label>
                    <div class="tiles" style="grid-template-columns:repeat(4,minmax(0,1fr))">
                        @foreach ($types as $t)<label class="tl2"><input type="radio" wire:model.live="nType" value="{{ $t }}"><span><b><i class="dot" style="background:{{ $caps[$t][2] }}"></i>{{ $caps[$t][0] }}</b><small>{{ $caps[$t][1] }}</small></span></label>@endforeach
                    </div>@error('nType')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($dentalNote)<div class="ihint"><x-ic name="heart" :size="15" /> <span>{{ $dentalNote }}</span></div>@else<div class="ihint"><x-ic name="heart" :size="15" /> <span>Dental &amp; optical: for confirmed employees only; submit within {{ $window }} days of the receipt date.</span></div>@endif
                <div class="row2">
                    <div class="fld"><label>Expense Date<span class="req">*</span></label><input type="date" wire:model.live="nDate" max="{{ today()->format('Y-m-d') }}">@error('nDate')<div class="ferr">{{ $message }}</div>@enderror</div>
                    <div class="fld"><label>Amount (RM)<span class="req">*</span></label><input wire:model="nAmount" inputmode="decimal" placeholder="45.50">@error('nAmount')<div class="ferr">{{ $message }}</div>@enderror</div>
                </div>
                <div class="lv-to">{{ $me->manager ? 'Sent to '.$me->manager->name.' for approval' : 'Goes straight to HR for checking' }}</div>
                <div class="fld"><label>Details<span class="req">*</span></label><textarea wire:model="nDescription" rows="2" maxlength="200" placeholder="What was it for?"></textarea>@error('nDescription')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Receipt<span class="req">*</span> <span class="muted small">· PDF Or Photo, Up To 10 MB</span></label><input type="file" wire:model="nReceipt" accept=".pdf,.jpg,.jpeg,.png" style="height:auto;padding:8px">
                    <div wire:loading wire:target="nReceipt" class="muted small">Uploading…</div>@error('nReceipt')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Submit</button></div>
        </form></div>
    @endif

    @if ($checking)
        <div class="ov" wire:key="check"><form class="mdl" wire:submit="saveCheck">
            <div class="mh"><div class="mt"><h3>Check Claim — {{ $checking->code }}</h3><div class="ms">{{ $checking->employee->name }} · {{ $checking->type }} · claimed RM{{ $checking->rm() }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb">
                <p class="small muted" style="margin-top:0">Look at the receipt: <a class="lnk" href="{{ route('claims.receipt', $checking) }}" target="_blank">open it</a>. Check that the amount and date match.</p>
                <div class="fld"><label>Approved Amount (RM)<span class="req">*</span></label><input wire:model="cApproved" inputmode="decimal">@error('cApproved')<div class="ferr">{{ $message }}</div>@enderror</div>
                @if ($checking->isDental())
                    <label class="ackbox"><input type="checkbox" wire:model="cOriginal"> <span><b>The original receipt reached HR</b><small>Required for dental and optical claims. Tick when HR holds the paper receipt.</small></span></label>@error('cOriginal')<div class="ferr">{{ $message }}</div>@enderror
                @endif
                <div class="fld" style="margin-top:10px"><label>Note (Required If Less Than Claimed)</label><input wire:model="cNote" maxlength="200">@error('cNote')<div class="ferr">{{ $message }}</div>@enderror</div>
            </div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Confirm Check</button></div>
        </form></div>
    @endif

    @if ($rejecting)
        <div class="ov" wire:key="reject"><form class="mdl" wire:submit="saveReject">
            <div class="mh"><div class="mt"><h3>Reject Claim — {{ $rejecting->code }}</h3><div class="ms">{{ $rejecting->employee->name }} · RM{{ $rejecting->rm() }}</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Reason (The Employee Will See It)<span class="req">*</span></label><textarea wire:model="rejectReason" rows="2"></textarea>@error('rejectReason')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri danger">Reject Claim</button></div>
        </form></div>
    @endif

    @if ($paying)
        <div class="ov" wire:key="pay"><form class="mdl" wire:submit="savePay">
            <div class="mh"><div class="mt"><h3>Mark As Paid — {{ $paying->code }}</h3><div class="ms">{{ $paying->employee->name }} · RM{{ $paying->rm($paying->approved_sen) }} by bank transfer</div></div><button type="button" class="ibtn" wire:click="closeModals"><x-ic name="x" /></button></div>
            <div class="mb"><div class="fld"><label>Payment Reference<span class="req">*</span></label><input wire:model="payRef" maxlength="60" placeholder="Bank transfer reference">@error('payRef')<div class="ferr">{{ $message }}</div>@enderror</div>
                <div class="fld"><label>Paid On<span class="req">*</span></label><input type="date" wire:model="payOn" max="{{ today()->format('Y-m-d') }}">@error('payOn')<div class="ferr">{{ $message }}</div>@enderror</div></div>
            <div class="mf"><button type="button" class="btn" wire:click="closeModals">Cancel</button><button class="btn pri">Mark As Paid</button></div>
        </form></div>
    @endif
</div>
