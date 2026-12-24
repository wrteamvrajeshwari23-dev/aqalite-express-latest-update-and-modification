<?php
namespace Database\Seeders;

use App\Models\PermissionCategory;
use Illuminate\Database\Seeder;
class PermissionCategoriesSeeder extends Seeder
{
    public function run()
    {
        PermissionCategory::truncate();

        $data = [
            ['name'=>'dashboard','guard_name'=>'web'],
            ['name'=>'order','guard_name'=>'web'],
            ['name'=>'category','guard_name'=>'web'],
            ['name'=>'product','guard_name'=>'web'],
            ['name'=>'seller','guard_name'=>'web'],
            ['name'=>'home_builder','guard_name'=>'web'],
            ['name'=>'page_builder','guard_name'=>'web'],
            ['name'=>'promo_code','guard_name'=>'web'],
            ['name'=>'return_request','guard_name'=>'web'],
            ['name'=>'withdrawal_request','guard_name'=>'web'],
            ['name'=>'delivery_boy','guard_name'=>'web'],
            ['name'=>'send_notification','guard_name'=>'web'],
            ['name'=>'email_template','guard_name'=>'web'],
            ['name'=>'system','guard_name'=>'web'],
            ['name'=>'web_settings','guard_name'=>'web'],
            ['name'=>'blogs','guard_name'=>'web'],
            ['name'=>'subscriptions','guard_name'=>'web'],
            ['name'=>'location','guard_name'=>'web'],
            ['name'=>'customer','guard_name'=>'web'],
            ['name'=>'report','guard_name'=>'web'],
            ['name'=>'faq','guard_name'=>'web'],
            ['name'=>'languages','guard_name'=>'web'],
            ['name'=>'countries','guard_name'=>'web'],
            ['name'=>'module','guard_name'=>'web'],
            // Seller menu operations for Seller roles (App\Support\SellerUserAccess); hidden from the admin role editor
            ['name'=>'seller_panel','guard_name'=>'web'],
            ['name'=>'chat','guard_name'=>'web'],
        ];

        PermissionCategory::insert($data);
    }
}
