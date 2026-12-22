<?php

namespace App\Support;

use App\Models\JobOffer;

/** The offer letter (one A4 page) sent to a candidate. */
class OfferLetterPdf
{
    public static function make(JobOffer $o): string
    {
        $o->loadMissing('candidate.opening.department.head', 'candidate.opening.manager', 'sender');
        $c = $o->candidate;
        $op = $c->opening;
        $dk = [27, 37, 64];
        $grey = [107, 122, 153];
        $M = 56.0;
        $R = 539.0;
        $p = new SimplePdf;

        $p->text($M, 60, Company::name(), 18, true, 'left', $dk)->text($R, 60, 'OFFER OF EMPLOYMENT', 12, true, 'right', $dk);
        $p->text($M, 76, 'Private & Confidential', 9, false, 'left', $grey)->text($R, 76, ($o->sent_at ?? now())->format('j F Y'), 9.5, false, 'right', $grey);
        $p->line($M, 86, $R, 86, 1.6, $dk);

        $y = 118;
        $first = explode(' ', trim($c->name))[0];
        $p->text($M, $y, $c->name, 11, true, 'left', $dk);
        $y += 14;
        $p->text($M, $y, (string) $c->email, 9.5, false, 'left', $grey);
        $y += 30;
        $p->text($M, $y, 'Dear '.$first.',', 11, false, 'left', $dk);
        $y += 24;

        $intern = $o->kind === 'Intern';
        $para = 'We are pleased to offer you the position of '.$op->title.' in the '.$op->department->name.' department at '.Company::name().', '
            .($intern ? 'as an intern.' : 'as a permanent employee, starting with a probation period.').' The details of the offer are below.';
        foreach (self::wrap($para, $R - $M, 10.5) as $line) {
            $p->text($M, $y, $line, 10.5, false, 'left', $dk);
            $y += 15;
        }
        $y += 10;

        $boss = $op->manager?->name ?? $op->department->head?->name ?? 'the General Manager';
        $rows = [
            ['Position', $op->title], ['Department', $op->department->name.($o->team ? ' · '.$o->team : '')], ['Level', $intern ? 'Intern' : (string) $o->level],
            ['Reports To', $boss], ['Employment', $intern ? 'Internship' : 'Permanent, on probation'], [$intern ? 'Internship Period' : 'Probation Period', $o->months.' months'],
            ['Start Date', $o->start_on->format('j F Y')], ['Monthly Salary', 'RM '.$o->rm()],
        ];
        $p->box($M, $y - 4, $R - $M, count($rows) * 22 + 8, [244, 247, 254], [200, 209, 227]);
        $y += 14;
        foreach ($rows as [$a, $b]) {
            $p->text($M + 14, $y, $a, 10, false, 'left', $grey)->text($M + 150, $y, (string) $b, 10.5, true, 'left', $dk);
            $y += 22;
        }
        $y += 20;

        $lines = ['This offer is valid until '.$o->valid_until->format('j F Y').'. To accept it, please reply to the e-mail that came with this letter, or sign below and return a copy to us.',
            'After you accept, we will send you a private link to fill in and sign your employee information form online. Your appointment is subject to the information you give being true and complete.'];
        if (trim((string) $o->note) !== '') {
            $lines[] = trim((string) $o->note);
        }
        foreach ($lines as $para) {
            foreach (self::wrap($para, $R - $M, 10) as $line) {
                $p->text($M, $y, $line, 10, false, 'left', $dk);
                $y += 14.5;
            }
            $y += 8;
        }

        $y = max($y + 30, 600);
        $p->text($M, $y, 'For '.Company::name(), 10, true, 'left', $dk);
        $p->line($M, $y + 50, $M + 190, $y + 50, 0.8, $dk);
        $p->text($M, $y + 64, $o->sender?->name ?? 'Human Resources', 10, false, 'left', $dk);
        $p->text($M, $y + 77, 'Human Resources', 9, false, 'left', $grey);

        $p->text(300, $y, 'Accepted by the candidate', 10, true, 'left', $dk);
        $p->line(300, $y + 50, $R, $y + 50, 0.8, $dk);
        $p->text(300, $y + 64, $c->name, 10, false, 'left', $dk);
        $p->text(300, $y + 77, 'Signature and date', 9, false, 'left', $grey);

        return $p->output();
    }

    /** @return list<string> */
    private static function wrap(string $s, float $max, float $size): array
    {
        $out = [];
        $cur = '';
        foreach (preg_split('/\s+/', trim($s)) as $w) {
            $try = $cur === '' ? $w : $cur.' '.$w;
            if ($cur !== '' && SimplePdf::width($try, $size) > $max) {
                $out[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        $out[] = $cur;

        return $out;
    }
}
