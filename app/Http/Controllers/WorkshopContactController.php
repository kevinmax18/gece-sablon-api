<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkshopSetting;
use App\Rules\InvalidPhone;
use App\Rules\NoHtml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkshopContactController extends Controller
{
    private const KEYS = [
        'nama_workshop',
        'no_whatsapp',
        'alamat',
        'jam_operasional',
        'email',
        'tautan_peta',
        'instagram',
    ];

    /** Publik: baca info kontak workshop. */
    public function show()
    {
        return response()->json([
            'success' => true,
            'data'    => $this->payload(),
        ]);
    }

    /** Admin & Owner: perbarui info kontak workshop. */
    public function update(Request $request)
    {
        if ($request->has('no_whatsapp')) {
            $request->merge([
                'no_whatsapp' => InvalidPhone::normalize((string) $request->input('no_whatsapp')),
            ]);
        }

        $data = $request->validate([
            'nama_workshop'   => ['required', 'string', 'max:100', NoHtml::strict()],
            'no_whatsapp'     => ['required', 'string', 'regex:/^0[0-9]{9,13}$/'],
            'alamat'          => ['required', 'string', 'max:255', NoHtml::longText()],
            'jam_operasional' => ['required', 'string', 'max:100', NoHtml::longText()],
            'email'           => 'nullable|email|max:150',
            'tautan_peta'     => 'nullable|url|max:255',
            'instagram'       => ['nullable', 'string', 'max:60', NoHtml::strict()],
        ]);

        $normalizedWa = $data['no_whatsapp'];
        $inUseByCustomer = User::where('role', 'customer')
            ->get(['phone'])
            ->contains(fn (User $u) => InvalidPhone::normalize($u->phone) === $normalizedWa);

        if ($inUseByCustomer) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp ini sedang digunakan oleh akun pelanggan.',
                'code'    => 'PHONE_IN_USE_BY_ACCOUNT',
                'errors'  => [
                    'no_whatsapp' => ['Nomor WhatsApp ini sedang digunakan oleh akun pelanggan.'],
                ],
            ], 422);
        }

        DB::transaction(function () use ($data) {
            foreach (self::KEYS as $key) {
                WorkshopSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $data[$key] ?? null]
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Info kontak workshop berhasil diperbarui.',
            'data'    => $this->payload(),
        ]);
    }

    private function payload(): array
    {
        $stored = WorkshopSetting::whereIn('key', self::KEYS)->pluck('value', 'key');
        $result = [];

        foreach (self::KEYS as $key) {
            $result[$key] = $stored->get($key);
        }

        return $result;
    }
}
