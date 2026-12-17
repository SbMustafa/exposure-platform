<?php

use App\Http\Controllers\AccountsController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AntiBotController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExposureController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\FreeScanController;
use App\Http\Controllers\LeakedPasswordController;
use App\Http\Controllers\Org\AuditLogController;
use App\Http\Controllers\Org\ConsoleController;
use App\Http\Controllers\Org\EmployeeController;
use App\Http\Controllers\Org\MemberController;
use App\Http\Controllers\Org\OrganizationController;
use App\Http\Controllers\Org\ReportController;
use App\Http\Controllers\Removal\MandateController;
use App\Http\Controllers\Removal\RemovalController;
use App\Http\Controllers\ScanStatusController;
use App\Http\Controllers\Settings\AccountController;
use App\Http\Controllers\Settings\PreferencesController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SessionController;
use App\Http\Controllers\SupportAccessController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'pages.home')->name('home');
Route::view('/outils/mot-de-passe', 'pages.password-check')->name('tools.password');

Route::get('/anti-robot', AntiBotController::class)->middleware('throttle:30,1')->name('antibot');
Route::get('/langue/{locale}', [PreferencesController::class, 'locale'])->name('locale');

Route::post('/analyse-gratuite', [FreeScanController::class, 'store'])
    ->middleware('throttle:free-scan')->name('free-scan.store');
Route::view('/analyse-gratuite/envoyee', 'free-scan.sent')->name('free-scan.sent');
Route::post('/analyse-gratuite/domaine', [FreeScanController::class, 'storeDomain'])
    ->middleware('throttle:free-scan')->name('free-scan.domain.store');
Route::get('/analyse-gratuite/domaine/{id}', [FreeScanController::class, 'showDomain'])
    ->middleware('throttle:60,1')->name('free-scan.domain');
Route::get('/analyse-gratuite/{freeScan}/inscription', [FreeScanController::class, 'claim'])
    ->middleware(['signed', 'throttle:20,1'])->name('free-scan.claim');

// Stripe webhook: no session, no CSRF; authenticated by its signature.
Route::post('/stripe/webhook', [BillingController::class, 'webhook'])->middleware('throttle:120,1')->name('billing.webhook');

// Account area: logged in with a confirmed email.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/tableau-de-bord', DashboardController::class)->name('dashboard');
    Route::get('/statut-analyses', [ScanStatusController::class, 'show'])->middleware('throttle:120,1')->name('scans.status');
    Route::post('/tout-analyser', [ScanStatusController::class, 'scanAll'])->middleware('throttle:6,1')->name('scans.all');

    Route::get('/elements', [AssetController::class, 'index'])->name('assets.index');
    Route::post('/elements', [AssetController::class, 'store'])->middleware('throttle:sensitive')->name('assets.store');
    Route::post('/elements/domaines', [AssetController::class, 'storeDomain'])->middleware('throttle:sensitive')->name('assets.domains.store');
    Route::post('/elements/noms-utilisateur', [AssetController::class, 'storeUsername'])->middleware('throttle:sensitive')->name('assets.usernames.store');
    Route::post('/elements/telephones', [AssetController::class, 'storePhone'])->middleware('throttle:sensitive')->name('assets.phones.store');
    Route::get('/ma-fiche', [ExposureController::class, 'show'])->name('exposure.show');
    Route::get('/elements/{asset}', [AssetController::class, 'show'])->name('assets.show');
    Route::post('/elements/{asset}/certifier', [AssetController::class, 'attest'])->middleware('throttle:sensitive')->name('assets.attest');
    Route::get('/elements/{asset}/mots-de-passe', [LeakedPasswordController::class, 'index'])->middleware('password.confirm')->name('assets.passwords');
    Route::post('/elements/{asset}/mots-de-passe', [LeakedPasswordController::class, 'reveal'])->middleware(['password.confirm', 'throttle:10,1'])->name('assets.passwords.reveal');
    Route::get('/comptes', [AccountsController::class, 'index'])->name('accounts.index');
    Route::post('/elements/{asset}/verifier-domaine', [AssetController::class, 'verifyDomain'])->name('assets.domains.verify');
    Route::post('/elements/{asset}/analyser', [AssetController::class, 'scan'])->name('assets.scan');
    Route::delete('/elements/{asset}', [AssetController::class, 'destroy'])->name('assets.destroy');
    Route::get('/elements/{asset}/verifier', [AssetController::class, 'verify'])
        ->middleware(['signed', 'throttle:sensitive'])->name('assets.verify');

    Route::get('/resultats', [FindingController::class, 'index'])->name('findings.index');
    Route::get('/resultats/suivant', [FindingController::class, 'next'])->name('findings.next');
    Route::get('/resultats/{finding}', [FindingController::class, 'show'])->name('findings.show');
    Route::post('/resultats/{finding}/etapes', [FindingController::class, 'toggleStep'])->name('findings.steps');
    Route::post('/resultats/{finding}/statut', [FindingController::class, 'updateStatus'])->name('findings.status');
    Route::post('/resultats/{finding}/attribution', [FindingController::class, 'assign'])->name('findings.assign');
    Route::post('/resultats/{finding}/commentaires', [FindingController::class, 'comment'])->middleware('throttle:30,1')->name('findings.comment');
    Route::post('/resultats-groupes', [FindingController::class, 'bulk'])->name('findings.bulk');

    // GDPR removal engine (phase 5), personal space
    Route::prefix('suppression')->group(function () {
        Route::get('/', [RemovalController::class, 'index'])->name('removal.index');
        Route::get('/mandat', [MandateController::class, 'show'])->name('removal.mandate');
        Route::post('/mandat', [MandateController::class, 'sign'])->middleware('throttle:10,1')->name('removal.mandate.sign');
        Route::delete('/mandat', [MandateController::class, 'revoke'])->name('removal.mandate.revoke');
        Route::post('/courtiers/scan', [RemovalController::class, 'scanBrokers'])->middleware('throttle:5,10')->name('removal.brokers.scan');
        Route::post('/courtiers/{listing}', [RemovalController::class, 'confirmListing'])->name('removal.brokers.confirm');
        Route::post('/demandes', [RemovalController::class, 'store'])->middleware('throttle:30,1')->name('removal.store');
        Route::post('/google', [RemovalController::class, 'storeGoogle'])->middleware('throttle:30,1')->name('removal.google');
        Route::get('/demandes/{removal}', [RemovalController::class, 'show'])->name('removal.show');
        Route::get('/demandes/{removal}/lettre.pdf', [RemovalController::class, 'letter'])->middleware('throttle:20,1')->name('removal.letter');
        Route::get('/demandes/{removal}/plainte-cnil.pdf', [RemovalController::class, 'complaint'])->middleware('throttle:20,1')->name('removal.complaint');
        Route::post('/demandes/{removal}/statut', [RemovalController::class, 'transition'])->name('removal.transition');
    });

    // Organizations (Business)
    Route::get('/console', [ConsoleController::class, 'index'])->name('console');
    Route::get('/organisations/nouvelle', [OrganizationController::class, 'create'])->name('org.create');
    Route::post('/organisations', [OrganizationController::class, 'store'])->middleware('throttle:5,60')->name('org.store');
    Route::post('/espace', [OrganizationController::class, 'switch'])->name('workspace.switch');
    Route::get('/invitations/{token}', [MemberController::class, 'accept'])->middleware('throttle:20,1')->name('invitations.accept');
    Route::prefix('organisation')->group(function () {
        Route::get('/parametres', [OrganizationController::class, 'edit'])->name('org.settings');
        Route::put('/parametres', [OrganizationController::class, 'update'])->name('org.update');
        Route::post('/parametres/webhook/test', [OrganizationController::class, 'testWebhook'])->middleware('throttle:10,1')->name('org.webhook.test');
        Route::delete('/', [OrganizationController::class, 'destroy'])->middleware('password.confirm')->name('org.destroy');
        Route::get('/membres', [MemberController::class, 'index'])->name('org.members');
        Route::post('/membres/invitations', [MemberController::class, 'invite'])->middleware('throttle:20,1')->name('org.invite');
        Route::delete('/membres/invitations/{invitation}', [MemberController::class, 'revokeInvitation'])->name('org.invitations.revoke');
        Route::put('/membres/{member}', [MemberController::class, 'updateRole'])->name('org.members.role');
        Route::delete('/membres/{member}', [MemberController::class, 'remove'])->name('org.members.remove');
        Route::post('/transfert', [MemberController::class, 'transfer'])->name('org.transfer');
        Route::post('/quitter', [MemberController::class, 'leave'])->name('org.leave');
        Route::get('/salaries', [EmployeeController::class, 'index'])->name('org.employees');
        Route::post('/salaries', [EmployeeController::class, 'import'])->middleware('throttle:10,1')->name('org.employees.import');
        Route::post('/salaries/depuis-les-fuites', [EmployeeController::class, 'importFromBreaches'])->middleware('throttle:5,1')->name('org.employees.from-breaches');
        Route::post('/salaries/{asset}/depart', [EmployeeController::class, 'offboard'])->name('org.employees.offboard');
        Route::get('/salaries/notice', [EmployeeController::class, 'notice'])->name('org.employees.notice');
        Route::get('/journal', [AuditLogController::class, 'index'])->name('org.audit');
        Route::get('/rapports', [ReportController::class, 'index'])->name('org.reports');
        Route::get('/rapports/{kind}.pdf', [ReportController::class, 'download'])->middleware('throttle:10,1')->name('org.reports.download');
        Route::get('/rapports/resultats.{format}', [ReportController::class, 'export'])->middleware('throttle:10,1')->name('org.reports.export')->where('format', 'csv|json');
    });

    Route::get('/parametres/acces-support', [SupportAccessController::class, 'index'])->name('support-access.index');
    Route::post('/parametres/acces-support/{grant}', [SupportAccessController::class, 'decide'])->name('support-access.decide');

    // Platform back-office: staff only (404 for everyone else), second factor required, password re-confirmed.
    Route::prefix('admin')->middleware(['staff', 'password.confirm'])->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/comptes', [AdminController::class, 'users'])->name('users');
        Route::get('/comptes/{user}', [AdminController::class, 'user'])->name('user');
        Route::post('/comptes/{user}/acces', [AdminController::class, 'requestAccess'])->middleware('throttle:10,1')->name('user.access');
        Route::get('/organisations', [AdminController::class, 'organizations'])->name('organizations');
        Route::get('/journal', [AdminController::class, 'auditLog'])->name('audit');
        Route::middleware('staff:super_admin')->group(function () {
            Route::post('/comptes/{user}/suspendre', [AdminController::class, 'suspend'])->name('user.suspend');
            Route::post('/comptes/{user}/reactiver', [AdminController::class, 'unsuspend'])->name('user.unsuspend');
            Route::get('/operations', [AdminController::class, 'operations'])->name('operations');
            Route::post('/operations/modules', [AdminController::class, 'toggleModule'])->name('modules');
            Route::post('/operations/domaines-bloques', [AdminController::class, 'blockDomain'])->name('domains.block');
            Route::delete('/operations/domaines-bloques', [AdminController::class, 'unblockDomain'])->name('domains.unblock');
        });
    });

    Route::get('/abonnement', [BillingController::class, 'show'])->name('billing.show');
    Route::post('/abonnement/paiement', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');
    Route::post('/abonnement/gestion', [BillingController::class, 'portal'])->middleware('throttle:10,1')->name('billing.portal');

    Route::get('/parametres/securite', SecurityController::class)
        ->middleware('password.confirm')->name('settings.security');
    Route::delete('/parametres/sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
    Route::delete('/parametres/sessions', [SessionController::class, 'destroyOthers'])->middleware('password.confirm')->name('sessions.destroy-others');

    Route::get('/parametres/preferences', [PreferencesController::class, 'edit'])->name('settings.preferences');
    Route::put('/parametres/preferences', [PreferencesController::class, 'update'])->name('settings.preferences.update');
    Route::post('/parametres/theme', [PreferencesController::class, 'theme'])->name('settings.theme');

    Route::middleware('password.confirm')->group(function () {
        Route::get('/parametres/compte', [AccountController::class, 'show'])->name('settings.account');
        Route::get('/parametres/compte/export.json', [AccountController::class, 'exportJson'])->middleware('throttle:5,1')->name('account.export.json');
        Route::get('/parametres/compte/export.csv', [AccountController::class, 'exportCsv'])->middleware('throttle:5,1')->name('account.export.csv');
        Route::post('/parametres/compte/suppression', [AccountController::class, 'requestDeletion'])->name('account.delete.request');
    });
    Route::get('/parametres/compte/suppression/{user}', [AccountController::class, 'confirmDeletion'])
        ->middleware('signed')->name('account.delete.confirm');
    Route::delete('/parametres/compte/suppression/{user}', [AccountController::class, 'destroy'])
        ->middleware('signed')->name('account.delete');
});
