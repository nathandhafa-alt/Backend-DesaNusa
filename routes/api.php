<?php

use App\Http\Controllers\Api\AdminManagementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ComplaintAndNewsController;
use App\Http\Controllers\Api\InvestmentPartnershipController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\RegionAndVillageController;
use App\Http\Controllers\Api\TourismController;
use App\Http\Controllers\Api\UmkmController;
use App\Http\Controllers\Api\VillagePotentialController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['success' => true, 'message' => 'DESANUSA API is running']));
Route::get('/media/{directory}/{filename}', [MediaController::class, 'show'])
    ->where('filename', '[A-Fa-f0-9-]+\.jpg');

// Auth
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/password', [AuthController::class, 'changePassword']);
    });
});

// Public Endpoints (Public Visitor tanpa login)
Route::get('/provinces', [RegionAndVillageController::class, 'provinces']);
Route::get('/regencies', [RegionAndVillageController::class, 'regencies']);
Route::get('/districts', [RegionAndVillageController::class, 'districts']);
Route::get('/village-catalog', [RegionAndVillageController::class, 'villageCatalog']);
Route::get('/villages', [RegionAndVillageController::class, 'villages']);
Route::get('/villages/{villageId}/profile', [RegionAndVillageController::class, 'showVillageProfile']);
Route::post('/village-registration-requests', [AdminManagementController::class, 'storeVillageRegistrationRequest'])
    ->middleware('throttle:5,1');
Route::get('/tourism-categories', [TourismController::class, 'categories']);
Route::get('/umkm-categories', [UmkmController::class, 'categories']);
Route::get('/investment-categories', [InvestmentPartnershipController::class, 'categories']);

Route::get('/potentials', [VillagePotentialController::class, 'index']);
Route::get('/potentials/{id}', [VillagePotentialController::class, 'show']);

Route::get('/umkms', [UmkmController::class, 'index']);
Route::get('/umkms/{id}', [UmkmController::class, 'show']);
Route::get('/products', [UmkmController::class, 'productsIndex']);

Route::get('/tourism', [TourismController::class, 'index']);
Route::get('/tourism/{id}', [TourismController::class, 'show']);

Route::get('/opportunities', [InvestmentPartnershipController::class, 'opportunities']);

Route::post('/complaints', [ComplaintAndNewsController::class, 'storeComplaint']);
Route::get('/complaints/track/{reportNumber}', [ComplaintAndNewsController::class, 'trackComplaint']);
Route::get('/news', [ComplaintAndNewsController::class, 'newsIndex']);

// Protected Endpoints (Dashboard Role & Admin)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);

    // Analitik & Monitoring Wilayah (Admin Desa, Kecamatan, Kab/Kota, Provinsi, Super Admin)
    Route::get('/admin/analytics', [AdminManagementController::class, 'dashboardAnalytics'])
        ->middleware('permission:analytics.view');
    Route::get('/admin/villages', [AdminManagementController::class, 'villagesIndex'])
        ->middleware('permission:analytics.view');
    Route::get('/admin/tourism', [TourismController::class, 'index'])
        ->middleware('permission:analytics.view');
    Route::get('/admin/potentials', [VillagePotentialController::class, 'index'])
        ->middleware('permission:analytics.view');
    Route::get('/admin/umkms', [UmkmController::class, 'index'])
        ->middleware('permission:analytics.view');
    Route::post('/admin/umkms', [UmkmController::class, 'storeForAdmin'])
        ->middleware('permission:umkm.verify');
    Route::get('/admin/opportunities', [InvestmentPartnershipController::class, 'opportunities'])
        ->middleware('permission:analytics.view');
    Route::get('/admin/news', [ComplaintAndNewsController::class, 'newsIndex'])
        ->middleware('permission:analytics.view');

    // Manajemen Pengguna & Staf (Admin Desa & Super Admin)
    Route::get('/admin/users', [AdminManagementController::class, 'usersIndex'])
        ->middleware('permission:users.manage');
    Route::get('/admin/umkm-owners', [AdminManagementController::class, 'umkmOwners'])
        ->middleware('permission:umkm.verify');
    Route::post('/admin/users', [AdminManagementController::class, 'storeUser'])
        ->middleware('permission:users.manage');
    Route::put('/admin/users/{id}', [AdminManagementController::class, 'updateUser'])
        ->middleware('permission:users.manage');
    Route::delete('/admin/users/{id}', [AdminManagementController::class, 'archiveUser'])
        ->middleware('permission:users.manage');

    // Master Desa & Audit Log (Super Admin)
    Route::post('/admin/villages', [AdminManagementController::class, 'storeVillage'])
        ->middleware('permission:regions.manage');
    Route::put('/admin/villages/{id}', [AdminManagementController::class, 'updateVillage'])
        ->middleware('permission:regions.manage');
    Route::delete('/admin/villages/{id}', [AdminManagementController::class, 'archiveVillage'])
        ->middleware('permission:regions.manage');
    Route::get('/admin/audit-logs', [AdminManagementController::class, 'auditLogs'])
        ->middleware('permission:audit_logs.view');
    Route::get('/admin/content-submissions', [AdminManagementController::class, 'contentSubmissions'])
        ->middleware('permission:content.review');
    Route::patch('/admin/content-submissions/{type}/{id}', [AdminManagementController::class, 'reviewContent'])
        ->middleware('permission:content.review');

    // Profil Desa (Admin Desa / Super Admin)
    Route::put('/villages/{villageId}/profile', [RegionAndVillageController::class, 'upsertVillageProfile'])
        ->middleware('permission:villages.manage');

    // Potensi Desa CRUD
    Route::post('/potentials', [VillagePotentialController::class, 'store'])->middleware('permission:potentials.manage');
    Route::put('/potentials/{id}', [VillagePotentialController::class, 'update'])->middleware('permission:potentials.manage');
    Route::delete('/potentials/{id}', [VillagePotentialController::class, 'archive'])->middleware('permission:potentials.manage');

    // UMKM, Produk & Verifikasi
    Route::post('/umkms', [UmkmController::class, 'store'])->middleware('permission:umkm.manage_own');
    Route::put('/umkms/{id}', [UmkmController::class, 'update']);
    Route::delete('/umkms/{id}', [UmkmController::class, 'destroy'])->middleware('permission:umkm.verify');
    Route::post('/umkms/{id}/verify', [UmkmController::class, 'verify'])->middleware('permission:umkm.verify');
    Route::get('/umkms/{umkmId}/products', [UmkmController::class, 'productsForUmkm']);
    Route::post('/umkms/{umkmId}/products', [UmkmController::class, 'storeProduct']);
    Route::put('/products/{productId}', [UmkmController::class, 'updateProduct']);
    Route::delete('/products/{productId}', [UmkmController::class, 'destroyProduct']);

    // Pariwisata CRUD & Ulasan
    Route::post('/tourism', [TourismController::class, 'store'])->middleware('permission:tourism.manage');
    Route::put('/tourism/{id}', [TourismController::class, 'update'])->middleware('permission:tourism.manage');
    Route::delete('/tourism/{id}', [TourismController::class, 'destroy'])->middleware('permission:tourism.manage');
    Route::post('/tourism/{id}/reviews', [TourismController::class, 'storeReview'])->middleware('permission:tourism.review');

    // Peluang Investasi & Proposal Kemitraan
    Route::post('/opportunities', [InvestmentPartnershipController::class, 'storeOpportunity'])->middleware('permission:investments.manage');
    Route::put('/opportunities/{id}', [InvestmentPartnershipController::class, 'updateOpportunity'])->middleware('permission:investments.manage');
    Route::delete('/opportunities/{id}', [InvestmentPartnershipController::class, 'archiveOpportunity'])->middleware('permission:investments.manage');
    Route::post('/opportunities/{opportunityId}/submissions', [InvestmentPartnershipController::class, 'submitProposal'])->middleware('permission:proposals.submit');
    Route::get('/submissions', [InvestmentPartnershipController::class, 'submissions']);
    Route::post('/submissions/{submissionId}/review', [InvestmentPartnershipController::class, 'reviewSubmission'])->middleware('permission:proposals.manage');
    Route::get('/submissions/{submissionId}/documents/{documentId}', [InvestmentPartnershipController::class, 'showProposalDocument']);
    Route::post('/submissions/{submissionId}/close-opportunity', [InvestmentPartnershipController::class, 'closeAcceptedOpportunity'])->middleware('permission:proposals.manage');
    Route::get('/meetings', [InvestmentPartnershipController::class, 'meetings']);
    Route::post('/submissions/{submissionId}/meetings', [InvestmentPartnershipController::class, 'proposeMeeting'])->middleware('permission:proposals.submit');
    Route::patch('/meetings/{meetingId}', [InvestmentPartnershipController::class, 'updateMeeting'])->middleware('permission:proposals.manage');
    Route::get('/projects', [InvestmentPartnershipController::class, 'projects']);
    Route::post('/submissions/{submissionId}/projects', [InvestmentPartnershipController::class, 'storeProject'])->middleware('permission:proposals.manage');
    Route::patch('/projects/{projectId}', [InvestmentPartnershipController::class, 'updateProject'])->middleware('permission:proposals.manage');

    // Pengaduan & Berita CRUD
    Route::get('/complaints', [ComplaintAndNewsController::class, 'complaints'])->middleware('permission:complaints.manage');
    Route::patch('/complaints/{id}/status', [ComplaintAndNewsController::class, 'updateComplaintStatus'])->middleware('permission:complaints.manage');

    Route::post('/news', [ComplaintAndNewsController::class, 'storeNews'])->middleware('permission:news.manage');
    Route::put('/news/{id}', [ComplaintAndNewsController::class, 'updateNews'])->middleware('permission:news.manage');
    Route::delete('/news/{id}', [ComplaintAndNewsController::class, 'destroyNews'])->middleware('permission:news.manage');
});
