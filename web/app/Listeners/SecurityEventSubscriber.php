<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\NewDeviceLogin;
use App\Services\LoginProtection;
use App\Services\SecurityLog;
use App\Services\SessionManager;
use App\Support\DeviceLabel;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

/** Feeds the personal security log, detects new devices and protects sessions after credential changes. */
class SecurityEventSubscriber
{
    public const DEVICE_COOKIE = 'device_id';

    public function __construct(
        private readonly SecurityLog $log,
        private readonly SessionManager $sessions,
        private readonly LoginProtection $protection,
    ) {}

    public function onLogin(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User) {
            return;
        }

        $this->protection->clearFailures();

        $deviceId = request()->cookie(self::DEVICE_COOKIE);
        if (! is_string($deviceId) || strlen($deviceId) !== 40) {
            $deviceId = Str::random(40);
        }
        // Long-lived, encrypted, http-only cookie identifying this browser.
        Cookie::queue(Cookie::make(self::DEVICE_COOKIE, $deviceId, 60 * 24 * 365 * 2, null, null, null, true, false, 'lax'));

        $hash = hash('sha256', $deviceId);
        $label = DeviceLabel::from(request()->userAgent());
        $isFirstDevice = ! $user->knownDevices()->exists();
        $device = $user->knownDevices()->firstOrNew(['device_hash' => $hash], ['label' => $label]);
        $isNew = ! $device->exists;
        $device->fill(['last_seen_at' => now()])->save();

        if ($isNew && ! $isFirstDevice) {
            $this->log->record($user, 'login_new_device');
            $user->notify(new NewDeviceLogin($label, (string) request()->ip(), now()));
        } else {
            $this->log->record($user, 'login');
        }
    }

    public function onFailed(Failed $event): void
    {
        $this->protection->recordFailure();

        if ($event->user instanceof User) {
            $this->log->record($event->user, 'login_failed');
        }
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->log->record($event->user, 'logout');
        }
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        // A reset means the password may have been known by someone else: close every session.
        $this->sessions->revokeAll($event->user);
        $this->log->record($event->user, 'password_reset');
    }

    public function onPasswordUpdated(PasswordUpdatedViaController $event): void
    {
        $this->sessions->revokeOthers($event->user);
        $this->log->record($event->user, 'password_changed');
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onFailed',
            Logout::class => 'onLogout',
            PasswordReset::class => 'onPasswordReset',
            PasswordUpdatedViaController::class => 'onPasswordUpdated',
            TwoFactorAuthenticationConfirmed::class => fn ($e) => $this->log->record($e->user, 'mfa_enabled'),
            TwoFactorAuthenticationDisabled::class => fn ($e) => $this->log->record($e->user, 'mfa_disabled'),
            RecoveryCodesGenerated::class => fn ($e) => $this->log->record($e->user, 'recovery_codes_generated'),
            RecoveryCodeReplaced::class => fn ($e) => $this->log->record($e->user, 'recovery_code_used'),
            PasskeyRegistered::class => fn ($e) => $this->log->record($e->user, 'passkey_added', ['name' => $e->passkey->name]),
            PasskeyDeleted::class => fn ($e) => $this->log->record($e->user, 'passkey_removed'),
        ];
    }
}
