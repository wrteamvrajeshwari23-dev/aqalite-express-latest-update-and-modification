<?php

namespace App\Models;

use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A Home Builder layout for one module.
 *
 * home_type:
 *  - module   : one home page for the whole module (draft_json / published_json)
 *  - category : module > category tabs, one layout per tab (category_layouts_* + category_tabs_*)
 *
 * Activation (resolved per request by HomeLayoutResolver::pickLayout):
 *  starts_at / ends_at form an optional live window; when ends_at passes, fallback_layout_id
 *  (the "alternate theme") takes over, otherwise the module's default layout (is_default).
 *  scheduled_publish_at is separate: it promotes the draft to published at that time.
 *
 * JSON columns are {langId: text}-aware trees, so the model deliberately avoids HasTranslations.
 */
class HomeLayout extends Model
{
    use HasModuleContext;

    public const TYPE_MODULE = 'module';
    public const TYPE_CATEGORY = 'category';

    protected $table = 'home_layouts';
    protected $guarded = [];

    protected $casts = [
        'module_id'                  => 'integer',
        'fallback_layout_id'         => 'integer',
        'category_ids'               => 'array',
        'draft_json'                 => 'array',
        'published_json'             => 'array',
        'category_layouts_draft'     => 'array',
        'category_layouts_published' => 'array',
        'category_tabs_draft'        => 'array',
        'category_tabs_published'    => 'array',
        'is_active'                  => 'boolean',
        'is_default'                 => 'boolean',
        'published_at'               => 'datetime',
        'scheduled_publish_at'       => 'datetime',
        'starts_at'                  => 'datetime',
        'ends_at'                    => 'datetime',
    ];

    public function fallbackLayout()
    {
        return $this->belongsTo(self::class, 'fallback_layout_id');
    }

    public function module()
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function isCategoryWise(): bool
    {
        return $this->home_type === self::TYPE_CATEGORY;
    }

    /** True when this layout has a live window (start and/or closing time). */
    public function hasWindow(): bool
    {
        return $this->starts_at !== null || $this->ends_at !== null;
    }

    /** Promote the draft snapshot to published. */
    public function publishDraft(): void
    {
        $this->published_json = $this->draft_json;
        $this->category_layouts_published = $this->category_layouts_draft;
        $this->category_tabs_published = $this->category_tabs_draft;
        $this->status = 'published';
        $this->published_at = now();
        $this->scheduled_publish_at = null;
        $this->save();
    }

    /** The admin edited the published snapshot directly: only stamp it. */
    public function markPublished(): void
    {
        $this->status = 'published';
        $this->published_at = now();
        $this->save();
    }
}
