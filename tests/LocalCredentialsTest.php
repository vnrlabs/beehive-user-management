<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Validation\Rules\Password;
use VnrLabs\Beehive\UserManagement\LocalCredentials;
use VnrLabs\Beehive\UserManagement\PasswordPolicy;

require_once __DIR__.'/UserHostTestCase.php';

final class LocalCredentialsTest extends UserHostTestCase
{
    public function test_native_default_and_configured_rules_apply_to_hashing_and_generation(): void
    {
        $this->inHost(function (Application $app): void {
            $credentials = $app->make(LocalCredentials::class);
            $secret = str_repeat('a', 15);
            $hash = $credentials->hash($secret);
            self::assertNotSame($secret, $hash);
            self::assertTrue($credentials->verifies($secret, $hash));
            self::assertFalse($credentials->verifies('wrong', $hash));
            self::assertFalse($credentials->verifies($secret, null));
            self::assertFalse($credentials->verifies(str_repeat('a', 73), $hash));
            foreach ([str_repeat('a', 14), str_repeat('a', 73), $secret."\0"] as $invalid) {
                try {
                    $credentials->hash($invalid);
                    self::fail('Expected rejection.');
                } catch (InvalidArgumentException $failure) {
                    self::assertSame('user-management::users.password_policy', $failure->getMessage());
                }
            }

            $app->instance(PasswordPolicy::class, new class extends PasswordPolicy
            {
                public function rule(): Password
                {
                    return Password::min(20)->numbers();
                }
            });
            $credentials = $app->make(LocalCredentials::class);
            $generated = $credentials->generate();
            self::assertSame(20, strlen($generated));
            self::assertTrue($credentials->verifies($generated, $credentials->hash($generated)));
            $app['config']->set('user-management.temporary_password.generated_length', 19);
            $this->expectExceptionMessage('user-management::users.password_generation');
            $credentials->generate();
        });
    }
}
