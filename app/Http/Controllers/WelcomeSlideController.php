<?php

namespace App\Http\Controllers;

use App\Models\WelcomeSlide;
use App\Rules\NoHtml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WelcomeSlideController extends Controller
{
    private const MAX_ACTIVE_SLIDES = 6;

    /** Publik: daftar slide aktif, urut berdasarkan urutan menaik, maks 6. */
    public function index()
    {
        $slides = WelcomeSlide::where('aktif', true)
            ->orderBy('urutan')
            ->limit(self::MAX_ACTIVE_SLIDES)
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $slides,
        ]);
    }

    /** Admin & Owner: daftar semua slide (aktif maupun nonaktif). */
    public function staffIndex()
    {
        return response()->json([
            'success' => true,
            'data'    => WelcomeSlide::orderBy('urutan')->get(),
        ]);
    }

    /** Admin & Owner: tambah slide baru (multipart/form-data). */
    public function store(Request $request)
    {
        $this->normalizeBooleanInput($request, 'aktif');

        $data = $request->validate([
            'image' => 'bail|required|file|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:10240',
            'judul' => ['nullable', 'string', 'max:60', NoHtml::strict()],
            'aktif' => 'sometimes|boolean',
        ]);

        $aktif = array_key_exists('aktif', $data) ? (bool) $data['aktif'] : true;

        if ($aktif && WelcomeSlide::where('aktif', true)->count() >= self::MAX_ACTIVE_SLIDES) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 6 slide aktif sudah tercapai.',
                'code'    => 'MAX_ACTIVE_SLIDES_REACHED',
            ], 422);
        }

        $path = $request->file('image')->store('welcome_slides', 'public');
        $nextOrder = (int) WelcomeSlide::max('urutan') + 1;

        $slide = WelcomeSlide::create([
            'image_path' => $path,
            'judul'      => $data['judul'] ?? null,
            'urutan'     => $nextOrder,
            'aktif'      => $aktif,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Slide berhasil ditambahkan.',
            'data'    => $slide,
        ], 201);
    }

    /** Admin & Owner: ubah judul atau status aktif slide. */
    public function update(Request $request, WelcomeSlide $welcomeSlide)
    {
        $this->normalizeBooleanInput($request, 'aktif');

        $data = $request->validate([
            'judul' => ['sometimes', 'nullable', 'string', 'max:60', NoHtml::strict()],
            'aktif' => 'sometimes|boolean',
        ]);

        if (
            array_key_exists('aktif', $data)
            && (bool) $data['aktif'] === true
            && ! $welcomeSlide->aktif
            && WelcomeSlide::where('aktif', true)->count() >= self::MAX_ACTIVE_SLIDES
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 6 slide aktif sudah tercapai.',
                'code'    => 'MAX_ACTIVE_SLIDES_REACHED',
            ], 422);
        }

        $welcomeSlide->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Slide berhasil diperbarui.',
            'data'    => $welcomeSlide->fresh(),
        ]);
    }

    /** Admin & Owner: ubah urutan slide dalam satu transaksi. */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'slide_ids'   => 'required|array|min:1',
            'slide_ids.*' => 'required|distinct|integer|exists:welcome_slides,id',
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['slide_ids'] as $index => $slideId) {
                WelcomeSlide::where('id', $slideId)->update(['urutan' => $index + 1]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Urutan slide berhasil diperbarui.',
            'data'    => WelcomeSlide::orderBy('urutan')->get(),
        ]);
    }

    /** Admin & Owner: hapus slide beserta file gambarnya. */
    public function destroy(WelcomeSlide $welcomeSlide)
    {
        if ($welcomeSlide->image_path) {
            Storage::disk('public')->delete($welcomeSlide->image_path);
        }

        $welcomeSlide->delete();

        return response()->json([
            'success' => true,
            'message' => 'Slide berhasil dihapus',
        ]);
    }

    private function normalizeBooleanInput(Request $request, string $field): void
    {
        if ($request->has($field) && is_string($request->input($field))) {
            $parsed = filter_var($request->input($field), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $request->merge([$field => $parsed]);
            }
        }
    }
}
