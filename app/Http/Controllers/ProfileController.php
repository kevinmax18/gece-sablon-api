<?php

namespace App\Http\Controllers;

use App\Models\WorkshopSetting;
use App\Rules\InvalidPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->merge([
            'phone' => is_string($request->input('phone'))
                ? InvalidPhone::normalize($request->input('phone'))
                : $request->input('phone'),
        ]);

        $data = $request->validate([
            'name'  => [
                'required',
                'string',
                'min:2',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && strip_tags($value) !== $value) {
                        $fail('Nama tidak boleh mengandung tag HTML.');
                    }
                },
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
                new InvalidPhone(),
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
        ]);

        if ($user->role === 'customer') {
            $workshopWhatsapp = WorkshopSetting::normalizedWhatsapp();
            if ($workshopWhatsapp !== null && $data['phone'] === $workshopWhatsapp) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor HP ini tidak dapat digunakan untuk akun pelanggan.',
                    'code'    => 'PHONE_RESERVED',
                    'errors'  => [
                        'phone' => ['Nomor HP ini tidak dapat digunakan untuk akun pelanggan.'],
                    ],
                ], 422);
            }
        }

        $user->forceFill([
            'name'  => trim($data['name']),
            'phone' => $data['phone'],
        ])->save();

        return $this->profileResponse($user);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'bail|required|file|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:5120',
        ]);

        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $path = $request->file('image')->store('avatars', 'public');
        $user->avatar_path = $path;
        $user->save();

        return $this->profileResponse($user);
    }

    public function destroyAvatar(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->avatar_path = null;
            $user->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Foto profil berhasil dihapus.',
        ]);
    }

    private function profileResponse($user): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => [
                'id'          => $user->id,
                'name'        => $user->name,
                'email'       => $user->email,
                'phone'       => $user->phone,
                'role'        => $user->role,
                'avatar_path' => $user->avatar_path,
            ],
        ]);
    }
}
