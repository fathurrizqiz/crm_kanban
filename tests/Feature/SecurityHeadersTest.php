<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_vite_scripts_use_a_nonce_allowed_by_the_content_security_policy(): void
    {
        $response = $this->get('/');
        $policy = (string) $response->headers->get('Content-Security-Policy');

        $response->assertOk();
        $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([^']+)'/", $policy, $matches));
        $response->assertSee('nonce="'.$matches[1].'"', false);
    }
}
