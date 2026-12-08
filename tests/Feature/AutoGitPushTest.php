<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AutoGitPushTest extends TestCase
{
    public function test_it_rejects_invalid_slot_numbers(): void
    {
        $this->artisan('git:auto-push', ['--slot' => '0'])
            ->expectsOutputToContain('Opsi --slot harus bernilai antara 1 sampai 5.')
            ->assertExitCode(1);

        $this->artisan('git:auto-push', ['--slot' => '6'])
            ->expectsOutputToContain('Opsi --slot harus bernilai antara 1 sampai 5.')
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

    public function test_it_executes_slot_4_daily_log_and_slot_5_readme_stats(): void
    {
        $statePath = database_path('data/state.json');
        $readmePath = base_path('README.md');
        $originalState = File::exists($statePath) ? File::get($statePath) : null;
        $originalReadme = File::exists($readmePath) ? File::get($readmePath) : null;
        $dailyLogPath = base_path('notes/2099-01-15-daily-log.md');

        Process::fake([
            'git status --porcelain' => Process::result(output: 'M notes/2099-01-15-daily-log.md'),
            '*' => Process::result(),
        ]);

        Http::fake([
            'https://api.github.com/zen' => Http::response('', 500),
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 17, 0, 0, 'Asia/Jakarta'));

            $this->artisan('git:auto-push')
                ->expectsOutputToContain('Menjalankan Slot 4')
                ->expectsOutputToContain('Daily log disimpan: notes/2099-01-15-daily-log.md')
                ->assertExitCode(0);

            $this->assertFileExists($dailyLogPath);
            $this->assertStringContainsString('# Daily Dev Log — 15 Jan 2099', File::get($dailyLogPath));

            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 21, 0, 0, 'Asia/Jakarta'));

            $this->artisan('git:auto-push')
                ->expectsOutputToContain('Menjalankan Slot 5')
                ->expectsOutputToContain('README.md berhasil diperbarui dengan statistik terbaru.')
                ->assertExitCode(0);

            $readme = File::get($readmePath);
            $this->assertStringContainsString('5 kali sehari', $readme);
            $this->assertStringContainsString('| Slot 5 | 19:00 – 23:59 | `0 14 * * *` (21:00 WIB) |', $readme);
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

    public function test_it_detects_slots_1_to_3_for_scheduled_wib_hours(): void
    {
        $statePath = database_path('data/state.json');
        $originalState = File::exists($statePath) ? File::get($statePath) : null;
        $createdFiles = [];

        Process::fake([
            'git status --porcelain' => Process::result(output: 'M database/data/state.json'),
            '*' => Process::result(),
        ]);

        Http::fake([
            'https://hacker-news.firebaseio.com/v0/topstories.json' => Http::response([101]),
            'https://hacker-news.firebaseio.com/v0/item/101.json' => Http::response([
                'id' => 101,
                'title' => 'Sample Tech Story',
                'score' => 99,
                'by' => 'tester',
                'url' => 'https://example.com/story',
            ]),
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 8, 0, 0, 'Asia/Jakarta'));
            $this->artisan('git:auto-push')
                ->expectsOutputToContain('Menjalankan Slot 1')
                ->assertExitCode(0);
            $createdFiles = array_merge($createdFiles, glob(base_path('algorithms/2099-01-15-*.php')) ?: []);

            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 11, 0, 0, 'Asia/Jakarta'));
            $this->artisan('git:auto-push')
                ->expectsOutputToContain('Menjalankan Slot 2')
                ->assertExitCode(0);
            $createdFiles = array_merge($createdFiles, glob(base_path('notes/2099-01-15-*.md')) ?: []);

            CarbonImmutable::setTestNow(CarbonImmutable::create(2099, 1, 15, 14, 0, 0, 'Asia/Jakarta'));
            $this->artisan('git:auto-push')
                ->expectsOutputToContain('Menjalankan Slot 3')
                ->assertExitCode(0);
            $createdFiles = array_merge($createdFiles, glob(base_path('snippets/2099-01-15-*.md')) ?: []);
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
        }
    }
}
