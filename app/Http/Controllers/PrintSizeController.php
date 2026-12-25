<?php

namespace App\Http\Controllers;

use App\Http\Requests\PrintSizeRequest;
use App\Models\PrintSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrintSizeController extends Controller
{
    /** Semua peran login: daftar ukuran sablon aktif, urut berdasarkan urutan. */
    public function index()
    {
        $sizes = PrintSize::where('aktif', true)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $sizes,
        ]);
    }

    /** Owner: daftar semua ukuran sablon (aktif dan nonaktif). */
    public function ownerIndex()
    {
        $sizes = PrintSize::orderBy('urutan')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $sizes,
        ]);
    }

    /** Owner: tambah ukuran sablon baru. */
    public function store(PrintSizeRequest $request)
    {
        $data = $request->validated();
        $nextOrder = (int) PrintSize::max('urutan') + 1;

        $printSize = PrintSize::create([
            'nama'       => $data['nama'],
            'keterangan' => $data['keterangan'] ?? null,
            'urutan'     => $nextOrder,
            'aktif'      => array_key_exists('aktif', $data) ? (bool) $data['aktif'] : true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ukuran sablon berhasil ditambahkan.',
            'data'    => $printSize,
        ], 201);
    }

    /** Owner: ubah ukuran sablon. */
    public function update(PrintSizeRequest $request, PrintSize $printSize)
    {
        $data = $request->validated();

        $result = DB::transaction(function () use ($request, $data, $printSize) {
            $locked = PrintSize::whereKey($printSize->id)->lockForUpdate()->firstOrFail();

            if (
                array_key_exists('aktif', $data)
                && (bool) $data['aktif'] === false
                && $locked->aktif
                && PrintSize::where('aktif', true)->where('id', '!=', $locked->id)->count() === 0
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimal harus ada satu ukuran sablon aktif.',
                    'code'    => 'LAST_ACTIVE_PRINT_SIZE',
                ], 422);
            }

            $payload = ['nama' => $data['nama']];
            if ($request->exists('keterangan')) {
                $payload['keterangan'] = $data['keterangan'] ?? null;
            }
            if (array_key_exists('aktif', $data)) {
                $payload['aktif'] = (bool) $data['aktif'];
            }

            $locked->update($payload);

            return response()->json([
                'success' => true,
                'message' => 'Ukuran sablon berhasil diperbarui.',
                'data'    => $locked->fresh(),
            ]);
        });

        return $result;
    }

    /** Owner: hapus ukuran sablon (pesanan lama tetap menyimpan salinan). */
    public function destroy(PrintSize $printSize)
    {
        $result = DB::transaction(function () use ($printSize) {
            $locked = PrintSize::whereKey($printSize->id)->lockForUpdate()->firstOrFail();

            if (
                $locked->aktif
                && PrintSize::where('aktif', true)->where('id', '!=', $locked->id)->count() === 0
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimal harus ada satu ukuran sablon aktif.',
                    'code'    => 'LAST_ACTIVE_PRINT_SIZE',
                ], 422);
            }

            $locked->delete();

            return response()->json([
                'success' => true,
                'message' => 'Ukuran sablon berhasil dihapus.',
            ]);
        });

        return $result;
    }

    /** Owner: ubah urutan ukuran sablon dalam satu transaksi. */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'required|distinct|integer|exists:print_sizes,id',
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $index => $id) {
                PrintSize::where('id', $id)->update(['urutan' => $index + 1]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Urutan ukuran sablon berhasil diperbarui.',
            'data'    => PrintSize::orderBy('urutan')->orderBy('id')->get(),
        ]);
    }
}
