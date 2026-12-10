<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_preflight_allows_the_local_frontend_origin(): void
    {
        foreach (['http://localhost:3000', 'http://192.168.56.1:8080'] as $origin) {
            $response = $this->call('OPTIONS', '/api/auth/login', [], [], [], [
                'HTTP_ORIGIN' => $origin,
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,accept',
            ]);

            $response
                ->assertNoContent()
                ->assertHeader('Access-Control-Allow-Origin', $origin);
        }
    }

    public function test_registration_persists_the_user_role_and_village_assignment(): void
    {
        $this->seed();
        $villageId = (int) DB::table('villages')->value('id');

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Akun UMKM Baru',
            'email' => 'umkm-baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '08123456789',
            'role' => 'umkm_owner',
            'village_id' => $villageId,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'umkm-baru@example.test')
            ->assertJsonPath('data.roles.0', 'umkm_owner');

        $userId = (int) $response->json('data.user.id');
        $roleId = (int) DB::table('roles')->where('name', 'umkm_owner')->value('id');

        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'email' => 'umkm-baru@example.test',
            'is_active' => true,
        ]);
        $this->assertTrue(
            Hash::check('password123', DB::table('users')->where('id', $userId)->value('password'))
        );
        $this->assertDatabaseHas('user_roles', [
            'user_id' => $userId,
            'role_id' => $roleId,
        ]);
        $this->assertDatabaseHas('user_village_assignments', [
            'user_id' => $userId,
            'village_id' => $villageId,
        ]);
    }

    public function test_login_normalizes_email_case_and_surrounding_whitespace(): void
    {
        $this->seed();

        $this->postJson('/api/auth/login', [
            'email' => '  SUPERADMIN@DESANUSA.ID  ',
            'password' => 'password123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'superadmin@desanusa.id');
    }
}
