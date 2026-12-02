import { useForm } from '@inertiajs/react';
import { ImagePlus, Upload, X } from 'lucide-react';
import { useEffect, useMemo } from 'react';
import { IconPicker } from '@/components/admin/icon-picker';
import { TechnologySelector } from '@/components/admin/technology-selector';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/admin/projects';
import type { Project, Technology } from '@/types/portfolio';

interface ProjectFormDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    project: Project | null;
    allTechnologies: Technology[];
}

type ProjectForm = {
    title: string;
    description: string;
    icon_name: string;
    github_url: string;
    live_url: string;
    featured: boolean;
    display_order: number;
    highlights: string;
    technologies: string[];
    main_image: File | null;
    gallery_keep: string[];
    gallery_new: File[];
};

const emptyForm: ProjectForm = {
    title: '',
    description: '',
    icon_name: 'Code2',
    github_url: '',
    live_url: '',
    featured: false,
    display_order: 0,
    highlights: '',
    technologies: [],
    main_image: null,
    gallery_keep: [],
    gallery_new: [],
};

/** Renders a thumbnail for a locally-selected File, cleaning up its object URL. */
function FileThumb({ file, className }: { file: File; className?: string }) {
    const url = useMemo(() => URL.createObjectURL(file), [file]);

    useEffect(() => () => URL.revokeObjectURL(url), [url]);

    return <img src={url} alt={file.name} className={className} />;
}

export function ProjectFormDialog({ open, onOpenChange, project, allTechnologies }: ProjectFormDialogProps) {
    const form = useForm<ProjectForm>(emptyForm);
    const { data, setData, errors, processing } = form;

    useEffect(() => {
        if (!open) {
return;
}

        if (project) {
            form.setData({
                title: project.title,
                description: project.description,
                icon_name: project.icon_name,
                github_url: project.github_url ?? '',
                live_url: project.live_url ?? '',
                featured: project.featured ?? false,
                display_order: project.display_order ?? 0,
                highlights: project.highlights ?? '',
                technologies: project.technologies?.map((t) => t.name) ?? [],
                main_image: null,
                gallery_keep: project.images?.map((i) => i.image_url) ?? [],
                gallery_new: [],
            });
        } else {
            form.setData(emptyForm);
        }

        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [project, open]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!project && !data.main_image) {
            form.setError('main_image', 'Please choose a main image for the project.');

            return;
        }

        const options = {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (project) {
            // Files can't be sent over PUT, so spoof the method on a POST request.
            form.transform((d) => ({ ...d, _method: 'put' }));
            form.post(update(project.id).url, options);
        } else {
            form.transform((d) => d);
            form.post(store().url, options);
        }
    };

    const galleryError = Object.entries(errors).find(([key]) => key.startsWith('gallery_new'))?.[1];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-[640px]">
                <DialogHeader>
                    <DialogTitle>{project ? 'Edit Project' : 'Add Project'}</DialogTitle>
                    <DialogDescription>
                        {project ? 'Update the details for this project.' : 'Add a new project to your portfolio.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="title">Title</Label>
                        <Input id="title" value={data.title} onChange={(e) => setData('title', e.target.value)} required />
                        {errors.title && <p className="text-sm text-destructive">{errors.title}</p>}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
                            rows={4}
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            required
                        />
                        {errors.description && <p className="text-sm text-destructive">{errors.description}</p>}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="highlights">Highlights / Outcomes</Label>
                        <Textarea
                            id="highlights"
                            rows={4}
                            value={data.highlights}
                            placeholder={'One outcome per line, e.g.\nReduced page load time by 40% via query optimization\nIntegrated the booking form with the client CRM via webhooks'}
                            onChange={(e) => setData('highlights', e.target.value)}
                        />
                        <p className="text-xs text-muted-foreground">
                            One bullet per line. Shown on the project detail page. Focus on business impact.
                        </p>
                        {errors.highlights && <p className="text-sm text-destructive">{errors.highlights}</p>}
                    </div>

                    {/* Main image upload */}
                    <div className="grid gap-2">
                        <Label>Main Image</Label>
                        <div className="flex items-center gap-4">
                            <div className="flex h-24 w-32 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted">
                                {data.main_image ? (
                                    <FileThumb file={data.main_image} className="h-full w-full object-cover" />
                                ) : project?.image_url ? (
                                    <img src={project.image_url} alt="Current" className="h-full w-full object-cover" />
                                ) : (
                                    <ImagePlus className="h-6 w-6 text-muted-foreground" />
                                )}
                            </div>
                            <div className="grid gap-1">
                                <label className="inline-flex w-fit cursor-pointer items-center gap-2 rounded-md border border-border bg-background px-3 py-2 text-sm font-medium transition-colors hover:bg-muted">
                                    <Upload className="h-4 w-4" />
                                    {data.main_image || project?.image_url ? 'Replace image' : 'Upload image'}
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0];

                                            if (file) {
                                                setData('main_image', file);
                                                form.clearErrors('main_image');
                                            }
                                        }}
                                    />
                                </label>
                                <p className="text-xs text-muted-foreground">JPG, PNG, WEBP or GIF · up to 5 MB.</p>
                            </div>
                        </div>
                        {errors.main_image && <p className="text-sm text-destructive">{errors.main_image}</p>}
                    </div>

                    {/* Gallery uploads */}
                    <div className="grid gap-2">
                        <Label>Gallery Images</Label>
                        {(data.gallery_keep.length > 0 || data.gallery_new.length > 0) && (
                            <div className="flex flex-wrap gap-2">
                                {data.gallery_keep.map((url, index) => (
                                    <div key={url} className="group relative h-20 w-28 overflow-hidden rounded-lg border border-border">
                                        <img src={url} alt="" className="h-full w-full object-cover" />
                                        <button
                                            type="button"
                                            aria-label="Remove image"
                                            onClick={() =>
                                                setData('gallery_keep', data.gallery_keep.filter((_, i) => i !== index))
                                            }
                                            className="absolute top-1 right-1 rounded-full bg-background/80 p-1 text-destructive opacity-0 transition-opacity group-hover:opacity-100"
                                        >
                                            <X className="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                ))}
                                {data.gallery_new.map((file, index) => (
                                    <div
                                        key={`${file.name}-${index}`}
                                        className="group relative h-20 w-28 overflow-hidden rounded-lg border border-primary/40"
                                    >
                                        <FileThumb file={file} className="h-full w-full object-cover" />
                                        <button
                                            type="button"
                                            aria-label="Remove image"
                                            onClick={() =>
                                                setData('gallery_new', data.gallery_new.filter((_, i) => i !== index))
                                            }
                                            className="absolute top-1 right-1 rounded-full bg-background/80 p-1 text-destructive opacity-0 transition-opacity group-hover:opacity-100"
                                        >
                                            <X className="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                        <label className="inline-flex w-fit cursor-pointer items-center gap-2 rounded-md border border-border bg-background px-3 py-2 text-sm font-medium transition-colors hover:bg-muted">
                            <Upload className="h-4 w-4" />
                            Add gallery images
                            <input
                                type="file"
                                accept="image/*"
                                multiple
                                className="hidden"
                                onChange={(e) => {
                                    const files = Array.from(e.target.files ?? []);

                                    if (files.length > 0) {
                                        setData('gallery_new', [...data.gallery_new, ...files]);
                                    }

                                    e.target.value = '';
                                }}
                            />
                        </label>
                        {galleryError && <p className="text-sm text-destructive">{galleryError}</p>}
                    </div>

                    <div className="grid gap-2">
                        <Label>Icon</Label>
                        <IconPicker value={data.icon_name} onChange={(v) => setData('icon_name', v)} />
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="github_url">GitHub URL</Label>
                            <Input
                                id="github_url"
                                value={data.github_url}
                                onChange={(e) => setData('github_url', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="live_url">Live URL</Label>
                            <Input
                                id="live_url"
                                value={data.live_url}
                                onChange={(e) => setData('live_url', e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="rounded-lg border border-border p-4">
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="featured"
                                checked={data.featured}
                                onCheckedChange={(checked) => setData('featured', checked === true)}
                            />
                            <div className="grid gap-1 leading-none">
                                <Label htmlFor="featured">Feature on homepage</Label>
                                <p className="text-xs text-muted-foreground">
                                    Only featured projects appear on the public homepage. Keep it to your 4–6 best.
                                </p>
                            </div>
                        </div>
                        {data.featured && (
                            <div className="mt-4 grid max-w-[200px] gap-2">
                                <Label htmlFor="display_order">Homepage order</Label>
                                <Input
                                    id="display_order"
                                    type="number"
                                    min={0}
                                    value={data.display_order}
                                    onChange={(e) => setData('display_order', Number(e.target.value))}
                                />
                                <p className="text-xs text-muted-foreground">Lower numbers show first.</p>
                            </div>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label>Technologies</Label>
                        <TechnologySelector
                            options={allTechnologies}
                            value={data.technologies}
                            onChange={(v) => setData('technologies', v)}
                        />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Saving…' : 'Save Project'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
