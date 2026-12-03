<?php

namespace App\Http\Controllers;

use App\Services\KomaApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SeriesController extends Controller
{
    /**
     * Browse: one of the lists, narrowed by type, origin, genre or letter, 24 at a time. "More"
     * appends the next page. Each value is checked against the menu the API publishes; anything
     * else is dropped, so an old link shows the unfiltered list instead of an error.
     */
    public function index(Request $request, KomaApi $api): Response
    {
        $menu = $api->browseMenu();
        $values = fn (array $options) => array_column($options, 'value');
        $rules = [
            'sort' => [Rule::in(['popular', 'newest', 'added', 'title'])],
            'status' => [Rule::in($values($menu['statuses']))],
            'format' => [Rule::in($values($menu['formats']))],
            'origin' => [Rule::in($values($menu['origins']))],
            'genre' => [Rule::in($menu['genres'])],
            'letter' => ['regex:/^[a-z0]$/'],
            'q' => ['string', 'max:100'],
        ];
        $input = array_filter(
            $request->only(array_keys($rules)),
            fn (mixed $value) => is_string($value) && trim($value) !== '',
        );
        // As the API reads them: a long search is cut rather than dropped, and `M` is `m`.
        if (isset($input['q'])) {
            $input['q'] = mb_substr(trim($input['q']), 0, 100);
        }
        if (isset($input['letter'])) {
            $input['letter'] = strtolower($input['letter']);
        }
        $filters = array_map('trim', Validator::make($input, $rules)->valid());
        $page = max(1, min(200, (int) $request->query('page', '1')));

        $result = $api->browseSeries($filters, $page);

        return Inertia::render('series/Index', [
            'filters' => $result['filters'],
            'letters' => $result['letters'],
            'menu' => $menu,
            'series' => Inertia::merge($result['data']),
            'page' => $result['page'],
            'hasMore' => $result['has_more'],
        ]);
    }

    public function show(string $slug, KomaApi $api): Response
    {
        return Inertia::render('series/Show', $api->series($slug));
    }
}
