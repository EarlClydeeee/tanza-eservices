<?php

use App\Models\Barangay;
use App\Models\Office;
use App\Models\Service;
use App\Models\User;

it('loads the exact content and keeps administrator edits when run again', function () {
    expect(Barangay::count())->toBe(41)->and(Office::count())->toBe(28)->and(Service::count())->toBe(39)
        ->and(Service::where('online', true)->pluck('slug')->sort()->values()->all())->toBe(['amilyar', 'business-permit', 'civil-registry', 'file-report', 'tanza-id']);
    Service::where('slug', 'tanza-id')->update(['processing_days' => 9]);
    $this->seed();
    expect(Service::count())->toBe(39)->and(Service::firstWhere('slug', 'tanza-id')->processing_days)->toBe(9);
});

it('shows every public page', function (string $path) {
    $this->get($path)->assertOk();
})->with(['/', '/services', '/services?q=permit&group=permits', '/charter', '/news', '/track', '/contact', '/help', '/privacy', '/terms', '/pay/amilyar', '/register', '/login', '/staff/login', '/forgot-password']);

it('shows every service page, and forms only for services that are on', function () {
    $this->withoutExceptionHandling();
    foreach (Service::all() as $service) {
        $page = $this->get("/services/{$service->slug}")->assertOk();
        $service->online ? $page->assertDontSee('not online yet') : $page->assertSee('not online yet');
    }
    actingAsUser(User::factory()->resident()->create())->get('/apply/scholarship')->assertRedirect('/services/scholarship');
});

it('returns a friendly 404', function () {
    $this->get('/nothing-here')->assertNotFound()->assertSee('We could not find that page');
    $this->get('/pay/ovr')->assertNotFound();
});
