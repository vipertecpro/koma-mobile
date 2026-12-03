<?php

namespace App\Http\Controllers;

use App\Services\KomaApi;
use Inertia\Inertia;
use Inertia\Response;

class SeriesController extends Controller
{
    public function show(string $slug, KomaApi $api): Response
    {
        return Inertia::render('series/Show', $api->series($slug));
    }
}
