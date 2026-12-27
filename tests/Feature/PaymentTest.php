<?php

namespace Tests\Feature;

use App\Models\Inbox;
use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Midtrans\MT_Tests as MidtransStub;
use Tests\TestCase;

require_once __DIR__ . '/../../vendor/midtrans/midtrans-php/tests/MT_Tests.php';

/**
 * Paying for tokens with a QRIS code. The Midtrans library answers from its own test stub,
 * so nothing is ever sent to Midtrans.
 */
class PaymentTest extends TestCase
{
    use RefreshDatabase;

    protected const API = 'https://api.sandbox.midtrans.com/v2/';
    protected const QR_URL = self::API . 'qris/contoh/qr-code';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-26 09:00:00');
        config([
            'logging.default' => 'null',
            'midtrans.server_key' => 'SB-Mid-server-contoh',
            'midtrans.is_production' => false,
            'midtrans.notification_url' => null,
            'midtrans.qr_expiry_minutes' => 15,
        ]);
        $this->midtransAnswers();
    }

    protected function tearDown(): void
    {
        MidtransStub::reset();

        parent::tearDown();
    }

    /** What Midtrans answers when it is asked for a new QR (charge), to close one (expire) or for the status */
    protected function midtransAnswers(array $answers = []): void
    {
        MidtransStub::$stubHttp = true;
        MidtransStub::$stubHttpResponse = new class($answers + [
            'charge' => ['status_code' => '201', 'transaction_status' => 'pending', 'actions' => [
                ['name' => 'generate-qr-code', 'method' => 'GET', 'url' => self::QR_URL],
            ]],
            'expire' => ['status_code' => '407', 'transaction_status' => 'expire'],
            'status' => ['status_code' => '201', 'transaction_status' => 'pending'],
        ]) {
            /** The addresses that were called, in order */
            public array $called = [];

            public function __construct(private array $answers) {}

            public function __toString(): string
            {
                $url = MidtransStub::$lastHttpRequest['url'];
                if (end($this->called) !== $url) { // The library reads one answer more than once
                    $this->called[] = $url;
                }

                return json_encode(value($this->answers[basename($url)]));
            }
        };
    }

    protected function midtransSaysPaid(): void
    {
        $this->midtransAnswers(['status' => ['status_code' => '200', 'transaction_status' => 'settlement']]);
    }

    /** The message Midtrans sends to the app when a payment changes */
    protected function notify(Payment $payment, array $message = []): TestResponse
    {
        return $this->postJson(route('payment.notification'), $message + ['order_id' => $payment->order_id]);
    }

    /** Status of the payment, tokens of its workspace, purchases in the admin panel and receipts in the inbox */
    protected function outcome(Payment $payment): array
    {
        $payment = $payment->fresh();

        return [$payment->status, (int) $payment->workspace->tokens_balance, WorkspaceTransaction::count(), Inbox::count()];
    }

    protected function workspace(User $user, string $name): Workspace
    {
        $workspace = Workspace::create(['name' => $name, 'slug' => str($name)->slug() . '-' . $user->id, 'owner_id' => $user->id, 'tokens_balance' => 40]);
        $user->workspaces()->attach($workspace->id, ['role' => 'owner']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $workspace;
    }

    protected function member(string $email = 'budi@ideora.test'): User
    {
        $user = User::factory()->create(['name' => 'Budi', 'email' => $email]);
        $this->workspace($user, 'Ruang Budi');

        return $user->fresh();
    }

    protected function buy(User $user, string $package = 'popular'): Payment
    {
        $this->actingAs($user)->post(route('payment.store'), ['package' => $package]);

        return Payment::latest('id')->firstOrFail();
    }

    /** The one box of the payment page that is visible before Alpine starts: qr, expired or paid */
    protected function visibleBox(TestResponse $page): string
    {
        preg_match_all('/<div id="(qr|expired|paid)-box"([^>]*)>/', $page->assertOk()->getContent(), $boxes, PREG_SET_ORDER);
        $visible = array_filter($boxes, fn ($box) => ! str_contains($box[2], 'display: none'));
        $this->assertCount(3, $boxes);
        $this->assertCount(1, $visible);

        return reset($visible)[1];
    }

    public function test_buying_a_pack_asks_midtrans_for_a_qr_and_opens_the_payment_page(): void
    {
        $user = $this->member();

        // The price comes from the config, never from the form
        $response = $this->actingAs($user)->post(route('payment.store'), ['package' => 'popular', 'amount' => 1, 'tokens' => 9999]);

        $payment = Payment::sole();
        $response->assertRedirect(url('/langganan/bayar/' . $payment->order_id));
        $this->assertSame([$user->id, $user->current_workspace_id, 'popular', 150, 49000, 'pending', self::QR_URL, '2026-12-26 09:15:00'], [
            $payment->user_id, $payment->workspace_id, $payment->package, $payment->tokens, $payment->amount, $payment->status, $payment->qr_url, $payment->expires_at->toDateTimeString(),
        ]);

        $sent = MidtransStub::$lastHttpRequest;
        $this->assertSame(self::API . 'charge', $sent['url']);
        $this->assertSame(['order_id' => $payment->order_id, 'gross_amount' => 49000], $sent['data_hash']['transaction_details']);
        $this->assertSame(['order_time' => '2026-12-26 09:00:00 +0700', 'expiry_duration' => 15, 'unit' => 'minute'], $sent['data_hash']['custom_expiry']);
        $this->assertSame(20, $sent['curl'][CURLOPT_TIMEOUT]);
        $this->assertContains('Authorization: Basic ' . base64_encode('SB-Mid-server-contoh:'), $sent['curl'][CURLOPT_HTTPHEADER]);

        $page = $this->get(route('payment.show', $payment));
        $this->assertSame('qr', $this->visibleBox($page));
        $page->assertSee('Pembayaran Paket Populer')->assertSee('150 token')->assertSee('Rp 49.000')->assertSee(self::QR_URL)->assertSee('15:00')->assertSee($payment->order_id);
    }

    public function test_an_unknown_pack_is_refused(): void
    {
        $this->actingAs($this->member())->post(route('payment.store'), ['package' => 'gratis'])->assertSessionHasErrors('package');

        $this->assertSame(0, Payment::count());
        $this->assertNull(MidtransStub::$lastHttpRequest);
    }

    public function test_a_sandbox_qr_warns_against_paying_with_a_real_app(): void
    {
        $payment = $this->buy($this->member());

        $this->get(route('payment.show', $payment))
            ->assertSeeInOrder(['jangan scan pakai aplikasi asli', 'aria-label="Salin alamat QR"', 'Buka simulator'], false)
            ->assertDontSee('Scan pakai aplikasi e-wallet');

        config(['midtrans.is_production' => true]);
        $this->get(route('payment.show', $payment))->assertSee('Scan pakai aplikasi e-wallet')->assertDontSee('Mode uji coba')->assertDontSee('Salin alamat QR');
    }

    public function test_without_a_qr_from_midtrans_the_buyer_can_retry_and_the_reason_is_logged(): void
    {
        $user = $this->member();

        // The library only throws for the first one; the second looks like a normal answer
        foreach ([['401', 'Access denied', \Exception::class], ['400', 'Validation error', \RuntimeException::class]] as [$code, $reason, $reported]) {
            Exceptions::fake();
            $this->midtransAnswers(['charge' => ['status_code' => $code, 'status_message' => $reason]]);

            $payment = $this->buy($user);
            $page = $this->get(route('payment.show', $payment));

            $this->assertNull($payment->qr_url);
            $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'pending']);
            $this->assertStringEndsWith('/charge', MidtransStub::$lastHttpRequest['url']); // Nothing to ask about
            $this->assertSame('expired', $this->visibleBox($page));
            $page->assertSee('Kode QR belum berhasil dibuat')->assertSee('Coba lagi')->assertDontSee('Waktu pembayaran habis')->assertDontSee('Mode uji coba')->assertDontSee('<img src=""', false);
            Exceptions::assertReported($reported);
        }
        Exceptions::assertReported(fn (\RuntimeException $e) => str_contains($e->getMessage(), 'Validation error'));

        $this->midtransAnswers();
        $this->post(route('payment.regenerate', $payment));
        $this->assertSame('qr', $this->visibleBox($this->get(route('payment.show', Payment::latest('id')->first()))));
        $this->assertSame([self::API . 'charge'], MidtransStub::$stubHttpResponse->called);
    }

    public function test_after_the_time_is_up_a_new_qr_replaces_the_old_one(): void
    {
        $user = $this->member();
        $old = $this->buy($user, 'starter');
        $this->workspace($user, 'Tim Kampus'); // The tokens stay for the workspace the pack was bought for
        $this->travel(16)->minutes();

        $this->assertSame('expired', $this->visibleBox($this->get(route('payment.show', $old))));

        $response = $this->post(route('payment.regenerate', $old));

        $new = Payment::latest('id')->first();
        $response->assertRedirect(route('payment.show', $new));
        $this->assertNotSame($old->order_id, $new->order_id);
        $this->assertSame(['expire', 'pending', 'starter', 19000, $old->workspace_id], [$old->fresh()->status, $new->status, $new->package, $new->amount, $new->workspace_id]);
        $this->assertSame([self::API . 'charge', self::API . $old->order_id . '/expire', self::API . 'charge'], MidtransStub::$stubHttpResponse->called);

        $page = $this->get(route('payment.show', $new))->assertSee('Paket Starter')->assertSee('50 token');
        $this->assertSame('qr', $this->visibleBox($page));
    }

    public function test_a_qr_that_was_paid_at_the_last_second_is_not_replaced(): void
    {
        $payment = $this->buy($this->member());
        $this->travel(16)->minutes();
        $this->midtransAnswers([
            'expire' => ['status_code' => '412', 'status_message' => 'Merchant cannot modify the status of the transaction'],
            'status' => ['status_code' => '200', 'transaction_status' => 'settlement'],
        ]);

        $this->post(route('payment.regenerate', $payment))->assertRedirect(route('payment.show', $payment))->assertSessionHas('success');

        $this->assertSame(1, Payment::count());
        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
        $this->assertSame('paid', $this->visibleBox($this->get(route('payment.show', $payment))));
    }

    public function test_when_the_old_qr_cannot_be_closed_a_payment_that_comes_in_is_not_lost(): void
    {
        Exceptions::fake();
        $refused = ['status_code' => '403', 'status_message' => 'Forbidden'];

        // The notification arrives while the buyer presses the button
        $first = $this->buy($user = $this->member());
        $this->midtransAnswers(['status' => $refused, 'expire' => function () use ($first, $refused) {
            Payment::find($first->id)->markAsPaid();

            return $refused;
        }]);
        $this->post(route('payment.regenerate', $first))->assertRedirect(route('payment.show', $first))->assertSessionHas('success');
        $this->assertSame(1, Payment::count());
        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($first));

        // This server key may not close a QR: the old one stays open at Midtrans and is paid after the new one was made
        Exceptions::fake();
        $this->midtransAnswers();
        $old = $this->buy($user);
        $this->midtransAnswers(['expire' => $refused]);
        $this->post(route('payment.regenerate', $old));
        $new = Payment::latest('id')->first();
        $this->assertSame(['expire', 'pending'], [$old->fresh()->status, $new->status]);
        Exceptions::assertReported(fn (\Exception $e) => str_contains($e->getMessage(), 'Forbidden'));

        $this->midtransSaysPaid();
        $this->notify($old)->assertOk();
        $this->assertSame(['settlement', 340, 2, 2], $this->outcome($old));
        $this->assertSame('pending', $new->fresh()->status);
    }

    public function test_no_second_qr_is_made_while_the_first_one_cannot_be_checked(): void
    {
        Exceptions::fake();
        $payment = $this->buy($this->member());
        $this->travel(16)->minutes();

        // Midtrans is away
        $down = ['status_code' => '503', 'status_message' => 'Sedang gangguan'];
        $this->midtransAnswers(['expire' => $down, 'status' => $down]);
        $this->post(route('payment.regenerate', $payment))->assertRedirect(route('payment.show', $payment))->assertSessionHas('error');
        $this->get(route('payment.show', $payment))->assertSee('Pembayaran sebelumnya belum bisa dicek.');
        $this->assertSame(['pending'], Payment::pluck('status')->all());

        // It was paid, but saving the tokens fails
        $this->midtransAnswers([
            'expire' => ['status_code' => '412', 'status_message' => 'Merchant cannot modify the status of the transaction'],
            'status' => ['status_code' => '200', 'transaction_status' => 'settlement'],
        ]);
        Inbox::creating(fn () => throw new \RuntimeException('Database penuh'));
        $this->post(route('payment.regenerate', $payment))->assertRedirect(route('payment.show', $payment))->assertSessionHas('error');
        $this->assertSame(['pending', 40, 0, 0], $this->outcome($payment));

        Inbox::flushEventListeners();
        $this->post(route('payment.regenerate', $payment))->assertRedirect(route('payment.show', $payment))->assertSessionHas('success');
        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
        $this->assertSame(1, Payment::count());
    }

    public function test_midtrans_gets_the_notification_address_only_once(): void
    {
        config(['midtrans.notification_url' => 'https://contoh.test/notif']);

        $this->post(route('payment.regenerate', $this->buy($this->member())));

        $this->assertCount(3, MidtransStub::$stubHttpResponse->called);
        $this->assertSame(['X-Override-Notification: https://contoh.test/notif'], array_values(preg_grep('/^X-/', MidtransStub::$lastHttpRequest['curl'][CURLOPT_HTTPHEADER])));
    }

    public function test_the_buttons_on_the_pricing_page_open_the_real_checkout(): void
    {
        $user = $this->member();

        $page = $this->actingAs($user)->get('/dashboard/pricing')->assertOk();
        $this->assertSame(3, substr_count($page->getContent(), 'action="' . route('payment.store') . '"'));

        // The old simulation gave the tokens without a payment
        $this->post('/dashboard/pricing/buy', ['package' => 'developer'])->assertNotFound();
        $this->assertSame(40, (int) $user->currentWorkspace->fresh()->tokens_balance);
    }

    public function test_the_tokens_are_for_the_workspace_named_in_the_confirmation(): void
    {
        $user = $this->member();
        $named = $user->current_workspace_id;
        $page = $this->actingAs($user)->get('/dashboard/pricing')->assertOk();
        $this->assertSame(3, substr_count($page->getContent(), '<input type="hidden" name="workspace_id" value="' . $named . '">'));

        // Another workspace became the active one in a second tab
        $active = $this->workspace($user, 'Tim Kampus')->id;
        $this->post(route('payment.store'), ['package' => 'starter', 'workspace_id' => $named]);
        $this->assertSame($named, Payment::latest('id')->first()->workspace_id);

        // Not one of the buyer's workspaces (any more): the active one, which the payment page names
        $stranger = $this->member('siti@ideora.test')->current_workspace_id;
        foreach ([$stranger, 999, '', 'abc'] as $id) {
            $this->post(route('payment.store'), ['package' => 'starter', 'workspace_id' => $id])->assertRedirect();
            $this->assertSame($active, Payment::latest('id')->first()->workspace_id);
        }
        $this->assertSame(5, Payment::count());
    }

    public function test_the_pricing_page_checks_a_payment_whose_page_was_closed(): void
    {
        $user = $this->member();
        $asked = function () use ($user) {
            preg_match('/const url = (.*);/', $this->actingAs($user)->get('/dashboard/pricing')->assertOk()->getContent(), $match);

            return stripslashes(trim($match[1], "'"));
        };
        $this->assertSame('null', $asked());

        // Not the one of somebody else, and not one without a QR
        $payment = $this->buy($user);
        $this->buy($this->member('siti@ideora.test'));
        $this->midtransAnswers(['charge' => ['status_code' => '400', 'status_message' => 'Validation error']]);
        $this->buy($user);
        $this->assertSame(route('payment.status', $payment), $asked());

        // Not for ever: Midtrans has no answer for an order it does not know
        $this->travel(8)->days();
        $this->assertSame('null', $asked());

        $this->travelTo('2026-12-26 09:20:00');
        $this->assertSame(route('payment.status', $payment), $asked());
        $payment->markAsExpired();
        $this->assertSame('null', $asked());
    }

    public function test_a_payment_adds_the_tokens_and_a_receipt(): void
    {
        $payment = $this->buy($user = $this->member());
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'pending']);
        $this->assertSame(['pending', 40, 0, 0], $this->outcome($payment));

        // The payment page asks Midtrans itself, so this also works on a computer that Midtrans cannot reach
        $this->travel(2)->minutes();
        $this->midtransSaysPaid();
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'settlement']);

        $this->assertSame([self::API . $payment->order_id . '/status'], MidtransStub::$stubHttpResponse->called);
        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
        $this->assertSame('2026-12-26 09:02:00', $payment->fresh()->paid_at->toDateTimeString());

        // The price is what the admin panel reports as revenue
        $sale = WorkspaceTransaction::sole();
        $this->assertSame(['top_up', 150, 49000, 'Top Up: Paket Populer (+150 Token)', $user->id, $payment->workspace_id], [
            $sale->type, (int) $sale->amount, (int) $sale->price, $sale->description, $sale->user_id, $sale->workspace_id,
        ]);

        $receipt = $user->inboxes()->sole();
        $this->assertSame(['billing', 'Tagihan ideora', true], [$receipt->type, $receipt->sender, $receipt->unread]);
        $this->assertStringStartsWith('Terima kasih atas pembelianmu!', $receipt->content);
        $this->assertStringContainsString("Total Biaya: Rp 49.000 (Lunas)\n- ID Pembayaran: {$payment->order_id}\n- Waktu Transaksi: 26 Dec 2026, 09:02 WIB", $receipt->content);
        $this->assertStringEndsWith("Saldo token workspace 'Ruang Budi' sudah diperbarui. Cek halaman Token & harga untuk melihat sisa tokenmu.", $receipt->content);
    }

    public function test_the_tokens_are_added_only_once(): void
    {
        $payment = $this->buy($this->member());
        $sameTime = Payment::find($payment->id); // Loaded while it was still pending, like a request that runs at the same time
        $this->midtransSaysPaid();

        $this->notify($payment)->assertOk();
        $this->notify($payment)->assertOk();
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'settlement']);
        $sameTime->markAsPaid();

        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
        $this->assertCount(1, MidtransStub::$stubHttpResponse->called);
    }

    public function test_a_fake_notification_changes_nothing(): void
    {
        $payment = $this->buy($this->member());
        auth()->logout();

        // Midtrans itself says it is still pending
        $this->notify($payment, ['transaction_status' => 'settlement', 'status_code' => '200', 'gross_amount' => '49000.00', 'fraud_status' => 'accept'])->assertOk();
        $this->assertSame(['pending', 40, 0, 0], $this->outcome($payment));

        // Unknown orders (the test button in the Midtrans dashboard sends one) and broken messages
        $this->midtransSaysPaid();
        foreach ([['order_id' => 'payment_notif_test_1'], ['order_id' => ['a' => ['b']]], ['order_id' => null], []] as $message) {
            $this->postJson(route('payment.notification'), $message)->assertOk();
        }
        $this->assertSame([], MidtransStub::$stubHttpResponse->called);
        $this->assertSame(['pending', 40, 0, 0], $this->outcome($payment));
    }

    public function test_the_midtrans_server_can_reach_the_notification_address(): void
    {
        // Tests skip the CSRF check, so look at the route itself: no sign-in, session or CSRF check
        $route = Route::getRoutes()->getByName('payment.notification');

        $this->assertSame([], app('router')->gatherRouteMiddleware($route));
    }

    public function test_when_midtrans_is_down_the_payment_is_checked_again_later(): void
    {
        Exceptions::fake();
        $payment = $this->buy($this->member());
        $this->midtransAnswers(['status' => ['status_code' => '500', 'status_message' => 'Sedang gangguan']]);

        $this->notify($payment)->assertServiceUnavailable(); // Midtrans repeats the notification after a 503
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'pending']);
        Exceptions::assertReportedCount(2);

        $this->midtransSaysPaid();
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'settlement']);
        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
    }

    public function test_when_the_database_is_away_midtrans_repeats_the_notification(): void
    {
        Exceptions::fake();
        $payment = $this->buy($this->member());
        DB::listen(fn () => throw new \RuntimeException('Database tidak menjawab'));

        $this->notify($payment)->assertServiceUnavailable();
    }

    public function test_a_payment_that_is_paid_meanwhile_is_not_marked_as_expired(): void
    {
        $payment = $this->buy($this->member());

        // The notification is handled while the payment page still waits for an older answer
        $this->midtransAnswers(['status' => function () use ($payment) {
            Payment::find($payment->id)->markAsPaid();

            return ['status_code' => '407', 'transaction_status' => 'expire'];
        }]);
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'settlement']);

        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
    }

    public function test_a_payment_that_midtrans_closed_is_shown_as_expired(): void
    {
        $user = $this->member();

        foreach (['expire', 'cancel', 'deny', 'failure'] as $status) {
            $this->midtransAnswers();
            $payment = $this->buy($user);
            $this->midtransAnswers(['status' => ['status_code' => '202', 'transaction_status' => $status]]);

            $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'expire']);
            $this->assertSame('expired', $this->visibleBox($this->get(route('payment.show', $payment))));
        }
    }

    public function test_the_tokens_go_to_another_workspace_when_the_chosen_one_was_deleted(): void
    {
        Exceptions::fake();
        $payment = $this->buy($user = $this->member());
        $payment->workspace->delete();
        $this->midtransSaysPaid();

        // Nowhere to put them yet: nothing is saved, so the next check tries again
        $this->notify($payment)->assertServiceUnavailable();
        $this->assertSame(['pending', null], [$payment->fresh()->status, $payment->fresh()->paid_at]);
        Exceptions::assertReported(fn (\RuntimeException $e) => str_contains($e->getMessage(), $payment->order_id));

        $other = $this->workspace($user, 'Tim Kampus');
        $this->notify($payment)->assertOk();
        $this->assertSame(['settlement', 190, 1, 1], $this->outcome($payment));
        $this->assertSame($other->id, $payment->fresh()->workspace_id);
    }

    public function test_a_payment_is_checked_at_midtrans_one_at_a_time(): void
    {
        $payment = $this->buy($this->member());
        $this->midtransSaysPaid();

        // Another tab is already waiting for the answer
        $otherTab = Cache::lock("cek-bayar-{$payment->id}", 30);
        $otherTab->get();
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'pending']);
        $this->assertSame([], MidtransStub::$stubHttpResponse->called);

        $otherTab->release();
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'settlement']);
    }

    public function test_a_buyer_can_make_ten_qr_codes_a_minute(): void
    {
        $payment = $this->buy($this->member());
        foreach (range(2, 10) as $i) {
            $this->post(route('payment.store'), ['package' => 'starter'])->assertRedirect();
        }

        $this->post(route('payment.store'), ['package' => 'starter'])->assertTooManyRequests();
        $this->post(route('payment.regenerate', $payment))->assertTooManyRequests();
        $this->assertSame(10, Payment::count());

        $this->travel(61)->seconds();
        $this->post(route('payment.store'), ['package' => 'starter'])->assertRedirect();
    }

    public function test_a_paid_payment_stays_paid(): void
    {
        $payment = $this->buy($this->member());
        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'pending']);

        $payment->update(['status' => 'settlement', 'paid_at' => now()]);
        $this->travel(1)->hours();

        $this->getJson(route('payment.status', $payment))->assertExactJson(['status' => 'settlement']);
        $page = $this->get(route('payment.show', $payment))->assertSee('150 token sudah masuk ke Ruang Budi.');
        $this->assertSame('paid', $this->visibleBox($page));
        $this->post(route('payment.regenerate', $payment))->assertRedirect(route('payment.show', $payment));
        $this->assertSame(['settlement'], Payment::pluck('status')->all());

        // The page still opens when the workspace is gone
        $payment->update(['workspace_id' => null]);
        $this->get(route('payment.show', $payment))->assertOk()->assertSee('150 token sudah masuk ke saldomu.');
    }

    public function test_only_the_buyer_can_open_a_payment(): void
    {
        $payment = $this->buy($this->member());

        $this->actingAs($this->member('siti@ideora.test'));
        $this->get(route('payment.show', $payment))->assertForbidden();
        $this->getJson(route('payment.status', $payment))->assertForbidden();
        $this->post(route('payment.regenerate', $payment))->assertForbidden();
        $this->assertSame(['pending'], Payment::pluck('status')->all());

        auth()->logout();
        $this->get(route('payment.show', $payment))->assertRedirect(route('login'));
        $this->post(route('payment.store'), ['package' => 'starter'])->assertRedirect(route('login'));
        $this->assertSame(1, Payment::count());
    }

    public function test_the_packs_match_the_ones_on_the_pricing_page(): void
    {
        $page = $this->actingAs($this->member())->get('/dashboard/pricing')->assertOk();

        foreach (config('midtrans.packages') as $key => $package) {
            $page->assertSee('value="' . $key . '"', false)
                ->assertSeeInOrder([$package['name'], 'Rp ' . number_format($package['price'], 0, ',', '.'), ' ' . $package['tokens'] . ' token']); // The space: 50 is also in 150
        }
    }

    public function test_the_analytics_page_lists_only_the_payments_of_the_user(): void
    {
        $user = $this->member();
        $this->actingAs($user)->get('/dashboard/analytics')->assertOk()->assertSee('Belum ada pembayaran');

        $paid = $this->buy($user);
        $paid->markAsPaid();
        $waiting = $this->buy($user);

        // Another member buys for the same workspace
        $other = $this->member('siti@ideora.test');
        $other->workspaces()->attach($user->current_workspace_id, ['role' => 'member']);
        $other->forceFill(['current_workspace_id' => $user->current_workspace_id])->save();
        $foreign = $this->buy($other->fresh());

        $this->actingAs($user)->get('/dashboard/analytics')->assertOk()
            ->assertSee('id="payment-search"', false)
            ->assertSee($paid->order_id)->assertSee($waiting->order_id)->assertDontSee($foreign->order_id);
    }

    public function test_top_ups_from_before_qris_are_in_the_payment_history_once(): void
    {
        $user = $this->member();
        $old = WorkspaceTransaction::create(['workspace_id' => $user->current_workspace_id, 'user_id' => $user->id, 'type' => 'top_up', 'amount' => 150, 'price' => 49000, 'description' => 'Top Up: Paket Populer (+150 Token)']);
        $this->travel(14)->days();
        $paid = $this->buy($user);
        $paid->markAsPaid();

        $html = $this->actingAs($user->fresh())->get('/dashboard/analytics')->assertOk()->assertSee('Simulasi (sebelum ada QRIS)')->assertSee($paid->order_id)->getContent();

        // The paid QRIS payment also has a transaction, which must not show up as a second payment
        $this->assertSame(1, substr_count($html, 'lama-'));
        $this->assertStringContainsString('lama-' . $old->id, $html);
    }
}
