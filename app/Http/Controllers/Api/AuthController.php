<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        // Role "masyarakat" dihapus; pendaftaran mandiri dibatasi ke role yang diizinkan
        $allowedSelfRegisterRoles = ['umkm_owner', 'tourist', 'investor_partner'];
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => [
                'required',
                'string',
                Rule::in($allowedSelfRegisterRoles),
                Rule::exists('roles', 'name'),
            ],
            'village_id' => ['nullable', 'integer', 'exists:villages,id'],
        ]);

        $now = now();

        $userId = DB::transaction(function () use ($validated, $now) {
            $id = DB::table('users')->insertGetId([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $roleId = DB::table('roles')->where('name', $validated['role'])->value('id');
            DB::table('user_roles')->insert([
                'user_id' => $id,
                'role_id' => $roleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (! empty($validated['village_id'])) {
                DB::table('user_village_assignments')->insert([
                    'user_id' => $id,
                    'village_id' => $validated['village_id'],
                    'scope_type' => 'village',
                    'scope_id' => $validated['village_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $id;
        });

        $superAdminIds = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('roles.name', 'super_admin')
            ->pluck('user_roles.user_id');
        foreach ($superAdminIds as $adminId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'user_registered',
                'notifiable_type' => User::class,
                'notifiable_id' => $adminId,
                'data' => json_encode([
                    'title' => 'Pengguna baru terdaftar',
                    'message' => $validated['name'].' membuat akun DESANUSA.',
                    'link' => '/dashboard/pengguna',
                ]),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $userModel = User::findOrFail($userId);
        $token = $userModel->createToken('desanusa-api')->plainTextToken;
        $authPayload = $this->buildAuthPayload($userModel->id);

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $userModel->id,
                    'name' => $userModel->name,
                    'email' => $userModel->email,
                    'phone' => $userModel->phone,
                    'is_active' => (bool) $userModel->is_active,
                    'must_change_password' => (bool) $userModel->must_change_password,
                ],
                'roles' => $authPayload['roles'],
                'permissions' => $authPayload['permissions'],
                'assignments' => $authPayload['assignments'],
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $userModel = User::where('email', $validated['email'])->first();

        if (! $userModel || ! Hash::check($validated['password'], $userModel->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password tidak valid.',
            ], 401);
        }

        if (! $userModel->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda sedang nonaktif.',
            ], 403);
        }

        $token = $userModel->createToken('desanusa-api')->plainTextToken;
        $authPayload = $this->buildAuthPayload($userModel->id);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $userModel->id,
                    'name' => $userModel->name,
                    'email' => $userModel->email,
                    'phone' => $userModel->phone,
                    'is_active' => (bool) $userModel->is_active,
                    'must_change_password' => (bool) $userModel->must_change_password,
                ],
                'roles' => $authPayload['roles'],
                'permissions' => $authPayload['permissions'],
                'assignments' => $authPayload['assignments'],
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $authPayload = $this->buildAuthPayload($user->id);

        return response()->json([
            'success' => true,
            'message' => 'Data profil pengguna.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'is_active' => (bool) $user->is_active,
                    'must_change_password' => (bool) $user->must_change_password,
                ],
                'roles' => $authPayload['roles'],
                'permissions' => $authPayload['permissions'],
                'assignments' => $authPayload['assignments'],
            ],
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $user = $request->user();

        if (!Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi saat ini tidak sesuai.',
            ], 422);
        }

        if (Hash::check($validated['new_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
            ], 422);
        }

        DB::table('users')->where('id', $user->id)->update([
            'password' => Hash::make($validated['new_password']),
            'must_change_password' => false,
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diubah.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    private function buildAuthPayload(int $userId): array
    {
        $roles = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $userId)
            ->pluck('roles.name')
            ->all();

        $permissions = DB::table('user_roles')
            ->join('role_permissions', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->where('user_roles.user_id', $userId)
            ->distinct()
            ->pluck('permissions.name')
            ->all();

        $assignments = DB::table('user_village_assignments')
            ->where('user_id', $userId)
            ->select('id', 'village_id', 'scope_type', 'scope_id')
            ->get()
            ->all();

        return [
            'roles' => $roles,
            'permissions' => $permissions,
            'assignments' => $assignments,
        ];
    }
}
