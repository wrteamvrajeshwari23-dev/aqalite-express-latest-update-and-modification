<?php

namespace App\Services;

use App\Helpers\MediaStorage;
use App\Models\Blog;
use App\Models\BlogCategory;
use Illuminate\Support\Facades\DB;

/**
 * Deleting blogs and blog categories with their media.
 * A blog's media: its cover image and the images embedded in its text (every language) that were uploaded to this
 * site's storage. An embedded image that other content still uses (another blog, a product description, a page...)
 * is kept. Translations and view counts go with the blog (foreign keys cascade).
 */
class BlogDeletionService
{
    /** Stored paths of a blog's media (cover + embedded uploads). */
    public static function blogFiles(Blog $blog): array
    {
        $files = [];
        if ($blog->image) {
            $files[] = ltrim($blog->image, '/');
        }
        $html = [$blog->description, $blog->short_description];
        foreach (DB::table('blog_translations')->where('blog_id', $blog->id)->get(['description', 'short_description']) as $t) {
            $html[] = $t->description;
            $html[] = $t->short_description;
        }
        foreach ($html as $chunk) {
            foreach (self::embeddedPaths((string) $chunk) as $path) {
                $files[] = $path;
            }
        }
        return array_values(array_unique(array_filter($files)));
    }

    /** Paths of images in HTML that point at this site's storage (local /storage/... or the bucket). */
    public static function embeddedPaths(string $html): array
    {
        if ($html === '' || !preg_match_all('#\bsrc\s*=\s*["\']([^"\']+)["\']#i', $html, $m)) {
            return [];
        }
        $paths = [];
        foreach ($m[1] as $url) {
            $url = html_entity_decode($url);
            $path = MediaStorage::relativeFromExternalUrl($url);
            if ($path === null && ($pos = strpos($url, '/storage/')) !== false) {
                $path = substr($url, $pos + strlen('/storage/'));
            }
            if ($path !== null) {
                $path = ltrim(strtok($path, '?#'), '/');
                if ($path !== '' && !str_contains($path, '..')) {
                    $paths[] = rawurldecode($path);
                }
            }
        }
        return $paths;
    }

    /** Files still referenced anywhere outside the given blogs. */
    private static function stillUsedElsewhere(array $files, array $blogIds): array
    {
        return MediaUsageService::stillUsed($files, [
            'blogs' => ['id', $blogIds],
            'blog_translations' => ['blog_id', $blogIds],
            'blog_views' => ['blog_id', $blogIds],
        ]);
    }

    /** Counts for a blog's delete dialog. */
    public static function blogImpact(Blog $blog): array
    {
        $files = self::blogFiles($blog);
        $keep = self::stillUsedElsewhere($files, [$blog->id]);
        return ['id' => $blog->id, 'title' => $blog->title, 'images' => count(array_diff($files, $keep))];
    }

    /** Counts for a blog category's delete dialog. */
    public static function categoryImpact(BlogCategory $category): array
    {
        $blogs = Blog::where('category_id', $category->id)->get();
        $files = [];
        foreach ($blogs as $blog) {
            $files = array_merge($files, self::blogFiles($blog));
        }
        $files = array_values(array_unique($files));
        $keep = self::stillUsedElsewhere($files, $blogs->pluck('id')->all());
        return ['id' => $category->id, 'name' => $category->name, 'blogs' => $blogs->count(),
            'images' => count(array_diff($files, $keep))];
    }

    /** Delete blogs (rows, translations, views) and then their media that nothing else uses. */
    public static function deleteBlogs($blogs): int
    {
        $blogs = collect($blogs);
        if ($blogs->isEmpty()) {
            return 0;
        }
        $files = [];
        foreach ($blogs as $blog) {
            $files = array_merge($files, self::blogFiles($blog));
        }
        $files = array_values(array_unique($files));
        $files = array_values(array_diff($files, self::stillUsedElsewhere($files, $blogs->pluck('id')->all())));
        DB::transaction(function () use ($blogs) {
            foreach ($blogs as $blog) {
                $blog->delete();
            }
        });
        ProductDeletionService::deleteFiles($files);
        return count($files);
    }

    /** Delete a category with every blog in it and their media. */
    public static function deleteCategory(BlogCategory $category): void
    {
        self::deleteBlogs(Blog::where('category_id', $category->id)->get());
        DB::transaction(function () use ($category) {
            $category->translations()->delete();
            $category->delete();
        });
    }
}
