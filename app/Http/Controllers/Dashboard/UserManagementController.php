<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserManagement\SaveAdminRequest;
use App\Models\User;
use App\Support\Jurisdiction;
use App\Support\LocationChain;
use App\Support\PerPage;
use App\Traits\StoresUserAvatar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/**
 * Super admins manage the admins who help them. Every admin works one area (the whole state,
 * a zone, an LGA or a ward) and sees and manages only what is inside it. Field users (agents,
 * coordinators, mobilizers...) keep being managed from their own pages.
 */
class UserManagementController extends Controller
{
    use StoresUserAvatar;

    private const LOCATION = ['state_id', 'zone_id', 'lga_id', 'ward_id'];

    public function index(Request $request)
    {
        $this->authorizeManager($request);

        // Super admins never appear here (like the signed-in user on the other tables).
        $page = $this->admins()
            ->with(['profile', 'roles:id,name'])
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$s}%")->orWhere('last_name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->when($request->status, fn ($q, $v) => $q->where('is_active', $v === 'active'))
            ->orderBy('first_name')
            ->paginate(PerPage::from($request))->withQueryString();

        return Inertia::render('dashboard/users/Index', [
            'users' => [
                'data' => collect($page->items())->map(fn (User $u) => $this->row($u, $request->user()))->all(),
                'meta' => [
                    'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                    'from' => $page->firstItem(), 'to' => $page->lastItem(),
                    'per_page' => $page->perPage(), 'total' => $page->total(),
                ],
            ],
            'statistics' => [
                'admins' => $this->admins()->count(),
                'active' => $this->admins()->where('is_active', true)->count(),
                'suspended' => $this->admins()->where('is_active', false)->count(),
            ],
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function store(SaveAdminRequest $request)
    {
        DB::transaction(function () use ($request) {
            $data = $request->validated();
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ]);
            $user->assignRole(Role::ADMIN->value);
            $user->profile()->create($this->profile($data));
            $this->syncUserAvatar($user, $request);
        });

        return back()->with('success', 'Admin created.');
    }

    public function update(SaveAdminRequest $request, User $admin)
    {
        $this->ensureAdmin($admin);

        DB::transaction(function () use ($request, $admin) {
            $data = $request->validated();
            $admin->update([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                ...(! empty($data['password']) ? ['password' => Hash::make($data['password'])] : []),
            ]);
            $admin->profile()->updateOrCreate(['user_id' => $admin->id], $this->profile($data));
            $this->syncUserAvatar($admin, $request);
        });

        Jurisdiction::flush();

        return back()->with('success', 'Admin updated.');
    }

    public function status(Request $request, User $admin)
    {
        $this->authorizeManager($request);
        $this->ensureAdmin($admin);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        $admin->update(['is_active' => $data['is_active']]); // suspension signs him out (UserSecurityObserver)

        return back()->with('success', $data['is_active'] ? 'Admin reactivated.' : 'Admin suspended and signed out.');
    }

    public function destroy(Request $request, User $admin)
    {
        $this->authorizeManager($request);
        $this->ensureAdmin($admin);
        $admin->delete();

        return back()->with('success', 'Admin deleted.');
    }

    /* ------------------------------------------------------------------ */

    private function authorizeManager(Request $request): void
    {
        abort_unless($request->user()->checkPermissionTo('users.manage'), 403);
    }

    /** Only admins are managed here; super admins are never edited from this page. */
    private function ensureAdmin(User $user): void
    {
        abort_unless($user->hasRole(Role::ADMIN->value) && ! $user->hasRole(Role::SUPER_ADMIN->value), 404);
    }

    private function profile(array $data): array
    {
        $place = array_intersect_key($data, array_flip(self::LOCATION));

        // Clear lower levels that were not picked, so moving an admin up a level widens his area.
        return ['phone' => $data['phone'] ?? null, 'pu_id' => null]
            + array_merge(array_fill_keys(self::LOCATION, null), $place);
    }

    /** Admins only: anyone who also holds the super admin role is left out. */
    private function admins()
    {
        return User::role(Role::ADMIN->value)
            ->whereDoesntHave('roles', fn ($r) => $r->where('name', Role::SUPER_ADMIN->value));
    }

    private function row(User $u, User $viewer): array
    {
        $j = Jurisdiction::for($u);
        $p = $u->profile;

        return [
            'id' => $u->id,
            'first_name' => $u->first_name,
            'last_name' => $u->last_name,
            'email' => $u->email,
            'phone' => $p?->phone,
            'avatar_url' => $u->avatar_url,
            'status' => $u->is_active ? 'active' : 'inactive',
            'area_level' => $j->level,
            'area' => $j->name() ?? 'No area',
            'state_id' => $p?->state_id, 'zone_id' => $p?->zone_id, 'lga_id' => $p?->lga_id, 'ward_id' => $p?->ward_id,
            'last_login_at' => $u->last_login_at?->toISOString(),
            'can_manage' => ! $u->is($viewer),
        ];
    }
}
