<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

final class NavigationBuilder
{
    public static function for(User $user): array
    {
        $key = match (Access::layoutFor($user)) {
            'app' => 'management',
            'portal' => 'portal',
            default => null, // suspended or nothing assigned: no menu at all
        };
        if (! $key) {
            return [];
        }
        $groups = [];

        foreach (config("navigation.{$key}", []) as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (isset($item['can']) && ! $user->checkPermissionTo($item['can'])) {
                    continue;
                }

                // Optional: campaign-wide pages for super admins and state-wide admins only.
                if (! empty($item['stateWide']) && ! Access::isStateWide($user)) {
                    continue;
                }

                // Optional: show only to some dashboards (e.g. ['admin', 'scoped']).
                if (isset($item['dashboards']) && ! in_array(Access::dashboardFor($user), $item['dashboards'], true)) {
                    continue;
                }

                // Optional: show only to users working at this jurisdiction level (e.g. ward agents).
                if (isset($item['level']) && Jurisdiction::for($user)->level !== $item['level']) {
                    continue;
                }

                $ready = Route::has($item['route']);

                // No route and no planned path: hide it. With a path: show it as "coming soon".
                if (! $ready && ! isset($item['path'])) {
                    continue;
                }

                $items[] = [
                    'label' => $item['label'],
                    'href' => $ready ? route($item['route'], [], false) : $item['path'],
                    'icon' => $item['icon'],
                    'exact' => $item['exact'] ?? false,
                    'featured' => $item['featured'] ?? false,
                    'ready' => $ready,
                ];
            }

            if ($items) {
                $groups[] = ['group' => $group['group'], 'items' => $items];
            }
        }

        return $groups;
    }
}
