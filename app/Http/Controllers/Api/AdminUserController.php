<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AdminUserController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $payload = array_filter([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role' => 'admin',
            'password' => Hash::make($validated['password']),
            'is_active' => 1,
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], fn ($val, $col) => Schema::hasColumn('users', $col) && $val !== null, ARRAY_FILTER_USE_BOTH);

        $id = DB::table('users')->insertGetId($payload);

        if (Schema::hasTable('roles') && Schema::hasTable('user_roles')) {
            $adminRoleId = null;

            if (Schema::hasColumn('roles', 'slug')) {
                $adminRoleId = DB::table('roles')
                    ->whereIn('slug', ['admin', 'admin_desa', 'super_admin'])
                    ->value('id');
            }

            if (!$adminRoleId && Schema::hasColumn('roles', 'name')) {
                $adminRoleId = DB::table('roles')
                    ->whereIn('name', ['admin', 'Admin', 'Admin Desa', 'Super Admin'])
                    ->value('id');
            }

            if ($adminRoleId) {
                $pivotPayload = array_filter([
                    'user_id' => $id,
                    'role_id' => $adminRoleId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], fn ($val, $col) => Schema::hasColumn('user_roles', $col) && $val !== null, ARRAY_FILTER_USE_BOTH);

                DB::table('user_roles')->updateOrInsert(
                    ['user_id' => $id, 'role_id' => $adminRoleId],
                    $pivotPayload
                );
            }
        }

        $created = DB::table('users')->where('id', $id)->first();

        return response()->json([
            'message' => 'User admin berhasil ditambahkan ke tabel users.',
            'data' => $created,
        ], 201);
    }
}