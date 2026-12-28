<div class="tb">
    <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by employee, reason or leave ID…" autocomplete="off"></div>
    <div class="tbf">
        <select wire:model.live="type" class="{{ $type ? 'act' : '' }}"><option value="">All Leave Types</option>@foreach ($allTypes as $t)<option>{{ $t }}</option>@endforeach</select>
        <select wire:model.live="status" class="{{ $status ? 'act' : '' }}"><option value="">All Statuses</option>@foreach (['Pending', 'Approved', 'Rejected', 'Cancelled'] as $s)<option>{{ $s }}</option>@endforeach</select>
        @if ($departments->isNotEmpty() && $tab !== 'my')<select wire:model.live="dept" class="{{ $dept ? 'act' : '' }}"><option value="">All Departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif
        @if ($canApproveTab && (in_array($tab, ['everyone', 'approve'], true) || (! $canEveryone && $tab === 'my')))<button type="button" class="btn sm appr {{ $tab === 'approve' ? 'on' : '' }}" wire:click="setTab('{{ $tab === 'approve' ? 'everyone' : 'approve' }}')"><x-ic name="check" :size="14" />To Approve @if ($approveCount)<span class="badge {{ $tab === 'approve' ? 'b-white' : 'b-red' }}" style="margin-left:2px">{{ $approveCount }}</span>@endif</button>@endif
        <span class="cnt">{{ $count }} {{ $count === 1 ? 'Leave' : 'Leaves' }}</span>
    </div>
</div>
