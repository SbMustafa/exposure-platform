<?php

use App\Enums\AssetStatus;
use App\Enums\FindingStatus;
use App\Enums\ScanStatus;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Finding;
use App\Models\FreeScan;
use App\Models\Organization;
use App\Models\RemovalRequest;
use App\Models\Scan;
use App\Models\SecurityEvent;
use App\Models\StaffAuditLog;
use App\Models\User;
use App\Notifications\FindingDueReminder;
use App\Notifications\MonthlyReport;
use App\Notifications\MonthlySummary;
use App\Notifications\RemovalReminder;
use App\Services\AlertDispatcher;
use App\Services\Broker\BrokerScanLauncher;
use App\Services\Findings\ActionPlan;
use App\Services\Findings\Playbooks;
use App\Services\Findings\ScoreCalculator;
use App\Services\Removal\RemovalLifecycle;
use App\Services\Reports\ReportBuilder;
use App\Services\ScanLauncher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

// Daily re-scan of every verified asset that was not scanned in the last 20 hours.
Artisan::command('scans:schedule', function (ScanLauncher $scans) {
    $count = 0;
    Asset::verified()->monitored()
        ->where(fn ($q) => $q->whereNotNull('organization_id')->orWhereHas('user', fn ($u) => $u->whereNull('deactivated_at')))
        ->where(fn ($q) => $q->whereNull('last_scanned_at')->orWhere('last_scanned_at', '<', now()->subHours(20)))
        ->lazyById(200)
        ->each(function (Asset $asset) use ($scans, &$count) {
            $scans->start($asset, 'scheduled');
            $count++;
        });
    $this->info("{$count} scans queued.");
})->purpose('Queue the scheduled re-scans');

// Ownership proofs expire after 12 months: scans stop until the owner confirms again.
Artisan::command('assets:expire', function () {
    $n = Asset::verified()->whereNotNull('reverify_at')->where('reverify_at', '<', now())
        ->update(['status' => AssetStatus::Expired]);
    $this->info("{$n} assets expired.");
})->purpose('Expire asset ownership proofs older than 12 months');

// Accepted risks come back after their expiry date.
Artisan::command('findings:reopen-expired', function (ScoreCalculator $scores) {
    $expired = Finding::where('status', FindingStatus::AcceptedRisk)->where('accepted_until', '<', today());
    $userIds = (clone $expired)->whereNotNull('user_id')->pluck('user_id')->unique();
    $orgIds = (clone $expired)->whereNotNull('organization_id')->pluck('organization_id')->unique();
    $expired->update(['status' => FindingStatus::New, 'accepted_until' => null, 'alerted_at' => null]);
    User::whereIn('id', $userIds)->each(fn (User $u) => $scores->snapshot($u));
    Organization::whereIn('id', $orgIds)->each(fn (Organization $o) => $scores->snapshot($o));
    $this->info(($userIds->count() + $orgIds->count()).' owners updated.');
})->purpose('Reopen accepted risks whose expiry date has passed');

// Free scan traces of visitors who never signed up are deleted after 30 days.
Artisan::command('free-scans:purge', function () {
    $this->info(FreeScan::where('created_at', '<', now()->subDays(30))->delete().' free scans purged.');
})->purpose('Delete free scan traces older than 30 days');

// Urgent alerts held back by quiet hours, then medium/low digests when due.
Artisan::command('alerts:dispatch', function (AlertDispatcher $alerts) {
    $urgent = 0;
    $digests = 0;
    User::whereNull('deactivated_at')
        ->whereHas('findings', fn ($q) => $q->open()->whereNull('alerted_at'))
        ->lazyById(200)
        ->each(function (User $user) use ($alerts, &$urgent, &$digests) {
            $urgent += $alerts->flushUrgent($user);
            $digests += (int) $alerts->sendDigestIfDue($user);
        });
    Organization::whereHas('findings', fn ($q) => $q->open()->whereNull('alerted_at'))
        ->lazyById(100)
        ->each(function (Organization $org) use ($alerts, &$urgent, &$digests) {
            $urgent += $alerts->flushUrgent($org);
            $digests += (int) $alerts->sendDigestIfDue($org);
        });
    $this->info("{$urgent} urgent findings alerted, {$digests} digests sent.");
})->purpose('Send pending urgent alerts and due digests');

// Monthly summary, on the 1st of each month.
Artisan::command('summary:monthly', function (ScoreCalculator $scores, ActionPlan $plan, Playbooks $playbooks) {
    $from = now()->subMonth();
    User::whereNull('deactivated_at')->whereNotNull('email_verified_at')
        ->where(fn ($q) => $q->whereNull('last_monthly_summary_at')->orWhere('last_monthly_summary_at', '<', now()->subDays(20)))
        ->lazyById(200)
        ->each(function (User $user) use ($from, $plan, $playbooks) {
            $current = $user->latestScore;
            $previous = $user->scoreSnapshots()->where('created_at', '<=', $from)->latest('created_at')->first();
            $next = $plan->ordered($user)->first();
            $user->notify(new MonthlySummary(
                score: $current?->score,
                grade: $current?->grade,
                previousScore: $previous?->score,
                fixed: $user->findings()->where('status', FindingStatus::Fixed)->where('resolved_at', '>=', $from)->count(),
                new: $user->findings()->where('first_seen_at', '>=', $from)->count(),
                nextAction: $next ? ($playbooks->nextStep($next)['title'] ?? $next->title) : null,
            ));
            $user->forceFill(['last_monthly_summary_at' => now()])->saveQuietly();
        });
})->purpose('Send the monthly summary email');

// Removal follow-ups: send the 30-day reminder, or escalate to a CNIL complaint past the deadline.
Artisan::command('removal:follow-up', function (RemovalLifecycle $lifecycle) {
    $n = 0;
    RemovalRequest::dueForAction()->lazyById(200)
        ->each(function (RemovalRequest $request) use ($lifecycle, &$n) {
            $lifecycle->remind($request);
            $deadlineMissed = $request->next_action === 'cnil_complaint';
            $owner = $request->owner();
            // Personal: the person. Organization: the members who can act on findings.
            $recipients = $owner instanceof User
                ? ($owner->isActive() ? collect([$owner]) : collect())
                : ($owner?->alertRecipients() ?? collect());
            foreach ($recipients as $user) {
                app()->setLocale($user->preferredLocale());
                $user->notify(new RemovalReminder($request, $deadlineMissed));
            }
            $n++;
        });
    $this->info("{$n} removal follow-ups processed.");
})->purpose('Send removal reminders and escalate overdue requests to a CNIL complaint');

// Nudge the assignee of each open finding that reaches or passes its due date — once per due date.
Artisan::command('findings:overdue', function () {
    $n = 0;
    Finding::query()->open()->whereNotNull('assignee_id')->whereNotNull('due_on')
        ->whereDate('due_on', '<=', today())
        ->where(fn ($q) => $q->whereNull('due_reminded_at')->orWhereColumn('due_reminded_at', '<', 'due_on'))
        ->with('assignee')->lazyById(200)
        ->each(function (Finding $finding) use (&$n) {
            if ($finding->assignee && $finding->assignee->isActive()) {
                $finding->assignee->notify(new FindingDueReminder($finding, $finding->due_on->lt(today())));
                $n++;
            }
            $finding->forceFill(['due_reminded_at' => now()])->saveQuietly();
        });
    $this->info("{$n} due reminders sent.");
})->purpose('Remind assignees of findings that are due or overdue');

// Monthly people-search / data-broker re-scan for every identity (spec: brokers re-checked monthly).
Artisan::command('brokers:rescan', function (BrokerScanLauncher $launcher) {
    $n = 0;
    User::whereNull('deactivated_at')->whereNull('suspended_at')->whereNotNull('email_verified_at')
        ->where(fn ($q) => $q->whereNull('last_broker_scan_at')->orWhere('last_broker_scan_at', '<', now()->subDays(30)))
        ->lazyById(200)
        ->each(function (User $user) use ($launcher, &$n) {
            if ($launcher->start($user)) {
                $n++;
            }
        });
    $this->info("{$n} broker re-scans launched.");
})->purpose('Monthly data-broker re-scan for each identity');

// Deactivated accounts are purged 30 days after the deletion was confirmed (cascade deletes everything).
Artisan::command('accounts:purge', function () {
    $n = 0;
    User::whereNotNull('deactivated_at')->where('deactivated_at', '<', now()->subDays(30))
        ->lazyById(100)->each(function (User $user) use (&$n) {
            $user->delete();
            $n++;
        });
    $this->info("{$n} accounts purged.");
})->purpose('Purge accounts deactivated more than 30 days ago');

// Retention: personal security log 1 year; details of fixed findings 12 months.
Artisan::command('retention:prune', function () {
    $events = SecurityEvent::where('created_at', '<', now()->subYear())->delete();
    $audit = AuditLog::where('created_at', '<', now()->subYear())->delete();
    // Offboarded employees: their findings are deleted 30 days after offboarding (cascade).
    $offboarded = Asset::whereNotNull('offboarded_at')->where('offboarded_at', '<', now()->subDays(30))->delete();
    $this->info("{$audit} audit entries and {$offboarded} offboarded employee addresses deleted.");
    // Fixed findings keep only what is needed for counts and to recognise them at the next scan
    // (deleting them would make an old breach come back as "new").
    $fixed = Finding::where('status', FindingStatus::Fixed)->where('resolved_at', '<', now()->subYear())->whereNotNull('evidence')
        ->update(['evidence' => null, 'summary' => '', 'status_reason' => null]);
    $this->info("{$events} security events deleted, {$fixed} old fixed findings stripped.");
})->purpose('Apply data retention rules');

// Monthly executive summary (PDF) to each organization's owner and admins.
Artisan::command('reports:monthly', function (ReportBuilder $reports) {
    $n = 0;
    Organization::where('monthly_report', true)
        ->where(fn ($q) => $q->whereNull('last_report_at')->orWhere('last_report_at', '<', now()->subDays(20)))
        ->lazyById(50)
        ->each(function (Organization $org) use ($reports, &$n) {
            $recipients = $org->members()->wherePivotIn('role', ['owner', 'admin'])->whereNull('users.deactivated_at')->get();
            foreach ($recipients as $user) {
                // Each recipient gets the report in their own language.
                app()->setLocale($user->preferredLocale());
                $user->notify(new MonthlyReport($org->name, $reports->executive($org), $reports->filename($org, 'executive')));
            }
            $org->forceFill(['last_report_at' => now()])->saveQuietly();
            $n++;
        });
    $this->info("{$n} monthly reports sent.");
})->purpose('Email the monthly executive summary to organizations');

// A scan that never came back from the scanner (worker down, lost job) is marked failed after an hour.
Artisan::command('scans:expire-stuck', function () {
    $n = Scan::whereIn('status', [ScanStatus::Queued, ScanStatus::Running])
        ->where('created_at', '<', now()->subHour())
        ->update(['status' => ScanStatus::Failed, 'error' => 'timeout', 'finished_at' => now()]);
    $this->info("{$n} stuck scans marked failed.");
})->purpose('Fail scans that never completed');

// Development only: mark a domain as verified without publishing a proof (never available in production).
Artisan::command('assets:force-verify {asset}', function (string $asset) {
    if (! app()->isLocal()) {
        $this->error('Only available in the local environment.');

        return 1;
    }
    $a = Asset::findOrFail($asset);
    $a->update(['status' => AssetStatus::Verified, 'verified_at' => now(), 'verification_method' => 'forced', 'reverify_at' => now()->addDay()]);
    $this->info("{$a->display_value} marked verified (local only).");
})->purpose('[local] Mark an asset as verified');

Schedule::command('scans:expire-stuck')->everyFifteenMinutes();
Schedule::command('reports:monthly')->monthlyOn(1, '08:00');
Schedule::command('alerts:dispatch')->hourly()->withoutOverlapping();
Schedule::command('summary:monthly')->monthlyOn(1, '09:00');
Schedule::command('accounts:purge')->dailyAt('01:30');
Schedule::command('retention:prune')->dailyAt('01:45');
Schedule::command('assets:expire')->dailyAt('02:00');
Schedule::command('findings:reopen-expired')->dailyAt('02:10');
Schedule::command('free-scans:purge')->dailyAt('02:20');
Schedule::command('removal:follow-up')->dailyAt('08:30');
Schedule::command('findings:overdue')->dailyAt('08:15');
Schedule::command('brokers:rescan')->monthlyOn(2, '04:00');
Schedule::command('scans:schedule')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Creates (or promotes) a platform staff account. The password is shown once; 2FA is required before
// the back-office opens.
Artisan::command('staff:create {email} {--role=super_admin} {--name=Administrateur}', function (string $email) {
    $role = $this->option('role');
    if (! in_array($role, ['super_admin', 'support'], true)) {
        $this->error('Role must be super_admin or support.');

        return 1;
    }
    $user = User::where('email', mb_strtolower($email))->first();
    $password = null;
    if ($user === null) {
        $password = Str::password(20, symbols: false);
        $user = User::create(['name' => $this->option('name'), 'email' => mb_strtolower($email), 'password' => $password, 'terms_version' => config('security.terms_version'), 'terms_accepted_at' => now()]);
        $user->forceFill(['email_verified_at' => now()])->save();
    }
    $user->forceFill(['staff_role' => $role])->save();
    StaffAuditLog::create(['staff_id' => null, 'action' => 'staff.granted', 'target' => $user->email, 'meta' => ['role' => $role, 'via' => 'cli'], 'created_at' => now()]);

    $this->info("{$user->email} is now {$role}.");
    if ($password) {
        $this->line("Password (shown once): {$password}");
    }
    $this->line('Enable two-factor authentication or a passkey in Settings > Security, then open /admin.');
})->purpose('Create or promote a platform staff account');
