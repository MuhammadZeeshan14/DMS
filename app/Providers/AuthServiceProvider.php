<?php
namespace App\Providers;

use App\Models\{File, Folder};
use App\Policies\{FilePolicy, FolderPolicy};
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        File::class   => FilePolicy::class,
        Folder::class => FolderPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();
    }
}
