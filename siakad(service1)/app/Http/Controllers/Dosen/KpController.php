<?php

namespace App\Http\Controllers\Dosen;

use App\Http\Controllers\Controller;
use App\Models\KerjaPraktek;
use App\Models\LogbookKp;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KpController extends Controller
{
    public function __construct(private NotificationService $notificationService) {}

    public function index()
    {
        $dosen = Auth::user()->dosen;
        $kpList = KerjaPraktek::where('pembimbing_id', $dosen->id)
            ->with(['mahasiswa.user'])
            ->orderByRaw("FIELD(status, 'berlangsung', 'pengajuan', 'disetujui', 'selesai_kp', 'penyusunan_laporan', 'seminar', 'revisi', 'selesai', 'ditolak')")
            ->get();

        $pendingLogbook = LogbookKp::whereHas('kerjaPraktek', fn($q) => $q->where('pembimbing_id', $dosen->id))
            ->where('status', LogbookKp::STATUS_PENDING)
            ->count();

        return view('dosen.kp.index', compact('dosen', 'kpList', 'pendingLogbook'));
    }

    public function show(KerjaPraktek $kp)
    {
        $dosen = Auth::user()->dosen;
        if ($kp->pembimbing_id !== $dosen->id) abort(403);

        $kp->load(['mahasiswa.user', 'pembimbing.user', 'logbook']);

        return view('dosen.kp.show', compact('dosen', 'kp'));
    }

    public function reviewLogbook(Request $request, LogbookKp $logbook)
    {
        $dosen = Auth::user()->dosen;
        if ($logbook->kerjaPraktek->pembimbing_id !== $dosen->id) abort(403);

        $validated = $request->validate([
            'catatan_pembimbing' => 'nullable|string',
            'status' => 'required|in:disetujui,revisi',
        ]);

        $logbook->update($validated);
        if ($logbook->wasChanged(['status', 'catatan_pembimbing'])) {
            $this->notificationService->notifyLogbookReview($logbook);
        }

        return redirect()->back()->with('success', 'Logbook berhasil direview');
    }

    public function updateStatus(Request $request, KerjaPraktek $kp)
    {
        $dosen = Auth::user()->dosen;
        if ($kp->pembimbing_id !== $dosen->id) abort(403);

        $validated = $request->validate([
            'status' => 'required|in:' . implode(',', array_keys(KerjaPraktek::getStatusList())),
        ]);

        $kp->update(['status' => $validated['status']]);
        if ($kp->wasChanged('status')) {
            $this->notificationService->notifyKpStatus($kp);
        }

        return redirect()->back()->with('success', 'Status berhasil diupdate');
    }
}
