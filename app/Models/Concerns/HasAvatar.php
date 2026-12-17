<?php

namespace App\Models\Concerns;

/** Initials and a stable colour for a person's avatar, taken from their name. */
trait HasAvatar
{
    public function initials(): string
    {
        $w = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $this->name)));

        return mb_strtoupper(mb_substr($w[0], 0, 1).(count($w) > 1 ? mb_substr($w[1], 0, 1) : ''));
    }

    public function avatarStyle(): string
    {
        $pal = [['#dbeafe', '#1d4ed8'], ['#fce7f3', '#be185d'], ['#dcfce7', '#15803d'], ['#fef3c7', '#b45309'], ['#ede9fe', '#6d28d9'], ['#cffafe', '#0e7490'], ['#ffe4e6', '#be123c'], ['#e0e7ff', '#4338ca']];
        $dark = [['rgba(96,165,250,.22)', '#93c5fd'], ['rgba(244,114,182,.22)', '#f9a8d4'], ['rgba(74,222,128,.2)', '#86efac'], ['rgba(251,191,36,.2)', '#fcd34d'], ['rgba(167,139,250,.24)', '#c4b5fd'], ['rgba(34,211,238,.2)', '#67e8f9'], ['rgba(251,113,133,.22)', '#fda4af'], ['rgba(129,140,248,.24)', '#a5b4fc']];
        $h = 7;
        foreach (str_split($this->name) as $c) {
            $h = (($h * 31) + ord($c)) & 0xFFFFFFFF;
        }
        $i = $h % 8;

        return "background:{$pal[$i][0]};color:{$pal[$i][1]};--db:{$dark[$i][0]};--df:{$dark[$i][1]}";
    }
}
