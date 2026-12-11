<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_expired_session_and_server_error_pages_are_vietnamese(): void
    {
        self::assertStringContainsString('Phiên đã hết hạn', view('errors.419')->render());
        self::assertStringContainsString('Có lỗi xảy ra', view('errors.500')->render());
    }
}
