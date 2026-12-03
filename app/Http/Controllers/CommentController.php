<?php

namespace App\Http\Controllers;

use App\Services\KomaApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Commenting under a post and deleting comments. The API decides what is valid; this checks the obvious first. */
class CommentController extends Controller
{
    public function store(Request $request, int $post, KomaApi $api): RedirectResponse
    {
        $comment = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'spoiler' => ['boolean'],
        ]);

        $api->comment($post, $comment['body'], (bool) ($comment['spoiler'] ?? false));

        return self::backToPost($request, $post);
    }

    public function destroy(Request $request, int $post, int $comment, KomaApi $api): RedirectResponse
    {
        $api->deleteComment($comment);

        return self::backToPost($request, $post);
    }

    /** The post again, still uncovered if the fan had chosen to read its spoilers. */
    public static function backToPost(Request $request, int $post): RedirectResponse
    {
        return redirect()->route('posts.show', array_filter([
            'post' => $post,
            'show' => $request->boolean('show') ? 1 : null,
        ]));
    }
}
