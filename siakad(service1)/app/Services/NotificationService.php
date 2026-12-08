<?php

namespace App\Services;

use App\Jobs\SendTelegramNotification;
use App\Models\JadwalKuliah;
use App\Models\Kelas;
use App\Models\KerjaPraktek;
use App\Models\LogbookKp;
use App\Models\Mahasiswa;
use App\Models\Krs;
use App\Models\BimbinganSkripsi;
use App\Models\Notification;
use App\Models\Skripsi;
use App\Models\Tugas;
use App\Models\TugasSubmission;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationService
{
    /**
     * Kirim notifikasi ke user
     */
    public function send(User $user, string $type, string $title, string $message, array $data = []): Notification
    {
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
        ]);

        if ($user->hasTelegramChatId()) {
            $telegramMessage = "{$title}\n\n{$message}";

            SendTelegramNotification::dispatch(
                (string) $user->telegram_chat_id,
                $telegramMessage,
            )->afterCommit();
        }

        return $notification;
    }

    /**
     * Kirim notifikasi ke banyak user
     */
    public function sendToMany(Collection $users, string $type, string $title, string $message, array $data = []): int
    {
        $count = 0;
        foreach ($users as $user) {
            $this->send($user, $type, $title, $message, $data);
            $count++;
        }

        return $count;
    }

    /**
     * Kirim notifikasi perubahan jadwal ke semua mahasiswa di kelas
     */
    public function notifyJadwalChange(Kelas $kelas, JadwalKuliah $jadwal, array $changes): int
    {
        // Get all students enrolled in this class (via KRS)
        $mahasiswaList = $kelas->krsDetail()
            ->with('krs.mahasiswa.user')
            ->get()
            ->pluck('krs.mahasiswa.user')
            ->filter();

        if ($mahasiswaList->isEmpty()) {
            return 0;
        }

        // Build change description
        $changeDesc = [];
        if (isset($changes['hari'])) {
            $changeDesc[] = "Hari: {$changes['hari']['old']} → {$changes['hari']['new']}";
        }
        if (isset($changes['jam'])) {
            $changeDesc[] = "Jam: {$changes['jam']['old']} → {$changes['jam']['new']}";
        }
        if (isset($changes['ruangan'])) {
            $changeDesc[] = "Ruangan: {$changes['ruangan']['old']} → {$changes['ruangan']['new']}";
        }

        $title = "Perubahan Jadwal: {$kelas->mataKuliah->nama_mk}";
        $message = "Jadwal kelas {$kelas->nama_kelas} telah diubah.\n".implode("\n", $changeDesc);

        $data = [
            'kelas_id' => $kelas->id,
            'jadwal_id' => $jadwal->id,
            'mata_kuliah' => $kelas->mataKuliah->nama_mk,
            'changes' => $changes,
        ];

        return $this->sendToMany($mahasiswaList, Notification::TYPE_JADWAL_CHANGE, $title, $message, $data);
    }

    public function notifyKrsStatus(Krs $krs): Notification
    {
        $krs->loadMissing('mahasiswa.user');

        $approved = $krs->status === 'approved';
        $title = $approved ? 'KRS Disetujui' : 'KRS Ditolak';
        $message = $approved
            ? 'Pengajuan KRS Anda telah disetujui.'
            : 'Pengajuan KRS Anda ditolak.'.($krs->catatan ? "\nCatatan: {$krs->catatan}" : '');

        return $this->send(
            $krs->mahasiswa->user,
            $approved ? Notification::TYPE_KRS_APPROVED : Notification::TYPE_KRS_REJECTED,
            $title,
            $message,
            ['krs_id' => $krs->id, 'status' => $krs->status],
        );
    }

    public function notifyPresensiStatus(User $user, string $mataKuliah, int $pertemuan, string $status): Notification
    {
        return $this->send(
            $user,
            Notification::TYPE_PRESENSI_WARNING,
            'Presensi Diperbarui',
            "Presensi {$mataKuliah} pertemuan {$pertemuan} tercatat: {$status}.",
            ['mata_kuliah' => $mataKuliah, 'pertemuan' => $pertemuan, 'status' => $status],
        );
    }

    public function notifyTaskPublished(Tugas $tugas): int
    {
        $tugas->loadMissing('kelas.mataKuliah');
        $mahasiswaList = Mahasiswa::whereHas('krs', function ($query) use ($tugas) {
            $query->where('status', 'approved')
                ->whereHas('krsDetail', fn ($detailQuery) => $detailQuery->where('kelas_id', $tugas->kelas_id));
        })->with('user')->get()->pluck('user')->filter();

        return $this->sendToMany(
            $mahasiswaList,
            Notification::TYPE_TUGAS_UPDATED,
            'Tugas Baru',
            "Tugas {$tugas->judul} untuk {$tugas->kelas->mataKuliah->nama_mk} telah ditambahkan. Tenggat: {$tugas->deadline->format('d/m/Y H:i')}.",
            ['tugas_id' => $tugas->id, 'kelas_id' => $tugas->kelas_id],
        );
    }

    public function notifyTaskSubmission(TugasSubmission $submission): ?Notification
    {
        $submission->loadMissing('tugas.kelas.dosen.user', 'mahasiswa.user');
        $teacher = $submission->tugas->kelas->dosen->user ?? null;

        if (! $teacher) {
            return null;
        }

        return $this->send(
            $teacher,
            Notification::TYPE_TUGAS_SUBMISSION,
            'Tugas Dikumpulkan',
            "Ada pengumpulan baru untuk tugas {$submission->tugas->judul}.",
            ['tugas_id' => $submission->tugas_id, 'submission_id' => $submission->id],
        );
    }

    public function notifyTaskGraded(TugasSubmission $submission): Notification
    {
        $submission->loadMissing('tugas.kelas.mataKuliah', 'mahasiswa.user');

        return $this->send(
            $submission->mahasiswa->user,
            Notification::TYPE_TUGAS_UPDATED,
            'Tugas Dinilai',
            "Tugas {$submission->tugas->judul} untuk {$submission->tugas->kelas->mataKuliah->nama_mk} telah dinilai.",
            ['tugas_id' => $submission->tugas_id, 'submission_id' => $submission->id, 'nilai' => $submission->nilai],
        );
    }

    public function notifySkripsiStatus(Skripsi $skripsi): Notification
    {
        $skripsi->loadMissing('mahasiswa.user');

        return $this->send(
            $skripsi->mahasiswa->user,
            Notification::TYPE_SKRIPSI_UPDATED,
            'Status Skripsi Diperbarui',
            "Status skripsi \"{$skripsi->judul}\" berubah menjadi {$skripsi->status_label}.",
            ['skripsi_id' => $skripsi->id, 'status' => $skripsi->status],
        );
    }

    public function notifyKpStatus(KerjaPraktek $kp): Notification
    {
        $kp->loadMissing('mahasiswa.user');

        return $this->send(
            $kp->mahasiswa->user,
            Notification::TYPE_KP_UPDATED,
            'Status Kerja Praktik Diperbarui',
            "Status kerja praktik Anda berubah menjadi {$kp->status_label}.",
            ['kerja_praktek_id' => $kp->id, 'status' => $kp->status],
        );
    }

    public function notifyBimbinganReview(BimbinganSkripsi $bimbingan): Notification
    {
        $bimbingan->loadMissing('skripsi.mahasiswa.user');

        return $this->send(
            $bimbingan->skripsi->mahasiswa->user,
            Notification::TYPE_BIMBINGAN_UPDATED,
            'Review Bimbingan Skripsi',
            "Catatan bimbingan Anda berstatus {$bimbingan->status_label}.",
            ['bimbingan_id' => $bimbingan->id, 'status' => $bimbingan->status],
        );
    }

    public function notifyLogbookReview(LogbookKp $logbook): Notification
    {
        $logbook->loadMissing('kerjaPraktek.mahasiswa.user');

        return $this->send(
            $logbook->kerjaPraktek->mahasiswa->user,
            Notification::TYPE_KP_UPDATED,
            'Logbook Kerja Praktik Direview',
            "Logbook tanggal {$logbook->tanggal->format('d/m/Y')} berstatus {$logbook->status_label}.",
            ['logbook_id' => $logbook->id, 'status' => $logbook->status],
        );
    }

    public function notifyBimbinganRequested(BimbinganSkripsi $bimbingan): ?Notification
    {
        $bimbingan->loadMissing('dosen.user');
        $teacher = $bimbingan->dosen->user ?? null;

        if (! $teacher) {
            return null;
        }

        return $this->send(
            $teacher,
            Notification::TYPE_BIMBINGAN_UPDATED,
            'Permintaan Bimbingan Skripsi',
            'Ada catatan bimbingan mahasiswa yang menunggu review.',
            ['bimbingan_id' => $bimbingan->id],
        );
    }

    public function notifyLogbookSubmitted(LogbookKp $logbook): ?Notification
    {
        $logbook->loadMissing('kerjaPraktek.pembimbing.user');
        $teacher = $logbook->kerjaPraktek->pembimbing->user ?? null;

        if (! $teacher) {
            return null;
        }

        return $this->send(
            $teacher,
            Notification::TYPE_KP_UPDATED,
            'Logbook Kerja Praktik Baru',
            'Ada logbook kerja praktik yang menunggu review.',
            ['logbook_id' => $logbook->id],
        );
    }

    public function notifyAccountUpdated(User $user, array $fields): Notification
    {
        $changed = implode(', ', $fields);

        return $this->send(
            $user,
            Notification::TYPE_ACCOUNT_UPDATED,
            'Akun SIAKAD Diperbarui',
            "Informasi akun berikut berubah: {$changed}. Jika bukan Anda, hubungi administrator.",
            ['fields' => $fields],
        );
    }

    /**
     * Get notifikasi untuk user
     */
    public function getForUser(User $user, int $limit = 20): Collection
    {
        return Notification::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * Get jumlah notifikasi belum dibaca
     */
    public function getUnreadCount(User $user): int
    {
        return Notification::where('user_id', $user->id)
            ->unread()
            ->count();
    }

    /**
     * Tandai semua notifikasi sebagai dibaca
     */
    public function markAllAsRead(User $user): int
    {
        return Notification::where('user_id', $user->id)
            ->unread()
            ->update(['read_at' => now()]);
    }

    /**
     * Tandai satu notifikasi sebagai dibaca
     */
    public function markAsRead(Notification $notification): void
    {
        $notification->markAsRead();
    }
}
