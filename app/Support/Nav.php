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

        return [
            ['group' => 'Overview', 'items' => [
                ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'home'],
                ['route' => 'org', 'label' => 'Org Chart', 'icon' => 'org'],
            ]],
            ['group' => 'People', 'items' => [$people]],
            ['group' => 'Admin', 'items' => [
                ['route' => 'audit', 'label' => 'Audit History', 'icon' => 'shield'],
            ]],
        ];
    }

    public static function active(array $item): bool
    {
        $r = request()->route()?->getName();

        return match ($item['route']) {
            'people' => in_array($r, ['people', 'people.show', 'people.edit'], true) && $item['label'] === 'People',
            'people.show' => in_array($r, ['people.show', 'people.edit'], true) && (request()->route('employee')?->code ?? request()->route('employee')) === ($item['params']['employee'] ?? null),
            default => $r === $item['route'],
        };
    }
}
