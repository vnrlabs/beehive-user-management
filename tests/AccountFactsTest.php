<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use VnrLabs\Beehive\UserManagement\AccountFacts;
use VnrLabs\Beehive\UserManagement\LocalUser;

require_once __DIR__.'/UserHostTestCase.php';

final class AccountFactsTest extends UserHostTestCase
{
    public function test_current_facts_follow_persisted_account_and_exact_expiry_boundary(): void
    {
        $this->inHost(function (): void {
            $account = new LocalUser;
            $account->forceFill(['name' => 'Account', 'password' => 'fixture-secret'])->saveOrFail();
            $initial = AccountFacts::fromAccount($account);
            self::assertTrue($initial->active);
            self::assertFalse($initial->deleted);
            self::assertFalse($initial->emailVerified);
            self::assertFalse($initial->mobileVerified);
            self::assertFalse($initial->mustChangePassword);
            self::assertNull($initial->temporaryPasswordExpiresAt);
            self::assertFalse($initial->temporaryPasswordExpired);
            self::assertStringNotContainsString('fixture-secret', json_encode($initial, JSON_THROW_ON_ERROR));

            try {
                Carbon::setTestNow('2026-12-12 12:00:00 UTC');
                $account->forceFill([
                    'is_active' => false, 'must_change_password' => true, 'email_verified_at' => now('UTC'),
                    'mobile_verified_at' => now('UTC'), 'temporary_password_expires_at' => now('UTC')->addSecond(),
                ])->saveOrFail();
                self::assertFalse(AccountFacts::fromAccount($account->fresh())->temporaryPasswordExpired);
                Carbon::setTestNow('2026-12-12 12:00:01 UTC');
                $account->delete();
                $facts = AccountFacts::fromAccount(LocalUser::onlyTrashed()->findOrFail($account->id));
                self::assertFalse($facts->active);
                self::assertTrue($facts->deleted);
                self::assertTrue($facts->emailVerified);
                self::assertTrue($facts->mobileVerified);
                self::assertTrue($facts->mustChangePassword);
                self::assertTrue($facts->temporaryPasswordExpired);
                self::assertSame('+00:00', $facts->temporaryPasswordExpiresAt->format('P'));
                $originalZone = date_default_timezone_get();
                try {
                    date_default_timezone_set('America/New_York');
                    $facts = AccountFacts::fromAccount(LocalUser::onlyTrashed()->findOrFail($account->id));
                    self::assertSame('2026-12-12T12:00:01+00:00', $facts->temporaryPasswordExpiresAt->format(DATE_ATOM));
                    self::assertTrue($facts->temporaryPasswordExpired);
                } finally {
                    date_default_timezone_set($originalZone);
                }
            } finally {
                Carbon::setTestNow();
            }
        });
    }
}
