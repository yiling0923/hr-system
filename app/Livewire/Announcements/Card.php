<?php

namespace App\Livewire\Announcements;

use App\Models\Announcement;
use App\Support\Announcements;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The notices on the dashboard: what HR wants everyone to know. */
class Card extends Component
{
    public function render()
    {
        $me = Auth::user()->employee;
        $list = $me->isSystem() ? collect() : Announcements::current($me);

        return view('livewire.announcements.card', ['list' => $list->take(4), 'total' => $list->count()]);
    }
}
