@php $__me = auth()->user()->employee; @endphp
@if ($__me->seesAll() && $__me->canSeeSensitive($target))
    <div class="fld"><label>New Monthly Salary (RM, Optional)</label><input wire:model="{{ $model }}" inputmode="decimal" placeholder="{{ number_format($target->salary_sen / 100, 2, '.', '') }}">
        <div class="muted small" style="margin-top:3px">Now RM {{ number_format($target->salary_sen / 100, 2) }}. Leave it as it is for no change. It is used from the next pay run and saved in the job history.</div></div>
@endif
