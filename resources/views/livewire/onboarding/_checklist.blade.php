{{-- The full checklist of one onboarding, with the information form panel. Needs: $o, $e, $fin, $me, $canTick --}}
    @foreach ($o->tasks as $task)
        @if ($task->key === 'form_sent')
            @php
                $fs = \App\Support\FormLinks::current($e);
                $signed = $o->tasks->firstWhere('key', 'form_signed');
                $accepted = (bool) $signed?->done_at;
                $stt = $fs?->status;
                $cur = $accepted ? 5 : match (true) { $stt === 'Submitted' => 4, in_array($stt, ['Sent', 'Draft', 'Returned'], true) => 2, default => 1 };
                $steps = ['Link Sent', 'Filling In', 'Submitted', 'HR Accepted'];
                $tpl = \App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists();
            @endphp
            <div class="fpanel" wire:key="fp{{ $o->id }}">
                <div class="fp-h">
                    <b>Employee Information Form</b>
                    @if ($accepted)<span class="badge b-green">Accepted</span>
                    @elseif ($fs)<span class="badge {{ $fs->badge() }}">{{ $fs->label() }}</span>
                    @else<span class="badge b-amber">Form Needed</span>@endif
                    <span class="muted small fp-r">@if ($accepted){{ $e->details?->form_received_at?->format('j M y') ? 'Accepted '.$e->details->form_received_at->format('j M y') : '' }}@elseif ($fs && $fs->sent_at)Sent {{ $fs->sent_at->diffForHumans() }}@if ($fs->expires_at && in_array($stt, ['Sent', 'Draft', 'Returned'], true)) · valid until {{ $fs->expires_at->format('j M y') }}@endif @else Not sent yet @endif</span>
                </div>
                <div class="fp-steps">
                    @foreach ($steps as $i => $label)
                        @php $n = $i + 1; $cls = $n < $cur ? 'done' : ($n === $cur ? 'now' : ''); @endphp
                        @if ($i > 0)<span class="fp-ln {{ $n <= $cur ? 'on' : '' }}"></span>@endif
                        <div class="fp-st {{ $cls }}"><span class="fp-dot">{{ $cls === 'done' ? '✓' : $n }}</span>{{ $label }}</div>
                    @endforeach
                </div>
                @if ($canTick)
                    <div class="fp-acts">
                        @if ($accepted)
                            @if ($me->seesAll() && $e->details?->form_path)<a class="btn sm" href="{{ route('people.form', $e) }}"><x-ic name="download" :size="13" />Download PDF</a>@endif
                            <a class="btn sm" href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="13" />Edit</a>
                        @elseif (! $fin)
                            @if ($stt === 'Submitted')
                                <a class="btn sm pri" href="{{ route('people.information', $e) }}"><x-ic name="eye" :size="13" />Review And Accept</a>
                            @elseif (! $fs)
                                <button type="button" class="btn sm pri" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="13" />Send Form Link</button>
                            @else
                                <button type="button" class="btn sm pri" wire:click="copyFormLink({{ $e->id }})" wire:confirm="Make a new link and copy it? The old link stops working."><x-ic name="copy" :size="13" />Copy Link</button>
                                <button type="button" class="btn sm" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="13" />Send New Link</button>
                            @endif
                            @if ($stt !== 'Submitted')<a class="btn sm" href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="13" />Fill In For Them</a>@endif
                            @if ($tpl)<a class="btn sm" href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="13" />Blank Form</a>@endif
                        @endif
                    </div>
                @endif
            </div>
        @elseif ($task->key === 'form_signed')
        @else
            <label class="chk"><input type="checkbox" @checked($task->done_at) @disabled($fin || ! $canTick) @if ($canTick && ! $fin) wire:click="toggle({{ $task->id }})" @endif> <span style="{{ $task->done_at ? 'text-decoration:line-through;color:var(--muted)' : '' }}">{{ $task->title }}</span></label>
        @endif
    @endforeach
