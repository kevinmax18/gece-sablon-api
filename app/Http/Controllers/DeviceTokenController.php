<?php

namespace App\Http\Controllers;

use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token'    => ['required', 'string', 'max:512'],
            'platform' => ['required', 'string', 'in:android'],
        ]);

        $userId = $request->user()->id;

        DB::transaction(function () use ($userId, $data) {
            DeviceToken::updateOrCreate(
                ['token' => $data['token']],
                [
                    'user_id'      => $userId,
                    'platform'     => $data['platform'],
                    'last_used_at' => now(),
                ]
            );

            $staleIds = DeviceToken::where('user_id', $userId)
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->skip(DeviceToken::MAX_PER_USER)
                ->take(PHP_INT_MAX)
                ->pluck('id');

            if ($staleIds->isNotEmpty()) {
                DeviceToken::whereIn('id', $staleIds)->delete();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Token perangkat disimpan.',
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        DeviceToken::where('user_id', $request->user()->id)
            ->where('token', $data['token'])
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Token perangkat dihapus.',
        ]);
    }
}
