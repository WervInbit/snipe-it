<?php

namespace Tests\Feature\Authentication;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use PragmaRX\Google2FALaravel\Facade as Google2FA;
use Tests\TestCase;

class InterruptedFormTest extends TestCase
{
    private const NOTE = 'Kras op de klep, linksboven';

    protected function setUp(): void
    {
        parent::setUp();

        // Without any user the application still wants to be installed.
        User::factory()->create();

        // Laravel skips the token check in tests; here it is what matters.
        $this->app->bind(VerifyCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends VerifyCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_a_form_sent_after_the_login_ran_out_comes_back_filled_in_once(): void
    {
        $user = User::factory()->superuser()->create();
        $form = route('hardware.create');

        $this->from($form)
            ->post(route('hardware.store'), [
                '_token' => 'from-the-old-session',
                'notes' => self::NOTE,
                'asset_tags' => [1 => 'INBIT-TEST-77'],
                'password' => 'never-keep-this',
                'nested' => ['api_token' => 'nor-this', 'name' => 'fine'],
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', $form)
            ->assertSessionHas('warning', trans('general.signed_out_form_kept'))
            ->assertSessionMissing('error')
            ->assertSessionHas('interrupted_form.input', [
                'notes' => self::NOTE,
                'asset_tags' => [1 => 'INBIT-TEST-77'],
                'nested' => ['name' => 'fine'],
            ]);
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'INBIT-TEST-77']);

        $this->signIn($user)->assertRedirect($form);

        $this->get($form)
            ->assertOk()
            ->assertSee(self::NOTE)
            ->assertSee('INBIT-TEST-77')
            ->assertSee(trans('general.form_not_saved_yet'));

        $this->get($form)
            ->assertOk()
            ->assertDontSee(self::NOTE)
            ->assertDontSee(trans('general.form_not_saved_yet'));
    }

    public function test_only_the_page_of_the_form_gets_it_back(): void
    {
        $this->from(route('hardware.create', ['model_id' => 3]))
            ->post(route('hardware.store'), ['notes' => self::NOTE]);
        $this->signIn(User::factory()->superuser()->create());

        $this->get(route('hardware.create'))->assertOk()->assertDontSee(self::NOTE);
        $this->get(route('hardware.create', ['model_id' => 3]))->assertOk()->assertSee(self::NOTE);
    }

    public function test_the_form_waits_for_the_two_factor_code(): void
    {
        $this->settings->set(['two_factor_enabled' => '2']);
        $user = User::factory()->superuser()->create([
            'two_factor_secret' => 'TESTSECRET',
            'two_factor_enrolled' => 1,
        ]);
        $form = route('hardware.create');

        $this->from($form)->post(route('hardware.store'), ['notes' => self::NOTE]);
        $this->signIn($user)->assertRedirect($form);
        $this->get($form)->assertRedirect(route('two-factor'));

        Google2FA::shouldReceive('verifyKey')->once()->andReturnTrue();
        $this->post(route('two-factor'), ['_token' => session()->token(), 'two_factor_secret' => '123456'])
            ->assertRedirect($form);

        $this->get($form)->assertOk()->assertSee(self::NOTE);
    }

    public function test_a_kept_form_is_forgotten_after_half_an_hour_and_when_signing_out(): void
    {
        $user = User::factory()->superuser()->create();
        $form = route('hardware.create');

        $this->from($form)->post(route('hardware.store'), ['notes' => self::NOTE]);
        $this->signIn($user);
        $this->travel(31)->minutes();
        $this->get($form)->assertOk()->assertDontSee(self::NOTE);
        $this->travelBack();

        $this->post(route('logout.post'), ['_token' => session()->token()]);
        $this->from($form)->post(route('hardware.store'), ['notes' => self::NOTE]);
        $this->signIn($user);
        $this->post(route('logout.post'), ['_token' => session()->token()])
            ->assertSessionMissing('interrupted_form');
    }

    public function test_what_is_too_large_to_keep_is_not_promised_back(): void
    {
        $this->from(route('hardware.create'))
            ->post(route('hardware.store'), ['notes' => str_repeat('x', 70_000)])
            ->assertRedirect(route('login'))
            ->assertSessionHas('warning', trans('general.signed_out_not_saved'))
            ->assertSessionMissing('interrupted_form');
    }

    public function test_a_page_from_before_signing_in_again_keeps_what_was_filled_in(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->from(route('hardware.create'))
            ->post(route('hardware.store'), [
                '_token' => 'from-the-old-session',
                'notes' => self::NOTE,
                'password' => 'never-keep-this',
            ])
            ->assertRedirect(route('hardware.create'))
            ->assertSessionHas('error', trans('general.token_expired'))
            ->assertSessionHas('_old_input', ['notes' => self::NOTE]);
    }

    public function test_another_website_cannot_fill_in_a_form(): void
    {
        $this->withHeader('referer', 'https://example.invalid/form')
            ->post(route('hardware.store'), ['notes' => self::NOTE])
            ->assertSessionMissing('interrupted_form')
            ->assertSessionMissing('url.intended');

        $this->actingAs(User::factory()->superuser()->create())
            ->withHeader('referer', 'https://example.invalid/form')
            ->post(route('hardware.store'), ['notes' => self::NOTE])
            ->assertSessionMissing('_old_input');
    }

    public function test_signing_in_or_out_with_an_old_page_works_as_before(): void
    {
        $this->from(route('login'))
            ->post(route('login'), ['username' => 'someone', 'password' => 'never-keep-this'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', trans('general.token_expired'))
            ->assertSessionMissing('interrupted_form')
            ->assertSessionMissing('_old_input');

        $this->from(route('home'))
            ->post(route('logout.post'))
            ->assertRedirect(route('home'))
            ->assertSessionMissing('interrupted_form');
    }

    public function test_a_background_request_hears_that_the_login_ran_out(): void
    {
        $this->from(route('hardware.create'))
            ->postJson(route('hardware.store'), ['notes' => self::NOTE])
            ->assertStatus(419)
            ->assertJson(['status' => 'error', 'message' => trans('general.token_expired')])
            ->assertSessionMissing('interrupted_form');

        // The duplicate check on the form counts on this answer to let the form go.
        $this->getJson(route('identifiers.check', ['type' => 'asset', 'field' => 'serial', 'value' => 'ABC123']))
            ->assertUnauthorized();
    }

    public function test_signing_in_from_a_waiting_page_leads_back_to_it(): void
    {
        $page = route('session.signed-in', ['back' => '/hardware/1/tests/active?run=5']);

        $this->get($page)->assertRedirect(route('login'))->assertSessionHas('url.intended', $page);
        $this->signIn(User::factory()->create())->assertRedirect($page);
        $this->get($page)
            ->assertOk()
            ->assertSee('data-testid="signed-in-again"', false)
            ->assertSee('href="/hardware/1/tests/active?run=5"', false);

        foreach (['https://example.invalid/', '//example.invalid', 'javascript:alert(1)', ['a']] as $elsewhere) {
            $this->get(route('session.signed-in', ['back' => $elsewhere]))
                ->assertOk()
                ->assertSee('var back = null;', false);
        }
    }

    private function signIn(User $user)
    {
        return $this->from(route('login'))->post(route('login'), [
            '_token' => session()->token(),
            'username' => $user->username,
            'password' => 'password',
        ]);
    }
}
