<?php

namespace Tests\Feature;

use App\Services\RestoreWriterLock;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RestoreWriterLockProcessIsolationTest extends TestCase
{
    protected string $testLockPath;
    protected string $signalFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testLockPath = storage_path('app/private/locks/test_process_isolation.lock');
        $this->signalFile = storage_path('app/private/locks/test_process_signal.txt');

        if (File::exists($this->testLockPath)) {
            File::delete($this->testLockPath);
        }
        if (File::exists($this->signalFile)) {
            File::delete($this->signalFile);
        }
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testLockPath)) {
            File::delete($this->testLockPath);
        }
        if (File::exists($this->signalFile)) {
            File::delete($this->signalFile);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: True multi-process OS kernel flock exclusion.
     * Process A holds lock -> Process B attempts non-blocking acquire -> B fails immediately.
     */
    public function test_true_cross_process_mutual_exclusion(): void
    {
        // Script A acquires lock, touches signal file to notify parent, waits until signal file is removed, releases
        $scriptA = sprintf(
            'require "vendor/autoload.php";
            $lock = new \App\Services\RestoreWriterLock("%s");
            if (!$lock->acquire("proc_A", \App\Services\RestoreWriterLock::TYPE_RESTORE)) {
                exit(1);
            }
            touch("%s");
            while (file_exists("%s")) {
                usleep(20000);
            }
            $lock->release();
            exit(0);',
            addslashes($this->testLockPath),
            addslashes($this->signalFile),
            addslashes($this->signalFile)
        );

        $procA = new Process(['php', '-r', $scriptA]);
        $procA->start();

        // Wait for Process A to acquire lock and signal readiness
        $timeout = 0;
        while (!File::exists($this->signalFile) && $timeout < 50) {
            usleep(50000); // 50ms
            $timeout++;
        }
        $this->assertTrue(File::exists($this->signalFile), "Process A failed to acquire lock and signal readiness.");

        // Process B attempts to acquire the same lock while A holds it
        $scriptB = sprintf(
            'require "vendor/autoload.php";
            $lock = new \App\Services\RestoreWriterLock("%s");
            $success = $lock->acquire("proc_B", \App\Services\RestoreWriterLock::TYPE_BACKUP);
            echo $success ? "B_ACQUIRED\n" : "B_CONFLICT\n";',
            addslashes($this->testLockPath)
        );

        $procB = new Process(['php', '-r', $scriptB]);
        $procB->run();

        // Process B must fail fast with conflict
        $this->assertStringContainsString("B_CONFLICT", $procB->getOutput());
        $this->assertEquals(0, $procB->getExitCode());

        // Signal Process A to release and exit by deleting signal file
        File::delete($this->signalFile);
        $procA->wait();
        $this->assertEquals(0, $procA->getExitCode());

        // Now Process B can acquire it
        $procB2 = new Process(['php', '-r', $scriptB]);
        $procB2->run();
        $this->assertStringContainsString("B_ACQUIRED", $procB2->getOutput());
    }

    /**
     * TEST-02: Process termination (crash / kill) automatically releases OS kernel flock.
     */
    public function test_process_termination_automatically_releases_kernel_flock(): void
    {
        // Process A acquires lock, signals readiness, and loops indefinitely
        $scriptA = sprintf(
            'require "vendor/autoload.php";
            $lock = new \App\Services\RestoreWriterLock("%s");
            if ($lock->acquire("proc_crash", \App\Services\RestoreWriterLock::TYPE_RESTORE)) {
                touch("%s");
                while (true) { usleep(100000); }
            }',
            addslashes($this->testLockPath),
            addslashes($this->signalFile)
        );

        $procA = new Process(['php', '-r', $scriptA]);
        $procA->start();

        $timeout = 0;
        while (!File::exists($this->signalFile) && $timeout < 50) {
            usleep(50000);
            $timeout++;
        }
        $this->assertTrue(File::exists($this->signalFile));

        $inodeBefore = fileinode($this->testLockPath);

        // Kill process abruptly (SIGKILL simulation)
        $procA->stop(0, 9);
        $this->assertFalse($procA->isRunning());

        // Process B should be able to acquire lock immediately because OS kernel closed file descriptor
        $scriptB = sprintf(
            'require "vendor/autoload.php";
            $lock = new \App\Services\RestoreWriterLock("%s");
            echo $lock->acquire("proc_after_kill", \App\Services\RestoreWriterLock::TYPE_BACKUP) ? "B_ACQUIRED\n" : "B_CONFLICT\n";',
            addslashes($this->testLockPath)
        );

        $procB = new Process(['php', '-r', $scriptB]);
        $procB->run();

        $this->assertStringContainsString("B_ACQUIRED", $procB->getOutput());

        // Lock file inode must remain intact
        $this->assertEquals($inodeBefore, fileinode($this->testLockPath));
    }

    /**
     * TEST-03: Cross-process Quiescence blocks Store Operation.
     * Process A (Quiescence/System Restore) holds TYPE_RESTORE lock in an isolated OS process.
     * Process B (Store Backup/Restore) attempts to acquire the lock in a separate OS process.
     * Process B fails immediately with conflict.
     * Once Process A releases the lock, Process C successfully acquires it.
     */
    public function test_cross_process_quiescence_blocks_store_operation(): void
    {
        // 1. Process A simulates active system quiescence / system restore: acquires TYPE_RESTORE lock
        $scriptA = sprintf(
            'require "vendor/autoload.php";
            $lock = new \App\Services\RestoreWriterLock("%s");
            if (!$lock->acquire("quiescence_proc", \App\Services\RestoreWriterLock::TYPE_RESTORE)) {
                exit(1);
            }
            touch("%s");
            while (file_exists("%s")) {
                usleep(20000);
            }
            $lock->release();
            exit(0);',
            addslashes($this->testLockPath),
            addslashes($this->signalFile),
            addslashes($this->signalFile)
        );

        $procA = new Process(['php', '-r', $scriptA]);
        $procA->start();

        // Wait for Process A to signal it holds the quiescence lock
        $timeout = 0;
        while (!File::exists($this->signalFile) && $timeout < 50) {
            usleep(50000);
            $timeout++;
        }
        $this->assertTrue(File::exists($this->signalFile), "Quiescence process failed to acquire lock.");

        $inodeBefore = fileinode($this->testLockPath);

        // 2. Process B simulates store backup or store restore in another independent process
        $scriptB = sprintf(
            'require "vendor/autoload.php";
            $lock = new \App\Services\RestoreWriterLock("%s");
            $acquired = $lock->acquire("store_backup_proc", \App\Services\RestoreWriterLock::TYPE_BACKUP);
            if ($acquired) {
                echo "STORE_ACQUIRED\n";
                $lock->release();
            } else {
                echo "STORE_BLOCKED\n";
            }
            exit(0);',
            addslashes($this->testLockPath)
        );

        $procB = new Process(['php', '-r', $scriptB]);
        $procB->run();

        // Store operation must be blocked fast
        $this->assertStringContainsString("STORE_BLOCKED", $procB->getOutput());
        $this->assertEquals(0, $procB->getExitCode());

        // 3. Release Process A (quiescence completes)
        File::delete($this->signalFile);
        $procA->wait();
        $this->assertEquals(0, $procA->getExitCode());

        // 4. Process C now attempts store operation and succeeds
        $procC = new Process(['php', '-r', $scriptB]);
        $procC->run();

        $this->assertStringContainsString("STORE_ACQUIRED", $procC->getOutput());
        $this->assertEquals(0, $procC->getExitCode());

        // Inode must be identical across processes and lifecycle
        $this->assertEquals($inodeBefore, fileinode($this->testLockPath));
    }
}
