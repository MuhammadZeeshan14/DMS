<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchRouteRemovalTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: standalone search route removal regression coverage
    public function test_standalone_search_pages_are_removed(): void
    {
        $this->seed();
        $user = Employee::where('email', 'admin@dms.local')->firstOrFail();

        $this->actingAs($user, 'sanctum')->get('/search')->assertNotFound();
        $this->actingAs($user, 'sanctum')->get('/search/advanced')->assertNotFound();
        $this->actingAs($user, 'sanctum')->get('/search/saved')->assertNotFound();
    }
    // UI-REDESIGN END
}
