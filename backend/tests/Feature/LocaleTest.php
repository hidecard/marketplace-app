<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    private function inertiaGet(string $uri, array $cookies = []): TestResponse
    {
        $manifest = public_path('build/manifest.json');
        $headers = ['X-Inertia' => 'true'];
        if (file_exists($manifest)) {
            $headers['X-Inertia-Version'] = hash_file('xxh128', $manifest);
        }

        return $this->withCookies($cookies)->get($uri, $headers);
    }

    public function test_server_locale_follows_the_marketplace_locale_cookie(): void
    {
        $this->inertiaGet('/', ['marketplace-locale' => 'my'])
            ->assertOk()
            ->assertJsonPath('props.locale', 'my');

        $this->inertiaGet('/', ['marketplace-locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('props.locale', 'en');
    }

    public function test_server_locale_defaults_to_english_without_a_cookie(): void
    {
        $this->inertiaGet('/')
            ->assertOk()
            ->assertJsonPath('props.locale', 'en');
    }

    public function test_unknown_locale_cookie_falls_back_to_english(): void
    {
        $this->inertiaGet('/', ['marketplace-locale' => 'fr'])
            ->assertOk()
            ->assertJsonPath('props.locale', 'en');
    }
}
