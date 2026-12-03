<?php

namespace App\Http\Controllers;

use App\Services\KomaApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Replying in a comment's thread. A reply to a reply joins the same thread on the server. */
class CommentReplyController extends Controller
{
    public function store(Request $request, int $post, int $comment, KomaApi $api): RedirectResponse
    {
        $reply = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'spoiler' => ['boolean'],
        ]);

        $api->reply($comment, $reply['body'], (bool) ($reply['spoiler'] ?? false));

        return CommentController::backToPost($request, $post);
    }
}
