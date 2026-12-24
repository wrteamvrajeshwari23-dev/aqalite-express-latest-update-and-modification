<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Page Builder page: a standalone tree of Home Builder sections, scoped to a module.
 * The translatable title is a {langId: text} map flattened by the customer API.
 */
class PageLayout extends Model
{
    use HasModuleContext;

    protected $table = 'page_layouts';
    protected $guarded = [];

    protected $casts = [
        'module_id'      => 'integer',
        'title'          => 'array',
        'draft_json'     => 'array',
        'published_json' => 'array',
        'is_active'      => 'boolean',
        'published_at'   => 'datetime',
    ];

    /** Pages the app may open: published and switched on. */
    public function scopeServable(Builder $query): Builder
    {
        return $query->where('status', 'published')->where('is_active', 1);
    }

    public function publishDraft(): void
    {
        $this->published_json = $this->draft_json;
        $this->status = 'published';
        $this->published_at = now();
        $this->save();
    }

    public function markPublished(): void
    {
        $this->status = 'published';
        $this->published_at = now();
        $this->save();
    }

    /**
     * Names of home layouts / other pages whose trees (draft or published) still redirect here.
     *
     * @return string[]
     */
    public function referencedBy(): array
    {
        $id = (int) $this->id;
        $found = false;
        $walk = function ($node) use (&$walk, &$found, $id) {
            if ($found || !is_array($node)) {
                return;
            }
            if (($node['redirect_type'] ?? null) === 'page' && (int) ($node['redirect_id'] ?? 0) === $id) {
                $found = true;
                return;
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };

        $names = [];
        $layoutCols = ['draft_json', 'published_json', 'category_layouts_draft', 'category_layouts_published'];
        foreach (HomeLayout::withoutGlobalScopes()->select(array_merge(['id', 'name'], $layoutCols))->cursor() as $layout) {
            $found = false;
            foreach ($layoutCols as $col) {
                $walk($layout->{$col});
            }
            if ($found) {
                $names[] = $layout->name;
            }
        }
        foreach (static::withoutGlobalScopes()->where('id', '!=', $id)->select(['id', 'name', 'draft_json', 'published_json'])->cursor() as $page) {
            $found = false;
            $walk($page->draft_json);
            $walk($page->published_json);
            if ($found) {
                $names[] = $page->name;
            }
        }
        return $names;
    }
}
