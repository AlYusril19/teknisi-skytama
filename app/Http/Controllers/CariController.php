<?php

namespace App\Http\Controllers;

use App\Services\PencarianAdmin;
use Illuminate\Http\Request;

/** Pencarian data dari navbar admin (JSON). Izin tiap kelompok dicek di PencarianAdmin. */
class CariController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);

        return response()->json(['kelompok' => PencarianAdmin::cari((string) $request->input('q', ''))]);
    }
}
