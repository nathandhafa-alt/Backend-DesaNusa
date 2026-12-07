<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('notifications')
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        $notifications = $rows->map(function ($row) {
            $data = json_decode($row->data, true);

            return [
                'id' => (string) $row->id,
                'title' => (string) ($data['title'] ?? 'Notifikasi'),
                'message' => (string) ($data['message'] ?? ''),
                'link' => $data['link'] ?? null,
                'created_at' => $row->created_at,
                'read' => $row->read_at !== null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $notifications,
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $updated = DB::table('notifications')
            ->where('id', $id)
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        if ($updated === 0 && !DB::table('notifications')
            ->where('id', $id)
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->exists()) {
            return response()->json(['success' => false, 'message' => 'Notifikasi tidak ditemukan.'], 404);
        }

        return response()->json(['success' => true, 'message' => 'Notifikasi ditandai telah dibaca.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        DB::table('notifications')
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['success' => true, 'message' => 'Semua notifikasi telah dibaca.']);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $deleted = DB::table('notifications')
            ->where('id', $id)
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['success' => false, 'message' => 'Notifikasi tidak ditemukan.'], 404);
        }

        return response()->json(['success' => true, 'message' => 'Notifikasi dihapus.']);
    }
}
