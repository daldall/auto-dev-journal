<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AutoGitPushTest extends TestCase
{
    public function test_it_rejects_invalid_slot_numbers(): void
    {
        $this->artisan('git:auto-push', ['--slot' => '0'])
            ->expectsOutputToContain('Opsi --slot harus bernilai antara 1 sampai 8.')
            ->assertExitCode(1);

        $this->artisan('git:auto-push', ['--slot' => '9'])
            ->expectsOutputToContain('Opsi --slot harus bernilai antara 1 sampai 8.')
            ->assertExitCode(1);
    }

    public function test_it_skips_execution_outside_active_wib_hours(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 9, 3, 0, 0, 'Asia/Jakarta'));

        try {
            $this->artisan('git:auto-push')
                ->expectsOutputToContain('berada di luar jadwal aktif')
                ->assertExitCode(0);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_it_executes_manual_slot_7_and_slot_8_regardless_of_daily_skip(): void
    {
        $statePath = database_path('data/state.json');
        $readmePath = base_path('README.md');
        $originalState = File::exists($statePath) ? File::get($statePath) : null;
        $originalReadme = File::exists($readmePath) ? File::get($readmePath) : null;
        $dailyLogPath = base_path('notes/2099-01-15-daily-log.md');

        Process::fake(function (PendingProcess $process) {
            $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;

            if (str_contains($command, 'status')) {
                return Process::result(output: 'M notes/2099-01-15-daily-log.md');
            }

            return Process::result();
        });

        Http::fake([
            'https://api.github.com/zen' => Http::response('', 500),
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 19, 0, 0, 'Asia/Jakarta'));

            $this->artisan('git:auto-push', ['--slot' => '7'])
                ->expectsOutputToContain('Menjalankan Slot 7')
                ->expectsOutputToContain('Daily log disimpan: notes/2099-01-15-daily-log.md')
                ->assertExitCode(0);

            $this->assertFileExists($dailyLogPath);
            $this->assertStringContainsString('# Daily Dev Log — 15 Jan 2099', File::get($dailyLogPath));

            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 21, 0, 0, 'Asia/Jakarta'));

            $this->artisan('git:auto-push', ['--slot' => '8'])
                ->expectsOutputToContain('Menjalankan Slot 8')
                ->expectsOutputToContain('README.md berhasil diperbarui dengan statistik terbaru.')
                ->assertExitCode(0);

            $readme = File::get($readmePath);
            $this->assertStringContainsString('6–8 kali sehari secara selang-seling', $readme);
            $this->assertStringContainsString('| Slot 8 | 21:00 – 23:59 | `0 14 * * *` (21:00 WIB) |', $readme);
        } finally {
            CarbonImmutable::setTestNow();

            if (File::exists($dailyLogPath)) {
                File::delete($dailyLogPath);
            }

            if ($originalState !== null) {
                File::put($statePath, $originalState);
            }

            if ($originalReadme !== null) {
                File::put($readmePath, $originalReadme);
            }
        }
    }

    public function test_it_alternates_between_6_7_and_8_pushes_per_day_and_matches_exact_daily_quota(): void
    {
        $statePath = database_path('data/state.json');
        $readmePath = base_path('README.md');
        $originalState = File::exists($statePath) ? File::get($statePath) : null;
        $originalReadme = File::exists($readmePath) ? File::get($readmePath) : null;
        $createdFiles = [];

        Process::fake(function (PendingProcess $process) {
            $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;

            if (str_contains($command, 'status')) {
                return Process::result(output: 'M database/data/state.json');
            }

            return Process::result();
        });

        Http::fake([
            'https://hacker-news.firebaseio.com/v0/topstories.json' => Http::response([101]),
            'https://hacker-news.firebaseio.com/v0/item/101.json' => Http::response([
                'id' => 101,
                'title' => 'Sample Tech Story',
                'score' => 99,
                'by' => 'tester',
                'url' => 'https://example.com/story',
            ]),
            'https://api.github.com/zen' => Http::response('Keep it simple.', 200),
        ]);

        $scheduledHours = [7, 9, 11, 13, 15, 17, 19, 21];
        $dailyCounts = [];

        try {
            for ($day = 1; $day <= 10; $day++) {
                $executedToday = 0;

                foreach ($scheduledHours as $hour) {
                    CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 2, $day, $hour, 0, 0, 'Asia/Jakarta'));

                    $exitCode = Artisan::call('git:auto-push');
                    $this->assertSame(0, $exitCode);

                    $output = Artisan::output();
                    if (str_contains($output, 'Berhasil push ke remote repository.')) {
                        $executedToday++;
                    }
                }

                $this->assertContains($executedToday, [6, 7, 8]);
                $dailyCounts[] = $executedToday;

                $datePrefix = sprintf('2099-02-%02d', $day);
                $createdFiles = array_merge(
                    $createdFiles,
                    glob(base_path("algorithms/{$datePrefix}-*.php")) ?: [],
                    glob(base_path("notes/{$datePrefix}-*.md")) ?: [],
                    glob(base_path("snippets/{$datePrefix}-*.md")) ?: []
                );
            }

            for ($i = 1; $i < count($dailyCounts); $i++) {
                $this->assertNotSame($dailyCounts[$i - 1], $dailyCounts[$i]);
            }

            $this->assertGreaterThanOrEqual(2, count(array_unique($dailyCounts)));
        } finally {
            CarbonImmutable::setTestNow();

            foreach ($createdFiles as $file) {
                if (File::exists($file)) {
                    File::delete($file);
                }
            }

            if ($originalState !== null) {
                File::put($statePath, $originalState);
            }

            if ($originalReadme !== null) {
                File::put($readmePath, $originalReadme);
            }
        }
    }
}
