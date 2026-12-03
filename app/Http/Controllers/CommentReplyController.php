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

        $created = $api->reply($comment, $reply['body'], (bool) ($reply['spoiler'] ?? false));

        // Reload the thread the reply joined, from the last reply the fan already had, so the new
        // one shows up under them even in a long thread.
        return redirect()->route('posts.show', array_filter([
            'post' => $post,
            'thread' => $created['parent_id'] ?? $comment,
            'after' => $request->integer('after') ?: null,
            'show' => $request->boolean('show') ? 1 : null,
        ]));
    }
}
