<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ServerLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /** @return array<string, mixed> */
    private function langFile(string $locale, string $file): array
    {
        /** @var array<string, mixed> $data */
        $data = require base_path("lang/{$locale}/{$file}.php");

        return $data;
    }

    public function test_server_lang_files_have_matching_keys_in_en_and_my(): void
    {
        foreach (['auth', 'passwords', 'pagination', 'messages', 'validation'] as $file) {
            $en = $this->langFile('en', $file);
            $my = $this->langFile('my', $file);
            $this->assertSame(array_keys($en), array_keys($my), "lang/{$file} keys differ between en and my");
            $this->assertNotEmpty($en);
        }
        // Validation sub-arrays (between/min/max/…) and attribute names match too.
        $this->assertSame(array_keys($this->langFile('en', 'validation')['between']), array_keys($this->langFile('my', 'validation')['between']));
        $this->assertSame(array_keys($this->langFile('en', 'validation')['attributes']), array_keys($this->langFile('my', 'validation')['attributes']));
        // Burmese strings are actually Burmese, not English copies.
        $this->assertNotSame($this->langFile('en', 'auth')['failed'], $this->langFile('my', 'auth')['failed']);
        $this->assertNotSame($this->langFile('en', 'messages')['address_saved'], $this->langFile('my', 'messages')['address_saved']);
    }

    public function test_login_failure_message_follows_the_my_cookie(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password123')]);

        $response = $this->withCookies(['marketplace-locale' => 'my'])->post('/login', [
            'email' => $user->email, 'password' => 'wrong-password',
        ]);
        $response->assertSessionHasErrors(['email' => 'အထောက်အထားများ မကိုက်ညီပါ။']);
    }

    public function test_validation_messages_follow_the_my_cookie(): void
    {
        $response = $this->withCookies(['marketplace-locale' => 'my'])->post('/register', []);
        $response->assertSessionHasErrors('email');
        $errors = session('errors')->get('email');
        $this->assertStringContainsString('အီးမေးလ်', (string) $errors[0]);
        $this->assertStringContainsString('လိုအပ်ပါသည်', (string) $errors[0]);
    }

    public function test_api_login_failure_message_follows_accept_language(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password123')]);

        $this->withHeaders(['Accept-Language' => 'my'])->postJson('/api/auth/login', [
            'email' => $user->email, 'password' => 'wrong-password',
        ])->assertStatus(422)->assertJsonPath('errors.email.0', 'အထောက်အထားများ မကိုက်ညီပါ။');
    }

    public function test_client_i18n_dictionaries_have_matching_keys_in_en_and_my(): void
    {
        $source = file_get_contents(base_path('resources/js/lib/i18n.ts'));
        $this->assertNotFalse($source);
        $enStart = strpos($source, '    en: {');
        $myStart = strpos($source, '    my: {');
        $this->assertNotFalse($enStart);
        $this->assertNotFalse($myStart);
        $enBlock = substr($source, $enStart, $myStart - $enStart);
        $myBlock = substr($source, $myStart);
        $keys = static fn (string $block): array => array_values(array_unique((function () use ($block): array {
            preg_match_all('/^\s{8}([A-Za-z0-9_]+):/m', $block, $matches);

            return $matches[1];
        })()));
        $enKeys = $keys($enBlock);
        $myKeys = $keys($myBlock);
        $this->assertGreaterThan(600, count($enKeys));
        $this->assertSame($enKeys, $myKeys, 'Client i18n keys differ between en and my: missing in my: '.implode(', ', array_diff($enKeys, $myKeys)).'; missing in en: '.implode(', ', array_diff($myKeys, $enKeys)));
    }
}
