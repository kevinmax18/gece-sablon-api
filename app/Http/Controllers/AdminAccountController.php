<?php

namespace App\Http\Controllers;

use App\Mail\PasswordChangedMail;
use App\Models\User;
use App\Rules\InvalidPhone;
use App\Rules\NoHtml;
use App\Rules\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Kelola akun Admin: HANYA Owner. Hanya menyentuh akun ber-role admin. */
class AdminAccountController extends Controller
{
    public function index()
    {
        return response()->json(['success' => true, 'data' => User::where('role', 'admin')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email', ''))),
            'phone' => is_string($request->input('phone'))
                ? InvalidPhone::normalize($request->input('phone'))
                : $request->input('phone'),
        ]);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100', NoHtml::strict()],
            'email'    => 'required|email|max:150|unique:users,email',
            'phone'    => ['required', 'string', 'max:20', new InvalidPhone(), 'unique:users,phone'],
            'password' => ['required', 'string', new StrongPassword($request->input('email'))],
        ]);

        $admin = new User($data);
        $admin->role = 'admin';
        $admin->is_active = true;
        $admin->save();

        return response()->json(['success' => true, 'message' => 'Akun admin dibuat.', 'data' => $admin], 201);
    }

    public function update(Request $request, int $id)
    {
        $admin = User::where('role', 'admin')->findOrFail($id);

        if ($request->has('phone') && is_string($request->input('phone'))) {
            $request->merge([
                'phone' => InvalidPhone::normalize($request->input('phone')),
            ]);
        }

        $data = $request->validate([
            'name'      => ['sometimes', 'string', 'max:100', NoHtml::strict()],
            'phone'     => ['sometimes', 'string', 'max:20', new InvalidPhone(), 'unique:users,phone,'.$admin->id],
            'password'  => ['sometimes', 'string', new StrongPassword($admin->email)],
            'is_active' => 'sometimes|boolean',
        ]);

        $admin->fill(collect($data)->only(['name', 'phone', 'password'])->all());
        if (array_key_exists('is_active', $data)) {
            $admin->is_active = (bool) $data['is_active'];
        }
        $admin->save();

        $passwordChanged = array_key_exists('password', $data);

        if (! $admin->is_active || $passwordChanged) {
            $admin->tokens()->delete();
        }

        if (! $admin->is_active) {
            $admin->deviceTokens()->delete();
        }

        if ($passwordChanged) {
            try {
                Mail::to($admin->email)->send(new PasswordChangedMail($admin->role, true));
            } catch (\Throwable) {
                // Kegagalan kirim email pemberitahuan tidak membatalkan perubahan kata sandi.
            }
        }

        return response()->json(['success' => true, 'message' => 'Akun admin diperbarui.', 'data' => $admin]);
    }

    public function destroy(int $id)
    {
        User::where('role', 'admin')->findOrFail($id)->delete();

        return response()->json(['success' => true, 'message' => 'Akun admin dihapus.']);
    }
}
