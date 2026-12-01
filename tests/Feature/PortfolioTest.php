<?php

use App\Models\Project;
use App\Models\Skill;
use App\Models\Technology;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

function makeProject(array $attrs = []): Project
{
    return Project::create(array_merge([
        'title' => 'Sample Project',
        'description' => 'A description',
        'image_url' => '/img/portfolio/sample.png',
        'icon_name' => 'Code2',
    ], $attrs));
}

test('the public home page renders with skills and projects', function () {
    $tech = Technology::create(['name' => 'Laravel']);
    $skill = Skill::create([
        'title' => 'Development',
        'description' => 'Full-stack',
        'icon_name' => 'Code2',
        'display_order' => 1,
    ]);
    $skill->technologies()->attach($tech);
    $project = makeProject();
    $project->technologies()->attach($tech);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portfolio/index')
            ->has('skills', 1)
            ->has('projects', 1)
        );
});

test('the home page shows only featured projects when some exist', function () {
    makeProject(['title' => 'Not Featured', 'featured' => false]);
    makeProject(['title' => 'Featured One', 'featured' => true, 'display_order' => 1]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('projects', 1)
            ->where('projects.0.title', 'Featured One')
        );
});

test('an admin can toggle a project as featured', function () {
    actingAs(User::factory()->create());
    $project = makeProject(['featured' => false]);

    $this->patch(route('admin.projects.featured', $project))->assertRedirect();
    expect($project->fresh()->featured)->toBeTrue();

    $this->patch(route('admin.projects.featured', $project))->assertRedirect();
    expect($project->fresh()->featured)->toBeFalse();
});

test('a project detail page renders', function () {
    $project = makeProject();

    $this->get(route('project.show', $project))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('portfolio/project-detail'));
});

test('admin routes require authentication', function () {
    $this->get(route('admin.projects.index'))->assertRedirect(route('login'));
    $this->get(route('admin.skills.index'))->assertRedirect(route('login'));
    $this->get(route('admin.technologies.index'))->assertRedirect(route('login'));
});

test('an admin can view every management page', function () {
    actingAs(User::factory()->create());

    $this->get(route('admin.dashboard'))->assertOk();
    $this->get(route('admin.projects.index'))->assertOk();
    $this->get(route('admin.skills.index'))->assertOk();
    $this->get(route('admin.technologies.index'))->assertOk();
});

test('an admin can create a project by uploading a main image and gallery images', function () {
    Storage::fake('portfolio');
    actingAs(User::factory()->create());

    $this->post(route('admin.projects.store'), [
        'title' => 'New Project',
        'description' => 'Built with Laravel',
        'icon_name' => 'Code2',
        'technologies' => ['Laravel', 'React'],
        'main_image' => UploadedFile::fake()->image('cover.jpg'),
        'gallery_new' => [
            UploadedFile::fake()->image('g1.jpg'),
            UploadedFile::fake()->image('g2.png'),
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $project = Project::firstWhere('title', 'New Project');
    expect($project)->not->toBeNull();
    expect($project->image_url)->toStartWith('/storage/portfolio/');
    expect($project->technologies)->toHaveCount(2);
    expect($project->images)->toHaveCount(2);
    expect(Technology::count())->toBe(2); // created on the fly
    expect(Storage::disk('portfolio')->allFiles())->toHaveCount(3); // main + 2 gallery
});

test('creating a project requires a main image', function () {
    actingAs(User::factory()->create());

    $this->post(route('admin.projects.store'), [
        'title' => 'No Image',
        'description' => 'x',
        'icon_name' => 'Code2',
    ])->assertSessionHasErrors('main_image');

    expect(Project::count())->toBe(0);
});

test('creating a project reuses existing technologies case-insensitively', function () {
    Storage::fake('portfolio');
    actingAs(User::factory()->create());
    Technology::create(['name' => 'Laravel']);

    $this->post(route('admin.projects.store'), [
        'title' => 'Another',
        'description' => 'x',
        'icon_name' => 'Code2',
        'technologies' => ['laravel'],
        'main_image' => UploadedFile::fake()->image('cover.jpg'),
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Technology::count())->toBe(1);
});

test('updating a project can replace the main image and prune the gallery', function () {
    Storage::fake('portfolio');
    actingAs(User::factory()->create());

    $project = makeProject(['image_url' => '/img/portfolio/old.png']);
    $project->images()->create(['image_url' => '/img/portfolio/keep.png']);
    $project->images()->create(['image_url' => '/img/portfolio/drop.png']);

    $this->put(route('admin.projects.update', $project), [
        'title' => 'Updated',
        'description' => 'y',
        'icon_name' => 'Code2',
        'main_image' => UploadedFile::fake()->image('new.jpg'),
        'gallery_keep' => ['/img/portfolio/keep.png'],
        'gallery_new' => [UploadedFile::fake()->image('extra.jpg')],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $project->refresh();
    expect($project->title)->toBe('Updated');
    expect($project->image_url)->toStartWith('/storage/portfolio/');
    expect($project->image_url)->not->toBe('/img/portfolio/old.png');
    expect($project->images)->toHaveCount(2); // keep + extra, drop removed

    $urls = $project->images->pluck('image_url');
    expect($urls)->toContain('/img/portfolio/keep.png');
    expect($urls->contains('/img/portfolio/drop.png'))->toBeFalse();
});

test('updating a project keeps the existing image when no new file is uploaded', function () {
    actingAs(User::factory()->create());
    $project = makeProject(['image_url' => '/img/portfolio/keepme.png']);

    $this->put(route('admin.projects.update', $project), [
        'title' => 'Renamed',
        'description' => 'y',
        'icon_name' => 'Code2',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $project->refresh();
    expect($project->title)->toBe('Renamed');
    expect($project->image_url)->toBe('/img/portfolio/keepme.png');
});

test('an admin can delete a project', function () {
    actingAs(User::factory()->create());
    $project = makeProject();

    $this->delete(route('admin.projects.destroy', $project))->assertRedirect();

    expect(Project::find($project->id))->toBeNull();
});
