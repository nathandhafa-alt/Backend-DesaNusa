<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CentralJavaLegacyVillageCleanupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCrudAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_umkm_owner_submission_requires_a_photo_and_waits_for_village_approval(): void
    {
        $this->seed();
        Storage::fake('public');

        $owner = User::where('email', 'umkm@desanusa.id')->firstOrFail();
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('user_village_assignments')
            ->where('user_id', $owner->id)
            ->where('scope_type', 'village')
            ->value('village_id');
        $otherVillageId = (int) DB::table('villages')->where('id', '!=', $villageId)->value('id');
        $photo = 'data:image/jpeg;base64,ZmFrZQ==';
        DB::table('users')->where('id', $owner->id)->update([
            'password' => Hash::make('seller-test-password'),
            'updated_at' => now(),
        ]);
        $login = $this->postJson('/api/auth/login', [
            'email' => $owner->email,
            'password' => 'seller-test-password',
        ])->assertOk();
        $this->withToken($login->json('data.token'))
            ->getJson('/api/umkms?include_unverified=1')
            ->assertOk();

        DB::table('umkms')->insert([
            'village_id' => $villageId,
            'owner_id' => $villageAdmin->id,
            'name' => 'Data UMKM milik akun lain',
            'slug' => 'data-umkm-milik-akun-lain',
            'verification_status' => 'pending',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/umkms', [
            'village_id' => $villageId,
            'name' => 'UMKM Tanpa Foto',
        ])->assertUnprocessable()->assertJsonValidationErrors(['image']);

        $this->postJson('/api/umkms', [
            'village_id' => $otherVillageId,
            'name' => 'UMKM Desa Lain',
            'image' => $photo,
        ])->assertForbidden();

        $submitted = $this->postJson('/api/umkms', [
            'village_id' => $villageId,
            'name' => 'Keripik Dieng',
            'image' => $photo,
            'description' => 'Keripik lokal.',
        ])->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.status', 'draft');
        $umkmId = (int) $submitted->json('data.id');
        $imagePath = $submitted->json('data.image');
        Storage::disk('public')->assertExists($imagePath);
        $this->get('/api/media/'.$imagePath)->assertOk();

        $productResponse = $this->postJson('/api/umkms/'.$umkmId.'/products', [
            'name' => 'Keripik Singkong',
            'description' => 'Keripik buatan sendiri.',
            'price' => 15000,
            'unit' => 'bungkus',
            'image' => $photo,
        ])->assertCreated();
        $productId = (int) $productResponse->json('data.id');
        $productImagePath = $productResponse->json('data.image');
        Storage::disk('public')->assertExists($productImagePath);
        $this->getJson('/api/products')->assertOk()->assertJsonMissing(['id' => $productId]);

        $this->getJson('/api/umkms?include_unverified=1')
            ->assertOk()
            ->assertJsonFragment(['id' => $umkmId])
            ->assertJsonMissing(['name' => 'Data UMKM milik akun lain']);
        $this->getJson('/api/umkms/'.$umkmId.'/products?include_unavailable=1')
            ->assertOk()
            ->assertJsonFragment(['id' => $productId, 'image' => $productImagePath]);
        $this->getJson('/api/umkms')->assertOk()->assertJsonMissing(['id' => $umkmId]);
        $this->getJson('/api/umkms/'.$umkmId)->assertNotFound();
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $villageAdmin->id,
            'type' => 'umkm_submitted',
        ]);

        Sanctum::actingAs($villageAdmin);
        $this->getJson('/api/admin/umkms?include_unverified=1')
            ->assertOk()
            ->assertJsonFragment(['id' => $umkmId]);
        $this->postJson('/api/umkms/'.$umkmId.'/verify', [
            'verification_status' => 'verified',
        ])->assertOk();

        $this->assertDatabaseHas('umkms', [
            'id' => $umkmId,
            'image' => $imagePath,
            'verification_status' => 'verified',
            'status' => 'published',
        ]);
        $this->getJson('/api/umkms')
            ->assertOk()
            ->assertJsonFragment(['id' => $umkmId, 'image' => $imagePath]);
        $this->getJson('/api/umkms/'.$umkmId)->assertOk();
        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment(['id' => $productId, 'image' => $productImagePath]);
        $this->get('/api/media/'.$productImagePath)->assertOk();
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $owner->id,
            'type' => 'umkm_reviewed',
        ]);

        Sanctum::actingAs($owner);
        $rejectedSubmission = $this->postJson('/api/umkms', [
            'village_id' => $villageId,
            'name' => 'Produk Perlu Perbaikan',
            'image' => $photo,
        ])->assertCreated();
        $rejectedId = (int) $rejectedSubmission->json('data.id');

        Sanctum::actingAs($villageAdmin);
        $this->postJson('/api/umkms/'.$rejectedId.'/verify', [
            'verification_status' => 'rejected',
            'notes' => 'Foto kurang jelas.',
        ])->assertOk();
        $this->assertDatabaseHas('umkms', [
            'id' => $rejectedId,
            'verification_status' => 'rejected',
            'status' => 'draft',
        ]);
        $this->getJson('/api/umkms')->assertOk()->assertJsonMissing(['id' => $rejectedId]);
        $this->assertDatabaseHas('umkm_verifications', [
            'umkm_id' => $rejectedId,
            'status' => 'rejected',
            'notes' => 'Foto kurang jelas.',
        ]);
    }

    public function test_legacy_duplicate_village_is_merged_into_its_official_record(): void
    {
        $this->seed();
        $admin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $canonical = DB::table('villages')->where('code', '3304162008')->firstOrFail();
        $legacyId = DB::table('villages')->insertGetId([
            'district_id' => $canonical->district_id,
            'code' => '3304090006',
            'name' => 'Desa Dieng Kulon',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('village_profiles')->insert([
            'village_id' => $legacyId,
            'history' => 'Riwayat desa yang harus dipertahankan.',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_village_assignments')->insert([
            'user_id' => $admin->id,
            'village_id' => $legacyId,
            'scope_type' => 'village',
            'scope_id' => $legacyId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CentralJavaLegacyVillageCleanupSeeder::class)->run();
        app(CentralJavaLegacyVillageCleanupSeeder::class)->run();

        $this->assertDatabaseHas('villages', ['id' => $legacyId, 'is_active' => false]);
        $this->assertDatabaseHas('user_village_assignments', [
            'user_id' => $admin->id,
            'village_id' => $canonical->id,
        ]);
        $this->assertDatabaseHas('village_profiles', [
            'village_id' => $legacyId,
            'history' => 'Riwayat desa yang harus dipertahankan.',
            'status' => 'archived',
        ]);
    }

    public function test_central_java_village_dataset_is_persisted_with_district_links(): void
    {
        $this->seed();
        $dataset = json_decode(
            file_get_contents(database_path('seeders/data/central_java_villages.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        $codes = array_column($dataset['villages'], 'code');
        $linkedVillages = DB::table('villages')
            ->join('districts', 'villages.district_id', '=', 'districts.id')
            ->whereIn('villages.code', $codes)
            ->count();

        $this->assertCount(8563, $codes);
        $this->assertSame(count($codes), $linkedVillages);
        $this->assertDatabaseHas('villages', ['code' => '3304092008', 'name' => 'Kendaga']);
        $this->assertDatabaseHas('districts', ['code' => '3304160', 'name' => 'Batur']);
    }

    public function test_super_admin_can_load_content_submissions_without_permission_pivot_mapping(): void
    {
        $this->seed();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $roleId = DB::table('roles')->where('name', 'super_admin')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'content.review')->value('id');
        DB::table('role_permissions')
            ->where('role_id', $roleId)
            ->where('permission_id', $permissionId)
            ->delete();

        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/admin/content-submissions')->assertOk();
    }

    public function test_super_admin_requires_public_email_without_creating_admin_accounts(): void
    {
        $this->seed();
        Storage::fake('public');
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $region = DB::table('districts')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->where('districts.code', '3304160')
            ->select('districts.id as district_id', 'regencies.id as regency_id', 'regencies.province_id')
            ->firstOrFail();
        Sanctum::actingAs($superAdmin);

        $payload = [
            'province_id' => $region->province_id,
            'regency_id' => $region->regency_id,
            'district_id' => $region->district_id,
            'code' => '3399999001',
            'name' => 'Desa Baru',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'area_hectares' => 12,
            'population_count' => 100,
            'hamlet_count' => 2,
            'latitude' => -7.2,
            'longitude' => 109.9,
            'address' => 'Alamat Desa Baru',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.2%2C109.9',
            'contact_email' => 'kontak-desa-baru@example.test',
        ];

        $response = $this->postJson('/api/admin/villages', $payload)->assertCreated();
        $villageId = (int) $response->json('data.id');
        $this->assertDatabaseHas('village_profiles', [
            'village_id' => $villageId,
            'contact_email' => 'kontak-desa-baru@example.test',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.2%2C109.9',
            'status' => 'published',
        ]);
        $this->assertDatabaseMissing('user_village_assignments', ['village_id' => $villageId]);

        $missingMaps = $payload;
        unset($missingMaps['maps_url']);
        $this->postJson('/api/admin/villages', array_merge($missingMaps, [
            'code' => '3399999004',
            'name' => 'Desa Tanpa Maps',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['maps_url']);
        $this->assertDatabaseMissing('villages', ['code' => '3399999004']);

        $this->postJson('/api/admin/villages', array_merge($payload, [
            'code' => '3399999002',
            'name' => 'Desa Tanpa Email',
            'contact_email' => null,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_email']);
        $this->assertDatabaseMissing('villages', ['code' => '3399999002']);

        $this->postJson('/api/admin/villages', array_merge($payload, [
            'code' => '3399999003',
            'admin_email' => 'admin-via-desa@example.test',
            'admin_password' => 'kata-sandi-aman',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['admin_email', 'admin_password']);
        $this->assertDatabaseMissing('users', ['email' => 'admin-via-desa@example.test']);
    }

    public function test_village_admin_can_create_staff_only_in_its_scope_and_super_admin_can_create_admins(): void
    {
        $this->seed();
        $this->postJson('/api/admin-users', [
            'name' => 'Akun Tidak Terotorisasi',
            'email' => 'tanpa-otorisasi@example.test',
            'password' => 'password123',
        ])->assertNotFound();

        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        $districtId = (int) DB::table('villages')->where('id', $villageId)->value('district_id');
        $otherVillageId = DB::table('villages')->insertGetId([
            'district_id' => $districtId,
            'code' => '3304090088',
            'name' => 'Desa Di Luar Scope',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($villageAdmin);
        $this->postJson('/api/admin/users', [
            'name' => 'Staf Desa Baru',
            'email' => 'staf-baru@example.test',
            'password' => 'password123',
            'role' => 'village_staff',
            'scope_type' => 'village',
        ])->assertCreated();
        $staffId = (int) User::where('email', 'staf-baru@example.test')->value('id');
        $this->assertDatabaseHas('user_village_assignments', [
            'user_id' => $staffId,
            'village_id' => $villageId,
            'scope_type' => 'village',
            'scope_id' => $villageId,
        ]);

        $this->postJson('/api/admin/users', [
            'name' => 'Staf Desa Lain',
            'email' => 'staf-luar@example.test',
            'password' => 'password123',
            'role' => 'village_staff',
            'scope_type' => 'village',
            'scope_id' => $otherVillageId,
            'village_id' => $otherVillageId,
        ])->assertForbidden();

        $this->postJson('/api/admin/users', [
            'name' => 'Admin Desa Tidak Diizinkan',
            'email' => 'admin-tidak-diizinkan@example.test',
            'password' => 'password123',
            'role' => 'village_admin',
            'scope_type' => 'village',
            'scope_id' => $villageId,
            'village_id' => $villageId,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['email' => 'staf-luar@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'admin-tidak-diizinkan@example.test']);

        Sanctum::actingAs(User::where('email', 'superadmin@desanusa.id')->firstOrFail());
        $this->postJson('/api/admin/users', [
            'name' => 'Akun Admin Desa Baru',
            'email' => 'admin-desa-baru@example.test',
            'password' => 'password123',
            'role' => 'village_admin',
            'scope_type' => 'village',
            'scope_id' => $otherVillageId,
            'village_id' => $otherVillageId,
        ])->assertCreated();

        $newAdmin = User::where('email', 'admin-desa-baru@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('password123', $newAdmin->password));
        $this->assertDatabaseHas('users', [
            'id' => $newAdmin->id,
            'must_change_password' => true,
        ]);
        $this->assertDatabaseHas('user_village_assignments', [
            'user_id' => $newAdmin->id,
            'village_id' => $otherVillageId,
        ]);
        $this->postJson('/api/admin/users', [
            'name' => 'Admin Desa Duplikat',
            'email' => 'admin-desa-duplikat@example.test',
            'password' => 'password123',
            'role' => 'village_admin',
            'scope_type' => 'village',
            'scope_id' => $otherVillageId,
            'village_id' => $otherVillageId,
        ])->assertStatus(409);
        $this->assertDatabaseMissing('users', ['email' => 'admin-desa-duplikat@example.test']);
    }

    public function test_village_admin_can_create_and_publish_umkm_without_an_owner_account(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        Sanctum::actingAs($villageAdmin);

        $response = $this->postJson('/api/admin/umkms', [
            'village_id' => $villageId,
            'name' => 'Kecap Kambang Mas',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'contact_whatsapp' => '08123456789',
        ])->assertCreated()
            ->assertJsonPath('data.owner_id', null)
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.status', 'published');
        $umkmId = (int) $response->json('data.id');

        $this->assertDatabaseHas('umkms', [
            'id' => $umkmId,
            'village_id' => $villageId,
            'owner_id' => null,
            'name' => 'Kecap Kambang Mas',
            'umkm_category_id' => null,
            'contact_whatsapp' => '08123456789',
            'verification_status' => 'verified',
            'status' => 'published',
        ]);
        $this->assertFalse(Schema::hasColumn('umkms', 'contact_phone'));
        $this->assertTrue(Schema::hasColumn('umkms', 'contact_whatsapp'));
        $this->assertDatabaseHas('umkm_verifications', [
            'umkm_id' => $umkmId,
            'verified_by' => $villageAdmin->id,
            'status' => 'verified',
        ]);
        $this->getJson('/api/umkms')
            ->assertOk()
            ->assertJsonFragment(['id' => $umkmId, 'name' => 'Kecap Kambang Mas']);
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/admin/umkms?include_unverified=1')
            ->assertOk()
            ->assertJsonFragment(['id' => $umkmId, 'name' => 'Kecap Kambang Mas']);
        Sanctum::actingAs($villageAdmin);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $villageAdmin->id,
            'action' => 'umkm.created',
            'auditable_type' => 'umkms',
            'auditable_id' => $umkmId,
        ]);

        $this->putJson("/api/umkms/{$umkmId}", [
            'description' => 'Produk olahan desa.',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $villageAdmin->id,
            'action' => 'umkm.updated',
            'auditable_type' => 'umkms',
            'auditable_id' => $umkmId,
        ]);

        $this->postJson("/api/umkms/{$umkmId}/verify", [
            'verification_status' => 'verified',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $villageAdmin->id,
            'action' => 'umkm.verified',
            'auditable_type' => 'umkms',
            'auditable_id' => $umkmId,
        ]);
        $this->getJson('/api/umkms')
            ->assertOk()
            ->assertJsonFragment(['id' => $umkmId, 'name' => 'Kecap Kambang Mas']);

        $this->deleteJson("/api/umkms/{$umkmId}")->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $villageAdmin->id,
            'action' => 'umkm.archived',
            'auditable_type' => 'umkms',
            'auditable_id' => $umkmId,
        ]);
    }

    public function test_umkm_category_catalog_is_populated_for_forms(): void
    {
        $this->getJson('/api/umkm-categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['name' => 'Kerajinan'])
            ->assertJsonFragment(['name' => 'Kuliner'])
            ->assertJsonFragment(['name' => 'Makanan Olahan'])
            ->assertJsonFragment(['name' => 'Minuman']);
    }

    public function test_village_admin_only_lists_villages_in_its_scope(): void
    {
        $this->seed();
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $assignedVillageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        $districtId = (int) DB::table('villages')->where('id', $assignedVillageId)->value('district_id');
        DB::table('villages')->insert([
            'district_id' => $districtId,
            'code' => '3304090099',
            'name' => 'Desa Di Luar Scope',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($villageAdmin);
        $response = $this->getJson('/api/admin/villages')->assertOk();

        $this->assertSame([$assignedVillageId], array_map(
            'intval',
            array_column($response->json('data'), 'id')
        ));
    }

    public function test_approved_village_potential_is_returned_by_the_public_api(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');

        Sanctum::actingAs($villageAdmin);
        $payload = [
            'village_id' => $villageId,
            'title' => 'Kebun Kopi Desa',
            'category' => 'agriculture',
            'description' => 'Potensi kopi yang dikelola warga.',
        ];
        $this->postJson('/api/potentials', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
        $submission = $this->postJson('/api/potentials', [
            ...$payload,
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft');
        $potentialId = (int) $submission->json('data.id');
        $imagePath = $submission->json('data.image');
        $this->assertStringStartsWith('potentials/', $imagePath);
        Storage::disk('public')->assertExists($imagePath);
        $this->getJson('/api/potentials')->assertJsonMissing(['id' => $potentialId]);

        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/admin/content-submissions')
            ->assertOk()
            ->assertJsonFragment(['id' => (string) $potentialId, 'type' => 'potensi']);
        $this->patchJson("/api/admin/content-submissions/potensi/{$potentialId}", [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        $this->getJson('/api/potentials?per_page=100')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $potentialId,
                'village_id' => $villageId,
                'title' => 'Kebun Kopi Desa',
                'status' => 'published',
                'image' => $imagePath,
            ]);
        $this->get('/api/media/'.$imagePath)->assertOk();
    }

    public function test_pending_content_notifies_authorized_reviewers(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        $villageName = DB::table('villages')->where('id', $villageId)->value('name');
        Sanctum::actingAs($villageAdmin);

        $this->postJson('/api/potentials', [
            'village_id' => $villageId,
            'title' => 'Potensi Notifikasi',
            'category' => 'agriculture',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated();

        $this->postJson('/api/opportunities', [
            'village_id' => $villageId,
            'title' => 'Peluang Notifikasi',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated();

        $this->postJson('/api/news', [
            'village_id' => $villageId,
            'title' => 'Berita Notifikasi',
            'content' => 'Isi berita untuk pengujian.',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated();

        $this->assertSame(
            3,
            DB::table('notifications')
                ->where('notifiable_id', $superAdmin->id)
                ->where('type', 'content_submission')
                ->count()
        );
        $provinceAdmin = User::where('email', 'provinsi@desanusa.id')->firstOrFail();
        $this->assertSame(
            3,
            DB::table('notifications')
                ->where('notifiable_id', $provinceAdmin->id)
                ->where('type', 'content_submission')
                ->count()
        );

        Sanctum::actingAs($provinceAdmin);
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Konten menunggu persetujuan'])
            ->assertJsonFragment(['link' => '/dashboard/persetujuan-konten'])
            ->assertJsonFragment(['message' => sprintf('Potensi desa "Potensi Notifikasi" dari %s menunggu ditinjau.', $villageName)])
            ->assertJsonFragment(['message' => sprintf('Peluang investasi "Peluang Notifikasi" dari %s menunggu ditinjau.', $villageName)])
            ->assertJsonFragment(['message' => sprintf('Berita desa "Berita Notifikasi" dari %s menunggu ditinjau.', $villageName)]);
    }

    public function test_village_admin_must_upload_a_photo_when_creating_a_partnership(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        Sanctum::actingAs($villageAdmin);

        $payload = [
            'village_id' => $villageId,
            'title' => 'Kemitraan Wisata Desa',
        ];
        $this->postJson('/api/opportunities', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
        $this->assertDatabaseMissing('investment_opportunities', [
            'village_id' => $villageId,
            'title' => 'Kemitraan Wisata Desa',
        ]);

        $response = $this->postJson('/api/opportunities', [
            ...$payload,
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated();
        $imagePath = $response->json('data.image');
        $this->assertStringStartsWith('opportunities/', $imagePath);
        Storage::disk('public')->assertExists($imagePath);
        $this->assertDatabaseHas('investment_opportunities', [
            'id' => $response->json('data.id'),
            'image' => $imagePath,
        ]);
        $this->get('/api/media/'.$imagePath)->assertOk();
    }

    public function test_complaints_and_partnership_proposals_notify_village_admins(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $investor = User::where('email', 'mitra@desanusa.id')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');

        $this->postJson('/api/complaints', [
            'village_id' => $villageId,
            'reporter_name' => 'Warga Penguji',
            'title' => 'Jalan rusak',
            'description' => 'Mohon ditindaklanjuti.',
        ])->assertCreated();

        Sanctum::actingAs($superAdmin);
        $opportunity = $this->postJson('/api/opportunities', [
            'village_id' => $villageId,
            'title' => 'Peluang untuk Proposal',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'status' => 'published',
        ])->assertCreated();

        Sanctum::actingAs($investor);
        $proposalEndpoint = '/api/opportunities/'.$opportunity->json('data.id').'/submissions';
        $this->postJson($proposalEndpoint, [
            'proposal_title' => 'Proposal kemitraan penguji',
        ])->assertUnprocessable()->assertJsonValidationErrors(['contact_phone']);
        $this->postJson($proposalEndpoint, [
            'proposal_title' => 'Proposal kemitraan penguji',
            'contact_phone' => 'hubungi saya',
        ])->assertUnprocessable()->assertJsonValidationErrors(['contact_phone']);

        $this->withHeaders(['Accept' => 'application/json'])->post($proposalEndpoint, [
            'proposal_title' => 'Proposal kemitraan penguji',
            'contact_phone' => '+6281234567890',
            'support_file' => UploadedFile::fake()->createWithContent('lampiran.exe', 'invalid'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['support_file']);

        config([
            'app.env' => 'production',
            'filesystems.media_disk' => 'public',
            'filesystems.media_root' => null,
        ]);
        $proposal = $this->post($proposalEndpoint, [
            'proposal_title' => 'Proposal kemitraan penguji',
            'contact_phone' => '+6281234567890',
            'support_file' => UploadedFile::fake()->createWithContent(
                'Rencana-Kerja.pdf',
                "%PDF-1.4\nDokumen rencana kerja\n%%EOF"
            ),
        ])->assertCreated();
        $proposalId = (int) $proposal->json('data.id');
        $document = DB::table('proposal_documents')
            ->where('investment_submission_id', $proposalId)
            ->first();
        $this->assertNotNull($document);
        $this->assertSame('Rencana-Kerja.pdf', $document->file_name);
        $this->assertSame('database', $document->disk);
        $this->assertDatabaseHas('media_files', ['path' => $document->path]);
        $this->assertDatabaseHas('investment_submissions', [
            'id' => $proposalId,
            'contact_phone' => '+6281234567890',
        ]);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $villageAdmin->id,
            'type' => 'complaint_submitted',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $villageAdmin->id,
            'type' => 'partnership_proposal_submitted',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $superAdmin->id,
            'type' => 'partnership_proposal_submitted',
        ]);

        Sanctum::actingAs($villageAdmin);
        $this->getJson('/api/submissions')
            ->assertOk()
            ->assertJsonPath('data.0.contact_phone', '+6281234567890')
            ->assertJsonPath('data.0.documents.0.file_name', 'Rencana-Kerja.pdf');

        $documentEndpoint = "/api/submissions/{$proposalId}/documents/{$document->id}";
        Sanctum::actingAs(User::where('email', 'provinsi@desanusa.id')->firstOrFail());
        $this->get($documentEndpoint)->assertForbidden();

        Sanctum::actingAs($villageAdmin);
        $this->get($documentEndpoint)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSeeText('Dokumen rencana kerja');

        $this->postJson('/api/submissions/'.$proposalId.'/review', [
            'status' => 'under_review',
        ])->assertOk();
        $this->postJson('/api/submissions/'.$proposalId.'/review', [
            'status' => 'completed',
        ])->assertUnprocessable()->assertJsonValidationErrors(['notes']);
        $this->postJson('/api/submissions/'.$proposalId.'/review', [
            'status' => 'accepted',
        ])->assertOk();
        $this->postJson('/api/submissions/'.$proposalId.'/review', [
            'status' => 'completed',
            'notes' => 'Kesepakatan selesai dan laporan sudah diverifikasi.',
        ])->assertOk();
        $this->getJson('/api/submissions')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonPath('data.0.latest_status_note', 'Kesepakatan selesai dan laporan sudah diverifikasi.');
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $investor->id,
            'type' => 'partnership_proposal_reviewed',
        ]);
    }

    public function test_accepted_proposal_can_close_public_opportunity_and_manage_meetings_and_projects(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $investor = User::where('email', 'mitra@desanusa.id')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');

        Sanctum::actingAs($superAdmin);
        $opportunity = $this->postJson('/api/opportunities', [
            'village_id' => $villageId,
            'title' => 'Kemitraan Wisata Berkelanjutan',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'status' => 'published',
        ])->assertCreated();
        $opportunityId = (int) $opportunity->json('data.id');

        Sanctum::actingAs($investor);
        $proposal = $this->postJson("/api/opportunities/{$opportunityId}/submissions", [
            'proposal_title' => 'Proposal Wisata Berkelanjutan',
            'contact_phone' => '+6281234567890',
        ])->assertCreated();
        $submissionId = (int) $proposal->json('data.id');

        $this->postJson("/api/submissions/{$submissionId}/close-opportunity")
            ->assertForbidden();

        Sanctum::actingAs($villageAdmin);
        $this->postJson("/api/submissions/{$submissionId}/review", [
            'status' => 'accepted',
        ])->assertOk();
        $this->postJson("/api/submissions/{$submissionId}/close-opportunity")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('investment_opportunities', [
            'id' => $opportunityId,
            'status' => 'closed',
        ]);
        $this->getJson('/api/opportunities?search=Kemitraan%20Wisata%20Berkelanjutan')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $opportunityId,
                'status' => 'closed',
            ]);

        Sanctum::actingAs($investor);
        $this->postJson("/api/opportunities/{$opportunityId}/submissions", [
            'proposal_title' => 'Proposal berikutnya',
            'contact_phone' => '+6281234567890',
        ])->assertNotFound();
        $meeting = $this->postJson("/api/submissions/{$submissionId}/meetings", [
            'title' => 'Pertemuan awal kemitraan',
            'scheduled_at' => now()->addWeek()->format('Y-m-d H:i:s'),
            'location_or_link' => 'Kantor Desa',
            'agenda' => 'Membahas rencana pelaksanaan.',
        ])->assertCreated();
        $meetingId = (int) $meeting->json('data.id');

        Sanctum::actingAs($villageAdmin);
        $this->getJson('/api/meetings')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'proposed');
        $this->patchJson("/api/meetings/{$meetingId}", [
            'status' => 'confirmed',
        ])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $project = $this->postJson("/api/submissions/{$submissionId}/projects", [
            'title' => 'Pengembangan Wisata Berkelanjutan',
            'description' => 'Penataan layanan wisata desa.',
            'start_date' => now()->addWeeks(2)->toDateString(),
            'target_end_date' => now()->addMonths(6)->toDateString(),
            'duration_period' => '6 bulan',
        ])->assertCreated();
        $projectId = (int) $project->json('data.id');

        Sanctum::actingAs($investor);
        $this->getJson('/api/meetings')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'confirmed');
        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonPath('data.0.id', $projectId)
            ->assertJsonPath('data.0.title', 'Pengembangan Wisata Berkelanjutan');

        Sanctum::actingAs($villageAdmin);
        $this->patchJson("/api/projects/{$projectId}", [
            'status' => 'in_progress',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_notification_actions_are_limited_to_the_authenticated_user(): void
    {
        $this->seed();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $provinceAdmin = User::where('email', 'provinsi@desanusa.id')->firstOrFail();
        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'test',
            'notifiable_type' => User::class,
            'notifiable_id' => $superAdmin->id,
            'data' => json_encode([
                'title' => 'Notifikasi pengujian',
                'message' => 'Uji tandai dibaca.',
                'link' => '/dashboard/notifikasi',
            ]),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($provinceAdmin);
        $this->deleteJson('/api/notifications/'.$notificationId)->assertNotFound();
        $this->assertDatabaseHas('notifications', ['id' => $notificationId]);

        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.read', false);
        $this->patchJson('/api/notifications/'.$notificationId.'/read')->assertOk();
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.read', true);
        $this->deleteJson('/api/notifications/'.$notificationId)->assertOk();
        $this->assertDatabaseMissing('notifications', ['id' => $notificationId]);
    }

    public function test_unpublished_content_lists_require_authentication(): void
    {
        $this->seed();

        foreach ([
            '/api/tourism?all_status=1',
            '/api/potentials?all_status=1',
            '/api/umkms?include_unverified=1',
            '/api/opportunities?all_status=1',
            '/api/news?all_status=1',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertUnauthorized();
        }
    }

    public function test_village_admin_can_manage_staff_only_in_its_scope(): void
    {
        $this->seed();
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        $districtId = (int) DB::table('villages')->where('id', $villageId)->value('district_id');
        $otherVillageId = DB::table('villages')->insertGetId([
            'district_id' => $districtId,
            'code' => '3304090098',
            'name' => 'Desa Lain',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inScopeStaffId = $this->createStaff('staf-dalam-scope@example.test', $villageId);
        $outOfScopeStaffId = $this->createStaff('staf-luar-scope@example.test', $otherVillageId);

        Sanctum::actingAs($villageAdmin);
        $this->putJson("/api/admin/users/{$inScopeStaffId}", ['name' => 'Staf Diperbarui'])
            ->assertOk();
        $this->deleteJson("/api/admin/users/{$inScopeStaffId}")->assertOk();
        $this->putJson("/api/admin/users/{$outOfScopeStaffId}", ['name' => 'Tidak Diizinkan'])
            ->assertForbidden();
        $this->deleteJson("/api/admin/users/{$outOfScopeStaffId}")->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $inScopeStaffId,
            'name' => 'Staf Diperbarui',
            'is_active' => false,
        ]);
        $this->assertTrue(DB::table('users')->where('id', $inScopeStaffId)->whereNotNull('deleted_at')->exists());
    }

    public function test_super_admin_creates_a_village_with_its_initial_profile(): void
    {
        $this->seed();
        Storage::fake('public');
        $districtId = (int) DB::table('districts')->value('id');
        $region = DB::table('districts')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->where('districts.id', $districtId)
            ->select('regencies.id as regency_id', 'regencies.province_id')
            ->first();
        Sanctum::actingAs(User::where('email', 'superadmin@desanusa.id')->firstOrFail());

        $payload = [
            'province_id' => $region->province_id,
            'regency_id' => $region->regency_id,
            'district_id' => $districtId,
            'code' => '3304090097',
            'name' => 'Desa Profil Lengkap',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'area_hectares' => 125.5,
            'population_count' => 1200,
            'hamlet_count' => 4,
            'address' => 'Jl. Desa No. 1',
            'maps_url' => 'https://www.google.com/maps/place/Desa+Profil+Lengkap',
            'contact_phone' => '08123456789',
            'contact_email' => 'kontak@desaprofil.example',
            'vision' => 'Desa maju dan mandiri',
        ];
        $this->postJson('/api/admin/villages', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $payload['latitude'] = -7.1234567;
        $payload['longitude'] = 110.1234567;
        $withoutImage = $payload;
        unset($withoutImage['image']);
        $this->postJson('/api/admin/villages', $withoutImage)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        $response = $this->postJson('/api/admin/villages', $payload)->assertCreated();

        $villageId = (int) $response->json('data.id');
        $imagePath = (string) DB::table('village_profiles')->where('village_id', $villageId)->value('image');
        Storage::disk('public')->assertExists($imagePath);
        $this->assertDatabaseHas('village_profiles', [
            'village_id' => $villageId,
            'image' => $imagePath,
            'address' => 'Jl. Desa No. 1',
            'population_count' => 1200,
            'latitude' => -7.1234567,
            'longitude' => 110.1234567,
            'maps_url' => 'https://www.google.com/maps/place/Desa+Profil+Lengkap',
            'status' => 'published',
        ]);

        DB::table('village_profiles')->where('village_id', $villageId)->update(['image' => null]);
        $this->putJson("/api/admin/villages/{$villageId}", ['name' => 'Desa Tanpa Foto'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
        $this->putJson("/api/admin/villages/{$villageId}", [
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertOk();
        $updatedImagePath = (string) DB::table('village_profiles')->where('village_id', $villageId)->value('image');
        Storage::disk('public')->assertExists($updatedImagePath);

        $this->getJson('/api/villages?search=Desa%20Baru&per_page=100')
            ->assertOk()
            ->assertJsonMissing(['id' => $villageId]);

        $this->postJson('/api/admin/villages', array_merge($payload, [
            'code' => '3304090096',
            'regency_id' => $region->regency_id + 100,
        ]))->assertUnprocessable();
    }

    public function test_village_admin_can_publish_and_unpublish_own_profile(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        Sanctum::actingAs($villageAdmin);

        $this->putJson("/api/villages/{$villageId}/profile", [
            'name' => 'Nama Desa Diperbarui',
            'address' => 'Jl. Baru No. 2',
            'latitude' => -7.25,
            'longitude' => 110.4,
            'status' => 'published',
        ])->assertUnprocessable()->assertJsonValidationErrors(['maps_url']);

        $this->putJson("/api/villages/{$villageId}/profile", [
            'name' => 'Nama Desa Diperbarui',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'address' => 'Jl. Baru No. 2',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.25%2C110.4',
            'contact_email' => 'kontak@desabaru.example',
            'latitude' => -7.25,
            'longitude' => 110.4,
            'status' => 'published',
        ])->assertOk();

        $this->assertDatabaseHas('village_profiles', [
            'village_id' => $villageId,
            'village_name' => 'Nama Desa Diperbarui',
            'address' => 'Jl. Baru No. 2',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.25%2C110.4',
            'latitude' => -7.25,
            'longitude' => 110.4,
            'status' => 'published',
        ]);
        $profileImage = DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'published')
            ->value('image');
        $this->assertStringStartsWith('villages/', $profileImage);
        Storage::disk('public')->assertExists($profileImage);
        $this->assertDatabaseHas('villages', ['id' => $villageId, 'name' => 'Nama Desa Diperbarui']);
        $this->getJson('/api/villages?search=Nama%20Desa%20Diperbarui&per_page=100')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $villageId,
                'name' => 'Nama Desa Diperbarui',
                'address' => 'Jl. Baru No. 2',
                'is_connected' => 1,
            ]);

        $this->putJson("/api/villages/{$villageId}/profile", [
            'name' => 'Nama Desa Diperbarui',
            'address' => 'Jl. Baru No. 2',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.25%2C110.4',
            'latitude' => -7.25,
            'longitude' => 110.4,
            'status' => 'archived',
        ])->assertOk();
        $this->getJson('/api/villages?search=Nama%20Desa%20Diperbarui&per_page=100')
            ->assertOk()
            ->assertJsonMissing(['id' => $villageId]);
    }

    public function test_public_village_application_requires_a_maps_link_and_rejects_connected_villages(): void
    {
        $this->seed();
        $admin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $connectedVillageId = (int) DB::table('user_village_assignments')
            ->where('user_id', $admin->id)
            ->where('scope_type', 'village')
            ->value('village_id');

        $this->postJson('/api/village-registration-requests', [
            'village_id' => $connectedVillageId,
            'requester_name' => 'Perwakilan Desa',
            'representative_position' => 'Kepala Desa',
            'requester_email' => 'perwakilan@example.test',
            'address' => 'Alamat kantor desa',
            'latitude' => -7.25,
            'longitude' => 110.4,
        ])->assertUnprocessable()->assertJsonValidationErrors(['maps_url']);

        $this->postJson('/api/village-registration-requests', [
            'village_id' => $connectedVillageId,
            'requester_name' => 'Perwakilan Desa',
            'representative_position' => 'Kepala Desa',
            'requester_email' => 'perwakilan@example.test',
            'address' => 'Alamat kantor desa',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.25%2C110.4',
            'latitude' => -7.25,
            'longitude' => 110.4,
        ])->assertStatus(409);

        $this->assertDatabaseCount('village_registration_requests', 0);
    }

    public function test_super_admin_approval_creates_village_account_and_requires_password_change(): void
    {
        $this->seed();
        $district = DB::table('districts')->firstOrFail();
        $now = now();
        $villageId = DB::table('villages')->insertGetId([
            'district_id' => $district->id,
            'code' => '9900000001',
            'name' => 'Desa Pengajuan Uji',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $applicationData = [
            'village_id' => $villageId,
            'requester_name' => 'Kepala Desa Uji',
            'representative_position' => 'Kepala Desa',
            'requester_email' => 'kepala-uji@example.test',
            'requester_phone' => '08123456789',
            'address' => 'Kantor Desa Pengajuan Uji',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.25%2C110.4',
            'latitude' => -7.25,
            'longitude' => 110.4,
        ];
        $this->postJson('/api/village-registration-requests', [
            ...$applicationData,
            'longitude' => 110.5,
        ])->assertUnprocessable()->assertJsonValidationErrors(['maps_url']);

        $request = $this->postJson('/api/village-registration-requests', $applicationData)->assertCreated()
            ->assertJsonPath('data.village_name', 'Desa Pengajuan Uji');
        $requestId = (int) $request->json('data.id');
        $this->postJson('/api/village-registration-requests', $applicationData)->assertStatus(409);

        $superAdminId = (int) DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('roles.name', 'super_admin')
            ->value('user_roles.user_id');
        $this->assertDatabaseHas('notifications', [
            'type' => 'village_registration_request',
            'notifiable_id' => $superAdminId,
        ]);
        Sanctum::actingAs(User::findOrFail($superAdminId));
        $this->getJson('/api/admin/content-submissions')
            ->assertOk()
            ->assertJsonFragment([
                'id' => (string) $requestId,
                'type' => 'pendaftaran_desa',
                'title' => 'Desa Pengajuan Uji',
            ])
            ->assertJsonFragment([
                'requester_name' => 'Kepala Desa Uji',
                'requester_email' => 'kepala-uji@example.test',
                'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.25%2C110.4',
            ]);
        $this->getJson("/api/village-catalog?district_id={$district->id}")
            ->assertOk()
            ->assertJsonMissing(['id' => $villageId]);

        $approval = $this->patchJson("/api/admin/content-submissions/pendaftaran_desa/{$requestId}", [
            'decision' => 'approve',
        ])->assertOk()
            ->assertJsonPath('data.request.status', 'approved')
            ->assertJsonPath('data.account.email', 'kepala-uji@example.test');

        $temporaryPassword = (string) $approval->json('data.account.temporary_password');
        $this->assertNotEmpty($temporaryPassword);
        $villageAdmin = User::where('email', 'kepala-uji@example.test')->firstOrFail();
        $this->assertTrue((bool) $villageAdmin->must_change_password);
        $this->assertDatabaseHas('user_village_assignments', [
            'user_id' => $villageAdmin->id,
            'village_id' => $villageId,
            'scope_type' => 'village',
        ]);
        $this->postJson('/api/auth/login', [
            'email' => $villageAdmin->email,
            'password' => $temporaryPassword,
        ])->assertOk()->assertJsonPath('data.user.must_change_password', true);

        Sanctum::actingAs($villageAdmin);
        $this->postJson('/api/auth/password', [
            'current_password' => $temporaryPassword,
            'new_password' => 'secure-village-password',
            'new_password_confirmation' => 'secure-village-password',
        ])->assertOk()->assertJsonPath('success', true);
        $villageAdmin->refresh();
        $this->assertFalse((bool) $villageAdmin->must_change_password);
        $this->assertTrue(Hash::check('secure-village-password', $villageAdmin->password));
    }

    public function test_rejected_village_profile_draft_keeps_the_existing_published_profile(): void
    {
        $this->seed();
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        $oldName = (string) DB::table('villages')->where('id', $villageId)->value('name');
        $published = DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'published')
            ->first();
        $this->assertNotNull($published);
        DB::table('village_profiles')->where('id', $published->id)->update([
            'address' => 'Alamat lama',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.21%2C109.91',
            'latitude' => -7.21,
            'longitude' => 109.91,
        ]);
        $published = DB::table('village_profiles')->find($published->id);

        Sanctum::actingAs($villageAdmin);
        $this->putJson("/api/villages/{$villageId}/profile", [
            'name' => 'Nama Desa Ditolak',
            'address' => 'Alamat Usulan',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.3%2C110.5',
            'latitude' => -7.3,
            'longitude' => 110.5,
            'status' => 'draft',
        ])->assertOk();

        $draftId = (int) DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'draft')
            ->value('id');
        $provinceAdmin = User::where('email', 'provinsi@desanusa.id')->firstOrFail();
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $provinceAdmin->id,
            'type' => 'content_submission',
        ]);
        Sanctum::actingAs($provinceAdmin);
        $this->patchJson("/api/admin/content-submissions/profil_desa/{$draftId}", [
            'decision' => 'reject',
            'notes' => 'Alamat perlu diverifikasi.',
        ])->assertOk();

        $this->assertDatabaseHas('villages', ['id' => $villageId, 'name' => $oldName]);
        $this->assertDatabaseHas('village_profiles', ['id' => $published->id, 'status' => 'published']);
        $this->assertDatabaseHas('village_profiles', ['id' => $draftId, 'status' => 'archived']);
        $this->getJson('/api/villages?search='.urlencode($oldName).'&per_page=100')->assertOk()->assertJsonFragment([
            'id' => $villageId,
            'name' => $oldName,
            'address' => $published->address,
            'maps_url' => $published->maps_url,
        ]);
    }

    public function test_approved_village_profile_draft_replaces_public_profile_and_maps_link(): void
    {
        $this->seed();
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        $oldName = (string) DB::table('villages')->where('id', $villageId)->value('name');
        $oldMapsUrl = 'https://www.google.com/maps/search/?api=1&query=-7.21%2C109.91';
        DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'published')
            ->update([
                'address' => 'Alamat yang sedang tayang',
                'maps_url' => $oldMapsUrl,
                'latitude' => -7.21,
                'longitude' => 109.91,
            ]);

        Sanctum::actingAs($villageAdmin);
        $this->putJson("/api/villages/{$villageId}/profile", [
            'name' => 'Nama Desa Menunggu Persetujuan',
            'address' => 'Alamat usulan baru',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.3%2C110.5',
            'latitude' => -7.3,
            'longitude' => 110.5,
            'status' => 'draft',
        ])->assertOk();

        $this->getJson('/api/villages?search='.urlencode($oldName).'&per_page=100')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $villageId,
                'name' => $oldName,
                'address' => 'Alamat yang sedang tayang',
                'maps_url' => $oldMapsUrl,
            ]);

        $draftId = (int) DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'draft')
            ->value('id');
        Sanctum::actingAs(User::where('email', 'provinsi@desanusa.id')->firstOrFail());
        $this->patchJson("/api/admin/content-submissions/profil_desa/{$draftId}", [
            'decision' => 'approve',
        ])->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.maps_url', 'https://www.google.com/maps/search/?api=1&query=-7.3%2C110.5');

        $this->assertDatabaseHas('village_profiles', [
            'id' => $draftId,
            'status' => 'published',
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.3%2C110.5',
        ]);
        $this->assertDatabaseHas('village_profiles', [
            'village_id' => $villageId,
            'status' => 'archived',
            'maps_url' => $oldMapsUrl,
        ]);
        $this->getJson('/api/villages?search='.urlencode('Nama Desa Menunggu Persetujuan').'&per_page=100')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $villageId,
                'name' => 'Nama Desa Menunggu Persetujuan',
                'address' => 'Alamat usulan baru',
                'maps_url' => 'https://www.google.com/maps/search/?api=1&query=-7.3%2C110.5',
            ]);
        $this->getJson("/api/villages/{$villageId}/profile")
            ->assertOk()
            ->assertJsonPath(
                'data.profile.maps_url',
                'https://www.google.com/maps/search/?api=1&query=-7.3%2C110.5'
            );
    }

    public function test_destination_requires_a_photo_and_only_super_admin_can_approve_it(): void
    {
        $this->seed();
        Storage::fake('public');
        $provinceAdmin = User::where('email', 'provinsi@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->where('code', '3304162008')->value('id');
        Sanctum::actingAs($provinceAdmin);

        $this->postJson('/api/admin/villages', [])->assertForbidden();
        $this->postJson('/api/admin/users', [])->assertForbidden();
        $this->postJson('/api/tourism', [
            'village_id' => $villageId,
            'name' => 'Destinasi tanpa foto',
        ])->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $submission = $this->postJson('/api/tourism', [
            'village_id' => $villageId,
            'name' => 'Destinasi Provinsi',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
            'submission_note' => 'Mohon verifikasi alamat destinasi ini.',
            'publication_status' => 'published',
        ])->assertCreated();
        $this->assertSame('review', $submission->json('data.publication_status'));

        $contentId = (int) $submission->json('data.id');
        $imagePath = (string) $submission->json('data.image');
        $this->assertStringStartsWith('tourism/', $imagePath);
        Storage::disk('public')->assertExists($imagePath);
        $this->assertDatabaseHas('tourism_destinations', [
            'id' => $contentId,
            'image' => $imagePath,
            'submission_note' => 'Mohon verifikasi alamat destinasi ini.',
        ]);
        $this->getJson('/api/tourism')->assertJsonMissing(['id' => $contentId]);
        $this->getJson("/api/tourism/{$contentId}")->assertNotFound();
        Sanctum::actingAs(User::where('email', 'superadmin@desanusa.id')->firstOrFail());
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Destinasi wisata menunggu persetujuan',
                'message' => '"Destinasi Provinsi" dari Desa Dieng Kulon menunggu persetujuan Super Admin. Pesan: Mohon verifikasi alamat destinasi ini.',
            ]);
        $this->getJson('/api/admin/content-submissions')
            ->assertOk()
            ->assertJsonFragment([
                'id' => (string) $contentId,
                'type' => 'destinasi',
                'submission_note' => 'Mohon verifikasi alamat destinasi ini.',
            ]);
        $this->getJson('/api/admin/tourism?all_status=1&per_page=100')
            ->assertOk()
            ->assertJsonFragment(['id' => $contentId, 'publication_status' => 'review'])
            ->assertJsonMissing(['submission_note' => 'Mohon verifikasi alamat destinasi ini.']);
        Sanctum::actingAs($provinceAdmin);
        $this->getJson('/api/tourism?all_status=1')
            ->assertOk()
            ->assertJsonMissing(['submission_note' => 'Mohon verifikasi alamat destinasi ini.']);

        $this->patchJson("/api/admin/content-submissions/destinasi/{$contentId}", [
            'decision' => 'approve',
        ])->assertForbidden();
        $this->getJson('/api/admin/content-submissions')
            ->assertOk()
            ->assertJsonMissing(['id' => (string) $contentId, 'type' => 'destinasi']);

        Sanctum::actingAs(User::where('email', 'superadmin@desanusa.id')->firstOrFail());
        $this->patchJson("/api/admin/content-submissions/destinasi/{$contentId}", [
            'decision' => 'approve',
        ])->assertOk();
        $this->assertDatabaseHas('tourism_destinations', [
            'id' => $contentId,
            'publication_status' => 'published',
        ]);
        $this->getJson('/api/tourism')
            ->assertOk()
            ->assertJsonFragment(['id' => $contentId, 'image' => $imagePath])
            ->assertJsonMissing(['submission_note' => 'Mohon verifikasi alamat destinasi ini.']);
        $this->get("/api/media/{$imagePath}")->assertOk();

        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        Sanctum::actingAs($villageAdmin);
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Konten disetujui']);
    }

    public function test_village_news_appears_in_public_listing_after_super_admin_approval(): void
    {
        $this->seed();
        Storage::fake('public');
        $villageAdmin = User::where('email', 'admindesa@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('user_village_assignments')
            ->where('user_id', $villageAdmin->id)
            ->where('scope_type', 'village')
            ->value('village_id');

        Sanctum::actingAs($villageAdmin);
        $payload = [
            'village_id' => $villageId,
            'title' => 'Berita Desa Menunggu Persetujuan',
            'summary' => 'Ringkasan berita desa.',
            'content' => 'Isi lengkap berita desa.',
            'status' => 'published',
        ];
        $this->postJson('/api/news', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        $submission = $this->postJson('/api/news', [
            ...$payload,
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'review');
        $newsId = (int) $submission->json('data.id');
        $imagePath = (string) $submission->json('data.image');
        $this->assertStringStartsWith('news/', $imagePath);
        Storage::disk('public')->assertExists($imagePath);

        $this->getJson('/api/news')
            ->assertOk()
            ->assertJsonMissing(['id' => $newsId]);

        Sanctum::actingAs(User::where('email', 'superadmin@desanusa.id')->firstOrFail());
        $this->getJson('/api/admin/content-submissions')
            ->assertOk()
            ->assertJsonFragment([
                'id' => (string) $newsId,
                'type' => 'berita',
                'title' => 'Berita Desa Menunggu Persetujuan',
                'content' => 'Isi lengkap berita desa.',
                'image' => $imagePath,
            ]);
        $this->get('/api/media/'.$imagePath)->assertOk();

        $this->patchJson("/api/admin/content-submissions/berita/{$newsId}", [
            'decision' => 'approve',
        ])->assertOk();
        $this->assertDatabaseHas('news', [
            'id' => $newsId,
            'status' => 'published',
        ]);
        $this->getJson('/api/news')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $newsId,
                'title' => 'Berita Desa Menunggu Persetujuan',
                'content' => 'Isi lengkap berita desa.',
            ]);
    }

    private function createStaff(string $email, int $villageId): int
    {
        $now = now();
        $userId = DB::table('users')->insertGetId([
            'name' => 'Staf Desa',
            'email' => $email,
            'password' => Hash::make('password123'),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => DB::table('roles')->where('name', 'village_staff')->value('id'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('user_village_assignments')->insert([
            'user_id' => $userId,
            'village_id' => $villageId,
            'scope_type' => 'village',
            'scope_id' => $villageId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $userId;
    }
}
