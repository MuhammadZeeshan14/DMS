<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HelpController extends Controller
{
    // UI-REDESIGN START: help center api payload
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'product' => 'DMS Pro',
                'sections' => [
                    'documents' => 'Browse, search, preview, download, edit metadata, share, approve, archive, and version documents according to your permissions.',
                    'uploads' => 'Upload single files, batches, folders, and ZIP archives with required identifiers and metadata.',
                    'folders' => 'Organize documents with folder hierarchy, categories, visibility scopes, favorites, copy, move, and explicit access.',
                    'search' => 'Use basic, advanced, saved searches, active filters, and metadata filters to find documents quickly.',
                    'administration' => 'Admins can manage employees, roles, permissions, organization hierarchy, backups, reports, and audit activity.',
                ],
                'available_actions' => [
                    'upload_documents' => $user->hasPermission('upload_files'),
                    'manage_folders' => $user->hasPermission('manage_folders'),
                    'edit_metadata' => $user->hasPermission('edit_files'),
                    'approve_documents' => $user->hasPermission('approve_files'),
                    'view_reports' => $user->hasPermission('view_files'),
                    'administer_system' => $user->isAdmin(),
                ],
            ],
        ]);
    }
    // UI-REDESIGN END
}
