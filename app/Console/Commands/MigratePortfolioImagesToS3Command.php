<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\ProjectImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[Signature('portfolio:migrate-images-to-s3 {--disk=public : Destination disk (must be s3/R2 unless --force)} {--dry-run : List what would be migrated without writing} {--force : Allow running even if the destination disk is not s3}')]
#[Description('Upload local portfolio images (/img and /storage) to the S3/R2 disk and rewrite database URLs')]
class MigratePortfolioImagesToS3Command extends Command
{
    private const DIRECTORY = 'portfolio';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $diskName = (string) $this->option('disk');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $diskConfig = config("filesystems.disks.{$diskName}");

        if (! is_array($diskConfig)) {
            $this->components->error("Disk [{$diskName}] is not configured.");

            return self::FAILURE;
        }

        if (($diskConfig['driver'] ?? null) !== 's3' && ! $force) {
            $this->components->error(
                "Disk [{$diskName}] driver is [".($diskConfig['driver'] ?? 'unknown').'], not s3. Set AWS_BUCKET (R2) or pass --force.',
            );

            return self::FAILURE;
        }

        $targets = $this->collectLocalImageTargets();

        if ($targets === []) {
            $this->components->info('No local portfolio image URLs found to migrate.');

            return self::SUCCESS;
        }

        $this->components->info(($dryRun ? 'Dry run: ' : '').count($targets).' local image URL(s) to migrate.');

        $migrated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($targets as $target) {
            $result = $this->migrateOne($target['url'], $diskName, $dryRun);

            match ($result) {
                'migrated' => $migrated++,
                'skipped' => $skipped++,
                default => $failed++,
            };
        }

        $this->newLine();
        $this->components->info("Migrated: {$migrated}");
        $this->components->info("Skipped: {$skipped}");

        if ($failed > 0) {
            $this->components->error("Failed: {$failed}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{url: string}>
     */
    private function collectLocalImageTargets(): array
    {
        $urls = Project::query()
            ->whereNotNull('image_url')
            ->pluck('image_url')
            ->merge(
                ProjectImage::query()
                    ->whereNotNull('image_url')
                    ->pluck('image_url'),
            )
            ->filter(fn ($url): bool => is_string($url) && $this->isLocalPortfolioUrl($url))
            ->unique()
            ->values();

        return $urls->map(fn (string $url): array => ['url' => $url])->all();
    }

    private function isLocalPortfolioUrl(string $url): bool
    {
        if (str_starts_with($url, '/img/portfolio/') || str_starts_with($url, '/storage/portfolio/')) {
            return true;
        }

        $appUrl = rtrim((string) config('app.url'), '/');

        if ($appUrl !== '' && str_starts_with($url, $appUrl.'/img/portfolio/')) {
            return true;
        }

        if ($appUrl !== '' && str_starts_with($url, $appUrl.'/storage/portfolio/')) {
            return true;
        }

        return false;
    }

    private function migrateOne(string $url, string $diskName, bool $dryRun): string
    {
        $absolute = $this->absoluteLocalPath($url);

        if ($absolute === null || ! is_file($absolute)) {
            $this->components->warn("Missing file for [{$url}] — skipped.");

            return 'skipped';
        }

        $destinationPath = $this->destinationPath($url, $absolute);

        if ($dryRun) {
            $this->line("  would migrate {$url} -> {$diskName}:{$destinationPath}");

            return 'migrated';
        }

        try {
            $stream = fopen($absolute, 'r');

            if ($stream === false) {
                $this->components->error("Could not read [{$absolute}].");

                return 'failed';
            }

            $written = Storage::disk($diskName)->put($destinationPath, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $written) {
                $this->components->error("Upload failed for [{$url}].");

                return 'failed';
            }

            $newUrl = $this->publicUrl($diskName, $destinationPath);

            Project::query()->where('image_url', $url)->update(['image_url' => $newUrl]);
            ProjectImage::query()->where('image_url', $url)->update(['image_url' => $newUrl]);

            $this->components->twoColumnDetail($url, $newUrl);

            return 'migrated';
        } catch (Throwable $exception) {
            $this->components->error("Failed [{$url}]: {$exception->getMessage()}");

            return 'failed';
        }
    }

    private function absoluteLocalPath(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            $path = $url;
        }

        $path = '/'.ltrim($path, '/');

        if (str_starts_with($path, '/img/portfolio/')) {
            return public_path(ltrim($path, '/'));
        }

        if (str_starts_with($path, '/storage/portfolio/')) {
            $relative = Str::after($path, '/storage/');

            return storage_path('app/public/'.$relative);
        }

        return null;
    }

    private function destinationPath(string $url, string $absolute): string
    {
        $extension = pathinfo($absolute, PATHINFO_EXTENSION);
        $basename = pathinfo($absolute, PATHINFO_FILENAME);
        $safeBase = Str::slug($basename);
        $hash = substr(sha1($url), 0, 10);
        $filename = $safeBase !== ''
            ? "{$safeBase}-{$hash}"
            : $hash;

        if ($extension !== '') {
            $filename .= '.'.Str::lower($extension);
        }

        return self::DIRECTORY.'/'.$filename;
    }

    private function publicUrl(string $diskName, string $path): string
    {
        $url = Storage::disk($diskName)->url($path);
        $appUrl = rtrim((string) config('app.url'), '/');

        if ($appUrl !== '' && str_starts_with($url, $appUrl.'/')) {
            return substr($url, strlen($appUrl));
        }

        return $url;
    }
}
