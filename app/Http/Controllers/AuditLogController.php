<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

/** Audit log: hanya baca. Tidak ada rute ubah / hapus. */
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'aksi' => 'nullable|string|max:60',
            'user' => 'nullable|string|max:100',
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date',
        ]);

        $log = AuditLog::query()
            ->when($request->filled('aksi'), fn ($q) => $q->where('aksi', 'like', $request->input('aksi') . '%'))
            ->when($request->filled('user'), fn ($q) => $q->where('user_nama', 'like', '%' . $request->input('user') . '%'))
            ->when($request->filled('dari'), fn ($q) => $q->where('created_at', '>=', $request->date('dari')->startOfDay()))
            ->when($request->filled('sampai'), fn ($q) => $q->where('created_at', '<=', $request->date('sampai')->endOfDay()))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $daftarAksi = AuditLog::select('aksi')->distinct()->orderBy('aksi')->pluck('aksi');

        return view('admin.fsm.audit_log', compact('log', 'daftarAksi'));
    }
}
