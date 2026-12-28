<?php

use App\Enums\RequestStatus as S;
use App\Livewire\ApplyForm;
use App\Livewire\ServiceSearch;
use App\Livewire\StaffQueue;
use App\Models\Announcement;
use App\Models\Document;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStore;
use App\Services\RequestWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function openForm(string $slug, ?ServiceRequest $request = null)
{
    return Livewire::test(ApplyForm::class, ['service' => Service::firstWhere('slug', $slug), 'request' => $request]);
}

it('sends an application with its files', function () {
    $user = User::factory()->resident()->create();
    $this->actingAs($user);
    $form = openForm('tanza-id')->call('next')->assertSet('step', 2)->call('next')->assertHasErrors('answers.application_type')->assertSet('step', 2);
    foreach (ANSWERS['tanza-id'] as $key => $value) {
        $form->set("answers.$key", $value);
    }
    $form->set('answers.extra', 'not asked')->call('next')->assertSet('step', 3)
        ->call('next')->assertHasErrors(['files.0', 'files.1', 'files.2'])->assertSet('step', 3)
        ->set('files.0', UploadedFile::fake()->image('id.jpg'))->set('files.1', UploadedFile::fake()->image('proof.png'))->set('files.2', UploadedFile::fake()->createWithContent('photo.jpg', 'not an image'))
        ->call('next')->assertHasErrors('files.2')->assertHasNoErrors('files.0')
        ->set('files.2', UploadedFile::fake()->image('photo.jpg'))->call('next')->assertHasNoErrors()->assertSet('step', 4)->assertSee('proof.png')
        ->call('submit')->assertHasErrors('confirmed')
        ->set('confirmed', true)->call('submit')->assertRedirect();
    $request = ServiceRequest::sole();
    expect($request->answers)->toBe(ANSWERS['tanza-id'])->and($request->user_id)->toBe($user->id)->and(Document::where('request_id', $request->id)->pluck('type')->all())->toHaveCount(3);
    $form->call('submit');
    expect(ServiceRequest::count())->toBe(1);
});

it('cannot skip steps or change locked values', function () {
    $this->actingAs(User::factory()->resident()->create());
    openForm('tanza-id')->set('confirmed', true)->call('submit')->assertHasErrors('answers.application_type');
    expect(ServiceRequest::count())->toBe(0)
        ->and(fn () => openForm('tanza-id')->set('step', 4))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => openForm('tanza-id')->set('requestId', 1))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('sends a report without a photo, with a location', function () {
    $this->actingAs(User::factory()->resident()->create());
    openForm('file-report')->set('answers', ANSWERS['file-report'])->set('latitude', 14.394)->set('longitude', 120.853)->call('next')->call('next')->call('next')->assertSet('step', 4)->set('confirmed', true)->call('submit')->assertRedirect();
    expect(ServiceRequest::sole()->latitude)->toBe(14.394);
});

it('fixes a returned application and keeps files that were fine', function () {
    $user = User::factory()->resident()->create();
    $staff = User::factory()->staffOf('civil-registry')->create();
    $request = submitRequest('civil-registry', $user);
    $store = app(DocumentStore::class);
    $old = $store->store(UploadedFile::fake()->image('blurry.jpg'), $request, 'One valid government ID');
    app(RequestWorkflow::class)->startReview($request, $staff);
    actingAsUser($user)->get("/my/requests/{$request->reference}/fix")->assertNotFound();
    app(RequestWorkflow::class)->returnForFixes($request, $staff, 'Blurry ID');
    $this->get("/my/requests/{$request->reference}/fix")->assertOk()->assertSee('Blurry ID');
    openForm('civil-registry', $request->fresh())->assertSet('answers.number_of_copies', '3')->set('answers.number_of_copies', '2')->call('next')->call('next')->assertSee('blurry.jpg')
        ->set('files.0', UploadedFile::fake()->image('clear.jpg'))->call('next')->set('confirmed', true)->call('submit')->assertRedirect();
    $request->refresh();
    expect($request->status)->toBe(S::Submitted)->and($request->feeCentavos())->toBe(30000)->and($old->fresh()->replaced_at)->not->toBeNull()->and($request->documents()->whereNull('replaced_at')->sole()->original_name)->toBe('clear.jpg');
});

it('stops new applications when a service is turned off mid-form', function () {
    $this->actingAs(User::factory()->resident()->create());
    $form = openForm('file-report')->set('answers', ANSWERS['file-report'])->call('next')->call('next')->call('next')->set('confirmed', true);
    Service::where('slug', 'file-report')->update(['online' => false]);
    $form->call('submit')->assertHasErrors('form');
    expect(ServiceRequest::count())->toBe(0);
});

it('shows staff only their own queue', function () {
    $mine = submitRequest('civil-registry');
    $other = submitRequest('tanza-id');
    $this->actingAs(User::factory()->staffOf('civil-registry')->create());
    Livewire::test(StaffQueue::class)->assertSee($mine->reference)->assertDontSee($other->reference)->set('search', $other->reference)->assertDontSee('data-l="Request"', false)
        ->set('search', '')->call('show', 'declined')->assertDontSee($mine->reference);
});

it('searches services', function () {
    Livewire::test(ServiceSearch::class)->set('search', 'permit')->assertSee('Business permit')->assertDontSee('Tanza Vet')->set('search', '100%')->assertSee('No services match')->call('clear')->assertSee('Tanza Vet');
});

it('takes a free request from start to finish through the staff pages', function () {
    $request = submitRequest('tanza-id');
    $url = "/staff/requests/{$request->reference}";
    actingAsUser(User::factory()->staffOf('tanza-id')->create());
    $this->post($url, ['action' => 'complete'])->assertSessionHas('error');
    $this->post($url, ['action' => 'review'])->assertRedirect($url);
    $this->post($url, ['action' => 'return'])->assertSessionHasErrors('note');
    $this->post($url, ['action' => 'approve'])->assertRedirect($url);
    $this->post($url, ['action' => 'complete'])->assertRedirect($url);
    expect($request->fresh()->status)->toBe(S::Completed)->and($request->fresh()->closed_at)->not->toBeNull();
    $this->get($url)->assertOk()->assertSee('closed');
});

it('edits services and announcements', function () {
    actingAsUser(User::factory()->admin()->create());
    $service = Service::firstWhere('slug', 'tanza-id');
    $data = ['description' => 'x', 'office_id' => $service->office_id, 'processing_days' => 5, 'fee_type' => 'fixed', 'fee' => '75.50', 'requirements' => "Valid ID\n\nLetter (optional)", 'online' => 1];
    $this->put('/admin/services/tanza-id', ['fee' => 'abc'] + $data)->assertSessionHasErrors('fee');
    $this->put('/admin/services/tanza-id', ['fee_type' => 'per_copy'] + $data)->assertSessionHasErrors('fee_type');
    $this->put('/admin/services/tanza-id', $data)->assertSessionHasNoErrors();
    expect($service->fresh()->fee_centavos)->toBe(7550)->and($service->fresh()->requirements)->toBe([['label' => 'Valid ID', 'optional' => false], ['label' => 'Letter', 'optional' => true]]);
    $this->post('/admin/announcements', ['title' => 'Hello <b>', 'topic' => 'Health', 'body' => 'World']);
    $this->get('/news')->assertSee('Hello <b>');
    $this->delete('/admin/announcements/'.Announcement::sole()->id);
    $this->get('/news')->assertDontSee('Hello');
});

it('deletes files only after the retention period, when one is set', function () {
    $request = inStatus('tanza-id', S::Completed);
    $request->forceFill(['closed_at' => now()->subDays(40)])->save();
    $document = app(DocumentStore::class)->store(UploadedFile::fake()->image('id.jpg'), $request, 'ID');
    $this->artisan('tanza:purge-documents')->assertSuccessful();
    config(['tanza.documents.retention_days' => 60]);
    $this->artisan('tanza:purge-documents');
    expect($document->fresh()->purged_at)->toBeNull();
    config(['tanza.documents.retention_days' => 30]);
    $this->artisan('tanza:purge-documents');
    expect($document->fresh()->purged_at)->not->toBeNull();
    Storage::disk('local')->assertMissing($document->path);
    $this->artisan('tanza:preflight')->assertFailed();
});
