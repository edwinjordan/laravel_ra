<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Services\ZitadelSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Session;

class ZitadelSessionTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        // Clear session before each test
        Session::flush();
    }

    /** @test */
    public function test_session_has_no_valid_session_when_empty()
    {
        $this->assertFalse(ZitadelSession::hasValidSession());
        $this->assertEmpty(ZitadelSession::getUserData());
        $this->assertNull(ZitadelSession::getAccessToken());
        $this->assertNull(ZitadelSession::getRefreshToken());
        $this->assertNull(ZitadelSession::getUserId());
    }

    /** @test */
    public function test_session_stores_and_retrieves_user_data()
    {
        $userData = [
            'id' => '12345',
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'nickname' => 'johndoe'
        ];

        // Simulate storing session data like the callback would
        Session::put('login_success', true);
        Session::put('zitadel_user_id', '12345');
        Session::put('zitadel_user_data', $userData);
        Session::put('zitadel_token', 'access_token_123');
        Session::put('zitadel_refresh_token', 'refresh_token_456');
        Session::put('login_timestamp', now()->toISOString());

        $this->assertTrue(ZitadelSession::hasValidSession());
        $this->assertEquals($userData, ZitadelSession::getUserData());
        $this->assertEquals('access_token_123', ZitadelSession::getAccessToken());
        $this->assertEquals('refresh_token_456', ZitadelSession::getRefreshToken());
        $this->assertEquals('12345', ZitadelSession::getUserId());
    }

    /** @test */
    public function test_session_clear_removes_all_data()
    {
        // Set up session data
        Session::put('login_success', true);
        Session::put('zitadel_user_id', '123');
        Session::put('zitadel_user_data', ['id' => '123', 'name' => 'Test']);
        Session::put('zitadel_token', 'token');
        Session::put('zitadel_refresh_token', 'refresh');

        // Verify data exists
        $this->assertTrue(ZitadelSession::hasValidSession());
        
        // Clear session
        ZitadelSession::clear();
        
        // Verify data is gone
        $this->assertFalse(ZitadelSession::hasValidSession());
        $this->assertEmpty(ZitadelSession::getUserData());
        $this->assertNull(ZitadelSession::getAccessToken());
    }

    /** @test */
    public function test_session_detects_invalid_session_without_required_data()
    {
        // Set user data but not all required fields
        Session::put('zitadel_user_data', ['id' => '123']);
        Session::put('zitadel_token', 'token');
        // Missing login_success and zitadel_user_id

        $this->assertFalse(ZitadelSession::hasValidSession());
    }

    /** @test */
    public function test_helper_methods_return_correct_values()
    {
        $userData = [
            'id' => '123',
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'nickname' => 'johndoe'
        ];

        Session::put('login_success', true);
        Session::put('zitadel_user_id', '123');
        Session::put('zitadel_user_data', $userData);
        Session::put('zitadel_token', 'token');

        $this->assertEquals('john@example.com', ZitadelSession::getUserEmail());
        $this->assertEquals('John Doe', ZitadelSession::getUserName());
        $this->assertEquals('johndoe', ZitadelSession::getUserNickname());
    }

    /** @test */
    public function test_display_data_returns_complete_info()
    {
        $userData = [
            'id' => '123',
            'name' => 'Test User',
            'email' => 'test@example.com'
        ];

        Session::put('login_success', true);
        Session::put('zitadel_user_id', '123');
        Session::put('zitadel_user_data', $userData);
        Session::put('zitadel_token', 'token');
        Session::put('login_timestamp', now()->toISOString());

        $displayData = ZitadelSession::getDisplayData();

        $this->assertTrue($displayData['is_valid']);
        $this->assertEquals($userData, $displayData['user_data']);
        $this->assertEquals('test@example.com', $displayData['user_email']);
        $this->assertEquals('Test User', $displayData['user_name']);
        $this->assertTrue($displayData['access_token']);
        $this->assertNotNull($displayData['login_timestamp']);
        $this->assertNotNull($displayData['formatted_login_time']);
    }

    /** @test */
    public function test_token_expiration_logic()
    {
        // Test with no expiration data
        $this->assertTrue(ZitadelSession::isTokenExpired());

        // Test with valid token (expires in 1 hour)
        Session::put('login_timestamp', now()->toISOString());
        Session::put('zitadel_expires_in', 3600); // 1 hour

        $this->assertFalse(ZitadelSession::isTokenExpired());

        // Test with expired token
        Session::put('login_timestamp', now()->subHours(2)->toISOString());
        Session::put('zitadel_expires_in', 3600); // 1 hour

        $this->assertTrue(ZitadelSession::isTokenExpired());
    }
}