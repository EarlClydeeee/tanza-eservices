<?php

use App\Contracts\PaymentGateway;
use App\Enums\RequestStatus as S;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\PaymentProcessor;
use App\Services\RequestWorkflow;
use App\Support\Money;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->gateway = app(PaymentGateway::class);
    $this->staff = User::factory()->staffOf('civil-registry')->create();
    $this->request = inStatus('civil-registry', S::InReview);
    app(RequestWorkflow::class)->approve($this->request, $this->staff);
    $this->bill = $this->request->bills()->sole();
    app(PaymentProcessor::class)->start($this->bill, $this->request->user);
    $this->payment = Payment::sole();
    $this->hook = function (string $status = 'paid', array $override = [], ?string $signature = null, ?Payment $payment = null) {
        $r = $this->gateway->webhook($payment ?? $this->payment, $status, 'GCash', $override);

        return $this->call('POST', '/webhooks/payments', server: ['HTTP_X_SIGNATURE' => $signature ?? $r->header('X-Signature'), 'CONTENT_TYPE' => 'application/json'], content: $r->getContent());
    };
});

it('marks a bill paid and moves the request on after a verified webhook', function () {
    ($this->hook)()->assertOk()->assertJson(['result' => 'paid']);
    expect($this->bill->fresh()->status)->toBe('paid')->and($this->payment->fresh()->status)->toBe('paid')->and($this->request->fresh()->status)->toBe(S::Ready);
});

it('ignores forged messages', function (?string $signature) {
    ($this->hook)(signature: $signature)->assertStatus(400);
    expect($this->bill->fresh()->status)->toBe('unpaid')->and(WebhookEvent::count())->toBe(0);
})->with(['bad', '', str_repeat('0', 64)]);

it('does nothing when the same message arrives again', function () {
    ($this->hook)(override: ['event_id' => 'evt_1'])->assertJson(['result' => 'paid']);
    ($this->hook)(override: ['event_id' => 'evt_1'])->assertJson(['result' => 'repeat']);
    ($this->hook)(override: ['event_id' => 'evt_2'])->assertJson(['result' => 'already settled']);
    expect($this->request->history()->where('status', 'ready')->count())->toBe(1);
});

it('sends wrong amounts and currencies to review', function (array $override) {
    ($this->hook)(override: $override)->assertJson(['result' => 'needs review']);
    expect($this->bill->fresh()->status)->toBe('unpaid')->and($this->payment->fresh()->status)->toBe('review')->and($this->request->fresh()->status)->toBe(S::ForPayment);
    actingAsUser(User::factory()->treasury()->create())->get('/treasury')->assertSee('Payments to check');
})->with([[['amount' => 1]], [['amount' => 9999999]], [['currency' => 'USD']]]);

it('sends a second payment, and a payment for a cancelled bill, to review', function () {
    app(PaymentProcessor::class)->start($this->bill, null);
    $second = Payment::latest('id')->first();
    ($this->hook)();
    ($this->hook)(payment: $second)->assertJson(['result' => 'needs review']);
    expect($second->fresh()->reason)->toContain('already paid');

    $request = inStatus('civil-registry', S::InReview);
    app(RequestWorkflow::class)->approve($request, $this->staff);
    app(PaymentProcessor::class)->start($request->bills()->sole(), null);
    app(RequestWorkflow::class)->decline($request, $this->staff, 'Late');
    ($this->hook)(payment: Payment::latest('id')->first())->assertJson(['result' => 'needs review']);
    expect($request->fresh()->status)->toBe(S::Declined);
});

it('lets a resident try again after a failed payment', function () {
    ($this->hook)('failed')->assertJson(['result' => 'failed']);
    actingAsUser($this->request->user)->get("/bills/{$this->bill->uuid}")->assertSee('did not go through')->assertSee('Pay ₱450.00');
    ($this->hook)('paid', ['payment' => 'not-a-payment'])->assertOk()->assertJson(['result' => 'unknown payment']);
    expect($this->bill->fresh()->status)->toBe('unpaid');
});

it('never marks a bill paid because the browser came back', function () {
    actingAsUser($this->request->user)->get("/bills/{$this->bill->uuid}?status=paid")->assertSee('waiting for the payment provider');
    expect($this->bill->fresh()->status)->toBe('unpaid');
});

it('pays through the test gateway page, which needs a signed link', function () {
    $url = actingAsUser($this->request->user)->post("/bills/{$this->bill->uuid}/pay")->assertRedirect()->headers->get('Location');
    $this->get($url)->assertOk()->assertSee('No money moves here');
    $this->get(strtok($url, '?'))->assertForbidden();
    $this->post($url, ['result' => 'paid', 'method' => 'Maya'])->assertRedirect("/bills/{$this->bill->uuid}");
    $this->get("/bills/{$this->bill->uuid}")->assertSee('Payment received')->assertSee('not an official receipt');
});

it('records counter payments once, by Treasury only', function () {
    $treasury = User::factory()->treasury()->create();
    actingAsUser($treasury)->post("/treasury/bills/{$this->bill->uuid}", ['or_number' => 'OR-1', 'method' => 'Cash'])->assertSessionHasNoErrors();
    expect($this->bill->fresh()->status)->toBe('paid')->and($this->request->fresh()->status)->toBe(S::Ready);
    $this->post("/treasury/bills/{$this->bill->uuid}", ['or_number' => 'OR-2', 'method' => 'Cash'])->assertSessionHas('error');
    $this->post("/treasury/bills/{$this->bill->uuid}", ['or_number' => 'OR-1', 'method' => 'Cash'])->assertSessionHasErrors('or_number');
});

function csvFile(string $text): UploadedFile
{
    return UploadedFile::fake()->createWithContent('f.csv', $text);
}

it('imports tax bills all or nothing, and finds them by number', function () {
    $amilyar = Service::firstWhere('slug', 'amilyar');
    actingAsUser(User::factory()->treasury()->create());
    $send = fn ($text) => $this->post('/treasury/import', ['service_id' => $amilyar->id, 'file' => csvFile($text)])->assertSessionHas('result')->getSession()->get('result');
    $head = "account_number,period,amount,due_date\n";
    expect($send("a,b\n1,2")['errors'])->toHaveCount(1);
    expect($send($head."TD-1,2027,100.00,2027-03-31\nTD-2,2027,-5,2027-03-31\nTD-3,2027,5,31/03/2027\nTD-1,2027,1,2027-03-31")['errors'])->toHaveCount(3)->and(Bill::where('service_id', $amilyar->id)->count())->toBe(0);
    expect($send("\xEF\xBB\xBF".$head."td-1,2027,\"1,100.50\",2027-03-31\nTD-2,2027,5,2027-03-31"))->toMatchArray(['added' => 2, 'errors' => []]);
    Bill::where('account_number', 'TD-2')->update(['status' => 'paid']);
    expect($send($head."TD-1,2027,1200,2027-03-31\nTD-2,2027,9,2027-03-31"))->toMatchArray(['added' => 0, 'updated' => 1, 'skipped' => 1]);
    expect(Bill::firstWhere('account_number', 'TD-2')->amount_centavos)->toBe(500);
    $this->post('/pay/amilyar', ['account_number' => ' td-1 '])->assertSee('₱1,200.00')->assertSee('2027');
    $this->post('/pay/amilyar', ['account_number' => 'TD-2'])->assertSee('no unpaid bill');
});

it('sends a payment to review when the bill amount changed after checkout started', function () {
    $this->bill->update(['amount_centavos' => 50000]);
    ($this->hook)()->assertJson(['result' => 'needs review']);
    expect($this->bill->fresh()->status)->toBe('unpaid');
});

it('matches a full day of payments with no difference', function () {
    $amilyar = Service::firstWhere('slug', 'amilyar');
    $lines = ['reference,amount'];
    foreach (range(1, 12) as $i) {
        $bill = Bill::create(['service_id' => $amilyar->id, 'account_number' => "T-$i", 'period' => '2027', 'label' => 'Tax', 'amount_centavos' => $i * 10001, 'due_on' => today()]);
        app(PaymentProcessor::class)->start($bill, null);
        ($this->hook)(override: ['reference' => "GW-$i"], payment: Payment::latest('id')->first())->assertJson(['result' => 'paid']);
        $lines[] = "GW-$i,".Money::decimal($i * 10001);
    }
    $yesterday = Payment::latest('id')->first()->replicate(['uuid', 'gateway_reference']);
    $yesterday->fill(['uuid' => (string) Str::uuid(), 'gateway_reference' => 'OLD', 'paid_at' => now()->subDay()])->save();
    actingAsUser(User::factory()->treasury()->create());
    $this->get('/treasury/daily')->assertSee('₱7,800.78');
    $this->post('/treasury/daily', ['file' => csvFile(implode("\n", $lines))])->assertSee('matches our records');
    $broken = str_replace('GW-3,', 'GW-99,', implode("\n", $lines));
    $this->post('/treasury/daily', ['file' => csvFile($broken)])->assertSee('2 differences')->assertSee('GW-99')->assertSee('GW-3');
    expect($this->get('/treasury/daily.csv')->streamedContent())->toContain('GW-12')->not->toContain('OLD');
});

it('refuses test drivers in production', function () {
    $this->app->forgetInstance(PaymentGateway::class);
    $this->app['env'] = 'production';
    expect(fn () => app(PaymentGateway::class))->toThrow(RuntimeException::class, 'testing only');
});
