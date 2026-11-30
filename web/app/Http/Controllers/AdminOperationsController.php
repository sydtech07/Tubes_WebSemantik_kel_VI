<?php

namespace App\Http\Controllers;

use App\Services\AdminDataset;
use Throwable;

class AdminOperationsController extends Controller
{
    public function dataset(AdminDataset $dataset)
    {
        $status = null;
        try { $status = $dataset->status(); } catch (Throwable $e) { report($e); }
        return view('admin.dataset', ['status' => $status, 'loaded' => $dataset->metadata('dataset_load'), 'synced' => $dataset->metadata('tmdb_sync')]);
    }

}
