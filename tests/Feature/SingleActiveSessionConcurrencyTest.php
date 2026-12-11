<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SingleActiveSessionConcurrencyTest extends TestCase
{
    public function test_two_workers_claiming_the_same_account_authorize_one_session(): void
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

            foreach ([1, 2] as $worker) {
                $process = new Process([PHP_BINARY, base_path('tests/Fixtures/concurrent-login.php'), (string) $worker], base_path(), [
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

            $this->assertEqualsCanonicalizing(['/dashboard', '/login'], $destinations);
            $this->assertDatabaseCount('admin_transactions', 1);
            $this->assertNotNull($user->account()->firstOrFail()->active_session_hash);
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
