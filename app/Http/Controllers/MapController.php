<?php

namespace App\Http\Controllers;

use App\Models\MiningZone;
use Illuminate\Contracts\View\View;

class MapController extends Controller
{
    public function index(): View
    {
        return view('map.index', [
            'zones' => MiningZone::query()->orderBy('name')->get(['id', 'name', 'category']),
        ]);
    }
}
