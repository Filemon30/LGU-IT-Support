<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SingleActiveSessionConcurrencyTest extends TestCase
{
    public static function concurrentAccounts(): array
    {
        return [
            'same account' => [true, ['/dashboard', '/login'], 1],
            'different accounts' => [false, ['/dashboard', '/dashboard'], 2],
        ];
    }

    #[DataProvider('concurrentAccounts')]
    public function test_two_workers_claim_accounts_concurrently(bool $sameAccount, array $redirects, int $auditCount): void
    {
        $database = tempnam(sys_get_temp_dir(), 'concurrent-login-');
        $this->assertIsString($database);
        $workers = [];

        try {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $database,
            ]);
            DB::purge('sqlite');
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

            $user = $this->createUserForRole('Staff');
            $user->account->update(['email' => 'concurrent@biringancity.gov.ph']);
            $other = $sameAccount ? $user : $this->createUserForRole('Staff');
            if (! $sameAccount) {
                $other->account->update(['email' => 'other-concurrent@biringancity.gov.ph']);
            }

            foreach ([1 => $user, 2 => $other] as $worker => $accountHolder) {
                $process = new Process([PHP_BINARY, base_path('tests/Fixtures/concurrent-login.php'), (string) $worker, $accountHolder->account->email], base_path(), [
                    'APP_ENV' => 'testing',
                    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                    'APP_URL' => 'http://localhost',
                    'APP_DEBUG' => 'false',
                    'DB_CONNECTION' => 'sqlite',
                    'DB_DATABASE' => $database,
                    'DB_URL' => '',
                    'SESSION_DRIVER' => 'database',
                    'SESSION_CONNECTION' => '',
                    'SESSION_TABLE' => 'sessions',
                    'CACHE_STORE' => 'array',
                    'BCRYPT_ROUNDS' => '4',
                ], timeout: 25);
                $workers[] = $process;
                $process->start();
            }

            $destinations = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $destinations[] = trim($worker->getOutput());
            }

            $this->assertEqualsCanonicalizing($redirects, $destinations);
            $this->assertDatabaseCount('admin_transactions', $auditCount);
            $this->assertNotNull($user->account()->firstOrFail()->active_session_hash);
            $this->assertNotNull($other->account()->firstOrFail()->active_session_hash);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }

            DB::purge('sqlite');
            foreach ([$database, $database.'.1', $database.'.2'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
