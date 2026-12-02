<?php

use App\Models\Project;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $dir = public_path('img/portfolio');
    if (! is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $this->sourceRelative = 'img/portfolio/migrate-fixture.png';
    $this->sourceAbsolute = public_path($this->sourceRelative);
    file_put_contents($this->sourceAbsolute, base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    ));
});

afterEach(function () {
    if (isset($this->sourceAbsolute) && is_file($this->sourceAbsolute)) {
        unlink($this->sourceAbsolute);
    }
});

test('it refuses to run when the destination disk is not s3', function () {
    config()->set('filesystems.disks.public.driver', 'local');

    $this->artisan('portfolio:migrate-images-to-s3')
        ->assertFailed();
});

test('it migrates local img portfolio files to the public disk and rewrites urls', function () {
    Storage::fake('public');

    $project = Project::query()->create([
        'title' => 'Migrate Me',
        'description' => 'x',
        'image_url' => '/'.$this->sourceRelative,
        'icon_name' => 'Code2',
    ]);

    $gallery = $project->images()->create([
        'image_url' => '/'.$this->sourceRelative,
    ]);

    $this->artisan('portfolio:migrate-images-to-s3', ['--force' => true])
        ->assertSuccessful();

    $project->refresh();
    $gallery->refresh();

    expect($project->image_url)->not->toBe('/'.$this->sourceRelative)
        ->and($project->image_url)->toContain('/storage/portfolio/')
        ->and($gallery->image_url)->toBe($project->image_url)
        ->and(Storage::disk('public')->allFiles())->not->toBeEmpty();
});

test('dry run does not rewrite database urls', function () {
    Storage::fake('public');

    $project = Project::query()->create([
        'title' => 'Dry Run',
        'description' => 'x',
        'image_url' => '/'.$this->sourceRelative,
        'icon_name' => 'Code2',
    ]);

    $this->artisan('portfolio:migrate-images-to-s3', [
        '--force' => true,
        '--dry-run' => true,
    ])->assertSuccessful();

    $project->refresh();

    expect($project->image_url)->toBe('/'.$this->sourceRelative)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('already remote urls are left alone', function () {
    Storage::fake('public');

    Project::query()->create([
        'title' => 'Remote',
        'description' => 'x',
        'image_url' => 'https://cdn.example.com/portfolio/already-there.jpg',
        'icon_name' => 'Code2',
    ]);

    $this->artisan('portfolio:migrate-images-to-s3', ['--force' => true])
        ->assertSuccessful();

    expect(Project::query()->value('image_url'))->toBe('https://cdn.example.com/portfolio/already-there.jpg')
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});
