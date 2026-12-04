<?php

namespace App\Http\Controllers;

use App\Enums\AspirantOffice;
use App\Models\Aspirant;
use App\Support\ElectionOffices;
use App\Support\LocationChain;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * The public website: Home, Aspirants, About, Priorities and Contact, each its own page.
 * Only public information is shown here (names, offices, constituencies, photos, vision).
 */
class PublicSiteController extends Controller
{
    /** Offices in the order a visitor expects to see them. */
    private const ORDER = ['governor', 'deputy_governor', 'senate', 'house_of_reps', 'house_of_assembly', 'chairman', 'vice_chairman', 'councillor', 'president', 'vice_president', 'other'];

    public function home()
    {
        return Inertia::render('Welcome', ['coverage' => $this->coverage()]);
    }

    public function aspirants()
    {
        $aspirants = Aspirant::query()->with(['user:id,first_name,middle_name,last_name,avatar', 'constituency:id,name'])->get()
            ->filter(fn (Aspirant $a) => $a->user)
            ->sortBy(fn (Aspirant $a) => sprintf('%02d|%s|%s', ($i = array_search($a->office?->value, self::ORDER, true)) === false ? 99 : $i, $a->constituency?->name, $a->user->last_name))
            ->map(fn (Aspirant $a) => [
                'id' => $a->id,
                'name' => trim(collect([$a->user->first_name, $a->user->middle_name, $a->user->last_name])->filter()->implode(' ')),
                'title' => $a->title,
                'office' => $a->office?->value,
                'office_label' => $a->office ? $this->officeLabel($a->office) : 'Aspirant',
                'constituency' => $a->constituency?->name,
                'vision' => $a->vision,
                'mission' => $a->mission,
                'photo' => $this->photoUrl($a),
            ])->values();

        return Inertia::render('public/Aspirants', ['aspirants' => $aspirants]);
    }

    public function about()
    {
        return Inertia::render('public/About', ['coverage' => $this->coverage()]);
    }

    public function priorities()
    {
        return Inertia::render('public/Priorities');
    }

    public function contact()
    {
        return Inertia::render('public/Contact', ['contact' => array_filter(config('site.contact', []))]);
    }

    /** An aspirant's photo, public on purpose (campaign material). Other profile pictures stay private. */
    public function photo(Aspirant $aspirant)
    {
        $path = $aspirant->user?->avatar;
        abort_unless($path && ! str_starts_with($path, 'http') && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
    }

    private function photoUrl(Aspirant $a): ?string
    {
        if ($a->picture && str_starts_with($a->picture, 'http')) {
            return $a->picture;
        }
        $avatar = $a->user?->avatar;
        if ($avatar && str_starts_with($avatar, 'http')) {
            return $avatar;
        }

        return $avatar ? route('public.aspirants.photo', $a, false) : null;
    }

    private function officeLabel(AspirantOffice $office): string
    {
        return match ($office) {
            AspirantOffice::DEPUTY_GOVERNOR => 'Deputy Governor',
            AspirantOffice::SENATE => 'Senate',
            AspirantOffice::VICE_CHAIRMAN => 'Vice Chairman',
            AspirantOffice::VICE_PRESIDENT => 'Vice President',
            default => ElectionOffices::labelFor($office->value),
        };
    }

    /** Real counts for the operating state (cached for an hour). Never breaks the public pages. */
    private function coverage(): array
    {
        try {
            return $this->countCoverage();
        } catch (\Throwable $e) {
            report($e);

            return ['lgas' => 0, 'wards' => 0, 'pus' => 0, 'voters' => 0];
        }
    }

    private function countCoverage(): array
    {
        return Cache::remember('public.coverage.v1', 3600, function () {
            $state = LocationChain::operatingStateId();
            if (! $state) {
                return ['lgas' => 0, 'wards' => 0, 'pus' => 0, 'voters' => 0];
            }

            return [
                'lgas' => DB::table('lgas')->whereIn('id', LocationChain::within('lga', 'state', $state))->count(),
                'wards' => DB::table('wards')->whereIn('id', LocationChain::within('ward', 'state', $state))->count(),
                'pus' => DB::table('pus')->whereIn('id', LocationChain::within('pu', 'state', $state))->count(),
                'voters' => (int) DB::table('pus')->whereIn('id', LocationChain::within('pu', 'state', $state))->sum('registered_voters'),
            ];
        });
    }
}
