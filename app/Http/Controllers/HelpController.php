<?php

namespace App\Http\Controllers;

use App\Support\UserDataScope;
use Illuminate\Http\Request;

class HelpController extends Controller
{
    // UI-REDESIGN START: role-aware help center web page
    public function index(Request $request)
    {
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('help.index', [
            'sidebarFolders' => $sidebarFolders,
            'sections' => $this->sections(),
            'availableActions' => $this->availableActions($request),
        ]);
    }

    private function sections(): array
    {
        return [
            [
                'title' => 'Document workspace',
                'icon' => 'bi-folder2-open',
                'steps' => [
                    'Use Document library to browse folders and files you are allowed to see.',
                    'Use Search documents or Advanced Search to find documents by text, metadata, status, date, and owner.',
                    'Open a document preview to download, edit metadata, share, start approval, archive, or inspect versions when permitted.',
                ],
            ],
            [
                'title' => 'Upload and indexing',
                'icon' => 'bi-cloud-upload',
                'steps' => [
                    'Click Upload, choose single, multiple, folder, or ZIP upload, and complete required metadata.',
                    'Use a unique document identifier; the upload form can ask the server to generate or validate one.',
                    'After upload, files are scanned, text is extracted where supported, and searchable metadata is indexed.',
                ],
            ],
            [
                'title' => 'Folders, categories, and sharing',
                'icon' => 'bi-diagram-3',
                'steps' => [
                    'Create folders with a visibility scope that matches the audience for the content.',
                    'Assign optional categories to make browsing and reporting clearer.',
                    'Use explicit document or folder sharing when a private item needs controlled access.',
                ],
            ],
            [
                'title' => 'Approvals and versions',
                'icon' => 'bi-check2-square',
                'steps' => [
                    'Submit documents for approval from preview when a reviewer decision is required.',
                    'Reviewers use Workflow Inbox to approve or reject pending requests.',
                    'Use check-out/check-in for controlled revisions; older versions remain available from preview.',
                ],
            ],
            [
                'title' => 'Administration',
                'icon' => 'bi-shield-lock',
                'steps' => [
                    'Admins manage employees, pending registrations, roles, permissions, and organization hierarchy.',
                    'Reports summarize visible document activity, status, categories, and contributors.',
                    'Backups let admins create portable packages and validate restore files before applying them.',
                ],
            ],
        ];
    }

    private function availableActions(Request $request): array
    {
        $user = $request->user();

        return [
            'upload_documents' => $user->hasPermission('upload_files'),
            'manage_folders' => $user->hasPermission('manage_folders'),
            'edit_metadata' => $user->hasPermission('edit_files'),
            'approve_documents' => $user->hasPermission('approve_files'),
            'view_reports' => $user->hasPermission('view_files'),
            'administer_system' => $user->isAdmin(),
        ];
    }
    // UI-REDESIGN END
}
