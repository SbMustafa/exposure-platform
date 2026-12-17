<?php

namespace App\View\Composers;

use App\Enums\ScanStatus;
use App\Support\Workspace;
use Illuminate\View\View;

/**
 * Sidebar data: sections, links and live counters for the current workspace.
 * Computed once per request (the layout is rendered once).
 */
class NavigationComposer
{
    public function compose(View $view): void
    {
        $ws = app(Workspace::class);
        $owner = $ws->owner();
        $open = fn (?string $module = null) => $owner->findings()->open()->when($module, fn ($q) => $q->where('module', $module))->count();

        // The MSP console only makes sense when the user manages more than one organization.
        $isMsp = $ws->user->organizations()->count() >= 2;
        $top = array_filter([
            ['dashboard', ['dashboard'], 'Tableau de bord', 'home', null],
            $isMsp ? ['console', ['console'], 'Console MSP', 'building', null] : null,
        ]);

        if ($ws->isOrganization()) {
            $sections = [
                null => $top,
                'Exposition' => array_filter([
                    $ws->can('view_findings') ? ['findings.index', ['findings.*'], 'Résultats', 'alert', $open()] : null,
                    ['assets.index', ['assets.*'], 'Domaines', 'globe', null],
                    ['org.employees', ['org.employees*'], 'Salariés', 'users', null],
                    ['org.reports', ['org.reports*'], 'Rapports', 'document', null],
                    $ws->can('manage_members') ? ['removal.index', ['removal.*'], 'Suppression RGPD', 'trash', $owner->removalRequests()->open()->count() ?: null] : null,
                ]),
                'Organisation' => array_filter([
                    $ws->can('manage_members') ? ['org.members', ['org.members*', 'org.settings', 'org.audit'], 'Équipe et réglages', 'building', null] : null,
                    $ws->can('manage_billing') ? ['billing.show', ['billing.*'], 'Abonnement', 'card', null] : null,
                ]),
            ];
        } else {
            $sections = [
                null => $top,
                'Mon exposition' => [
                    ['exposure.show', ['exposure.show'], 'Ma fiche', 'shield', null],
                    ['findings.index', ['findings.index', 'findings.show', 'findings.next'], 'Tous les résultats', 'alert', $open()],
                    ['findings.index', [], 'Fuites de données', 'database', $open('breach'), ['module' => 'breach']],
                    ['findings.index', [], 'Logiciels espions', 'bug', $open('stealer'), ['module' => 'stealer']],
                    ['accounts.index', ['accounts.*'], 'Mes comptes', 'eye', $open('footprint')],
                    ['assets.index', ['assets.*'], 'Éléments surveillés', 'at', null],
                ],
                'Suppression' => [
                    ['removal.index', ['removal.*'], 'Suppression RGPD', 'trash', $owner->removalRequests()->open()->count() ?: null],
                ],
            ];
        }

        $view->with('navSections', array_filter($sections));
        $view->with('navModule', request()->query('module'));
        $view->with('liveScanning', $owner->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->exists());
    }
}
