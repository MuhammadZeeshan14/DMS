<?php

namespace App\Http\Controllers;

use App\Models\ExternalDocumentLink;
use App\Models\File;
use App\Services\ExternalDocumentLinkService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ExternalDocumentLinkController extends Controller
{
    public function __construct(private ExternalDocumentLinkService $externalLinks) {}

    // UI-REDESIGN START: external document sharing web workflow
    public function store(Request $request, File $file)
    {
        $this->authorize('share', $file);

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'allow_download' => ['nullable', 'boolean'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $created = $this->externalLinks->create($file, $request->user(), $data);

        return back()->with('success', 'External link created: ' . $created['url']);
    }

    public function revoke(Request $request, ExternalDocumentLink $externalLink)
    {
        $externalLink->load('file');
        $this->authorize('share', $externalLink->file);
        abort_unless($request->user()->isAdmin() || (int) $externalLink->created_by === (int) $request->user()->id, 403);

        $this->externalLinks->revoke($externalLink);

        return back()->with('success', 'External link revoked.');
    }

    public function show(Request $request, string $token)
    {
        $link = $this->externalLinks->findByToken($token);
        abort_unless($link && $link->isUsable(), 404);

        if ($link->requiresPassword() && !$request->session()->get($this->sessionKey($link))) {
            return view('external-links.unlock', compact('link', 'token'));
        }

        return view('external-links.show', compact('link', 'token'));
    }

    public function unlock(Request $request, string $token)
    {
        $link = $this->externalLinks->findByToken($token);
        abort_unless($link && $link->isUsable(), 404);

        $data = $request->validate(['password' => ['required', 'string']]);
        if (!$link->password_hash || !Hash::check($data['password'], $link->password_hash)) {
            return back()->with('error', 'Incorrect link password.');
        }

        $request->session()->put($this->sessionKey($link), true);

        return redirect()->route('external-links.show', $token);
    }

    public function download(Request $request, string $token)
    {
        $link = $this->externalLinks->findByToken($token);
        abort_unless($link && $link->isUsable() && $link->allow_download, 404);
        if ($link->requiresPassword() && !$request->session()->get($this->sessionKey($link))) {
            return redirect()->route('external-links.show', $token)->with('error', 'Enter the link password first.');
        }

        $this->externalLinks->markAccessed($link);
        $disk = config('filesystems.default', 'local');
        abort_unless(Storage::disk($disk)->exists($link->file->file_path), 404);

        return Storage::disk($disk)->download($link->file->file_path, $link->file->name);
    }

    public function stream(Request $request, string $token)
    {
        $link = $this->externalLinks->findByToken($token);
        abort_unless($link && $link->isUsable(), 404);
        if ($link->requiresPassword() && !$request->session()->get($this->sessionKey($link))) {
            return redirect()->route('external-links.show', $token)->with('error', 'Enter the link password first.');
        }

        $disk = config('filesystems.default', 'local');
        abort_unless(Storage::disk($disk)->exists($link->file->file_path), 404);

        $this->externalLinks->markAccessed($link);

        return Storage::disk($disk)->response($link->file->file_path, $link->file->name, [
            'Content-Disposition' => 'inline; filename="' . addslashes($link->file->name) . '"',
        ]);
    }

    public function manage(Request $request)
    {
        abort_unless($request->user()->hasPermission('manage_permissions'), 403);

        $links = ExternalDocumentLink::query()
            ->with(['file.folder', 'creator:id,name'])
            ->whereHas('file', fn ($query) => $query->whereIn('id', UserDataScope::files($request->user())->select('files.id')))
            ->latest()
            ->paginate(20);
        $sidebarFolders = UserDataScope::rootFolders($request->user())->select('id', 'name', 'color')->limit(10)->get();

        return view('external-links.manage', compact('links', 'sidebarFolders'));
    }

    private function sessionKey(ExternalDocumentLink $link): string
    {
        return 'external_link_unlocked_' . $link->id;
    }
    // UI-REDESIGN END
}
