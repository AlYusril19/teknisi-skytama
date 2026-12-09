<?php

namespace App\Http\Controllers;

use App\Models\RekeningUser;
use App\Models\UserApi;
use App\Services\Audit;
use App\Services\HakAkses;
use App\Services\PusatNotifikasi;
use Illuminate\Http\Request;

/**
 * Tab "Rekening" di profil (portal teknisi & admin): rekening penerima pencairan reimburse, diisi sendiri.
 * Setiap perubahan masuk audit log (nomor disamarkan) dan pemilik akun diberi tahu, untuk antisipasi akun disalahgunakan.
 */
class RekeningUserController extends Controller
{
    public function simpan(Request $request)
    {
        $userId = (int) session('user_id');
        $portal = HakAkses::portal(session('user_role'));
        abort_unless($userId && in_array($portal, ['teknisi', 'admin'], true), 403);

        $data = $request->validate([
            'nama_bank' => 'required|string|max:60',
            'nomor_rekening' => ['required', 'string', 'max:40', 'regex:/^[0-9][0-9\s.\-]{3,38}[0-9]$/'],
            'atas_nama' => 'required|string|max:100',
        ], [
            'nama_bank.required' => 'Isi nama bank atau e-wallet.',
            'nomor_rekening.required' => 'Isi nomor rekening / nomor e-wallet.',
            'nomor_rekening.regex' => 'Nomor rekening hanya angka (boleh dipisah spasi atau tanda -), minimal 5 digit.',
            'atas_nama.required' => 'Isi nama pemilik rekening.',
        ]);
        $baru = [
            'nama_bank' => trim(preg_replace('/\s+/', ' ', $data['nama_bank'])),
            'nomor_rekening' => preg_replace('/\D/', '', $data['nomor_rekening']),
            'atas_nama' => trim(preg_replace('/\s+/', ' ', $data['atas_nama'])),
        ];

        $rekening = RekeningUser::milik($userId);
        $sebelum = $rekening?->ringkasAman();
        if ($rekening && $rekening->nama_bank === $baru['nama_bank'] && $rekening->nomor_rekening === $baru['nomor_rekening']
            && $rekening->atas_nama === $baru['atas_nama']) {
            return $this->kembali($portal)->with('success', 'Tidak ada perubahan rekening.');
        }

        $rekening ??= new RekeningUser(['user_id' => $userId]);
        $rekening->fill($baru + ['diubah_at' => now()])->save();

        Audit::catat($sebelum ? 'rekening_user.ubah' : 'rekening_user.isi', $rekening, null,
            ($sebelum ? 'Ubah' : 'Isi') . ' rekening pencairan: ' . $rekening->label(), $sebelum, $rekening->ringkasAman());
        $this->beriTahu($userId, $rekening, (bool) $sebelum);

        return $this->kembali($portal)->with('success', 'Rekening disimpan.');
    }

    private function kembali(string $portal)
    {
        return redirect()->to(route($portal . '.create') . '?menu=rekening');
    }

    /** Pemberitahuan ke pemilik akun: lewat Telegram (otomatis tercatat di pusat notifikasi) atau langsung ke pusat notifikasi. */
    private function beriTahu(int $userId, RekeningUser $rekening, bool $diubah): void
    {
        $judul = $diubah ? 'Rekening Anda diubah' : 'Rekening Anda disimpan';
        $isi = $judul . ': ' . $rekening->label() . ' (' . now()->translatedFormat('d M Y H:i') . ').'
            . "\nBila bukan Anda yang mengubah, segera hubungi admin dan ganti password.";
        $chatId = trim((string) (UserApi::getUserById($userId)['id_telegram'] ?? ''));
        if ($chatId !== '') {
            sendMessage($isi, $chatId, $userId);

            return;
        }
        PusatNotifikasi::catat([$userId], 'rekening', $judul, $isi, route(HakAkses::portal(session('user_role')) . '.create') . '?menu=rekening');
    }
}
