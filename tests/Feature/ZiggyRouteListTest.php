<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * config/ziggy.php whitelists the route names shipped to the browser. A
 * route() call in the frontend to a name outside that list throws at render
 * time — in SSR that blanks the whole page — so the list has to follow the
 * code.
 */
class ZiggyRouteListTest extends TestCase
{
    public function test_every_route_name_used_in_the_frontend_is_shipped(): void
    {
        $used = [];
        $files = Finder::create()->files()->in(resource_path('js'))->name(['*.vue', '*.js']);
        foreach ($files as $file) {
            preg_match_all("/(?<![\\w.])route\\('([\\w.-]+)'/", $file->getContents(), $matches);
            $used = [...$used, ...$matches[1]];
        }
        $used = array_values(array_unique($used));
        sort($used);

        $this->assertNotEmpty($used);
        $this->assertSame([], array_values(array_diff($used, config('ziggy.only'))), 'Add these to ziggy.only');
    }

    public function test_every_shipped_name_is_a_real_route(): void
    {
        foreach (config('ziggy.only') as $name) {
            $this->assertTrue(Route::has($name), "ziggy.only lists unknown route {$name}");
        }
    }
}
