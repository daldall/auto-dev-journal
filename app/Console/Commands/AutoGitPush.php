<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use JsonException;
use RuntimeException;
use Throwable;

class AutoGitPush extends Command
{
    protected $signature = 'git:auto-push {--slot= : Pilih slot manual 1-5}';

    protected $description = 'Menjalankan Auto Dev Journal sesuai slot waktu WIB lalu commit & push otomatis ke GitHub';

    private const TIMEZONE = 'Asia/Jakarta';

    public function handle(): int
    {
        try {
            $now = CarbonImmutable::now(self::TIMEZONE);
            $slot = $this->resolveSlot($now);

            if ($slot === null) {
                $this->warn("Waktu saat ini ({$now->format('H:i')} WIB) berada di luar jadwal aktif (06:00-23:59). Tidak ada slot yang dijalankan.");

                return self::SUCCESS;
            }

            $this->info("Menjalankan Slot {$slot} pada {$now->format('Y-m-d H:i:s')} WIB...");

            $this->ensureDirectoriesExist();

            $statePath = database_path('data/state.json');
            $state = $this->readJson($statePath, [
                'algorithm_index' => 0,
                'tip_index' => 0,
                'total_commits' => 0,
            ]);

            $commitDescription = match ($slot) {
                1 => $this->runAlgorithmSlot($now, $state),
                2 => $this->runTechDigestSlot($now),
                3 => $this->runTipSlot($now, $state),
                4 => $this->runDailySummarySlot($now, $state),
                5 => $this->runReadmeStatsSlot($now, $state),
            };

            $state['total_commits'] = (int) ($state['total_commits'] ?? 0) + 1;
            $this->writeJson($statePath, $state);
            $this->info('State berhasil diperbarui di database/data/state.json.');

            return $this->commitAndPush($commitDescription);
        } catch (Throwable $e) {
            $this->error("Gagal menjalankan git:auto-push: {$e->getMessage()}");

            return self::FAILURE;
        }
    }

    private function resolveSlot(CarbonImmutable $now): ?int
    {
        $manualSlot = $this->option('slot');

        if ($manualSlot !== null && $manualSlot !== '') {
            if (! ctype_digit((string) $manualSlot)) {
                throw new RuntimeException('Opsi --slot harus berupa angka 1 sampai 5.');
            }

            $slotNumber = (int) $manualSlot;
            if ($slotNumber < 1 || $slotNumber > 5) {
                throw new RuntimeException('Opsi --slot harus bernilai antara 1 sampai 5.');
            }

            return $slotNumber;
        }

        $hour = $now->hour;

        return match (true) {
            $hour >= 6 && $hour <= 9 => 1,
            $hour >= 10 && $hour <= 12 => 2,
            $hour >= 13 && $hour <= 15 => 3,
            $hour >= 16 && $hour <= 18 => 4,
            $hour >= 19 && $hour <= 23 => 5,
            default => null,
        };
    }

    private function ensureDirectoriesExist(): void
    {
        File::ensureDirectoryExists(base_path('algorithms'));
        File::ensureDirectoryExists(base_path('notes'));
        File::ensureDirectoryExists(base_path('snippets'));
        File::ensureDirectoryExists(database_path('data'));
    }

    /**
     * @param  array<string, int>  $state
     */
    private function runAlgorithmSlot(CarbonImmutable $now, array &$state): string
    {
        $algorithms = $this->readJson(database_path('data/algorithms.json'));

        if ($algorithms === []) {
            throw new RuntimeException('File database/data/algorithms.json kosong atau tidak ditemukan.');
        }

        $currentIndex = (int) ($state['algorithm_index'] ?? 0);
        $selectedIndex = $currentIndex % count($algorithms);
        $item = $algorithms[$selectedIndex];

        $datePrefix = $now->format('Y-m-d');
        $slug = $item['slug'];
        $fileName = "{$datePrefix}-{$slug}.php";
        $targetPath = base_path("algorithms/{$fileName}");

        $cleanCode = preg_replace('/^<\?php\s*(?:declare\(strict_types=1\);\s*)?/i', '', (string) $item['code']) ?? (string) $item['code'];
        $cleanCode = ltrim($cleanCode);

        $descriptionComment = str_replace("\n", "\n * ", trim((string) $item['description']));

        $content = <<<PHP
<?php

declare(strict_types=1);

/**
 * Title      : {$item['title']}
 * Difficulty : {$item['difficulty']}
 * Complexity : {$item['complexity']}
 * Date       : {$now->format('Y-m-d H:i')} WIB
 *
 * Description:
 * {$descriptionComment}
 */

{$cleanCode}

PHP;

        File::put($targetPath, $content);
        $state['algorithm_index'] = $currentIndex + 1;

        $this->info("File algoritma dibuat: algorithms/{$fileName}");

        return "add algorithm {$item['slug']}";
    }

    private function runTechDigestSlot(CarbonImmutable $now): string
    {
        $this->info('Mengambil 5 berita teratas dari HackerNews API...');

        $topStoriesResponse = Http::timeout(15)
            ->retry(2, 500)
            ->get('https://hacker-news.firebaseio.com/v0/topstories.json');

        if ($topStoriesResponse->failed()) {
            throw new RuntimeException("Gagal mengambil daftar topstories HackerNews (HTTP {$topStoriesResponse->status()}).");
        }

        $storyIds = $topStoriesResponse->json();
        if (! is_array($storyIds) || $storyIds === []) {
            throw new RuntimeException('Respons topstories HackerNews tidak valid atau kosong.');
        }

        $stories = [];
        foreach (array_slice($storyIds, 0, 12) as $storyId) {
            if (count($stories) >= 5) {
                break;
            }

            $itemResponse = Http::timeout(15)
                ->retry(2, 500)
                ->get("https://hacker-news.firebaseio.com/v0/item/{$storyId}.json");

            if ($itemResponse->failed()) {
                continue;
            }

            $story = $itemResponse->json();
            if (! is_array($story) || empty($story['title'])) {
                continue;
            }

            $stories[] = [
                'id' => $story['id'] ?? $storyId,
                'title' => (string) $story['title'],
                'score' => (int) ($story['score'] ?? 0),
                'by' => (string) ($story['by'] ?? 'unknown'),
                'url' => (string) ($story['url'] ?? "https://news.ycombinator.com/item?id={$storyId}"),
            ];
        }

        if ($stories === []) {
            throw new RuntimeException('Tidak ada detail berita HackerNews yang berhasil diambil.');
        }

        $datePrefix = $now->format('Y-m-d');
        $fileName = "{$datePrefix}-tech-digest.md";
        $targetPath = base_path("notes/{$fileName}");

        $lines = [
            "# Tech Digest — {$now->format('d M Y')}",
            '',
            "> Diambil otomatis dari HackerNews Top Stories pada {$now->format('d M Y H:i')} WIB.",
            '',
        ];

        foreach ($stories as $number => $story) {
            $rank = $number + 1;
            $hnLink = "https://news.ycombinator.com/item?id={$story['id']}";

            $lines[] = "## {$rank}. {$story['title']}";
            $lines[] = "- **Skor:** {$story['score']} points";
            $lines[] = "- **Penulis:** `{$story['by']}`";
            $lines[] = "- **URL Artikel:** {$story['url']}";
            $lines[] = "- **Diskusi HN:** {$hnLink}";
            $lines[] = '';
        }

        File::put($targetPath, implode("\n", $lines));
        $this->info("Tech digest disimpan: notes/{$fileName}");

        return "update tech digest {$datePrefix}";
    }

    /**
     * @param  array<string, int>  $state
     */
    private function runTipSlot(CarbonImmutable $now, array &$state): string
    {
        $tips = $this->readJson(database_path('data/tips.json'));

        if ($tips === []) {
            throw new RuntimeException('File database/data/tips.json kosong atau tidak ditemukan.');
        }

        $currentIndex = (int) ($state['tip_index'] ?? 0);
        $selectedIndex = $currentIndex % count($tips);
        $item = $tips[$selectedIndex];

        $datePrefix = $now->format('Y-m-d');
        $slug = $item['slug'];
        $fileName = "{$datePrefix}-{$slug}.md";
        $targetPath = base_path("snippets/{$fileName}");

        $language = stripos((string) $item['category'], 'python') !== false ? 'python' : 'php';

        $content = <<<MARKDOWN
# {$item['title']}

- **Kategori:** {$item['category']}
- **Tanggal:** {$now->format('d M Y H:i')} WIB

## Penjelasan

{$item['explanation']}

## Contoh Kode

```{$language}
{$item['code']}
```

MARKDOWN;

        File::put($targetPath, $content);
        $state['tip_index'] = $currentIndex + 1;

        $this->info("Snippet dibuat: snippets/{$fileName}");

        return "add snippet {$item['slug']}";
    }

    /**
     * @param  array<string, int>  $state
     */
    private function runDailySummarySlot(CarbonImmutable $now, array $state): string
    {
        $datePrefix = $now->format('Y-m-d');
        $fileName = "{$datePrefix}-daily-log.md";
        $targetPath = base_path("notes/{$fileName}");

        $todayAlgorithms = $this->findFilesForDate(base_path('algorithms'), $datePrefix);
        $todayNotes = $this->findFilesForDate(base_path('notes'), $datePrefix, [$fileName]);
        $todaySnippets = $this->findFilesForDate(base_path('snippets'), $datePrefix);

        $todayEntries = [];
        foreach ($todayAlgorithms as $file) {
            $todayEntries[] = "- Algoritma: `algorithms/{$file}`";
        }
        foreach ($todayNotes as $file) {
            $todayEntries[] = "- Catatan: `notes/{$file}`";
        }
        foreach ($todaySnippets as $file) {
            $todayEntries[] = "- Snippet: `snippets/{$file}`";
        }

        if ($todayEntries === []) {
            $todayEntries[] = '- Belum ada file materi lain yang tercatat hari ini.';
        }

        $quote = $this->resolveDailyQuote($now);
        $algorithmCount = $this->countContentFiles(base_path('algorithms'));
        $noteCount = $this->countContentFiles(base_path('notes'));
        $snippetCount = $this->countContentFiles(base_path('snippets'));
        $nextTotalCommits = (int) ($state['total_commits'] ?? 0) + 1;

        $lines = [
            "# Daily Dev Log — {$now->format('d M Y')}",
            '',
            "> Rekap belajar otomatis pada {$now->format('d M Y H:i:s')} WIB.",
            '',
            '## Aktivitas Hari Ini',
            '',
            ...$todayEntries,
            '',
            '## Ringkasan Progres',
            '',
            "- Total file algoritma: **{$algorithmCount}**",
            "- Total file catatan: **{$noteCount}**",
            "- Total file snippet: **{$snippetCount}**",
            "- Total auto-commits (termasuk log ini): **{$nextTotalCommits}**",
            '',
            '## Catatan Singkat',
            '',
            "> {$quote}",
            '',
        ];

        File::put($targetPath, implode("\n", $lines));
        $this->info("Daily log disimpan: notes/{$fileName}");

        return "add daily log {$datePrefix}";
    }

    /**
     * @param  array<string, int>  $state
     */
    private function runReadmeStatsSlot(CarbonImmutable $now, array $state): string
    {
        $algorithmCount = $this->countContentFiles(base_path('algorithms'));
        $noteCount = $this->countContentFiles(base_path('notes'));
        $snippetCount = $this->countContentFiles(base_path('snippets'));
        $totalContributions = $algorithmCount + $noteCount + $snippetCount;
        $nextTotalCommits = (int) ($state['total_commits'] ?? 0) + 1;

        $readmeContent = <<<MARKDOWN
# Auto Dev Journal & Git Pusher

Jurnal belajar pemrograman otomatis berbasis **Laravel 11 (PHP 8.4)** dan **GitHub Actions** yang berjalan 5 kali sehari tanpa AI/LLM API (0 token) dan tanpa server/VPS.

## Statistik Kontribusi

| Kategori | Direktori | Jumlah File |
| --- | --- | ---: |
| Algoritma PHP 8.4 | `algorithms/` | {$algorithmCount} |
| Tech Digest & Daily Log | `notes/` | {$noteCount} |
| Code Snippets & Tips | `snippets/` | {$snippetCount} |
| **Total File Kontribusi** | — | **{$totalContributions}** |
| **Total Auto-Commits** | — | **{$nextTotalCommits}** |

**Terakhir diperbarui:** {$now->format('d M Y, H:i:s')} WIB

## Jadwal Eksekusi Otomatis

| Slot | Rentang Waktu (WIB) | Cron (UTC) | Aktivitas |
| --- | --- | --- | --- |
| Slot 1 | 06:00 – 09:59 | `0 1 * * *` (08:00 WIB) | Menambahkan solusi algoritma PHP 8.4 |
| Slot 2 | 10:00 – 12:59 | `0 4 * * *` (11:00 WIB) | Mengambil 5 berita teratas HackerNews |
| Slot 3 | 13:00 – 15:59 | `0 7 * * *` (14:00 WIB) | Menambahkan snippet Laravel 11 / PHP 8.4 / Python |
| Slot 4 | 16:00 – 18:59 | `0 10 * * *` (17:00 WIB) | Membuat ringkasan daily dev log |
| Slot 5 | 19:00 – 23:59 | `0 14 * * *` (21:00 WIB) | Memperbarui statistik `README.md` |

MARKDOWN;

        File::put(base_path('README.md'), $readmeContent);
        $this->info('README.md berhasil diperbarui dengan statistik terbaru.');

        return "update readme stats ({$totalContributions} files)";
    }

    /**
     * @param  list<string>  $exclude
     * @return list<string>
     */
    private function findFilesForDate(string $directory, string $datePrefix, array $exclude = []): array
    {
        if (! File::isDirectory($directory)) {
            return [];
        }

        $matched = [];
        foreach (File::files($directory) as $file) {
            $name = $file->getFilename();
            if (str_starts_with($name, "{$datePrefix}-") && ! in_array($name, $exclude, true)) {
                $matched[] = $name;
            }
        }

        sort($matched);

        return $matched;
    }

    private function resolveDailyQuote(CarbonImmutable $now): string
    {
        $fallbackQuotes = [
            'Konsistensi kecil setiap hari mengalahkan maraton sesekali.',
            'Kode yang mudah dibaca hari ini adalah investasi waktu untuk dirimu bulan depan.',
            'Pahami masalahnya dengan jelas sebelum menulis baris kode pertama.',
            'Refactor bertahap menjaga kode tetap sehat tanpa mengganggu pengiriman fitur.',
            'Automasi tugas berulang membebaskan fokus untuk masalah yang lebih bermakna.',
        ];

        try {
            $response = Http::timeout(5)
                ->withHeaders(['User-Agent' => 'auto-dev-journal'])
                ->get('https://api.github.com/zen');

            $zen = trim($response->body());
            if ($response->successful() && $zen !== '') {
                return $zen;
            }
        } catch (Throwable) {
            // Gunakan fallback lokal saat API eksternal tidak tersedia.
        }

        return $fallbackQuotes[$now->dayOfYear % count($fallbackQuotes)];
    }

    private function countContentFiles(string $directory): int
    {
        if (! File::isDirectory($directory)) {
            return 0;
        }

        $files = File::files($directory);
        $count = 0;

        foreach ($files as $file) {
            if (! str_starts_with($file->getFilename(), '.')) {
                $count++;
            }
        }

        return $count;
    }

    private function commitAndPush(string $description): int
    {
        $status = Process::path(base_path())->run(['git', 'status', '--porcelain']);

        if ($status->failed()) {
            $this->error('Gagal menjalankan git status: '.$this->formatProcessError($status->errorOutput(), $status->output()));

            return self::FAILURE;
        }

        if (trim($status->output()) === '') {
            $this->info('Tidak ada perubahan pada working tree. Commit dan push dilewati.');

            return self::SUCCESS;
        }

        $add = Process::path(base_path())->run(['git', 'add', '.']);
        if ($add->failed()) {
            $this->error('Gagal menjalankan git add: '.$this->formatProcessError($add->errorOutput(), $add->output()));

            return self::FAILURE;
        }

        $commitMessage = "chore(journal): {$description}";
        $commit = Process::path(base_path())->run(['git', 'commit', '-m', $commitMessage]);
        if ($commit->failed()) {
            $this->error('Gagal menjalankan git commit: '.$this->formatProcessError($commit->errorOutput(), $commit->output()));

            return self::FAILURE;
        }

        $this->info("Berhasil commit: {$commitMessage}");

        $push = Process::path(base_path())->run(['git', 'push']);
        if ($push->failed()) {
            $this->error('Gagal menjalankan git push: '.$this->formatProcessError($push->errorOutput(), $push->output()));

            return self::FAILURE;
        }

        $this->info('Berhasil push ke remote repository.');

        return self::SUCCESS;
    }

    private function formatProcessError(string $errorOutput, string $standardOutput): string
    {
        $message = trim($errorOutput) !== '' ? trim($errorOutput) : trim($standardOutput);

        return $message !== '' ? $message : 'Unknown error';
    }

    /**
     * @param  array<mixed>  $default
     * @return array<mixed>
     *
     * @throws JsonException
     */
    private function readJson(string $path, array $default = []): array
    {
        if (! File::exists($path)) {
            return $default;
        }

        $raw = File::get($path);
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * @param  array<mixed>  $data
     *
     * @throws JsonException
     */
    private function writeJson(string $path, array $data): void
    {
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        File::put($path, $encoded."\n");
    }
}
