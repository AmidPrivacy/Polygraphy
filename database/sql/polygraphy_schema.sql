-- Polygraphy schema (MySQL 8, utf8mb4). Generated from database/migrations/2026_12_09_* via `php artisan migrate --pretend`.
-- Prefer `php artisan migrate`; use this file only for manual setup. Requires the Laravel `users` table to exist.


-- 2026_12_09_000001_create_products_table
create table `products` (`id` bigint unsigned not null auto_increment primary key, `slug` varchar(100) not null, `name_az` varchar(150) not null, `width_mm` decimal(8, 2) not null, `height_mm` decimal(8, 2) not null, `bleed_mm` decimal(6, 2) not null default '2', `safe_margin_mm` decimal(6, 2) not null default '4', `is_active` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `products` add unique `products_slug_unique`(`slug`);

-- 2026_12_09_000002_create_product_variants_table
create table `product_variants` (`id` bigint unsigned not null auto_increment primary key, `product_id` bigint unsigned not null, `title_az` varchar(200) not null, `paper_type` varchar(120) not null, `sides` enum('single', 'double') not null default 'double', `quantity` int unsigned not null, `printshop_cost_azn` decimal(10, 2) not null, `sell_price_azn` decimal(10, 2) not null, `template_discount_pct` decimal(5, 2) not null default '0', `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `product_variants` add constraint `product_variants_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `product_variants` add index `product_variants_product_id_is_active_index`(`product_id`, `is_active`);

-- 2026_12_09_000003_create_assets_table
create table `assets` (`id` bigint unsigned not null auto_increment primary key, `session_token` varchar(128) not null, `user_id` bigint unsigned null, `asset_code` varchar(32) not null, `original_name` varchar(255) not null, `disk` varchar(50) not null default 'public', `file_path` varchar(500) not null, `mime_type` varchar(100) not null, `file_size_bytes` int unsigned not null, `width_px` int unsigned null, `height_px` int unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `assets` add constraint `assets_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `assets` add unique `assets_session_token_asset_code_unique`(`session_token`, `asset_code`);
alter table `assets` add index `assets_session_token_index`(`session_token`);

-- 2026_12_09_000004_create_designs_table
create table `designs` (`id` bigint unsigned not null auto_increment primary key, `session_token` varchar(128) not null, `user_id` bigint unsigned null, `product_id` bigint unsigned not null, `title` varchar(200) not null default 'Adsız dizayn', `layout_json` longtext not null, `ai_generations_used` tinyint unsigned not null default '0', `ai_generations_limit` tinyint unsigned not null default '5', `local_saves_count` int unsigned not null default '0', `share_as_template` tinyint(1) not null default '0', `template_approved` tinyint(1) not null default '0', `template_approved_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `designs` add constraint `designs_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `designs` add constraint `designs_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete restrict;
alter table `designs` add index `designs_share_as_template_template_approved_index`(`share_as_template`, `template_approved`);
alter table `designs` add index `designs_session_token_index`(`session_token`);

-- 2026_12_09_000005_create_orders_table
create table `orders` (`id` bigint unsigned not null auto_increment primary key, `order_number` varchar(40) not null, `session_token` varchar(128) not null, `design_id` bigint unsigned not null, `product_variant_id` bigint unsigned not null, `customer_name` varchar(180) not null, `customer_phone` varchar(50) not null, `customer_email` varchar(180) null, `delivery_address` text not null, `delivery_note` text null, `base_price_azn` decimal(10, 2) not null, `discount_amount_azn` decimal(10, 2) not null default '0', `total_price_azn` decimal(10, 2) not null, `payment_method` enum('card_to_card', 'terminal', 'cash') not null, `payment_status` enum('unpaid', 'pending_verification', 'paid') not null default 'unpaid', `payment_note` text null, `paid_at` timestamp null, `status` enum('pending_confirmation', 'confirmed', 'printing', 'ready', 'shipped', 'cancelled') not null default 'pending_confirmation', `confirmed_at` timestamp null, `printed_at` timestamp null, `shipped_at` timestamp null, `print_file_path` varchar(500) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `orders` add constraint `orders_design_id_foreign` foreign key (`design_id`) references `designs` (`id`) on delete restrict;
alter table `orders` add constraint `orders_product_variant_id_foreign` foreign key (`product_variant_id`) references `product_variants` (`id`) on delete restrict;
alter table `orders` add index `orders_status_payment_status_index`(`status`, `payment_status`);
alter table `orders` add index `orders_payment_method_payment_status_index`(`payment_method`, `payment_status`);
alter table `orders` add index `orders_created_at_index`(`created_at`);
alter table `orders` add unique `orders_order_number_unique`(`order_number`);

-- 2026_12_09_000006_create_ai_generation_logs_table
create table `ai_generation_logs` (`id` bigint unsigned not null auto_increment primary key, `design_id` bigint unsigned null, `session_token` varchar(128) not null, `attempt_number` tinyint unsigned not null, `has_existing_layout` tinyint(1) not null default '0', `asset_codes_count` smallint unsigned not null default '0', `prompt_chars` int unsigned not null default '0', `input_tokens` int unsigned not null default '0', `output_tokens` int unsigned not null default '0', `estimated_cost_usd` decimal(10, 6) not null default '0', `used_fallback` tinyint(1) not null default '0', `latency_ms` int unsigned not null default '0', `error_message` varchar(500) null, `created_at` timestamp not null default CURRENT_TIMESTAMP) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `ai_generation_logs` add constraint `ai_generation_logs_design_id_foreign` foreign key (`design_id`) references `designs` (`id`) on delete set null;
alter table `ai_generation_logs` add index `ai_generation_logs_created_at_index`(`created_at`);
alter table `ai_generation_logs` add index `ai_generation_logs_used_fallback_index`(`used_fallback`);

-- 2026_12_09_000007_add_is_admin_to_users_table
alter table `users` add `is_admin` tinyint(1) not null default '0' after `password`;

-- 2026_12_09_000008_add_cancellation_to_orders_table
alter table `orders` add `cancelled_at` timestamp null after `shipped_at`;
alter table `orders` add `cancellation_reason` text null after `cancelled_at`;

-- 2026_12_09_000009_create_order_events_table
create table `order_events` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `user_id` bigint unsigned null, `type` varchar(40) not null, `note` text null, `changes` json not null, `created_at` timestamp not null default CURRENT_TIMESTAMP) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `order_events` add constraint `order_events_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `order_events` add constraint `order_events_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `order_events` add index `order_events_order_id_id_index`(`order_id`, `id`);

-- 2026_12_09_000010_add_checkout_and_template_fields
alter table `orders` add `layout_json` longtext null after `product_variant_id`;
alter table `designs` add `template_source_id` bigint unsigned null after `template_approved_at`;
alter table `designs` add constraint `designs_template_source_id_foreign` foreign key (`template_source_id`) references `designs` (`id`) on delete set null;
