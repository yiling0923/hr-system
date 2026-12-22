<div>
@if ($list->isNotEmpty())
    <div class="card ann" style="margin-bottom:var(--gap,14px)">
        <div class="ann-h"><x-ic name="megaphone" :size="16" /><span>Announcements</span><span class="sp"></span>
           <a class="btn sm" href="{{ route('announcements') }}">See All</a></div>
        @foreach ($list as $a)
            <div class="ann-r {{ $a->important ? 'imp' : '' }} " wire:key="an{{ $a->id }}">
                <div class="ann-i">
                    <div class="ann-t">{{ $a->title }} @if ($a->important)<span class="badge b-amber">Important</span>@endif</div>
                    <div class="ann-b">{{ $a->body }}</div>
                    <small class="muted">{{ $a->author?->name ?? 'HR' }} · {{ $a->created_at->format('j M y') }}@if ($a->department_id) · {{ $a->department?->name }} only @endif</small>
                </div>
            </div>
        @endforeach
        @if ($total > $list->count())<div class="small muted" style="padding:6px 14px">+ {{ $total - $list->count() }} more. <a class="lnk" href="{{ route('announcements') }}">See all</a></div>@endif
    </div>
@endif
</div>
