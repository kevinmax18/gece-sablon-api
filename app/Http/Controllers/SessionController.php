<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    /** Daftar semua sesi perangkat (token Sanctum) milik pengguna yang sedang login. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $sessions = $user->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['id', 'name', 'last_used_at'])
            ->map(fn ($token) => [
                'id'           => $token->id,
                'device_name'  => $token->name,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'is_current'   => $currentTokenId !== null && (int) $token->id === (int) $currentTokenId,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data'    => $sessions,
        ]);
    }

    /** Cabut satu sesi milik sendiri selain sesi saat ini. Milik orang lain: 404. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $token = $user->tokens()->where('id', $id)->first();

        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi perangkat tidak ditemukan.',
            ], 404);
        }

        if ($currentTokenId !== null && (int) $token->id === (int) $currentTokenId) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat mencabut sesi perangkat saat ini.',
                'code'    => 'CANNOT_REVOKE_CURRENT_SESSION',
            ], 422);
        }

        $token->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sesi perangkat berhasil dicabut.',
        ]);
    }

    /** Cabut semua sesi milik sendiri selain sesi saat ini. */
    public function destroyOthers(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $query = $user->tokens();
        if ($currentTokenId !== null) {
            $query->whereKeyNot($currentTokenId);
        }

        $revokedCount = $query->delete();

        return response()->json([
            'success' => true,
            'message' => 'Semua sesi perangkat lain berhasil dicabut.',
            'data'    => [
                'revoked_count' => $revokedCount,
            ],
        ]);
    }
}
