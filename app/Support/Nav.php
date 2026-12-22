<?php

namespace App\Support;

use App\Models\Employee;

/** The sidebar. Items for parts of the system that are not built yet are simply absent. */
class Nav
{
    /** @return array<int, array{group: string, items: array<int, array{route: string, label: string, icon: string, params?: array}>}> */
    public static function for(Employee $me): array
    {
        $people = ($me->seesAll() || $me->isHead())
            ? ['route' => 'people', 'label' => 'People', 'icon' => 'users']
            : ['route' => 'people.show', 'label' => 'My Profile', 'icon' => 'users', 'params' => ['employee' => $me->code]];

        $groups = [
            ['group' => 'Overview', 'items' => [
                ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'home'],
                ['route' => 'approvals', 'label' => 'Approvals', 'icon' => 'inbox'],
                ...($me->isSystem() ? [] : [['route' => 'announcements', 'label' => 'Announcements', 'icon' => 'megaphone']]),
            ]],
            ['group' => 'People', 'items' => array_values(array_filter([
                $people,
                $me->seesAll() ? ['route' => 'departments', 'label' => 'Departments & Teams', 'icon' => 'cols'] : null,
                ['route' => 'org', 'label' => 'Org Chart', 'icon' => 'org'],
                ['route' => 'documents', 'label' => 'Documents', 'icon' => 'file'],
            ]))],
            ['group' => 'Employee Journey', 'items' => $me->canRecruit() ? [
                ['route' => 'recruitment', 'label' => 'Recruitment', 'icon' => 'briefcase'],
                ['route' => 'onboarding', 'label' => 'Onboarding & Exit', 'icon' => 'userplus'],
                ['route' => 'probation', 'label' => 'Probation & Interns', 'icon' => 'hourglass'],
            ] : []],
            ['group' => 'Time', 'items' => [
                ['route' => 'attendance', 'label' => 'Attendance', 'icon' => 'clock'],
                ['route' => 'leave', 'label' => 'Leave', 'icon' => 'calendar'],
                ['route' => 'holidays', 'label' => 'Public Holidays', 'icon' => 'sun'],
            ]],
            ['group' => 'Pay', 'items' => [
                ['route' => 'claims', 'label' => 'Claims', 'icon' => 'receipt'],
                ['route' => 'benefits', 'label' => 'Benefits', 'icon' => 'heart'],
                ...($me->seesAll() ? [['route' => 'payroll', 'label' => 'Payroll', 'icon' => 'wallet']] : []),
                ...($me->isSystem() ? [] : [['route' => 'payslips', 'label' => 'My Payslips', 'icon' => 'dollar']]),
            ]],
            ['group' => 'Admin', 'items' => [
                ...($me->canOpenAdmin() ? [['route' => 'permissions', 'label' => 'Permissions', 'icon' => 'key'], ['route' => 'settings', 'label' => 'Settings', 'icon' => 'gear']] : []),
                ['route' => 'audit', 'label' => 'Audit History', 'icon' => 'list'],
            ]],
        ];

        return array_values(array_filter($groups, fn ($g) => $g['items'] !== []));
    }

    /** Counts shown beside sidebar items: what waits in Approvals, and candidates needing a first step in Recruitment. */
    public static function badges(Employee $me): array
    {
        $b = ['approvals' => Approvals::count($me), 'announcements' => Announcements::unreadCount($me)];
        if ($me->canRecruit()) {
            $b['recruitment'] = \App\Models\Candidate::whereIn('stage', ['Applied', 'Reviewing', 'Hire decision'])->get()->filter(fn ($c) => $me->canManageCandidate($c))->count();
        }

        return $b;
    }

    public static function active(array $item): bool
    {
        $r = request()->route()?->getName();

        return match ($item['route']) {
            'people' => in_array($r, ['people', 'people.show', 'people.edit'], true) && $item['label'] === 'People',
            'people.show' => in_array($r, ['people.show', 'people.edit'], true) && (request()->route('employee')?->code ?? request()->route('employee')) === ($item['params']['employee'] ?? null),
            'recruitment' => in_array($r, ['recruitment', 'candidates.create', 'candidates.show', 'candidates.edit'], true),
            'payroll' => in_array($r, ['payroll', 'payroll.show'], true),
            default => $r === $item['route'],
        };
    }
}
