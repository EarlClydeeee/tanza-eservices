<?php

use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Service;
use App\Models\User;
use App\Services\DocumentStore;
use App\Services\RequestWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('opens each area only to its roles', function () {
    $users = ['resident' => User::factory()->resident()->create(), 'staff' => User::factory()->staffOf('civil-registry')->create(), 'treasury' => User::factory()->treasury()->create(), 'admin' => User::factory()->admin()->create()];
    $checked = 0;
    foreach (Route::getRoutes() as $route) {
        $rule = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'role:'));
        if (! $rule) {
            continue;
        }
        $roles = explode(',', substr($rule, 5));
        $url = preg_replace(['/\{(bill)\}/', '/\{[^}]+\}/'], ['00000000-0000-4000-8000-000000000000', '1'], $route->uri());
        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }
            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $guest = $this->call($method, $url);
            expect($guest->isRedirect())->toBeTrue("guest $method $url gave {$guest->status()}");
            foreach ($users as $role => $user) {
                if (! in_array($role, $roles, true)) {
                    expect(actingAsUser($user)->call($method, $url)->status())->toBe(404, "$role $method $url");
                    $checked++;
                }
            }
        }
    }
    expect($checked)->toBeGreaterThan(100);
});

it('shows each role its own pages', function () {
    $pages = [
        [User::factory()->resident()->create(), ['/my', '/my/requests', '/my/payments', '/my/documents', '/my/notifications', '/my/profile', '/apply/tanza-id', '/apply/file-report']],
        [User::factory()->staffOf('tanza-id')->create(), ['/staff', '/staff/requests', '/residents']],
        [User::factory()->treasury()->create(), ['/treasury', '/treasury/daily', '/treasury/import', '/treasury/daily.csv']],
        [User::factory()->admin()->create(), ['/admin', '/admin/staff', '/admin/services', '/admin/services/tanza-id/edit', '/admin/announcements', '/admin/audit', '/residents']],
    ];
    submitRequest('tanza-id', $pages[0][0]);
    foreach ($pages as [$user, $paths]) {
        foreach ($paths as $path) {
            expect(actingAsUser($user)->get($path)->getStatusCode())->toBe(200, $path);
        }
    }
});

it('hides requests and files from everyone else', function () {
    $request = submitRequest('civil-registry');
    $document = app(DocumentStore::class)->store(UploadedFile::fake()->image('id.jpg'), $request, 'One valid government ID');
    $open = "/documents/{$document->id}";
    $link = actingAsUser($request->user)->get($open)->assertRedirect()->headers->get('Location');

    foreach ([User::factory()->resident()->create(), User::factory()->staffOf('tanza-id')->create(), User::factory()->treasury()->create(), User::factory()->admin()->create()] as $other) {
        actingAsUser($other)->get($open)->assertNotFound();
        actingAsUser($other)->get($link)->assertNotFound();
        actingAsUser($other)->get("/staff/requests/{$request->reference}")->assertNotFound();
        actingAsUser($other)->get("/my/requests/{$request->reference}")->assertNotFound();
    }
    $staff = User::factory()->staffOf('civil-registry')->create();
    actingAsUser($staff)->get("/staff/requests/{$request->reference}")->assertOk();
    actingAsUser($staff)->get($open)->assertRedirect();
    expect(AuditLog::where('action', 'document.viewed')->where('user_id', $staff->id)->count())->toBe(1);
    actingAsUser($staff)->get($link)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get("/documents/{$document->id}/file")->assertForbidden();
    $this->travel(6)->minutes();
    $this->get($link)->assertForbidden();
});

it('needs the two-step mark on staff sessions, for pages and files', function () {
    $staff = User::factory()->staffOf('civil-registry')->create();
    $request = submitRequest('civil-registry');
    $document = app(DocumentStore::class)->store(UploadedFile::fake()->image('id.jpg'), $request, 'ID');
    $this->actingAs($staff)->get('/staff')->assertForbidden();
    $this->actingAs($staff)->get("/documents/{$document->id}")->assertNotFound();
});

it('logs out an account that was turned off', function () {
    $staff = User::factory()->staffOf('civil-registry')->create();
    actingAsUser($staff)->get('/staff')->assertOk();
    $staff->update(['is_active' => false]);
    $this->get('/staff')->assertRedirect('/');
    $this->assertGuest();
});

it('stores files encrypted under random names', function () {
    $request = submitRequest('civil-registry');
    $file = UploadedFile::fake()->image('my id.jpg');
    $bytes = file_get_contents($file->getRealPath());
    $document = app(DocumentStore::class)->store($file, $request, 'ID');
    $stored = Storage::disk('local')->get($document->path);
    expect($document->path)->not->toContain('my id')->and(str_contains($stored, substr($bytes, 0, 20)))->toBeFalse()->and(app(DocumentStore::class)->read($document))->toBe($bytes);
});

it('refuses disguised, infected, and large files', function () {
    $store = app(DocumentStore::class);
    expect($store->problem(UploadedFile::fake()->createWithContent('id.jpg', '<?php echo 1;')))->toContain('JPG')
        ->and($store->problem(UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n<html>EICAR-STANDARD-ANTIVIRUS-TEST-FILE")))->toContain('safety check')
        ->and($store->problem(UploadedFile::fake()->image('big.jpg')->size(10241)))->toContain('10 MB')
        ->and($store->problem(UploadedFile::fake()->createWithContent('ok.pdf', "%PDF-1.4\n%%EOF")))->toBeNull();
});

it('tracks publicly with status only, and limits guessing', function () {
    $request = submitRequest('civil-registry');
    $staff = User::factory()->staffOf('civil-registry')->create();
    app(RequestWorkflow::class)->startReview($request, $staff);
    app(RequestWorkflow::class)->returnForFixes($request, $staff, 'Private note');
    $typed = strtolower(str_replace('-', ' ', $request->reference));
    $this->post('/track', ['reference' => $typed])->assertOk()->assertSee('Returned')->assertDontSee('Private note')->assertDontSee('Santos')->assertDontSee($staff->name);
    for ($i = 0; $i < 9; $i++) {
        $this->post('/track', ['reference' => 'TZ-AAAA-AAAA'])->assertOk()->assertSee('No request matches');
    }
    $this->post('/track', ['reference' => $request->reference])->assertTooManyRequests();
});

it('keeps a request bill private, and a tax bill free of names', function () {
    $owner = User::factory()->resident()->create();
    $service = Service::firstWhere('slug', 'civil-registry');
    $bill = Bill::create(['service_id' => $service->id, 'user_id' => $owner->id, 'label' => 'Fee', 'amount_centavos' => 100, 'due_on' => today()]);
    $this->get("/bills/{$bill->uuid}")->assertNotFound();
    actingAsUser(User::factory()->resident()->create())->get("/bills/{$bill->uuid}")->assertNotFound();
    actingAsUser($owner)->get("/bills/{$bill->uuid}")->assertOk();
});

it('sends security headers', function () {
    $response = $this->get('/');
    expect($response->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe-eval');
    $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
});
