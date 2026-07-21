<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DocumentComment;
use App\Models\File;
use Illuminate\Http\Request;

class DocumentCommentController extends Controller
{
    // UI-REDESIGN START: document viewer comment web actions
    public function store(Request $request, File $file)
    {
        $this->authorize('view', $file);

        $comment = $file->comments()->create($this->validated($request) + [
            'employee_id' => $request->user()->id,
        ]);
        ActivityLog::record('document_comment_create', $file, ['comment_id' => $comment->id, 'type' => $comment->type]);

        return back()->with('success', $comment->type === 'highlight' ? 'Highlight added.' : 'Comment added.');
    }

    public function destroy(Request $request, DocumentComment $comment)
    {
        $comment->load('file');
        $this->authorize('view', $comment->file);
        abort_unless($comment->employee_id === $request->user()->id || $request->user()->isAdmin(), 403);

        ActivityLog::record('document_comment_delete', $comment->file, ['comment_id' => $comment->id, 'type' => $comment->type]);
        $comment->delete();

        return back()->with('success', 'Comment removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['nullable', 'in:comment,highlight'],
            'page_number' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'selected_text' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:2000'],
        ]) + ['type' => 'comment'];
    }
    // UI-REDESIGN END
}
