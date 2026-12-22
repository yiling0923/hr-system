<div>
@if ($list->isNotEmpty())
    <div class="card ann" style="margin-bottom:var(--gap,14px)">
        <div class="ann-h"><x-ic name="megaphone" :size="16" /><span>Announcements</span> @if ($unread)<span class="badge b-red">{{ $unread }} New</span>@endif<span class="sp"></span>
            @if ($unread > 1)<button type="button" class="btn sm" wire:click="markAll"><x-ic name="check" :size="13" />Mark All As Read</button>@endif<a class="btn sm" href="{{ route('announcements') }}">See All</a></div>
        @foreach ($list as $a)
            @php $isRead = in_array($a->id, $read, true); @endphp
            <div class="ann-r {{ $a->important ? 'imp' : '' }} {{ $isRead ? 'done' : '' }}" wire:key="an{{ $a->id }}">
                <div class="ann-i">
                    <div class="ann-t">{{ $a->title }} @if ($a->important)<span class="badge b-amber">Important</span>@endif</div>
                    <div class="ann-b">{{ $a->body }}</div>
                    <small class="muted">{{ $a->author?->name ?? 'HR' }} · {{ $a->created_at->format('j M y') }}@if ($a->department_id) · {{ $a->department?->name }} only @endif</small>
                </div>
                @if ($isRead)<span class="ann-ok"><x-ic name="check" :size="14" />Read</span>
                @else<button type="button" class="btn sm pri" wire:click="markRead({{ $a->id }})" data-tip="Tick When You Have Read It"><x-ic name="check" :size="13" />Mark As Read</button>@endif
            </div>
        @endforeach
        @if ($total > $list->count())<div class="small muted" style="padding:6px 14px">+ {{ $total - $list->count() }} more. <a class="lnk" href="{{ route('announcements') }}">See all</a></div>@endif
    </div>
@endif
</div>
