<?php

namespace App\Console\Commands;

use App\Models\HomeLayout;
use App\Models\SellerPage;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Runs every minute (app/Console/Kernel.php):
 *  1. publishes drafts whose scheduled_publish_at has passed;
 *  2. when a layout's closing time (ends_at) has passed, switches its alternate home page on
 *     (is_active) and switches the closed layout off, so the admin list reflects what customers see.
 *
 * Seller store pages get the same two steps (seller_pages).
 *
 * Customers never wait for this: HomeLayoutResolver::pickLayout() evaluates windows per request.
 */
class HomeLayoutScheduleCommand extends Command
{
    protected $signature = 'home-layout:run-schedule';
    protected $description = 'Publish scheduled home layout drafts and hand over closed home pages to their alternates';

    public function handle(): int
    {
        $now = Carbon::now('UTC');

        $published = 0;
        foreach (HomeLayout::withoutGlobalScopes()->whereNotNull('scheduled_publish_at')->where('scheduled_publish_at', '<=', $now)->get() as $layout) {
            $layout->publishDraft();
            $published++;
        }

        $closed = 0;
        foreach (HomeLayout::withoutGlobalScopes()->where('is_active', 1)->where('is_default', 0)->whereNotNull('ends_at')->where('ends_at', '<=', $now)->get() as $layout) {
            if ($layout->fallback_layout_id) {
                HomeLayout::withoutGlobalScopes()->whereKey($layout->fallback_layout_id)->where('status', 'published')->update(['is_active' => 1]);
            }
            $layout->is_active = false;
            $layout->save();
            $closed++;
        }

        // Seller store pages: scheduled publishes, then hand closed pages over to their alternates.
        foreach (SellerPage::whereNotNull('scheduled_publish_at')->where('scheduled_publish_at', '<=', $now)->get() as $page) {
            $page->publishDraft();
            $published++;
        }
        foreach (SellerPage::where('is_active', 1)->where('is_default', 0)->whereNotNull('ends_at')->where('ends_at', '<=', $now)->get() as $page) {
            if ($page->fallback_page_id) {
                SellerPage::where('seller_id', $page->seller_id)->whereKey($page->fallback_page_id)->where('status', 'published')->update(['is_active' => 1]);
            }
            $page->is_active = false;
            $page->save();
            $closed++;
        }

        $this->info("published: {$published}, closed: {$closed}");
        return self::SUCCESS;
    }
}
