<?php

namespace App\Http\Controllers;

use App\Enums\AssetType;
use App\Models\Finding;
use App\Services\Breach\BreachSource;
use App\Services\Findings\DataTypes;
use App\Support\Workspace;
use Illuminate\View\View;

/**
 * "Ma fiche d'exposition": one consolidated view of everything leaked about the person, built by
 * anchoring on their own verified identifiers (emails, phone). Data types are aggregated across all
 * sources; the identity profile gives context. Personal workspace only.
 */
class ExposureController extends Controller
{
    public function show(Workspace $ws): View
    {
        abort_if($ws->isOrganization(), 404);
        $user = $ws->user;

        $assets = $user->assets()->monitored()->whereIn('type', [AssetType::Email, AssetType::Phone, AssetType::Username])->get();
        $findings = $user->findings()->with('asset')->get();
        $open = $findings->filter(fn (Finding $f) => $f->status->isOpen());

        // Which data types leaked, and in how many distinct sources, across every identifier.
        $exposed = [];
        foreach ($open as $f) {
            foreach ($f->data_types ?? [] as $type) {
                $exposed[$type] ??= ['count' => 0, 'assets' => []];
                $exposed[$type]['count']++;
                if ($f->asset) {
                    $exposed[$type]['assets'][$f->asset->display_value] = true;
                }
            }
        }
        uasort($exposed, fn ($a, $b) => $b['count'] <=> $a['count']);
        $exposedData = collect($exposed)->map(fn ($v, $type) => [
            'label' => DataTypes::label($type),
            'sensitive' => in_array($type, [...DataTypes::SENSITIVE, ...DataTypes::PERSONAL], true),
            'assets' => array_keys($v['assets']),
        ]);

        return view('exposure.show', [
            'identity' => $user->identity(),
            'assets' => $assets,
            'exposedData' => $exposedData,
            'breachCount' => $open->whereIn('type', ['breach_password', 'breach_no_password'])->count(),
            'stealerCount' => $open->where('module', 'stealer')->count(),
            'accountCount' => $open->where('module', 'footprint')->count(),
            'score' => $user->latestScore,
            'hasPaidProvider' => ! app(BreachSource::class)->isSimulated() && config('providers.breach.driver') !== 'leakcheck',
        ]);
    }
}
