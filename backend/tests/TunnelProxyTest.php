<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase;

class TunnelProxyTest extends TestCase
{
    public function test_local_tunnel_is_trusted_for_https_links(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/login', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertSee('href="https://', false);
    }

    public function test_other_addresses_cannot_spoof_https(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->get('/login', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertDontSee('href="https://', false);
    }
}
