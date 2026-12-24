<?php

use App\Jobs\SyncOrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\Suppliers\HeroSmsCatalogImporter;
use App\Services\Suppliers\SmmCatalogImporter;
use App\Services\Suppliers\TextVerifiedCatalogImporter;
use App\Support\SmmWhitelist;
use App\Support\ServiceCatalogue;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('suppliers:sync-smm', function () {
    $exit = 0;
    foreach (\App\Support\SmmPanel::ADAPTERS as $panel) {
        if ($panel !== \App\Support\SmmPanel::active() && ! \App\Support\SmmPanel::adapter($panel)->isConfigured()) {
            $this->warn(\App\Support\SmmPanel::label($panel).' skipped: its API key is not set in .env.');

            continue;
        }

        $label = \App\Support\SmmPanel::label($panel);
        $result = app(\App\Services\SupplierOperationsService::class)->sync($panel);

        if (($result['status'] ?? null) !== 'success') {
            $this->error($label.' sync failed ('.($result['error'] ?? $result['message'] ?? 'unknown').'); no products were changed.');
            $exit = 1;

            continue;
        }

        $this->info('Synced '.$label.': '.($result['selected'] ?? 0).' services selected from '.($result['catalog_count'] ?? 0).', '.($result['imported'] ?? 0).' imported, '.($result['archived'] ?? 0).' archived.');
    }

    return $exit;
})->purpose('Import and reprice services from the SMM panels');

Artisan::command('catalogue:sync-smm-caps {--dry-run : Report without writing}', function () {
    $allowedIds = collect();
    foreach (ServiceCatalogue::brands() as $slug => $brand) {
        $allowedIds = $allowedIds->merge(ServiceCatalogue::catalogueRows($slug)->pluck('product.id'));
    }
    if (SmmWhitelist::enabled()) {
        $allowedIds = $allowedIds->merge(Product::where('supplier_adapter', \App\Support\SmmPanel::active())->whereIn('supplier_product_id', SmmWhitelist::ids())->pluck('id'));
    }
    $allowedIds = $allowedIds->unique()->values();

    $activeQuery = fn () => Product::active()->where('type', 'smm_service');
    $candidateQuery = $allowedIds->isEmpty()
        ? $activeQuery()
        : $activeQuery()->whereNotIn('id', $allowedIds->all());
    $candidateIds = $candidateQuery->pluck('id');
    $activeCount = $activeQuery()->count();
    $dryRun = (bool) $this->option('dry-run');

    if (! $dryRun && $candidateIds->isNotEmpty()) {
        Product::query()->whereIn('id', $candidateIds)->update(['is_active' => false, 'status' => 'archived']);
    }

    $this->info('Active SMM products before sync: '.$activeCount.'.');
    $this->line('Verified catalogue products allowed: '.$allowedIds->count().', candidates to archive: '.$candidateIds->count().'.');

    if ($dryRun) {
        $this->warn('Dry run complete. No products were archived.');
    } else {
        $this->info('Archived '.$candidateIds->count().' products outside the verified SMM catalogue.');
        $this->info('Remaining active SMM products: '.Product::active()->where('type', 'smm_service')->count().'.');
    }
})->purpose('Archive active SMM products outside the verified brand/group price catalogue');

Artisan::command('orders:sync-supplier-status {--limit=200 : Maximum open orders to check}', function () {
    $limit = max(1, (int) $this->option('limit'));
    $fulfillment = app(\App\Services\SupplierFulfillmentService::class);
    \Illuminate\Support\Facades\Cache::forever('orders-sync:last-run', now()->toIso8601String());

    // Orders paid but never handed to the supplier (e.g. no queue worker is running). The atomic claim in submit() prevents duplicates.
    $submitted = 0;
    Order::with('product')
        ->where('type', 'smm_service')
        ->where('status', Order::STATUS_PENDING)
        ->whereNull('submitted_at')
        ->where(fn ($query) => $query->whereNull('supplier_reference')->orWhere('supplier_reference', ''))
        ->where('created_at', '<', now()->subMinutes(2))
        ->oldest()
        ->limit(25)
        ->get()
        ->each(function (Order $order) use ($fulfillment, &$submitted) {
            try {
                $fulfillment->submit($order);
                $submitted++;
            } catch (\Throwable $e) {
                report($e);
            }
        });

    // Status checks run here directly so they do not depend on a queue worker.
    $orders = Order::with('product')
        ->whereNotNull('supplier_reference')
        ->where('supplier_reference', '!=', '')
        ->whereIn('status', Order::OPEN_STATUSES)
        ->orderByRaw('last_synced_at IS NOT NULL')
        ->oldest('last_synced_at')
        ->limit($limit)
        ->get();

    $checked = 0;
    $rateLimited = false;
    foreach ($orders as $order) {
        try {
            $result = $fulfillment->syncStatus($order);
            $checked++;
            if ($result && ($result->data['rate_limited'] ?? false)) {
                $rateLimited = true;
                break;
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    $refunded = 0;
    Order::query()
        ->where('type', 'virtual_number')
        ->where(fn ($query) => $query->whereNull('supplier_reference')->orWhere('supplier_reference', ''))
        ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSING])
        ->where('created_at', '<', now()->subMinutes(15))
        ->limit($limit)
        ->get()
        ->each(function (Order $order) use ($fulfillment, &$refunded) {
            if ($fulfillment->refundUndeliveredVerification($order, 'No number was assigned.')) {
                $refunded++;
            }
        });

    $this->info('Submitted '.$submitted.' waiting orders; checked '.$checked.' open orders'.($rateLimited ? ' (stopped early: supplier rate limit)' : '').'; refunded '.$refunded.' verifications without a number.');
})->purpose('Submit waiting orders and sync supplier status for open orders');

Artisan::command('suppliers:sync-textverified-products {--markup= : Retail markup percent (defaults to saved pricing setting)} {--usd-xaf-rate=597.85 : USD to XAF rate} {--status=active : Product status} {--dry-run : Report without writing}', function () {
    $markup = $this->option('markup') !== null
        ? (float) $this->option('markup')
        : (float) app(SettingsService::class)->get('pricing.textverified_markup_percent', 250);

    $result = app(TextVerifiedCatalogImporter::class)->sync([
        'markup' => $markup,
        'markup_overrides' => ['whatsapp' => (float) app(SettingsService::class)->get('pricing.textverified_whatsapp_markup_percent', 200)],
        'usd_xaf_rate' => (float) $this->option('usd-xaf-rate'),
        'status' => $this->option('status'),
        'dry_run' => (bool) $this->option('dry-run'),
    ]);

    if (isset($result['error'])) {
        $this->warn('TextVerified sync skipped: '.$result['error']);

        return 1;
    }

    $this->info(($result['dry_run'] ? 'Dry run complete' : 'Sync complete').': '.$result['imported'].' TextVerified products of '.$result['catalog_count'].' matched '.$result['matched'].'.');
    if ($result['dry_run']) {
        $this->warn('No products were written.');
    }
})->purpose('Sync verified TextVerified US SMS verification products');

Artisan::command('suppliers:sync-herosms {--markup= : Retail markup percent (defaults to saved pricing setting)} {--usd-xaf-rate=597.85 : USD to XAF rate} {--status=active : Product status} {--dry-run : Report without writing}', function () {
    $markup = $this->option('markup') !== null
        ? (float) $this->option('markup')
        : (float) app(SettingsService::class)->get('pricing.herosms_markup_percent', 2300);

    $result = app(HeroSmsCatalogImporter::class)->sync([
        'markup' => $markup,
        'usd_xaf_rate' => (float) $this->option('usd-xaf-rate'),
        'status' => $this->option('status'),
        'dry_run' => (bool) $this->option('dry-run'),
    ]);

    if (isset($result['error'])) {
        $this->warn('HeroSMS sync skipped: '.$result['error']);

        return 1;
    }

    $this->info(($result['dry_run'] ? 'Dry run complete' : 'Sync complete').': '.$result['imported'].' HeroSMS products of '.$result['catalog_count'].' matched '.$result['matched'].'.');
    if ($result['dry_run']) {
        $this->warn('No products were written.');
    }
})->purpose('Sync HeroSMS all-country SMS verification products and per-country prices');

Artisan::command('suppliers:smm-whitelist {--ids= : Comma-separated SMM service IDs to keep} {--file= : File with SMM service IDs (comma, space or newline separated)} {--from-approved : Use the admin-approved SMM service IDs} {--from-active : Use the currently active SMM products} {--expect= : Abort unless exactly this many IDs are selected} {--dry-run : Report without writing}', function () {
    $settings = app(SettingsService::class);
    $ids = [];
    if ($this->option('ids')) {
        $ids = SmmWhitelist::normalize((string) $this->option('ids'));
    } elseif ($this->option('file')) {
        $path = (string) $this->option('file');
        if (! is_readable($path)) {
            $this->error('Cannot read '.$path.'.');

            return 1;
        }
        $ids = SmmWhitelist::normalize((string) file_get_contents($path));
    } elseif ($this->option('from-approved')) {
        $ids = SmmWhitelist::ids();
    } elseif ($this->option('from-active')) {
        $ids = SmmWhitelist::normalize(Product::active()->where('supplier_adapter', \App\Support\SmmPanel::active())->whereNotNull('supplier_product_id')->pluck('supplier_product_id')->all());
    } else {
        $this->error('Provide --ids, --file, --from-approved or --from-active.');

        return 1;
    }

    $this->info('Whitelist contains '.count($ids).' SMM service IDs.');
    if ($ids === []) {
        $this->error('Whitelist is empty; nothing was changed.');

        return 1;
    }
    if ($this->option('expect') !== null && count($ids) !== (int) $this->option('expect')) {
        $this->error('Expected '.(int) $this->option('expect').' IDs but found '.count($ids).'; nothing was changed.');

        return 1;
    }

    $panel = \App\Support\SmmPanel::active();
    $panelProducts = Product::where(fn ($query) => $query->where('supplier_adapter', $panel)->orWhere('supplier', $panel));
    $existing = (clone $panelProducts)->whereIn('supplier_product_id', $ids)->pluck('supplier_product_id')->map(fn ($id) => (string) $id)->unique();
    $missing = array_values(array_diff($ids, $existing->all()));
    $dryRun = (bool) $this->option('dry-run');
    $importer = app(SmmCatalogImporter::class);

    if (! $dryRun) {
        $backupDir = storage_path('backups');
        if (! is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        $backup = $backupDir.'/smm-products-'.now()->format('Ymd-His').'.json';
        file_put_contents($backup, (clone $panelProducts)->get()->toJson(JSON_PRETTY_PRINT));
        $this->line('Backup written: '.$backup);

        $settings->set('smm.approved_service_ids', $ids, 'json', 'supplier');
        $settings->set('smm.rejected_service_ids', array_values(array_diff(SmmWhitelist::rejected(), $ids)), 'json', 'supplier');
        $settings->set('smm.whitelist_only', true, 'boolean', 'supplier');

        $activated = 0;
        (clone $panelProducts)->whereIn('supplier_product_id', $ids)->get()->each(function (Product $product) use (&$activated) {
            $meta = $product->meta ?? [];
            if (($meta['admin_disabled'] ?? false) || ($meta['removed_from_catalogue'] ?? false) || $product->isCountrySpecificSmm()) {
                return;
            }
            if (! $product->is_active || $product->status !== 'active') {
                $product->forceFill(['is_active' => true, 'status' => 'active'])->save();
                $activated++;
            }
        });
        $this->line('Activated '.$activated.' whitelisted products.');
    }

    $prune = $importer->pruneToWhitelist($ids, $dryRun);
    $this->info(($dryRun ? 'Dry run: would delete ' : 'Deleted ').$prune['deleted'].' unselected SMM products; '.$prune['retained_with_orders'].' kept archived because orders reference them.');
    $this->line('Whitelisted products present: '.$existing->count().'; missing locally (import with suppliers:sync-smm): '.count($missing).($missing ? ' ['.implode(',', $missing).']' : '').'.');
    if ($dryRun) {
        $this->warn('No products or settings were changed.');
    } else {
        $this->info('SMM whitelist mode enabled. Future syncs import only these IDs.');
    }

    return 0;
})->purpose('Keep only whitelisted SMM services, permanently delete the rest and restrict future syncs');

Artisan::command('admin:create {--email= : Admin email address} {--name= : Admin display name} {--role=super_admin : Role to assign: admin or super_admin} {--password= : Password (prefer the hidden prompt)} {--force : Update the user if the email already exists}', function () {
    $email = strtolower(trim((string) $this->option('email')));
    $name = trim((string) $this->option('name')) ?: 'TrustVerifySMS Admin';
    $role = (string) $this->option('role');
    $password = (string) $this->option('password');

    if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('A valid --email is required.');

        return 1;
    }

    if (! in_array($role, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true)) {
        $this->error('Role must be admin or super_admin.');

        return 1;
    }

    if ($password === '') {
        $password = (string) $this->secret('Admin password');
    }

    if (strlen($password) < 8) {
        $this->error('Password must be at least 8 characters.');

        return 1;
    }

    if (User::where('email', $email)->exists() && ! $this->option('force')) {
        $this->error('A user with that email already exists. Re-run with --force to update it.');

        return 1;
    }

    $user = User::updateOrCreate(
        ['email' => $email],
        [
            'name' => $name,
            'password' => $password,
            'role' => $role,
            'status' => 'active',
        ]
    );

    $this->info('Admin ready: '.$user->email.' ('.$user->role.').');

    return 0;
})->purpose('Create or update an admin user');

Artisan::command('site:bootstrap {--skip-migrate : Skip database migrations}', function () {
    if (! $this->option('skip-migrate')) {
        Artisan::call('migrate', ['--force' => true]);
        $this->info('Migrations complete.');
    }

    $activeSmm = Product::active()->where('type', 'smm_service')->count();
    if ($activeSmm === 0) {
        Artisan::call('suppliers:sync-smm');
        $this->info(trim(Artisan::output()) ?: 'SMM sync complete.');
    } else {
        $this->info('Active SMM products already exist ('.$activeSmm.'); skipping SMM import.');
    }

    $textVerifiedMarkup = (float) app(SettingsService::class)->get('pricing.textverified_markup_percent', 250);
    $textVerified = app(TextVerifiedCatalogImporter::class)->sync([
        'markup' => $textVerifiedMarkup,
        'markup_overrides' => ['whatsapp' => (float) app(SettingsService::class)->get('pricing.textverified_whatsapp_markup_percent', 200)],
        'usd_xaf_rate' => 597.85,
        'status' => 'active',
    ]);
    if (isset($textVerified['error'])) {
        $this->warn('TextVerified sync skipped: '.$textVerified['error']);
    } else {
        $this->info('TextVerified sync: '.$textVerified['imported'].' products.');
    }

    Artisan::call('catalogue:sync-smm-caps');
    $this->info('Site bootstrap complete.');

    return 0;
})->purpose('Prepare the live site: migrate, import missing catalogue products and sync suppliers');

Artisan::command('suppliers:verification-reprice {--dry-run : Report without writing}', function () {
    $settings = app(SettingsService::class);
    $markups = [
        'herosms' => (float) $settings->get('pricing.herosms_markup_percent', 2300),
        'textverified' => (float) $settings->get('pricing.textverified_markup_percent', 250),
    ];
    $whatsapp = (float) $settings->get('pricing.textverified_whatsapp_markup_percent', 200);
    $repriced = 0;
    $skipped = 0;

    Product::whereIn('supplier', array_keys($markups))
        ->where('is_active', true)
        ->whereNotNull('supplier_cost')
        ->each(function (Product $product) use ($markups, $whatsapp, &$repriced, &$skipped) {
            $meta = $product->meta ?? [];
            if (($meta['price_locked'] ?? false) || ($meta['admin_disabled'] ?? false)) {
                $skipped++;

                return;
            }

            $markup = $product->supplier === 'textverified' && $product->supplier_product_id === 'whatsapp'
                ? $whatsapp
                : $markups[$product->supplier];
            $price = bcadd(bcmul((string) $product->supplier_cost, (string) (1 + $markup / 100), 4), '0.005', 2);

            if (! $this->option('dry-run')) {
                $product->forceFill(['price' => $price, 'meta' => array_merge($meta, ['markup_percent' => $markup])])->save();
            }
            $repriced++;
        });

    $this->info(($this->option('dry-run') ? 'Dry run: would reprice ' : 'Repriced ').$repriced.' verification products; skipped '.$skipped.' locked or disabled.');
})->purpose('Reprice active HeroSMS and TextVerified products from stored supplier cost using the saved markups');

Artisan::command('suppliers:smm-reprice {--markup= : Markup percent (defaults to the saved SMM markup)} {--dry-run : Report without writing}', function () {
    $markup = $this->option('markup') !== null && $this->option('markup') !== ''
        ? (float) $this->option('markup')
        : (float) app(SettingsService::class)->get('pricing.smm_markup_percent', 50);
    $result = app(SmmCatalogImporter::class)->repriceExisting($markup, (bool) $this->option('dry-run'));

    $this->info(($result['dry_run'] ? 'Dry run: would reprice ' : 'Repriced ').$result['repriced'].' active SMM services at '.$result['markup'].'% markup; skipped '.$result['skipped'].'.');
})->purpose('Reprice active SMM services from stored supplier rates using the SMM markup');

Artisan::command('payments:sync-fapshi {--days=7 : Check pending payments created within this many days} {--limit=100 : Max payments to check}', function () {
    $results = app(\App\Services\Payments\FapshiPaymentConfirmer::class)->syncPending(null, (int) $this->option('days'), (int) $this->option('limit'));

    $this->info('Fapshi sync: '.($results === [] ? 'no pending payments checked' : collect($results)->map(fn ($count, $result) => $result.'='.$count)->implode(', ')).'.');

    $reversals = app(\App\Services\Payments\WalletReversalService::class)->syncProcessing((int) $this->option('limit'));
    if ($reversals !== []) {
        $this->info('Fapshi reversals: '.collect($reversals)->map(fn ($count, $result) => $result.'='.$count)->implode(', ').'.');
    }
})->purpose('Confirm pending Fapshi deposits and credit wallets automatically');
