<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Technology;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    /**
     * Public disk works locally (storage:link) and on Laravel Cloud when a
     * public R2 Object Storage bucket is attached with disk name `public`.
     */
    private const DISK = 'public';

    private const DIRECTORY = 'portfolio';

    public function index(): Response
    {
        return Inertia::render('admin/projects', [
            'projects' => Project::with(['technologies:id,name,domain', 'images'])
                ->latest('created_at')
                ->get(),
            'allTechnologies' => Technology::orderBy('name')->get(['id', 'name', 'domain']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProject($request, requireImage: true);

        $attributes = $this->projectAttributes($validated);
        $attributes['image_url'] = $this->storeImage($request->file('main_image'));

        $project = Project::create($attributes);
        $project->technologies()->sync($this->resolveTechnologyIds($validated['technologies'] ?? []));

        foreach ($this->storeGalleryUploads($request) as $url) {
            $project->images()->create(['image_url' => $url]);
        }

        return back()->with('success', 'Project created.');
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $validated = $this->validateProject($request, requireImage: false);

        $attributes = $this->projectAttributes($validated);

        $oldImage = null;
        if ($request->hasFile('main_image')) {
            $oldImage = $project->image_url;
            $attributes['image_url'] = $this->storeImage($request->file('main_image'));
        }

        $project->update($attributes);
        $this->deleteImage($oldImage);

        $project->technologies()->sync($this->resolveTechnologyIds($validated['technologies'] ?? []));

        // Remove gallery images the user cleared, then append any new uploads.
        $keep = $validated['gallery_keep'] ?? [];
        $project->images()->whereNotIn('image_url', $keep)->get()->each(function ($image) {
            $this->deleteImage($image->image_url);
            $image->delete();
        });

        foreach ($this->storeGalleryUploads($request) as $url) {
            $project->images()->create(['image_url' => $url]);
        }

        return back()->with('success', 'Project updated.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $this->deleteImage($project->image_url);
        $project->images->each(fn ($image) => $this->deleteImage($image->image_url));
        $project->delete();

        return back()->with('success', 'Project deleted.');
    }

    public function toggleFeatured(Project $project): RedirectResponse
    {
        $project->update(['featured' => ! $project->featured]);

        return back()->with('success', $project->featured ? 'Project featured on homepage.' : 'Project removed from homepage.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProject(Request $request, bool $requireImage): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'icon_name' => ['required', 'string', 'max:255'],
            'github_url' => ['nullable', 'string', 'max:2048'],
            'live_url' => ['nullable', 'string', 'max:2048'],
            'featured' => ['boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'highlights' => ['nullable', 'string', 'max:5000'],
            'technologies' => ['array'],
            'technologies.*' => ['string', 'max:255'],
            'main_image' => [$requireImage ? 'required' : 'nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
            'gallery_keep' => ['array'],
            'gallery_keep.*' => ['string', 'max:2048'],
            'gallery_new' => ['array', 'max:12'],
            'gallery_new.*' => ['image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ], [
            'main_image.required' => 'Please choose a main image for the project.',
            'main_image.image' => 'The main image must be an image file (JPG, PNG, WEBP, or GIF).',
            'main_image.max' => 'The main image may not be larger than 5 MB.',
            'gallery_new.*.image' => 'Each gallery file must be an image (JPG, PNG, WEBP, or GIF).',
            'gallery_new.*.max' => 'Each gallery image may not be larger than 5 MB.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function projectAttributes(array $validated): array
    {
        return [
            'title' => $validated['title'],
            'description' => $validated['description'],
            'icon_name' => $validated['icon_name'],
            'github_url' => $validated['github_url'] ?? null,
            'live_url' => $validated['live_url'] ?? null,
            'featured' => $validated['featured'] ?? false,
            'display_order' => $validated['display_order'] ?? 0,
            'highlights' => $validated['highlights'] ?? null,
        ];
    }

    private function storeImage(UploadedFile $file): string
    {
        $path = $file->store(self::DIRECTORY, self::DISK);

        return $this->publicUrl($path);
    }

    /**
     * Collect and store any newly uploaded gallery files.
     *
     * @return array<int, string>
     */
    private function storeGalleryUploads(Request $request): array
    {
        $urls = [];

        foreach ($request->file('gallery_new', []) as $file) {
            if ($file instanceof UploadedFile) {
                $urls[] = $this->storeImage($file);
            }
        }

        return $urls;
    }

    /**
     * Build a browser URL for a path on the public disk.
     * Locally this is usually `/storage/portfolio/...`; on Cloud R2 it is the bucket public URL.
     */
    private function publicUrl(string $path): string
    {
        $url = Storage::disk(self::DISK)->url($path);
        $appUrl = rtrim((string) config('app.url'), '/');

        if ($appUrl !== '' && str_starts_with($url, $appUrl.'/')) {
            return substr($url, strlen($appUrl));
        }

        return $url;
    }

    /**
     * Delete a stored upload. Ignores seed/public paths like `/img/portfolio/...`.
     */
    private function deleteImage(?string $url): void
    {
        $path = $this->pathFromManagedUrl($url);

        if ($path === null) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
    }

    private function pathFromManagedUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (preg_match('#(?:^|/)storage/('.self::DIRECTORY.'/.+)$#', $url, $matches) === 1) {
            return $matches[1];
        }

        $base = rtrim(Storage::disk(self::DISK)->url(''), '/');

        if ($base !== '' && str_starts_with($url, $base.'/')) {
            $path = ltrim(substr($url, strlen($base)), '/');

            return str_starts_with($path, self::DIRECTORY.'/') ? $path : null;
        }

        return null;
    }

    /**
     * Resolve technology names to ids, creating any that do not yet exist.
     *
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function resolveTechnologyIds(array $names): array
    {
        $ids = [];

        foreach ($names as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            $tech = Technology::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
                ?? Technology::create(['name' => $name]);
            $ids[] = $tech->id;
        }

        return array_values(array_unique($ids));
    }
}
