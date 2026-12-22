<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ErrorPageTest extends TestCase
{
    public function test_expired_session_and_server_error_pages_are_vietnamese(): void
    {
        self::assertStringContainsString('Phiên đã hết hạn', view('errors.419')->render());
        self::assertStringContainsString('Có lỗi xảy ra', view('errors.500')->render());
    }

    public function test_missing_page_and_wrong_method_pages_have_no_english(): void
    {
        $this->get('/khong-co-trang')->assertNotFound()
            ->assertSee('Không tìm thấy trang yêu cầu.')
            ->assertDontSee('could not be found')
            ->assertDontSee('khong-co-trang');
        $this->delete('/login')->assertStatus(405)
            ->assertSee('Không mở được trang này')
            ->assertSee('Quay lại trang chính')
            ->assertDontSee('Method')
            ->assertDontSee('not supported');
        self::assertStringContainsString('Không tìm thấy phiếu mượn.', view('errors.404', ['exception' => new NotFoundHttpException('Không tìm thấy phiếu mượn.')])->render());
    }
}
