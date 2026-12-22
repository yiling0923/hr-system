<?php

namespace App\Livewire\Announcements;

use App\Models\Announcement;
use App\Support\Announcements;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The notices on the dashboard: what HR wants everyone to know, with a tick for "I have read it". */
class Card extends Component
{
    public function markRead(int $id): void
    {
        $me = Auth::user()->employee;
        $a = Announcement::current()->for($me)->findOrFail($id);
        Announcements::markRead($me, $a);
    }

    public function markAll(): void
    {
        $me = Auth::user()->employee;
        foreach (Announcements::unread($me) as $a) {
            Announcements::markRead($me, $a);
        }
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $list = $me->isSystem() ? collect() : Announcements::current($me);

        return view('livewire.announcements.card', ['list' => $list->take(4), 'total' => $list->count(), 'read' => Announcements::readIds($me), 'unread' => $list->reject(fn ($a) => in_array($a->id, Announcements::readIds($me), true))->count()]);
    }
}
