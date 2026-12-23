<?php

namespace App\Http\Controllers\Seeker;

use App\Http\Controllers\Controller;
use App\Http\Requests\Seeker\CvUploadRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvController extends Controller
{
    /**
     * Show the CV upload page.
     */
    public function show(Request $request): View
    {
        return view('seeker.cv', ['cv' => $request->user()->cv]);
    }

    /**
     * Upload a new CV, replacing the previous one.
     */
    public function store(CvUploadRequest $request): RedirectResponse
    {
        $user = $request->user();
        $file = $request->file('cv');
        $existing = $user->cv()->first();

        $path = $file->store('cvs', 'local');

        if ($existing) {
            Storage::disk('local')->delete($existing->file_path);
        }

        $user->setRelation('cv', $user->cv()->updateOrCreate([], [
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
        ]));

        return redirect()->route('seeker.cv.show')
            ->with('success', $existing ? 'CV berhasil diganti.' : 'CV berhasil diunggah.');
    }

    /**
     * Delete the current CV.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $cv = $request->user()->cv;

        if (! $cv) {
            return redirect()->route('seeker.cv.show')->with('error', 'Belum ada CV yang diunggah.');
        }

        Storage::disk('local')->delete($cv->file_path);
        $cv->delete();

        return redirect()->route('seeker.cv.show')->with('success', 'CV berhasil dihapus.');
    }

    /**
     * Download the current CV.
     */
    public function download(Request $request): StreamedResponse|RedirectResponse
    {
        $cv = $request->user()->cv;

        if (! $cv || ! Storage::disk('local')->exists($cv->file_path)) {
            return redirect()->route('seeker.cv.show')->with('error', 'File CV tidak ditemukan.');
        }

        return Storage::disk('local')->download($cv->file_path, $cv->original_name);
    }
}
