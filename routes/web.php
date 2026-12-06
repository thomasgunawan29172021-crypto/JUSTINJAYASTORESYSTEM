<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceCorrectionController;
use App\Http\Controllers\AttendanceRecapController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchSettingController;
use App\Http\Controllers\BrandProgramController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\FollowUpController;
use App\Http\Controllers\Crm\SalesController;
use App\Http\Controllers\Crm\WaitingListController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\IncentiveController;
use App\Http\Controllers\IncentivePerformanceController;
use App\Http\Controllers\IncentiveSettingController;
use App\Http\Controllers\LeaveApprovalController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\Marketplace\BrandController;
use App\Http\Controllers\Marketplace\DiscountController;
use App\Http\Controllers\Marketplace\MarketplaceDashboardController;
use App\Http\Controllers\Marketplace\ProductController;
use App\Http\Controllers\Marketplace\StoreController;
use App\Http\Controllers\Marketplace\TaskController;
use App\Http\Controllers\MySalaryController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PricingSettingController;
use App\Http\Controllers\Service\DashboardController as ServiceDashboardController;
use App\Http\Controllers\Service\KpiController;
use App\Http\Controllers\Service\TicketController;
use App\Http\Controllers\Service\TrackingController;
use App\Http\Controllers\Sosmed\MetricController;
use App\Http\Controllers\Sosmed\PlatformController;
use App\Http\Controllers\Sosmed\ReportController;
use App\Http\Controllers\Sosmed\VideoController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\Warranty\SupplierShipmentController;
use App\Http\Controllers\Warranty\WarrantyClaimController;
use App\Http\Controllers\Warranty\WarrantyTrackingController;
use App\Http\Controllers\Warranty\WarrantyVendorController;
use App\Http\Controllers\WorkScheduleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AUTH — login/logout manual
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'attempt'])
        ->middleware('throttle:10,1')->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| PUBLIK — customer lacak servis TANPA login
|--------------------------------------------------------------------------
*/
Route::prefix('track')->name('track.')->group(function () {
    Route::get('/', [TrackingController::class, 'form'])->name('form');
    Route::post('/', [TrackingController::class, 'lookup'])->name('lookup');
    Route::get('/{ticket}', [TrackingController::class, 'show'])->name('show');
});

/*
|--------------------------------------------------------------------------
| PUBLIK — pelanggan lacak klaim retur TANPA login (kembaran track servis)
|--------------------------------------------------------------------------
*/
Route::prefix('track-retur')->name('warranty.track.')->group(function () {
    Route::get('/', [WarrantyTrackingController::class, 'form'])->name('form');
    Route::post('/', [WarrantyTrackingController::class, 'lookup'])->name('lookup');
    Route::get('/{claim}', [WarrantyTrackingController::class, 'show'])->name('show');
});

/*
|--------------------------------------------------------------------------
| ROOT — arahkan tergantung status login
| Guest & orang belum login: hindari langsung expose dashboard internal,
| arahkan ke tracking. CATATAN: ini bukan proteksi keamanan — cuma UX.
| /login, /dashboard, dll tetap bisa diakses langsung kalau diketik manual.
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('track.form');
});

/*
|--------------------------------------------------------------------------
| INTERNAL — semua staf yang login
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Preferensi tampilan disimpan di browser per akun; route ini terbuka untuk semua staf.
    Route::view('/settings/personalization', 'personalization.index')->name('personalization.index');

    // ---------------- CRM — PELANGGAN ---------------- (pindah ke sini)
    Route::middleware('crm')->prefix('crm')->name('crm.')->group(function () {
        Route::middleware('crm.sales')->group(function () {
            Route::get('/sales', [SalesController::class, 'index'])->name('sales.index');
            Route::get('/sales/create', [SalesController::class, 'create'])->name('sales.create');
            Route::get('/sales/customer-lookup', [SalesController::class, 'lookupCustomer'])->name('sales.customer-lookup');
            Route::post('/sales', [SalesController::class, 'store'])->name('sales.store');
            Route::get('/sales/{purchase}', [SalesController::class, 'show'])->name('sales.show');
            Route::get('/sales/{purchase}/edit', [SalesController::class, 'edit'])->name('sales.edit');
            Route::put('/sales/{purchase}', [SalesController::class, 'update'])->name('sales.update');
            Route::delete('/sales/{purchase}', [SalesController::class, 'destroy'])->name('sales.destroy');
            Route::get('/follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
            Route::patch('/follow-ups/{reminder}', [FollowUpController::class, 'update'])->name('follow-ups.update');
        });
        Route::middleware('crm.waiting-list')->group(function () {
            Route::get('/waiting-list', [WaitingListController::class, 'index'])->name('waiting-list.index');
            Route::get('/waiting-list/create', [WaitingListController::class, 'create'])->name('waiting-list.create');
            Route::post('/waiting-list', [WaitingListController::class, 'store'])->name('waiting-list.store');
            Route::patch('/waiting-list/{order}/status', [WaitingListController::class, 'status'])->name('waiting-list.status');
        });
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/export', [CustomerController::class, 'export'])->name('customers.export');
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    });

    // ---------------- ABSENSI (semua staf) ----------------
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clockin');
    Route::post('/attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clockout');
    Route::get('/attendance/my-recap', [AttendanceRecapController::class, 'me'])->name('attendance.myrecap');
    // Selfie ulang atas permintaan CEO — tanpa geofence, momen aslinya sudah lewat.
    Route::post('/attendance/{attendance}/retake', [AttendanceController::class, 'submitRetake'])->name('attendance.retake');

    // ---------------- IZIN / SAKIT / CUTI ----------------
    Route::get('/leaves', [LeaveRequestController::class, 'index'])->name('leaves.index');
    Route::post('/leaves', [LeaveRequestController::class, 'store'])->name('leaves.store');
    Route::delete('/leaves/{leave}', [LeaveRequestController::class, 'destroy'])->name('leaves.destroy');

    // Approval — kepala toko ATAU CEO (permission non-CEO pertama di sistem)
    Route::middleware('manager')->group(function () {
        Route::get('/leaves/manage', [LeaveApprovalController::class, 'index'])->name('leaves.manage');
        Route::post('/leaves/{leave}/decide', [LeaveApprovalController::class, 'decide'])->name('leaves.decide');
        Route::delete('/leaves/{leave}/remove', [LeaveApprovalController::class, 'destroy'])->name('leaves.manage.destroy');

        Route::get('/leaves-trash', [LeaveApprovalController::class, 'trash'])->name('leaves.trash');
        Route::patch('/leaves-trash/{id}/restore', [LeaveApprovalController::class, 'restore'])->name('leaves.trash.restore');
        Route::delete('/leaves-trash/{id}', [LeaveApprovalController::class, 'forceDelete'])->name('leaves.trash.destroy');
        Route::delete('/leaves-trash', [LeaveApprovalController::class, 'clearTrash'])->name('leaves.trash.clear');
    });

    // ---------------- TUGAS MARKETPLACE (PIC toko + CEO) ----------------
    Route::get('/marketplace/tasks', [TaskController::class, 'index'])->name('marketplace.tasks.index');
    Route::post('/marketplace/tasks/bulk-complete', [TaskController::class, 'bulkComplete'])->name('marketplace.tasks.bulk-complete');
    Route::post('/marketplace/tasks/{task}/complete', [TaskController::class, 'complete'])->name('marketplace.tasks.complete');
    Route::post('/marketplace/tasks/{task}/undo', [TaskController::class, 'undo'])->name('marketplace.tasks.undo');
    Route::post('/marketplace/tasks/{task}/pin', [TaskController::class, 'togglePin'])->name('marketplace.tasks.pin');
    Route::post('/marketplace/tasks/{task}/revise', [TaskController::class, 'requestRevision'])->name('marketplace.tasks.revise');

    // ---------------- KLAIM GARANSI / RETUR (frontliner input; tim retur proses) ----------------
    Route::prefix('retur')->name('warranty.')->group(function () {
        Route::get('/claims', [WarrantyClaimController::class, 'index'])->name('claims.index');
        // /create HARUS di atas /{claim} — pola yang sama kayak tiket servis.
        Route::get('/claims/create', [WarrantyClaimController::class, 'create'])->name('claims.create');
        Route::post('/claims', [WarrantyClaimController::class, 'store'])->name('claims.store');
        Route::get('/claims/{claim}', [WarrantyClaimController::class, 'show'])->name('claims.show');
        Route::get('/claims/{claim}/receipt', [WarrantyClaimController::class, 'receipt'])->name('claims.receipt');
        // Foto di-serve lewat controller (bukan Storage::url) supaya tetap di balik login
        // dan gak bergantung disk mana yang dipakai.
        Route::get('/claims/{claim}/photos/{photo}', [WarrantyClaimController::class, 'photo'])->name('claims.photo');
        Route::get('/claims/{claim}/photos/{photo}', [WarrantyClaimController::class, 'photo'])->name('claims.photo');
        Route::post('/claims/{claim}/advance', [WarrantyClaimController::class, 'advance'])->name('claims.advance');
        Route::post('/claims/{claim}/cancel', [WarrantyClaimController::class, 'cancel'])->name('claims.cancel');
        Route::post('/claims/{claim}/followup', [WarrantyClaimController::class, 'followUp'])->name('claims.followup');
        // Nasib klaim ke supplier (antre / relakan) + jejak admin chat ngabarin.
        Route::post('/claims/{claim}/supplier', [WarrantyClaimController::class, 'supplierDecision'])->name('claims.supplier');
        Route::post('/claims/{claim}/notify', [WarrantyClaimController::class, 'notify'])->name('claims.notify');

        // ---- Klaim ke supplier: jalur INTERNAL, tidak pernah masuk lacak publik ----
        Route::get('/supplier', [SupplierShipmentController::class, 'index'])->name('supplier.index');
        Route::post('/supplier', [SupplierShipmentController::class, 'store'])->name('supplier.store');
        Route::get('/supplier/{shipment}', [SupplierShipmentController::class, 'show'])->name('supplier.show');
        Route::get('/supplier/{shipment}/receipt', [SupplierShipmentController::class, 'receipt'])->name('supplier.receipt');
        Route::post('/supplier/{shipment}/advance', [SupplierShipmentController::class, 'advance'])->name('supplier.advance');
        Route::post('/supplier/{shipment}/followup', [SupplierShipmentController::class, 'followUp'])->name('supplier.followup');
        Route::delete('/supplier/{shipment}/items/{item}', [SupplierShipmentController::class, 'removeItem'])->name('supplier.items.remove');
        Route::post('/supplier/{shipment}/items/{item}/resolve', [SupplierShipmentController::class, 'resolveItem'])->name('supplier.items.resolve');
        Route::post('/supplier/{shipment}/items/{item}/arrived', [SupplierShipmentController::class, 'itemArrived'])->name('supplier.items.arrived');

        Route::get('/vendors', [WarrantyVendorController::class, 'index'])->name('vendors.index');
        Route::post('/vendors', [WarrantyVendorController::class, 'store'])->name('vendors.store');
        Route::put('/vendors/{vendor}', [WarrantyVendorController::class, 'update'])->name('vendors.update');
        Route::delete('/vendors/{vendor}', [WarrantyVendorController::class, 'destroy'])->name('vendors.destroy');
    });

    // ---------------- MODUL SERVICE ----------------
    Route::middleware('service')->prefix('service')->name('service.')->group(function () {

        Route::get('/', [ServiceDashboardController::class, 'index'])->name('dashboard');
        // KPI berisi data finansial (omzet, modal, margin) — ikut terkunci middleware 'service'.
        Route::get('/kpi', [KpiController::class, 'index'])->name('kpi');

        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');

        // PENTING: /create HARUS di atas /{ticket} — kalau kebalik,
        // kata "create" dianggap ID tiket dan halaman intake jadi 404.
        Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');

        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
        Route::get('/tickets/{ticket}/receipt', [TicketController::class, 'receipt'])->name('tickets.receipt');

        Route::post('/tickets/{ticket}/transition', [TicketController::class, 'transition'])->name('tickets.transition');
        Route::post('/tickets/{ticket}/notify', [TicketController::class, 'notify'])->name('tickets.notify');
        Route::post('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
        Route::post('/tickets/{ticket}/parts', [TicketController::class, 'storePart'])->name('tickets.parts.store');
        Route::delete('/tickets/{ticket}/parts/{partId}', [TicketController::class, 'destroyPart'])->name('tickets.parts.destroy');
    });

    // Leaderboard sosmed — terbuka semua staf (motivasi/kompetisi)
    Route::get('/sosmed/leaderboard', [ReportController::class, 'leaderboard'])->name('sosmed.leaderboard');

    // ---------------- SOSMED (PIC Sosmed + CEO) ----------------
    Route::middleware('sosmed')->prefix('sosmed')->name('sosmed.')->group(function () {
        Route::get('/videos', [VideoController::class, 'index'])->name('videos.index');
        Route::get('/videos/create', [VideoController::class, 'create'])->name('videos.create');
        Route::post('/videos', [VideoController::class, 'store'])->name('videos.store');
        Route::get('/videos/{video}/edit', [VideoController::class, 'edit'])->name('videos.edit');
        Route::put('/videos/{video}', [VideoController::class, 'update'])->name('videos.update');
        Route::delete('/videos/{video}', [VideoController::class, 'destroy'])->name('videos.destroy');
        Route::get('/metrics', [MetricController::class, 'index'])->name('metrics.index');
        Route::post('/metrics', [MetricController::class, 'store'])->name('metrics.store');
        Route::post('/postings/{posting}/refresh', [MetricController::class, 'refresh'])->name('postings.refresh');
        Route::delete('/snapshots/{snapshot}', [MetricController::class, 'destroySnapshot'])->name('snapshots.destroy');
        Route::get('/report', [ReportController::class, 'index'])->name('report');
        Route::post('/targets', [ReportController::class, 'storeTarget'])->name('targets.store');
    });

    // ---------------- KEPALA TOKO / CEO ----------------
    // Rekap absensi & jadwal kerja boleh diakses Kepala Toko juga (bukan cuma CEO).
    // Koreksi absen tetap CEO-only — lihat grup 'ceo' di bawah.
    Route::middleware('manager')->group(function () {
        Route::get('/attendance/schedules', [WorkScheduleController::class, 'index'])->name('attendance.schedules');
        Route::put('/attendance/schedules/{user}', [WorkScheduleController::class, 'upsert'])->name('attendance.schedules.upsert');

        Route::get('/attendance/recap', [AttendanceRecapController::class, 'index'])->name('attendance.recap');
        Route::get('/attendance/recap/{user}', [AttendanceRecapController::class, 'show'])->name('attendance.recap.show');
    });

    // ---------------- KHUSUS CEO ----------------
    Route::middleware('ceo')->group(function () {

        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [UserManagementController::class, 'index'])->name('index');
            Route::get('/create', [UserManagementController::class, 'create'])->name('create');
            Route::post('/', [UserManagementController::class, 'store'])->name('store');
            Route::get('/trash', [UserManagementController::class, 'trash'])->name('trash');
            Route::patch('/trash/{id}/restore', [UserManagementController::class, 'restore'])->name('restore');
            Route::delete('/trash/{id}/force', [UserManagementController::class, 'forceDelete'])->name('force-delete');
            Route::get('/{user}/edit', [UserManagementController::class, 'edit'])->name('edit');
            Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
            Route::delete('/{user}', [UserManagementController::class, 'destroy'])->name('destroy');
        });

        // Koreksi absen — CEO only. Data asli tidak ditimpa diam-diam: setiap
        // perubahan menyimpan snapshot before/after + alasan wajib di audit trail.
        Route::get('/attendance/corrections/{attendance}/edit', [AttendanceCorrectionController::class, 'edit'])->name('attendance.corrections.edit');
        Route::put('/attendance/corrections/{attendance}', [AttendanceCorrectionController::class, 'update'])->name('attendance.corrections.update');
        Route::get('/attendance/corrections/create/{user}', [AttendanceCorrectionController::class, 'create'])->name('attendance.corrections.create');
        Route::post('/attendance/corrections/{user}', [AttendanceCorrectionController::class, 'store'])->name('attendance.corrections.store');
        Route::post('/attendance/corrections/{attendance}/retake', [AttendanceCorrectionController::class, 'requestRetake'])->name('attendance.corrections.retake');

        Route::get('/branches', [BranchSettingController::class, 'index'])->name('branches.index');
        Route::get('/branches/create', [BranchSettingController::class, 'create'])->name('branches.create');
        Route::post('/branches', [BranchSettingController::class, 'store'])->name('branches.store');
        Route::put('/branches/{branch}', [BranchSettingController::class, 'update'])->name('branches.update');
        Route::delete('/branches/{branch}', [BranchSettingController::class, 'destroy'])->name('branches.destroy');

        // Master platform sosmed. Prefix 'sosmed-platforms' (bukan nested di /sosmed)
        // supaya tidak ikut tertangkap middleware 'sosmed' yang scope-nya beda.
        Route::prefix('sosmed-platforms')->name('sosmed.platforms.')->group(function () {
            Route::get('/', [PlatformController::class, 'index'])->name('index');
            Route::post('/', [PlatformController::class, 'store'])->name('store');
            Route::put('/{platform}', [PlatformController::class, 'update'])->name('update');
            Route::delete('/{platform}', [PlatformController::class, 'destroy'])->name('destroy');
        });

        Route::get('/holidays', [HolidayController::class, 'index'])->name('holidays.index');
        Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
        Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');

        // ---------------- PENGATURAN HARGA (pricing engine — Fase 1) ----------------
        // CEO-only: modal, margin, dan biaya marketplace itu data rahasia bisnis.
        Route::prefix('pricing')->name('pricing.')->group(function () {
            Route::get('/settings', [PricingSettingController::class, 'index'])->name('settings.index');
            Route::put('/settings', [PricingSettingController::class, 'update'])->name('settings.update');

            Route::post('/categories', [PricingSettingController::class, 'storeCategory'])->name('categories.store');
            Route::delete('/categories/{category}', [PricingSettingController::class, 'destroyCategory'])->name('categories.destroy');

            Route::put('/fees', [PricingSettingController::class, 'updateFees'])->name('fees.update');

            Route::get('/brand-programs', [BrandProgramController::class, 'index'])->name('brand-programs.index');
            Route::put('/brand-programs', [BrandProgramController::class, 'update'])->name('brand-programs.update');
        });

        Route::prefix('marketplace')->name('marketplace.')->group(function () {
            Route::get('/dashboard', [MarketplaceDashboardController::class, 'index'])->name('dashboard');
            Route::post('/dashboard/{store}/generate', [MarketplaceDashboardController::class, 'generateBacklog'])->name('dashboard.generate');

            Route::get('/stores', [StoreController::class, 'index'])->name('stores.index');
            Route::post('/stores', [StoreController::class, 'store'])->name('stores.store');
            // PENTING: path literal (trash, clear) HARUS di atas {id}/{store}
            Route::get('/stores/trash', [StoreController::class, 'trash'])->name('stores.trash');
            Route::delete('/stores/trash/clear', [StoreController::class, 'clearTrash'])->name('stores.trash.clear');
            Route::get('/stores/{store}/edit', [StoreController::class, 'edit'])->name('stores.edit');
            Route::put('/stores/{store}', [StoreController::class, 'update'])->name('stores.update');
            Route::patch('/stores/{id}/restore', [StoreController::class, 'restore'])->name('stores.restore');
            Route::delete('/stores/{store}', [StoreController::class, 'destroy'])->name('stores.destroy');

            Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
            Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
            // PENTING: path literal (trash, clear) HARUS di atas {id}/{brand}
            Route::get('/brands/trash', [BrandController::class, 'trash'])->name('brands.trash');
            Route::delete('/brands/trash/clear', [BrandController::class, 'clearTrash'])->name('brands.trash.clear');
            Route::get('/brands/{brand}/edit', [BrandController::class, 'edit'])->name('brands.edit');
            Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
            Route::patch('/brands/{id}/restore', [BrandController::class, 'restore'])->name('brands.restore');
            Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

            // PENTING: /products/create & /products/import HARUS di atas /products/{product}
            Route::get('/products', [ProductController::class, 'index'])->name('products.index');
            Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import.form');
            Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');
            Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
            // Dipanggil JS dari form Produk (live saat ngetik). Path literal — taruh
            // di atas /products/{product} biar gak ketangkep sebagai ID produk.
            Route::post('/products/price-recommendation', [ProductController::class, 'priceRecommendation'])->name('products.recommendation');
            Route::get('/products/trash', [ProductController::class, 'trash'])->name('products.trash');
            Route::delete('/products/trash/clear', [ProductController::class, 'clearTrash'])->name('products.trash.clear');
            Route::put('/products/{product}/postings', [ProductController::class, 'updatePostings'])->name('products.postings.update');
            Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('/products/{product}/archive', [ProductController::class, 'archive'])->name('products.archive');
            Route::patch('/products/{id}/restore', [ProductController::class, 'restore'])->name('products.restore');
            Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

            Route::get('/discounts', [DiscountController::class, 'index'])->name('discounts.index');
            Route::post('/discounts', [DiscountController::class, 'store'])->name('discounts.store');
            Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy'])->name('discounts.destroy');
        });
    });

    // ---------------- KALENDER (semua staf lihat; CEO kelola) ----------------
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::middleware('ceo')->group(function () {
        Route::post('/calendar', [CalendarController::class, 'store'])->name('calendar.store');
        Route::delete('/calendar/{event}', [CalendarController::class, 'destroy'])->name('calendar.destroy');
    });

    // ---------------- PAYROLL / GAJI (KHUSUS CEO) ----------------
    Route::get('/gaji-saya', [MySalaryController::class, 'index'])->name('my-salary.index');
    Route::get('/gaji-saya/{publication}', [MySalaryController::class, 'show'])->name('my-salary.show');
    Route::get('/gaji-saya/{publication}/cetak', [MySalaryController::class, 'print'])->name('my-salary.print');

    Route::middleware('ceo')->prefix('payroll')->name('payroll.')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::post('/onboard', [PayrollController::class, 'onboard'])->name('onboard');
        Route::post('/employees', [PayrollController::class, 'addEmployee'])->name('employees.add');
        Route::delete('/employees/{employee}', [PayrollController::class, 'removeEmployee'])->name('employees.remove');
        Route::put('/entries/{entry}', [PayrollController::class, 'updateEntry'])->name('entries.update');
        Route::post('/entries/{entry}/publish-revision', [PayrollController::class, 'publishRevision'])->name('entries.publish-revision');
        Route::get('/entries/{entry}/print', [PayrollController::class, 'printEntry'])->name('entries.print');
        Route::put('/settings', [PayrollController::class, 'updateSettings'])->name('settings.update');
        Route::post('/employees/{employee}/debts', [PayrollController::class, 'addDebt'])->name('debts.add');
        Route::delete('/debts/{debt}', [PayrollController::class, 'deleteDebt'])->name('debts.delete');
        Route::post('/employees/{employee}/payments', [PayrollController::class, 'addPayment'])->name('payments.add');
        Route::delete('/payments/{payment}', [PayrollController::class, 'deletePayment'])->name('payments.delete');
        Route::post('/finish', [PayrollController::class, 'finish'])->name('finish');
        Route::post('/periods/{period}/reopen', [PayrollController::class, 'reopen'])->name('reopen');
        Route::get('/print', [PayrollController::class, 'print'])->name('print');
        Route::get('/backups', [PayrollController::class, 'backups'])->name('backups.index');
        Route::get('/backups/{backup}', [PayrollController::class, 'showBackup'])->name('backups.show');
        Route::get('/backups/{backup}/export', [PayrollController::class, 'exportBackup'])->name('backups.export');
        Route::get('/backups/{backup}/restore', [PayrollController::class, 'restorePreview'])->name('backups.restore');
        Route::get('/import', [PayrollController::class, 'importForm'])->name('import.form');
        Route::post('/import/preview', [PayrollController::class, 'importPreview'])->name('import.preview');
        Route::post('/import/apply', [PayrollController::class, 'importApply'])->name('import.apply');
        Route::get('/audit', [PayrollController::class, 'audit'])->name('audit');
    });

    // Semua pegawai boleh mengajukan dan melihat pengajuan terkait dirinya.
    Route::get('/incentives', [IncentiveController::class, 'index'])->name('incentives.index');
    Route::get('/incentives/create', [IncentiveController::class, 'create'])->name('incentives.create');
    Route::post('/incentives', [IncentiveController::class, 'store'])->name('incentives.store');
    Route::get('/incentives/{incentive}', [IncentiveController::class, 'show'])->name('incentives.show');
    Route::patch('/incentives/{incentive}/payment', [IncentiveController::class, 'payment'])->name('incentives.payment');

    Route::middleware('ceo')->group(function () {
        Route::get('/incentive-performance', [IncentivePerformanceController::class, 'index'])->name('incentives.performance');
        Route::get('/incentive-performance/export', [IncentivePerformanceController::class, 'export'])->name('incentives.performance.export');
        Route::get('/incentives/{incentive}/edit', [IncentiveController::class, 'edit'])->name('incentives.edit');
        Route::put('/incentives/{incentive}', [IncentiveController::class, 'update'])->name('incentives.update');
        Route::patch('/incentives/{incentive}/decision', [IncentiveController::class, 'decide'])->name('incentives.decision');
        Route::get('/incentive-settings', [IncentiveSettingController::class, 'index'])->name('incentives.settings');
        Route::post('/incentive-settings', [IncentiveSettingController::class, 'store'])->name('incentives.settings.store');
        Route::post('/incentive-settings/copy-all', [IncentiveSettingController::class, 'copyToAll'])->name('incentives.settings.copy-all');
        Route::post('/incentive-settings/copy-period', [IncentiveSettingController::class, 'copyPeriod'])->name('incentives.settings.copy-period');
        Route::put('/incentive-settings/{tier}', [IncentiveSettingController::class, 'update'])->name('incentives.settings.update');
        Route::delete('/incentive-settings/{tier}', [IncentiveSettingController::class, 'destroy'])->name('incentives.settings.destroy');
    });
});
